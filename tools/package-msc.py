#!/usr/bin/env python3
"""Package the plugin and reproducible source without runtime credentials."""
import hashlib
from os import fsdecode
from pathlib import Path
import re
from subprocess import check_output
from zipfile import ZipFile, ZIP_DEFLATED

root = Path(__file__).resolve().parent.parent
plugin = root / 'multisite-shared-content'
version = re.search(r'\* Version: ([0-9.]+)', (plugin / 'multisite-shared-content.php').read_text()).group(1)
out = root / 'dist'
out.mkdir(exist_ok=True)
out.chmod(0o755)
names = ['DESIGN.md', 'Dockerfile', 'README.md', 'VERIFICATION.md', 'compose.yaml', 'compose.shared-content.yaml', '.dockerignore', '.gitignore', 'bin', 'docker', 'docs', 'wp-content', 'multisite-shared-content', 'tests', 'tools', '.github']
tracked = check_output(['git', 'ls-files', '-z', '--', *names], cwd=root)
source = [root / fsdecode(path) for path in tracked.split(b'\0') if path]
theme = root / 'wp-content/themes/msc-screening-room'
takeovers = root / 'wp-content/plugins/site-takeovers'
takeover_version = re.search(r'\* Version: ([0-9.]+)', (takeovers / 'site-takeovers.php').read_text()).group(1)
syndication = root / 'wp-content/plugins/evolve-syndication'
syndication_version = re.search(r'\* Version: ([0-9.]+)', (syndication / 'evolve-syndication.php').read_text()).group(1)
crossposts = root / 'wp-content/plugins/evolve-crossposts'
crossposts_version = re.search(r'\* Version: ([0-9.]+)', (crossposts / 'evolve-crossposts.php').read_text()).group(1)
archives = []
packages = [
    ('multisite-shared-content', [path for path in source if path.is_relative_to(plugin)], root, version),
    ('multisite-shared-content-source', source, root, version),
    ('msc-screening-room', [path for path in source if path.is_relative_to(theme)], theme.parent, version),
    ('site-takeovers', [path for path in source if path.is_relative_to(takeovers)], takeovers.parent, takeover_version),
    ('evolve-syndication', [path for path in source if path.is_relative_to(syndication)], syndication.parent, syndication_version),
    ('evolve-crossposts', [path for path in source if path.is_relative_to(crossposts)], crossposts.parent, crossposts_version),
]
for stem, paths, base, version in packages:
    target = out / f'{stem}-{version}.zip'
    with ZipFile(target, 'w', ZIP_DEFLATED) as archive:
        for path in sorted(set(paths)):
            if path.is_symlink() or not path.resolve().is_relative_to(root):
                raise RuntimeError('Refusing linked source path: ' + str(path.relative_to(root)))
            if not path.is_file():
                raise RuntimeError('Missing tracked source file: ' + str(path.relative_to(root)))
            if (path.name.startswith('.env') or path.suffix in {'.env', '.log', '.sql', '.pyc'}
                    or path.name.endswith('.sql.gz') or 'local.env' in path.name or '__pycache__' in path.parts):
                raise RuntimeError('Refusing runtime artifact: ' + str(path.relative_to(root)))
            archive.write(path, path.relative_to(base))
    target.chmod(0o644)
    with ZipFile(target) as archive:
        assert archive.testzip() is None
    archives.append(target)
    print(target.name)
(out / 'SHA256SUMS').write_text(''.join(hashlib.sha256(p.read_bytes()).hexdigest() + '  ' + p.name + '\n' for p in archives))
