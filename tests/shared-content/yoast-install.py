"""Install the verified Yoast test fixture on a disposable local Multisite."""
from hashlib import sha256
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory
from urllib.request import build_opener, HTTPRedirectHandler
from zipfile import ZipFile


class NoRedirects(HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


def fetch(path):
    with build_opener(NoRedirects()).open("https://downloads.wordpress.org/" + path, timeout=60) as response:
        return response.read()


def verify(archive, manifest):
    if (manifest["plugin"], manifest["version"]) != ("wordpress-seo", VERSION):
        raise ValueError("Unexpected Yoast manifest")
    expected = {"wordpress-seo/" + name: entry["sha256"] for name, entry in manifest["files"].items()}
    with ZipFile(archive) as package:
        files = [f for f in package.infolist() if not f.is_dir()]
        if not expected or len(files) != len(expected) or {f.filename for f in files} != expected.keys():
            raise ValueError("Yoast archive does not match the official file list")
        for item in files:
            if sha256(package.read(item)).hexdigest() != expected[item.filename]:
                raise ValueError("Yoast checksum mismatch for " + item.filename)
    print(f"Verified {len(expected)} files for Yoast {VERSION}", flush=True)


VERSION = "29.1"
if __name__ == "__main__":
    if os.environ.get("MSC_DISPOSABLE_TESTS") != "1":
        raise SystemExit("Use a disposable local network for this compatibility test.")
    root = Path(__file__).resolve().parents[2]
    (root / "dist").mkdir(exist_ok=True)
    with TemporaryDirectory(dir=root / "dist") as temp:
        directory = Path(temp)
        archive = directory / f"wordpress-seo.{VERSION}.zip"
        manifest = json.loads(fetch(f"plugin-checksums/wordpress-seo/{VERSION}.json"))
        archive.write_bytes(fetch("plugin/" + archive.name))
        verify(archive, manifest)
        directory.chmod(0o755)
        archive.chmod(0o644)
        subprocess.run(["sh", "bin/shared-content.sh", "wp", "plugin", "install",
                        f"/msc-releases/{directory.name}/{archive.name}", "--activate-network"],
                       cwd=root, check=True)
