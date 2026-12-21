"""Verify the standalone plugin feeds over HTTP on the disposable local network."""

import json
from urllib.error import HTTPError
from urllib.request import urlopen
from xml.etree import ElementTree

BASE = "http://localhost:8080"

def fetch(site, partner):
    with urlopen(f"{BASE}/{site}/?evolve_syndication=evolve-{partner}", timeout=15) as response:
        payload = response.read()
        for token in (b'Product fallback', b'amzn.to/fixture', b'affiliate_item', b'msc/affiliate-items'):
            assert token not in payload, (partner, token)
        assert b'Editorial lead' in payload and b'Editorial close' in payload, partner
        return payload

def rss(partner):
    tree = ElementTree.fromstring(fetch("site-a", partner))
    assert tree.tag == "rss", partner
    return tree, tree.findall("./channel/item")

def by_title(items, title):
    return next(item for item in items if item.findtext("title") == title)

_, items = rss("yahoo")
article = by_title(items, "Syndication test article")
assert article.findtext("guid") == "existing-yahoo-guid"
assert article.findtext("{http://purl.org/rss/1.0/modules/content/}encoded")
assert article.find("{http://search.yahoo.com/rss}thumbnail") is not None
assert {item.findtext("title") for item in items} <= {"Syndication test article"}
print("PASS: Yahoo XML, category and tag exclusions, media namespace, and legacy ID.")

document = json.loads(fetch("site-a", "aol"))
assert "Syndication test page" in json.dumps(document)
assert "Syndication test article" not in json.dumps(document)
print("PASS: AOL JSON honors its destination post-type list.")

_, items = rss("newsbreak")
assert [item.findtext("title") for item in items] == ["Syndication test article"]
assert items[0].findtext("guid") == "existing-newsbreak-guid"
print("PASS: NewsBreak exports the explicitly opted-in story and excludes the blocked tag.")

tree, items = rss("smartnews")
assert tree.find("./channel/{http://www.smartnews.be/snf}logo") is not None
article = by_title(items, "Syndication test article")
assert by_title(items, "Category excluded test article") is not None
assert by_title(items, "Tag excluded test article") is not None
assert article.findtext("pubDate")
assert article.find("{http://search.yahoo.com/mrss/}thumbnail") is not None
print("PASS: SmartNews emits the logo, thumbnail, and item timestamp.")

try:
    fetch("site-b", "yahoo")
except HTTPError as error:
    assert error.code == 404
else:
    raise AssertionError("An unconfigured site's feed must not be served.")
print("PASS: Another site's partner feed stays disabled.")
