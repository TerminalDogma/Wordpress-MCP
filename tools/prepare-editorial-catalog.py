"""Join local Google Docs plain-text exports to the public title data and verified artwork."""

import argparse
import concurrent.futures
import csv
from html import escape
import json
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory
import unicodedata
import urllib.request
import zipfile


ROOT = Path(__file__).resolve().parents[1]
CATALOG = ROOT / "multisite-shared-content/examples/catalog-data.json"


def title_key(value):
    value = re.sub(r"\s+(?:S\d+|\(Upcoming\)|\(Live Remake\))$", "", value.strip(), flags=re.I)
    return "".join(c for c in unicodedata.normalize("NFKC", value).casefold() if c.isalnum())


def read_exports(paths, records):
    titles = {title_key(r["fields"]["title"]): r["fields"]["external_ids"]["imdb"] for r in records}
    if len(titles) != len(records):
        raise ValueError("Ambiguous catalog title.")
    result = {}
    for path in paths:
        active = None
        for raw in path.read_text(encoding="utf-8-sig").splitlines():
            line = raw.strip()
            if not line:
                continue
            if re.match(r"^(?:Best Movies and TV Shows|20\d\d[-–]\d+ (?:Movies|Shows)|Top \d+ (?:Movies|Shows))\b", line, re.I):
                active = None
                continue
            marker = re.match(r"^(?:[-–—•*]\s*|\d+[.)]\s+)(.+)$", line)
            key = title_key(marker[1] if marker else line)
            if key in titles:
                active = titles[key]
                if active in result:
                    raise ValueError(f"Duplicate title in the exports: {line}")
                result[active] = []
            elif marker:
                raise ValueError(f"Unrecognized title in the export: {line[:90]}")
            elif active:
                result[active].append(line)
    missing = [r["fields"]["title"] for r in records if r["fields"]["external_ids"]["imdb"] not in result]
    if missing:
        raise ValueError("Check both plain-text exports. Missing titles: " + ", ".join(missing))
    return result


def download(record):
    url = record["poster"]["source"]
    if not re.fullmatch(r"https://m\.media-amazon\.com/images/M/[A-Za-z0-9_@-]+\._V1_\.jpg", url):
        raise ValueError("Unexpected artwork source.")
    url = url.replace("_V1_.jpg", "_V1_UX600_.jpg")
    request = urllib.request.Request(url, headers={"Accept": "image/jpeg"})
    with urllib.request.urlopen(request, timeout=35) as response:
        return response.read(2 * 1024 * 1024)


def build_archive(path, records, copy, fetch=download):
    # Only public poster URLs go to the image host. Copy stays on the local computer.
    def checked(record):
        name = record["fields"]["title"]
        for attempt in range(3):
            try:
                image = fetch(record)
                # WordPress checks the image against the reviewed poster before writing.
                if not image.startswith(b"\xff\xd8\xff") or not image.endswith(b"\xff\xd9"):
                    raise ValueError("Expected a complete JPEG")
                return record["fields"]["external_ids"]["imdb"], image
            except (OSError, ValueError) as error:
                if attempt == 2:
                    raise ValueError(f"Could not verify the poster for {name}. {error}") from error

    with zipfile.ZipFile(path, "w", compression=zipfile.ZIP_DEFLATED) as archive:
        archive.writestr("blurbs.json", json.dumps(copy, ensure_ascii=False))
        with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
            for imdb, image in pool.map(checked, records):
                archive.writestr(f"posters/{imdb}.jpg", image)


def write_csv(path, records, copy):
    """Make a local upload for Shared Content. Never send editorial text to the artwork host."""
    fields = ["type", "record_id", "title", "imdb_id", "tmdb_id", "tvmaze_id", "listical_blurb", "poster"]
    rows = []
    for record in records:
        row = dict(record["fields"])
        row["type"] = record["type"].removeprefix("msc_")
        ids = row.pop("external_ids")
        row.update({key + "_id": value for key, value in ids.items()})
        row.pop("additional_metadata", None)
        row["listical_blurb"] = "\n".join(f"<p>{escape(p, quote=False)}</p>" for p in copy[ids["imdb"]])
        row["poster"] = record["poster"]["source"].replace("_V1_.jpg", "_V1_UX600_.jpg")
        for key, value in row.items():
            if key == "genres":
                row[key] = "|".join(value)
            elif isinstance(value, (list, dict)):
                row[key] = json.dumps(value, ensure_ascii=False)
            if key not in fields:
                fields.append(key)
        rows.append(row)
    with path.open("x", newline="", encoding="utf-8-sig") as output:
        writer = csv.DictWriter(output, fields)
        writer.writeheader()
        writer.writerows(rows)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("exports", nargs=2, type=Path)
    parser.add_argument("--csv", type=Path, metavar="FILE", help="Write a new local CSV for the admin importer without changing WordPress.")
    parser.add_argument("--match", metavar="IMDB:RECORD", help="Only update this confirmed shared record. Never create a new entry.")
    parser.add_argument("--check", action="store_true")
    parser.add_argument("--offline", action="store_true", help="Skip WordPress website DNS checks. Poster downloads still require internet.")
    args = parser.parse_args()
    records = json.loads(CATALOG.read_text(encoding="utf-8"))
    copy = read_exports(args.exports, records)
    if args.csv:
        if args.match is not None or args.offline or args.check:
            parser.error("--csv is a separate export and cannot be combined with import flags.")
        write_csv(args.csv, records, copy)
        print(f"Wrote {len(records)} catalog entries to {args.csv}. No WordPress changes made.")
        return 0
    if args.match is not None:
        match = re.fullmatch(r"(tt[0-9]{7,10}):[1-9][0-9]{0,17}", args.match)
        if not match or match[1] not in copy:
            parser.error("--match needs an IMDb ID in this catalog and a positive shared record number, e.g. tt37287335:123")
        records = [r for r in records if r["fields"]["external_ids"]["imdb"] == match[1]]
        copy = {match[1]: copy[match[1]]}
        print(f"Checking the poster for {records[0]['fields']['title']} only.", flush=True)
    else:
        print(f"Matched {len(copy)} titles with {sum(bool(v) for v in copy.values())} blurbs. Checking poster files...", flush=True)
    with TemporaryDirectory(prefix="msc-catalog-") as folder:
        archive = Path(folder) / "catalog-74.zip"
        build_archive(archive, records, copy)
        command = ["sh", "bin/shared-content.sh", "catalog-import", str(archive)]
        if args.match is not None:
            command.append("--match=" + args.match)
        if args.check:
            command.append("--check")
        if args.offline:
            command.append("--offline")
        return subprocess.run(command, cwd=ROOT).returncode


if __name__ == "__main__":
    try:
        sys.exit(main())
    except (OSError, ValueError) as error:
        sys.exit(str(error))
