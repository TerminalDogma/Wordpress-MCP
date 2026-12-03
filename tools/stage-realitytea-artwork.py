"""Stage Reality Tea artwork from IMDb or the offline bundle."""

from concurrent.futures import ThreadPoolExecutor
import json
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory
from zipfile import BadZipFile, ZipFile


MAX_IMAGE_BYTES = 8 * 1024 * 1024
IMAGE_URL = re.compile(r"https://m\.media-amazon\.com/images/M/[A-Za-z0-9_@-]+\._V1_QL90_UX900_\.jpg")


def is_jpeg(path: Path) -> bool:
    if not path.is_file() or not 5 <= path.stat().st_size <= MAX_IMAGE_BYTES:
        return False
    with path.open("rb") as image:
        if image.read(3) != b"\xff\xd8\xff":
            return False
        image.seek(-2, 2)
        return image.read(2) == b"\xff\xd9"


def unpack(bundle: Path, expected: set, destination: Path) -> None:

    # Safari can unpack the download to a directory alongside the original ZIP.
    if not bundle.exists() and bundle.suffix == ".zip" and bundle.with_suffix("").is_dir():
        bundle = bundle.with_suffix("")

    if bundle.is_dir():
        images = {}
        for filename in sorted(expected):
            source = bundle / filename
            if not 0 < source.stat().st_size <= MAX_IMAGE_BYTES:
                raise ValueError(f"Unsupported image size for {filename}.")
            images[filename] = source.read_bytes()
    else:
        with ZipFile(bundle) as archive:
            entries = archive.infolist()
            if len(entries) != len(expected) or {entry.filename for entry in entries} != expected:
                raise ValueError("Use the complete Reality Tea artwork ZIP with all 40 JPEGs.")
            if any(not 0 < entry.file_size <= MAX_IMAGE_BYTES for entry in entries):
                raise ValueError("The artwork bundle contains an unsupported image size.")
            images = {entry.filename: archive.read(entry) for entry in entries}

    for filename, data in images.items():
        if not data.startswith(b"\xff\xd8\xff"):
            raise ValueError(f"{filename} is not a JPEG.")

    for filename, data in images.items():
        target = destination / filename
        target.write_bytes(data)
        target.chmod(0o644)


def download(sources: dict, destination: Path) -> None:
    pending = {filename: url for filename, url in sources.items() if not is_jpeg(destination / filename)}
    if not pending:
        return
    noun = "image" if len(pending) == 1 else "images"
    print(f"Downloading {len(pending)} {noun} on the host for the WordPress import.", flush=True)

    with TemporaryDirectory(dir=destination) as temporary:
        def fetch(item: tuple) -> str:
            filename, url = item
            staged = Path(temporary) / filename
            result = subprocess.run(
                [
                    "curl", "--fail", "--silent", "--show-error", "--location", "--max-redirs", "3",
                    "--proto", "=https", "--proto-redir", "=https", "--connect-timeout", "10", "--max-time", "35",
                    "--retry", "1", "--max-filesize", str(MAX_IMAGE_BYTES),
                    "--output", str(staged), "--", url,
                ],
                capture_output=True, text=True, check=False,
            )
            if result.returncode:
                return f"{filename}: {result.stderr.strip()}"
            if not is_jpeg(staged):
                return f"{filename}: IMDb did not return a usable JPEG."
            staged.chmod(0o644)
            staged.replace(destination / filename)
            return ""

        with ThreadPoolExecutor(max_workers=5) as workers:
            errors = [error for error in workers.map(fetch, pending.items()) if error]

    if errors:
        raise ValueError(f"{len(errors)} images could not be downloaded. {errors[0]}")


if __name__ == "__main__":
    try:
        repository = Path(__file__).resolve().parents[1]
        manifest = repository / "multisite-shared-content/examples/realitytea-imdb-artwork.json"
        urls = json.loads(manifest.read_text())
        if len(urls) != 40 or any(
            not re.fullmatch(r"(nm|tt)[0-9]+", imdb) or not IMAGE_URL.fullmatch(url)
            for imdb, url in urls.items()
        ):
            raise ValueError("The Reality Tea image manifest is incomplete or invalid.")
        sources = {f"{imdb}.jpg": url for imdb, url in urls.items()}
        destination = repository / "dist/realitytea-artwork"
        destination.mkdir(mode=0o755, parents=True, exist_ok=True)
        destination.chmod(0o755)

        if sys.argv[1] == "--download":
            download(sources, destination)
        else:
            unpack(Path(sys.argv[1]).expanduser(), set(sources), destination)
        print(f"Staged {len(sources)} images for the local import.")
    except (OSError, ValueError, BadZipFile) as error:
        sys.exit(f"Could not stage the Reality Tea artwork. {error}")
