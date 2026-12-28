"""Read-only checks for a locally imported publication snapshot."""
import argparse
import hashlib
import html
import json
import re
import zipfile
from concurrent.futures import ThreadPoolExecutor
from urllib.parse import urlsplit
from urllib.request import urlopen

ORIGINAL = "comingsoon superherohype gamerevolution playstationlifestyle dogtime realitytea".split()
BRANDS = "cafemom cattime littlethings liveoutdoors mamaslatinas mandatory momtastic musicfeeds thefashionspot wrestlezone".split()


def read(url):
    with urlopen(url, timeout=45) as response:
        assert response.status == 200 and response.url == url, (url, response.url)
        return response.read()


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
        for key in BRANDS:
            stories = json.loads(archive.read(f"{key}/articles.json"))
            assert len(set(item["url"] for item in stories)) == len(stories) == 40
            failures = list(filter(None, pool.map(check, [(key, item) for item in stories])))
            print(f"{key} {40 - len(failures)}/40 passed", *failures, sep="\n", flush=True)
            errors.extend(failures)
    assert not errors, f"{len(errors)} articles failed"
