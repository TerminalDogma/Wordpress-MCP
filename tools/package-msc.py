#!/usr/bin/env python3
"""Package the plugin and reproducible source without runtime credentials."""
import hashlib
import json
from os import fsdecode
from pathlib import Path
import re
from subprocess import check_output, run
from zipfile import ZipFile, ZipInfo, ZIP_DEFLATED

root = Path(__file__).resolve().parent.parent
plugin = root / 'multisite-shared-content'
version = re.search(r'\* Version: ([0-9.]+)', (plugin / 'multisite-shared-content.php').read_text()).group(1)
out = root / 'dist'
out.mkdir(exist_ok=True)
out.chmod(0o755)
names = ['DESIGN.md', 'Dockerfile', 'README.md', 'VERIFICATION.md', 'compose.yaml', 'compose.shared-content.yaml', '.dockerignore', '.gitignore', 'bin', 'docker', 'docs', 'wp-content', 'multisite-shared-content', 'tests', 'tools', '.github']
manifest_name = 'SOURCE-MANIFEST.json'
file_modes = {'100644': 0o100644, '100755': 0o100755}


def release_manifest():
    try:
        checkout = run(['git', 'rev-parse', '--show-toplevel'], cwd=root, capture_output=True, text=True)
    except FileNotFoundError:
        checkout = None
    if checkout and checkout.returncode == 0 and Path(checkout.stdout.strip()).resolve() == root:
        tracked = check_output(['git', 'ls-files', '--stage', '-z', '--', *names], cwd=root)
        manifest = {}
        for entry in tracked.split(b'\0'):
            if not entry:
                continue
            details, path = entry.split(b'\t', 1)
            mode, _, stage = details.decode('ascii').split()
            if stage != '0':
                raise RuntimeError('Unmerged source file: ' + fsdecode(path))
            manifest[fsdecode(path)] = mode
        return manifest
    path = root / manifest_name
    if path.is_file() and not path.is_symlink():
        return json.loads(path.read_text(encoding='utf-8'))
    raise RuntimeError('Build from a Git checkout or an extracted source ZIP with ' + manifest_name)


def add_entry(archive, name, data, mode):
    entry = ZipInfo(name)
    entry.create_system = 3
    entry.external_attr = mode << 16
    archive.writestr(entry, data, compress_type=ZIP_DEFLATED)


manifest = release_manifest()
if not isinstance(manifest, dict) or not manifest:
    raise RuntimeError('Empty or invalid source manifest')
source = {}
for name, mode in manifest.items():
    path = Path(name)
    if (not path.parts or path.is_absolute() or '..' in path.parts or path.as_posix() != name
            or path.parts[0] not in names or mode not in file_modes):
        raise RuntimeError('Invalid source manifest entry: ' + name)
    source[root / path] = file_modes[mode]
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
            add_entry(archive, path.relative_to(base).as_posix(), path.read_bytes(), source[path])
        if stem == 'multisite-shared-content-source':
            add_entry(archive, manifest_name, (json.dumps(manifest, indent=2, sort_keys=True) + '\n').encode('utf-8'), file_modes['100644'])
    target.chmod(0o644)
    with ZipFile(target) as archive:
        assert archive.testzip() is None
    archives.append(target)
    print(target.name)
(out / 'SHA256SUMS').write_text(''.join(hashlib.sha256(p.read_bytes()).hexdigest() + '  ' + p.name + '\n' for p in archives))
