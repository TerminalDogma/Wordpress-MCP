"""Prepare DogTime profiles and photos for the local WordPress importer."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import gzip
from hashlib import sha256
import json
from pathlib import Path
import re
import sys
from threading import Event
import time
from urllib.error import HTTPError, URLError
from urllib.parse import urljoin, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener
from xml.etree import ElementTree
import zlib

ROOT = "https://dogtime.com"
SITEMAP = ROOT + "/sitemap-cpt-dog-breed.xml"
CACHE = Path("dist/dogtime")
SNAPSHOT = "dogtime-breeds-2026-12-21.json.gz"
SNAPSHOT_SHA256 = "745d529ee402c8773b4125aaafaf6423027b6c7f3c5a289a14493470eadbde77"
SECTIONS = {
    "overview": "breed_overview", "highlights": "highlights", "history": "history",
    "size": "breed_size", "personality": "temperament", "health": "health",
    "care": "care", "feeding": "feeding", "grooming": "grooming",
    "pets": "children_and_pets", "rescue groups": "adoption", "organizations": "breed_organizations",
}
GROUPS = {
    "Mixed Breed Dogs": "Mixed Breed", "Purebred Dogs": "Purebred", "Hybrid Dog Breeds": "Hybrid",
    "Companion Dogs": "Companion", "Working Dogs": "Working", "Hound Dogs": "Hound",
    "Terrier": "Terrier", "Herding Dogs": "Herding", "Sporting Dogs": "Sporting",
    "Non-Sporting Dogs": "Non-Sporting", "Toy Dogs": "Toy",
}
STATS = {"Height": "height", "Weight": "weight", "Life Span": "lifespan", "Dog Breed Group": "breed_group_display"}
IGNORE = (".wp-block-xwp-curated-content, .wp-block-yoast-seo-table-of-contents, .wp-block-buttons, "
          ".pb-in-article-content, .xe-breed-characteristics-list__item-description, "
          ".xe-breed-card__description-field.additional, script, style, noscript, iframe, form")


def text(node):
    return " ".join(node.get_text(" ", strip=True).split()) if node else ""


def directory(xml):
    urls = [node.text for node in ElementTree.fromstring(xml).findall("{*}url/{*}loc")]
    if not urls or len(set(urls)) != len(urls) or not all(
            re.fullmatch(r"https://dogtime\.com/dog-breeds/[a-z0-9-]+/?", u or "") for u in urls):
        raise ValueError("Unexpected DogTime breed sitemap. Check the sitemap before importing.")
    return [u.rstrip("/").split("/")[-1] for u in urls]


def photo(tag):
    url = urljoin(ROOT, tag.get("src") or tag.get("data-src") or "")
    parsed = urlsplit(url)
    if (parsed.scheme, parsed.netloc) != ("https", "dogtime.com") or not parsed.path.startswith("/wp-content/uploads/"):
        raise ValueError(f"Check photo location {url}")
    figure = tag.find_parent("figure")
    return {"url": url, "alt": tag.get("alt", ""), "credit": text(figure.find("figcaption") if figure else None)}


def facts(block, fields):
    for item in block.select("li"):
        label, _, value = text(item).partition(":")
        value = value.strip().rstrip(".")
        key = label.lower().strip()
        if not value:
            continue
        if key in ("origin", "coat", "height", "weight", "lifespan"):
            fields.setdefault(key, value)
        if key == "breed group" and value in GROUPS.values():
            fields.setdefault("breed_group", value)
        if key == "size" and re.match(r"^(small|medium|large|giant)\b(?!\s*(?:-|–|to|or|/))", value, re.I):
            fields["size"] = re.match(r"\w+", value).group().title()


def parse(slug, html):
    from bs4 import BeautifulSoup, Comment

    page = BeautifulSoup(html, "html.parser")
    url = ROOT + "/dog-breeds/" + slug
    title = text(page.select_one("h1.wp-block-post-title"))
    body = page.select_one(".entry-content")
    hero = page.select_one(".wp-block-post-featured-image img")
    if not title or not body or not hero:
        raise ValueError(f"Missing title, body or featured image on {url}")
    lead = photo(hero)
    media = {lead["url"]: lead}
    fields = {"title": title, "slug": slug, "breed_reference": url}
    for label in page.select(".xe-breed-statistics .breed-statistics-title"):
        key = STATS.get(text(label))
        value = text(label.find_next_sibling(class_="breed-statistics-description"))
        if key and value:
            fields[key] = value
    group = GROUPS.get(fields.get("breed_group_display"))
    if group:
        fields["breed_group"] = group

    for tag in body.select(IGNORE):
        tag.decompose()
    for comment in body.find_all(string=lambda s: isinstance(s, Comment)):
        comment.extract()
    for image in body.select("img"):
        if urlsplit(image.get("src", "")).hostname == "ir-na.amazon-adsystem.com":
            image.decompose()
            continue
        info = photo(image)
        media.setdefault(info["url"], info)
        image.attrs = {"src": info["url"], "alt": info["alt"], "loading": "lazy"}
    for link in body.select("a[href]"):
        link["href"] = urljoin(url, link["href"])

    ratings = {}
    for summary in body.select(".xe-breed-card summary"):
        name = text(summary.select_one(".xe-breed-accordion__summary-heading, .xe-breed-characteristics-list__heading"))
        score = len(summary.select(".xe-breed-star--selected"))
        if name and 1 <= score <= 5:
            ratings[name] = score

    def rich(node):
        # Keep editorial markup and captions, never site styles, tracking or executable shortcodes.
        for tag in [node, *node.find_all(True)]:
            keep = {"a": ("href",), "img": ("src", "alt", "loading")}.get(tag.name, ())
            if tag.has_attr("class") and "wp-block-gallery" in tag["class"]:
                tag["class"] = ["dogtime-breed-gallery"]
                keep = ("class",)
            tag.attrs = {key: tag[key] for key in keep if key in tag.attrs}
        return str(node).replace("[", "&#91;")

    headings = {}
    classic = body.select_one(".xe-breed-card") is not None
    fields["breed_format"] = "classic" if classic else "editorial"
    for section in body.select(".xe-breed-card__description-field"):
        heading = text(section.select_one(".xe-breed-card__description-field-title"))
        copy = section.select_one(".xe-breed-card__description-field-content")
        if not copy or not (text(copy) or copy.img):
            continue
        key = next((k for end, k in SECTIONS.items() if heading.lower().endswith(end)), None)
        if not key:
            raise ValueError(f"Unknown breed section {heading}")
        headings[key] = heading
        copy.name = "div"
        fields[key] = rich(copy)
    for card in body.select(".xe-breed-card"):
        card.decompose()

    # The newer Q&A templates have no classic card. Keep the original question order.
    target = "content"
    children = body.find_all(recursive=False)
    for i, node in enumerate(children):
        if not (text(node) or node.find("img") or node.name == "img"):
            continue
        if node.name in ("h2", "h3", "h4"):
            heading = text(node)
            if i + 1 < len(children) and children[i+1].name == "ul" and re.search(
                    r"\b(origin|breed group|size)\s*:", text(children[i+1]), re.I):
                fields["quick_facts_heading"] = heading
                facts(children[i+1], fields)
                target = "quick_facts"
                continue
            if not classic:
                key = next((k for pattern, k in (
                    (r"look like|appearance|color", "appearance"), (r"how big|size|weigh", "breed_size"),
                    (r"health|live|lifespan", "health"), (r"cost|buy|adopt|how much", "adoption"),
                    (r"shed|groom|hypoallergenic", "grooming"), (r"family|children|pets", "children_and_pets"),
                    (r"temperament|personality", "temperament"), (r"train|exercise", "training"),
                    (r"^what is", "breed_overview"),
                ) if re.search(pattern, heading, re.I)), None)
                if key and key not in headings:
                    target = key
                    headings[key] = heading
                    continue
            elif target == "content" and fields.get("content"):
                target = "breed_before_ratings"
        fields[target] = (fields.get(target, "") + "\n" + rich(node)).strip()
        if target == "quick_facts":
            target = "breed_before_ratings"
    if not fields.get("content") and fields.get("breed_before_ratings"):
        fields["content"] = fields.pop("breed_before_ratings")
    if not fields.get("content"):
        raise ValueError(f"Missing introduction for {url}")
    fields["breed_headings"] = headings
    return {"fields": fields, "ratings": ratings, "lead": lead, "media": list(media.values())}


class DogTimeOnly(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        if not newurl.startswith(ROOT + "/"):
            raise ValueError(f"Unexpected redirect to {newurl}")
        return super().redirect_request(req, fp, code, msg, headers, newurl)


class AccessDenied(RuntimeError):
    """Stop making requests when DogTime or the network denies access."""


def download(url, image=False):
    for attempt in range(4):
        try:
            time.sleep(0.35)
            request = Request(url, headers={"User-Agent": "DogTime local WordPress catalog import/1.0"})
            with build_opener(DogTimeOnly).open(request, timeout=35) as response:
                if image and response.headers.get_content_maintype() != "image":
                    raise ValueError("Expected an image")
                data = response.read(12 * 1024 * 1024 + 1)
                if not data or len(data) > 12 * 1024 * 1024:
                    raise ValueError("Empty or oversized response")
                return data
        except (OSError, ValueError) as exc:
            if ((isinstance(exc, HTTPError) and exc.code == 403) or
                    (isinstance(exc, URLError) and "403 Forbidden" in str(exc.reason))):
                raise AccessDenied(f"{url}: access denied (HTTP 403)") from exc
            if attempt == 3:
                raise RuntimeError(f"{url}: {exc}") from exc
            time.sleep(2 ** (attempt + 1))


def save(path, data):
    tmp = path.with_suffix(".part")
    tmp.write_bytes(data)
    tmp.chmod(0o644)
    tmp.replace(path)


def stage_profile(slug):
    path = CACHE / (slug + ".json")
    if not path.exists():
        record = parse(slug, download(ROOT + "/dog-breeds/" + slug).decode("utf-8"))
        save(path, json.dumps(record, ensure_ascii=False).encode())
    return json.loads(path.read_text(encoding="utf-8"))


def stage_image(url, cache=None, fetch=download):
    path = (cache or CACHE) / sha256(url.encode()).hexdigest()
    if not path.is_file() or not path.stat().st_size:
        # Limit very large gallery originals to the same width as DogTime's featured images.
        source = url if "?" in url else url + "?w=1024"
        try:
            data = fetch(source, True)
        except AccessDenied:
            raise
        except RuntimeError:
            if source == url:
                raise
            data = fetch(url, True)
        save(path, data)


def collect(pool, task, entries):
    denied = Event()

    def run(entry):
        if denied.is_set():
            return False
        try:
            return task(entry)
        except AccessDenied:
            denied.set()
            raise
        except Exception as exc:
            print(f"Failed {entry}: {exc}", file=sys.stderr, flush=True)
            return False
    results = []
    for index, result in enumerate(pool.map(run, entries), 1):
        if not index % 25 or index == len(entries):
            print(f"{task.__name__} {index}/{len(entries)}", file=sys.stderr, flush=True)
        results.append(result)
    return results


def live_profiles(pool):
    slugs = directory(download(SITEMAP))
    records = collect(pool, stage_profile, slugs)
    if False in records:
        raise RuntimeError("Incomplete directory. Rerun to retry the failed profiles.")
    save(CACHE / "directory.json", json.dumps(slugs).encode())
    return records


def stage_snapshot(path):
    # Safari can unpack .gz downloads. Check the same uncompressed content either way.
    if not path.exists() and path.suffix == ".gz" and path.with_suffix("").is_file():
        path = path.with_suffix("")
    with path.open("rb") as file:
        opener = gzip.open if file.read(2) == b"\x1f\x8b" else open
    with opener(path, "rb") as stream:
        raw = stream.read(16 * 1024 * 1024)
    if sha256(raw).hexdigest() != SNAPSHOT_SHA256:
        raise ValueError(f"Invalid or incomplete DogTime snapshot: {path}. Download {SNAPSHOT} again.")
    records = json.loads(raw)
    cached = CACHE / SNAPSHOT
    if path != cached:
        save(cached, gzip.compress(raw, compresslevel=5, mtime=0))
    # Keep saved live profiles separate so a later live refresh never reads older copy.
    folder = CACHE / "snapshot"
    folder.mkdir(exist_ok=True)
    folder.chmod(0o755)
    for slug, record in records.items():
        save(folder / (slug + ".json"), json.dumps(record, ensure_ascii=False).encode())
    save(folder / "directory.json", json.dumps(list(records)).encode())
    print(f"Loaded {len(records)} verified DogTime profiles from {path}.", file=sys.stderr)
    return list(records.values())


def prepare(snapshot=None, photos=False):
    CACHE.mkdir(parents=True, exist_ok=True)
    CACHE.chmod(0o755)
    with ThreadPoolExecutor(max_workers=3) as pool:
        if snapshot is None:
            try:
                records = live_profiles(pool)
            except (RuntimeError, ElementTree.ParseError, ValueError) as exc:
                print(f"Could not load the live breed directory: {exc}", file=sys.stderr)
                snapshot = CACHE / SNAPSHOT
                if not snapshot.is_file() and not snapshot.with_suffix("").is_file():
                    raise RuntimeError(
                        "No profiles were imported. To use the saved directory, run:\n"
                        f'sh bin/shared-content.sh dogtime-breeds --snapshot "$HOME/Downloads/{SNAPSHOT}"'
                    ) from exc
        if snapshot is not None:
            records = stage_snapshot(snapshot)
            if not photos:
                print("Using photo links without downloading images.", file=sys.stderr)
                return "snapshot"
        images = sorted({m["url"] for r in records for m in r["media"]})
        try:
            failures = collect(pool, stage_image, images).count(False)
        except AccessDenied as exc:
            print(f"{exc}. Keeping photo links for unavailable files.", file=sys.stderr)
            return "snapshot" if snapshot else "linked"
        if failures:
            print(f"{failures} photos unavailable. Keeping their source URLs until the next retry.", file=sys.stderr)
        return "snapshot-photos" if snapshot else "live"


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--snapshot", type=Path, help="Import the verified DogTime directory without contacting DogTime")
    parser.add_argument("--photos", action="store_true", help="Also fetch photos when using a snapshot")
    args = parser.parse_args()
    try:
        print(prepare(args.snapshot, args.photos))
    except (OSError, EOFError, RuntimeError, ValueError, zlib.error) as exc:
        raise SystemExit(f"DogTime import stopped: {exc}") from exc
