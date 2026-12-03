"""Stage the complete Reality Tea test artwork bundle for WP-CLI."""

import json
from pathlib import Path
import sys
from zipfile import BadZipFile, ZipFile


MAX_IMAGE_BYTES = 8 * 1024 * 1024


def unpack(bundle: Path) -> None:
    repository = Path(__file__).resolve().parents[1]
    manifest = repository / "multisite-shared-content/examples/realitytea-imdb-artwork.json"
    expected = {f"{imdb}.jpg" for imdb in json.loads(manifest.read_text())}
    destination = repository / "dist/realitytea-artwork"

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

    destination.mkdir(mode=0o755, parents=True, exist_ok=True)
    destination.chmod(0o755)
    for filename, data in images.items():
        target = destination / filename
        target.write_bytes(data)
        target.chmod(0o644)
    print(f"Staged {len(images)} images for the local import.")


if __name__ == "__main__":
    try:
        unpack(Path(sys.argv[1]).expanduser())
    except (OSError, ValueError, BadZipFile) as error:
        sys.exit(f"Could not load the artwork bundle. {error}")
