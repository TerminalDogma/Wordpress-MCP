"""Check published TV example cards, catalog search and episode navigation after two tv-demo runs."""
import os
from urllib.parse import quote, urlsplit

from playwright.sync_api import sync_playwright, expect

base = os.getenv("WORDPRESS_URL", "http://localhost:8080").rstrip("/")
if urlsplit(base).hostname not in ("localhost", "127.0.0.1"):
    raise SystemExit("Use a local test network.")
shows = {"WandaVision": [9], "Daredevil: Born Again": [9, 8]}

with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv("MSC_BROWSER_BINARY"))
    page = browser.new_page(reduced_motion="reduce")
    page.route("**/*", lambda r: r.continue_() if r.request.url.startswith(base + "/") else r.abort())
    for site in "abf":
        catalog = f"{base}/site-{site}/" + ("shows/" if site == "f" else "catalog/show")
        assert page.goto(catalog).ok and page.url == catalog
        cards = page.locator("#catalog-archive .type-msc_show")
        expect(page.locator("#catalog-archive")).to_be_visible()
        for name in shows:
            expect(cards.filter(has_text=name)).to_have_count(0 if site == "f" else 1)
        for name, seasons in shows.items():
            assert page.goto(catalog + "?catalog_q=" + quote(name)).ok
            expect(cards).to_have_count(0 if site == "f" else 1)
            if site == "f":
                continue
            cards.filter(has_text=name).locator("a").first.click()
            assert page.url.startswith(catalog + "/") and not page.url.endswith("/"), page.url
            expect(page.locator("h1")).to_have_text(name)
            urls = set()
            for number, total in enumerate(seasons, 1):
                page.get_by_role("link", name=f"Season {number}", exact=True).click()
                expect(page.locator(".season-heading")).to_have_text(f"Season {number}")
                links = page.locator(".episode-list li a")
                expect(links).to_have_count(total)
                urls.update(links.evaluate_all("els => els.map(el => el.href)"))
            assert len(urls) == sum(seasons), (name, urls)
        print("PASS", catalog)
    browser.close()
