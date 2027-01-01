"""Read-only checks for a locally imported publication snapshot."""
import argparse
import hashlib
import html
import json
import re
import unicodedata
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


def check_finder(brand, snapshot, guides):
    base = f"{root}/{brand}/baby-names"
    directory = base + ("/" if brand == "momtastic" else "")
    markup = read(directory).decode()
    assert markup.count('class="bn-link"') >= len(guides)
    assert all(urlsplit(article["url"]).path in markup for article in guides)
    assert ("Nombres para bebés" if brand == "mamaslatinas" else "Baby names") in markup

    def keys(names):
        return {re.sub(r"[\u0300-\u036f]", "", unicodedata.normalize("NFD", name)).lower().replace("ø", "o") for name in names}

    total = len(keys(row["title"] for row in snapshot["names"]))
    assert f'id="bn-results" tabindex="-1">{total:,} ' in markup, brand
    assert "bn-saved" in markup
    assert "CafeMom, Momtastic" not in markup

    def cards(page):
        return {html.unescape(label): href for heading in re.findall(r"<h3>(.*?)</h3>", page, re.S)
                for href, label in re.findall(r'<a href="([^"]+)">([^<]+)</a>', heading)
                if href.startswith(base + "/")}

    def results(query):
        return cards(read(directory + "?" + query).decode())

    order = re.search(r'<select name="bn_sort" form="bn-filter">(.*?)</select>', markup, re.S)[1]
    assert re.findall(r'<option value="(.*?)"', order) == ["az", "za", "random"]
    assert ("Aleatorio" if brand == "mamaslatinas" else "Random") in order
    assert re.search(r'value="random"\s+selected=', order) and 'class="bn-shuffle"' in markup
    assert list(results("bn_sort=az"))[0].startswith("A") and list(results("bn_sort=za"))[0].startswith("Z")
    seeded = results("bn_sort=random&bn_seed=1234")
    assert list(results("bn_seed=1234")) == list(seeded) == list(results("bn_sort=lists&bn_seed=1234"))
    filtered = "bn_q=sofia&bn_length=5"
    pair = read(directory + "?" + filtered + "&bn_sort=az").decode()
    def grouped_heading(page, first, second):
        assert page.count('class="bn-result"') == 1 and page.count('class="bn-spelling"') == 1
        card = re.search(r'<article class="bn-result">(.*?)</article>', page, re.S)[1]
        assert card.count('class="bn-choose"') == 1 and card.count('class="bn-heart"') == 2
        links = cards(page)
        assert list(links) == [first, second] and links[first] != links[second]
        assert f'<h3><a href="{links[first]}">{first}</a>, <a href="{links[second]}">{second}</a></h3>' in page
        return links

    grouped_heading(pair, "Sofia", "Sofía")
    bjorn = grouped_heading(read(directory + "?bn_q=Bj%C3%B8rn").decode(), "Bjorn", "Bjørn")
    assert results("bn_q=Bjorn") == bjorn
    assert results("bn_q=bjorn&bn_marks=yes") == {"Bjørn": bjorn["Bjørn"]}
    assert results("bn_q=bjorn&bn_marks=no") == {"Bjorn": bjorn["Bjorn"]}
    for name, other in [("Bjorn", "Bjørn"), ("Bjørn", "Bjorn")]:
        html_page = read(bjorn[name]).decode()
        assert f'<a href="{bjorn[other]}">{other}</a>' in html_page
    assert 'id="bn-results" tabindex="-1">1 ' in pair and 'class="bn-shuffle"' not in pair
    assert list(results(filtered + "&bn_sort=za")) == list(cards(pair))
    # Reversing all results changes card order without separating accent variants.
    assert list(results("bn_q=sofia&bn_sort=za")) == ["Sofía Andrea", "Sofia", "Sofía"]
    shuffled = read(directory + "?bn_first=A").decode()
    assert 'class="bn-shuffle"' not in read(directory + "?bn_sort=az").decode()
    assert 'class="bn-shuffle"' not in read(directory + "?bn_sort=za").decode()
    shuffle_url = html.unescape(re.search(r'class="bn-shuffle">\s*<a[^>]+href="([^"]+)"', shuffled)[1])
    shuffle = urlsplit(shuffle_url)
    assert shuffle.fragment == "bn-results" and "bn_first=A" in shuffle.query
    assert "bn_sort=random" in shuffle.query and "bn_seed=" in shuffle.query and "bn_page=" not in shuffle.query
    assert list(cards(shuffled)) != list(results(shuffle.query))
    nav = html.unescape(re.search(r'<nav class="bn-pages".*?</nav>', shuffled, re.S)[0])
    queries = [urlsplit(link).query for link in re.findall(r'href="([^"]+)"', nav)]
    assert all("bn_first=A" in q and "bn_sort=random" in q and "bn_seed=" in q for q in queries)
    first, second = results(queries[0]), results(queries[1])
    assert list(first) == list(cards(shuffled)) and len(keys(first)) == len(keys(second)) == 18
    assert not keys(first).intersection(keys(second))
    assert list(first) != list(results("bn_first=A&bn_sort=az"))

    variants = results("bn_q=Sof%C3%ADa&bn_length=5")
    assert variants.keys() == {"Sofia", "Sofía"} and len(set(variants.values())) == 2
    assert results("bn_q=sofia&bn_marks=yes&bn_length=5").keys() == {"Sofía"}
    assert results("bn_q=sofia&bn_marks=no&bn_length=5").keys() == {"Sofia"}
    assert not results("bn_q=sofia&bn_first=A")
    overlap = results("bn_in%5B%5D=Bilingual&bn_in%5B%5D=Vintage&bn_first=A&bn_sort=az")
    assert "Alma" in overlap
    expected = {row["title"] for row in snapshot["names"]
                if {"Vintage", "Bilingual"}.issubset(row["name_collections"])}
    assert set(overlap) <= expected
    second = results("bn_sort=az&bn_page=2")
    assert len(keys(second)) == 18 and not keys(second).intersection(keys(results("bn_sort=az")))
    profile = read(variants["Sofía"]).decode()
    assert f'<a href="{variants["Sofia"]}">Sofia</a>' in profile
    assert f'<a href="{variants["Sofía"]}">Sofía</a>' in read(variants["Sofia"]).decode()
    assert ('class="bn-citations"' in profile) == (brand == "mamaslatinas")
    if args.name_details:
        spanish = brand == "mamaslatinas"
        meaning = "Sabiduría" if spanish else "Wisdom"
        origin = "Griego" if spanish else "Greek"
        assert f'value="Greek" >{origin}</option>' in markup and 'name="bn_meaning"' in markup
        assert pair.count('class="bn-meaning"') == 1 and pair.count(meaning) == 1
        distinct = read(directory + "?bn_q=elian&bn_length=5").decode()
        grouped_heading(distinct, "Elian", "Elián")
        assert distinct.count('class="bn-meaning"') == 2 and "(Elian)" in distinct and "(Elián)" in distinct
        assert 'class="bn-facts"' in profile and meaning in profile and "Sofi, Chofi" in profile
        assert 'class="bn-references"' in profile and 'behindthename.com/name/sofi10a' in profile
        assert 'class="bn-name-history"' in profile and ('La tilde indica' if spanish else 'The accent marks') in profile
        kaj = read(results('bn_q=Kaj&bn_length=3')['Kaj']).decode()
        assert ('Significado literal incierto' if spanish else 'Literal meaning uncertain') in kaj
        assert ('grafía danesa' if spanish else 'Danish spelling') in kaj
        assert 'Kaj' not in results('bn_q=Kaj&bn_origin=Hawaiian')
        assert 'Aadhya' in results('bn_q=Aadhya&bn_origin=Sanskrit&bn_meaning=' + ('comienzo' if spanish else 'beginning'))
        assert "bn_origin=Spanish" in profile and "bn_origin=Greek" in profile
        assert results("bn_q=sofia&bn_meaning=Wisdom&bn_origin=Greek").keys() == {"Sofia", "Sofía", "Sofía Andrea"}
        query = "bn_q=sofia&bn_length=5&bn_meaning=Wisdom&bn_origin="
        assert results(query + "Greek") == variants
        assert results(query + "Spanish") == {"Sofía": variants["Sofía"]}
        assert not results(query + "Hebrew")
        assert not results("bn_q=sofia&bn_meaning=Moon")
        assert not results("bn_origin=German&bn_q=Emma&bn_length=4")
        assert "Emma" in results("bn_origin=Germanic&bn_q=Emma&bn_length=4")
        if spanish:
            assert results("bn_origin=Greek&bn_meaning=SABIDURIA&bn_q=sofia&bn_length=5") == variants
        combined = "bn_origin=Hebrew&bn_meaning=god&bn_sort=az"
        page = read(directory + "?" + combined).decode()
        assert "bn_origin=Hebrew" in page and 'class="bn-meaning"' in page
        pagination = html.unescape(re.search(r'<nav class="bn-pages".*?</nav>', page, re.S)[0])
        assert "bn_origin=Hebrew&bn_meaning=god" in pagination and "bn_page=2" in pagination
        first, second = results(combined), results(combined + "&bn_page=2")
        assert len(keys(first)) == len(keys(second)) == 18 and not keys(first).intersection(keys(second))
    emma = results("bn_q=Emma&bn_length=4")["Emma"]
    profile = read(emma).decode()
    refs = next(row["name_lists"] for row in snapshot["names"] if row["title"] == "Emma")
    expected = {ref for ref in refs if snapshot["sources"][ref]["site"] == brand}
    foreign = next(ref for ref in refs if ref not in expected)
    assert 'class="bn-focus"' not in read(directory + "?bn_list=" + foreign).decode()
    label = "listas" if brand == "mamaslatinas" else "lists"
    assert f"· {len(expected)} {label}" not in read(directory + "?bn_q=Emma&bn_length=4").decode()
    seen = set()
    for offset in range(0, len(expected), 5):
        if offset:
            profile = read(next_page).decode()
        batch = re.findall(r'\?bn_list=([0-9]+-[0-9]+)"', profile.split('class="bn-citations"', 1)[1])
        assert len(batch) == len(set(batch)) == min(5, len(expected) - offset)
        assert not seen.intersection(batch)
        seen.update(batch)
        more = re.search(r'class="bn-more-lists" href="([^"]+)"', profile)
        assert bool(more) == (seen != expected)
        if more:
            next_page = html.unescape(more[1]).split("#")[0]
            assert next_page == emma + f"?bn_lists_page={offset // 5 + 2}"
    assert seen == expected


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
        if "linked_names" in article:
            block = re.search(r'<aside class="bn bn-article">(.*?)</aside>', page, re.S)
            assert block, "missing related names"
            links = re.findall(r'<a href="([^"]+)">([^<]+)</a>', block[1])
            actual = {html.unescape(name) for href, name in links if href.startswith(base + "/baby-names/")}
            assert actual == article["linked_names"], article["linked_names"] ^ actual
    except Exception as error:
        return f"{url} {error!r}"
    return None


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("snapshot")
    parser.add_argument("--name-details", action="store_true", help="Check the optional baby name research and filters")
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
        collection = json.loads(archive.read("collection.json"))["collection"] if supplement else None
        assert collection in (None, "features-guides-v1", "baby-names-v1")
        names = collection == "baby-names-v1"
        assert not args.name_details or names, "--name-details requires the baby names pack"
        if names:
            snapshot = json.loads(archive.read("names.json"))
            refs = {item["url"]: ref for ref, item in snapshot["sources"].items()}
            assert len(snapshot["names"]) == len({row["title"].casefold() for row in snapshot["names"]})
            assert len(snapshot["names"]) == len({row["slug"] for row in snapshot["names"]})
            assert set(refs.values()) == {ref for name in snapshot["names"] for ref in name["name_lists"]}
        count = 12 if supplement else 40
        for key in (["cafemom", "mamaslatinas", "momtastic"] if names else BRANDS):
            if names:
                count = 13 if key == "mamaslatinas" else 12
            stories = json.loads(archive.read(f"{key}/articles.json"))
            assert len(set(item["url"] for item in stories)) == len(stories) == count
            if names:
                check_finder(key, snapshot, stories)
                for article in stories:
                    ref = refs[article["url"]]
                    article["linked_names"] = {row["title"] for row in snapshot["names"] if ref in row["name_lists"]}
            elif supplement:
                check_sections(key, stories)
            failures = list(filter(None, pool.map(check, [(key, item) for item in stories])))
            print(f"{key} {count - len(failures)}/{count} passed", *failures, sep="\n", flush=True)
            errors.extend(failures)
    assert not errors, f"{len(errors)} articles failed"
