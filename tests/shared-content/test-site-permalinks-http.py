import json
import sys
from html.parser import HTMLParser
from urllib.error import HTTPError
from urllib.request import HTTPRedirectHandler, build_opener, urlopen


class CanonicalParser(HTMLParser):
    canonical = None

    def handle_starttag(self, tag, attrs):
        attributes = dict(attrs)
        if tag == "link" and attributes.get("rel") == "canonical":
            self.canonical = attributes.get("href")


class NoRedirects(HTTPRedirectHandler):
    def redirect_request(self, request, response, code, message, headers, target):
        return None


with open(sys.argv[1], encoding="utf-8") as fixture:
    cases = json.loads(fixture.read().splitlines()[-1])

no_redirects = build_opener(NoRedirects())
for case in cases:
    with urlopen(case["url"], timeout=15) as response:
        assert response.status == 200 and response.geturl() == case["url"], case
        html = response.read().decode()
        assert case["title"] in html, case
        parser = CanonicalParser()
        parser.feed(html)
        assert parser.canonical == case["canonical"], (case, parser.canonical)

    for old_url in filter(None, (case["old_url"], case["legacy_url"])):
        try:
            with no_redirects.open(old_url, timeout=15):
                raise AssertionError(f"Expected a redirect from {old_url}")
        except HTTPError as redirect:
            assert redirect.code == 301, (old_url, redirect.code)
            assert redirect.headers["Location"] == case["url"] + "?utm_source=test", (
                old_url, redirect.headers["Location"]
            )
    print(case["url"])
