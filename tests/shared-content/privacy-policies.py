"""Check the full local network after running shared-content.sh privacy-policies."""
import json
import os
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import sync_playwright

base = os.environ.get("WORDPRESS_URL", "http://localhost:8080").rstrip("/")
if urlsplit(base).hostname not in ("localhost", "127.0.0.1"):
    raise SystemExit("Use a local demo.")
sources = Path(__file__).resolve().parents[2] / "multisite-shared-content/examples/privacy-policies.json"
policies = json.loads(sources.read_text())
policies["mamaslatinas"] = policies["cafemom"]
assert len(policies) == 16 and "mamaslatinas.com" in "".join(policies["cafemom"]["body"])


def check(page, slug, source):
    home = base + "/" + (slug + "/" if slug else "")
    assert page.goto(home).ok
    link = page.locator('footer a[href*="privacy"]').first
    assert link.is_visible(), home
    url = link.get_attribute("href")
    assert url.startswith(home), (home, url)
    assert page.goto(url).ok
    assert page.url.startswith(home) and page.locator("h1").first.is_visible()
    if source:
        policy = page.locator("#msc-policy")
        assert policy.is_visible(), page.url
        assert page.locator(f'a[href="{source["source"]}"]').count() > 0
        assert "wildsky" not in page.content().lower()
        assert policy.evaluate(r"""(el, body) => {
            const normalize = s => s.replace(/\s+/g, '').replace(/[’‘]/g,"'").replace(/[“”]/g,'"')
                                    .replace(/–/g, '-').replace(/…/g,'...');
            const doc = new DOMParser().parseFromString(body, 'text/html');
            return normalize(el.textContent) === normalize(doc.body.textContent)
                && !el.querySelector('script,form,iframe,img')
                && [...el.querySelectorAll('a[href^="#"]')].every(a => document.getElementById(a.hash.slice(1)));
        }""", "\n".join(source["body"])), page.url
    else:
        assert "local WordPress network" in page.locator("main").inner_text()
    for width in (320, 390, 768, 1280):
        page.set_viewport_size({"width": width, "height": 840})
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth"), (page.url, width)
    print(page.url, "PASS", flush=True)


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv("CHROMIUM_PATH"))
    page = browser.new_page()
    page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    for site, policy in {"": None, **policies}.items():
        check(page, site, policy)
    browser.close()
