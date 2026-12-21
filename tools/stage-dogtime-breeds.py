"""Collect DogTime's published breed directory and photos for the local WP-CLI importer."""
from concurrent.futures import ThreadPoolExecutor
from hashlib import sha256
import json
from pathlib import Path
import re
import time
from urllib.parse import urljoin, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener
from xml.etree import ElementTree

from bs4 import BeautifulSoup, Comment

ROOT = "https://dogtime.com"
SITEMAP = ROOT + "/sitemap-cpt-dog-breed.xml"
CACHE = Path("dist/dogtime")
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
            re.fullmatch(r"https://dogtime\.com/dog-breeds/[a-z0-9-]+/?", u) for u in urls):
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


def stage_image(url, cache=CACHE, fetch=download):
    path = cache / sha256(url.encode()).hexdigest()
    if not path.is_file() or not path.stat().st_size:
        # Limit very large gallery originals to the same width as DogTime's featured images.
        source = url if "?" in url else url + "?w=1024"
        try:
            data = fetch(source, True)
        except RuntimeError:
            if source == url:
                raise
            data = fetch(url, True)
        save(path, data)


def collect(pool, task, entries):
    def run(entry):
        try:
            return task(entry)
        except Exception as exc:
            print(f"Failed {entry}: {exc}", flush=True)
            return False
    results = []
    for index, result in enumerate(pool.map(run, entries), 1):
        if not index % 25 or index == len(entries):
            print(f"{task.__name__} {index}/{len(entries)}", flush=True)
        results.append(result)
    return results


if __name__ == "__main__":
    CACHE.mkdir(parents=True, exist_ok=True)
    CACHE.chmod(0o755)
    slugs = directory(download(SITEMAP))
    with ThreadPoolExecutor(max_workers=3) as pool:
        records = collect(pool, stage_profile, slugs)
        if False in records:
            raise SystemExit("Incomplete directory. Rerun to retry the failed profiles.")
        images = sorted({m["url"] for r in records for m in r["media"]})
        save(CACHE / "directory.json", json.dumps(slugs).encode())
        failures = collect(pool, stage_image, images).count(False)
        if failures:
            print(f"{failures} photos unavailable. Keeping their source URLs until the next retry.")
