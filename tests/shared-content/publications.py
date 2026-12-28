"""Read-only checks for a locally imported publication snapshot."""
import argparse
import hashlib
import html
import json
import re
import zipfile
from collections import Counter
from concurrent.futures import ThreadPoolExecutor
from datetime import date
from urllib.parse import urlsplit
from urllib.request import urlopen

ORIGINAL = "comingsoon superherohype gamerevolution playstationlifestyle dogtime realitytea".split()
BRANDS = "cafemom cattime littlethings liveoutdoors mamaslatinas mandatory momtastic musicfeeds thefashionspot wrestlezone".split()


def read(url):
    with urlopen(url, timeout=45) as response:
        assert response.status == 200 and response.url == url, (url, response.url)
        return response.read()


def check_sections(brand, stories):
    """Include later pages when a publication already had a Features section."""
    assert Counter(item["format"] for item in stories) == {"features": 6, "guides": 6}
    base = f"{root}/{brand}"
    prefix = "category/" if brand in ("cafemom", "littlethings", "mamaslatinas") else ""
    suffix = "/" if brand in ("liveoutdoors", "momtastic", "musicfeeds") else ""
    topics = {term["path"] for item in stories for term in item["terms"] if term["taxonomy"] == "category"}
    for path in sorted(topics):
        url = f"{base}/{path}{suffix}"
        page = read(url).decode()
        assert 'class="archive category ' in page and f'data-identity="{brand}"' in page, url
    for section in ("features", "guides"):
        expected = {base + urlsplit(item["url"]).path for item in stories if item["format"] == section}
        archive = f"{base}/{prefix}{section}{suffix}"
        url = archive
        seen = set()
        while expected:
            assert url not in seen, ("pagination loop", url)
            seen.add(url)
            page = read(url).decode()
            assert f"category-{section} " in page and f'data-identity="{brand}"' in page, url
            expected.difference_update(re.findall(r'href="([^"]+)"', page))
            more = re.search(r'class="next page-numbers" href="([^"]+)"', page)
            if not more:
                break
            url = html.unescape(more[1])
            assert url.startswith(archive.rstrip("/") + "/page/"), url
        assert not expected, (archive, expected)


def check(row):
    brand, article = row
    base = root + "/" + brand
    url = base + urlsplit(article["url"]).path
    try:
        page = read(url).decode()
        assert 'data-identity="' + brand + '"' in page, "identity"
        assert re.search(r'<link rel="canonical" href="' + re.escape(url) + '"', page), "canonical"
        assert 'href="' + article["url"] + '"' in page, "original link"
        byline = re.search(r'class="article-byline">([^<]+)', page)
        assert byline, "missing date"
        parts = html.unescape(byline[1]).split(" · ")
        assert parts[:-1] == ([article["byline"]] if article["byline"] else []), "byline"
        published = date.fromisoformat(article["date"][:10])
        assert parts[-1] == f"{published:%B} {published.day}, {published.year}", "date"
        assert 'class="prose"' in page and 'class="breadcrumbs"' in page, "article template"
        image = re.search(r'<img[^>]+src="([^"]+)"[^>]*class="[^"]*article-art', page)
        assert image and image[1].startswith(base + "/wp-content/uploads/"), "local photo"
        assert hashlib.sha256(read(image[1])).hexdigest() == article["sha256"], "photo bytes"
    except Exception as error:
        return f"{url} {error!r}"
    return None


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("snapshot")
    parser.add_argument("--root", default="http://localhost:8080")
    args = parser.parse_args()
    root = args.root.rstrip("/")
    assert urlsplit(root).hostname in ("localhost", "127.0.0.1", "::1")
    for letter, site in zip("abcdef", ORIGINAL):
        with urlopen(f"{root}/site-{letter}/?check=1", timeout=45) as response:
            assert response.url == f"{root}/{site}/?check=1", response.url
    errors = []
    with zipfile.ZipFile(args.snapshot) as archive, ThreadPoolExecutor(max_workers=4) as pool:
        supplement = "collection.json" in archive.namelist()
        if supplement:
            assert json.loads(archive.read("collection.json"))["collection"] == "features-guides-v1"
        count = 12 if supplement else 40
        for key in BRANDS:
            stories = json.loads(archive.read(f"{key}/articles.json"))
            assert len(set(item["url"] for item in stories)) == len(stories) == count
            if supplement:
                check_sections(key, stories)
            failures = list(filter(None, pool.map(check, [(key, item) for item in stories])))
            print(f"{key} {count - len(failures)}/{count} passed", *failures, sep="\n", flush=True)
            errors.extend(failures)
    assert not errors, f"{len(errors)} articles failed"
