"""Exercise the public network at phone and desktop widths in each CI browser."""
import asyncio
import os
from pathlib import Path
from urllib.parse import urlsplit
from playwright.async_api import async_playwright


async def main():
    engine = os.environ["MSC_BROWSER_ENGINE"]
    config = Path(__file__).resolve().parents[2] / ".env"
    base = os.environ.get("WORDPRESS_URL")
    if not base and config.exists():
        base = next((line.split("=", 1)[1] for line in config.read_text().splitlines()
                     if line.startswith("WORDPRESS_URL=")), None)
    base = (base or "http://localhost:8080").rstrip("/")
    if urlsplit(base).hostname not in ("localhost", "127.0.0.1"):
        raise SystemExit("Use a local installation.")
    async with async_playwright() as playwright:
        browser = await getattr(playwright, engine).launch(executable_path=os.getenv("MSC_BROWSER_BINARY"))
        try:
            for width in (390, 1440):
                page = await browser.new_page(viewport={"width": width, "height": 960})
                errors = []
                page.on("pageerror", lambda error: errors.append(str(error)))
                await page.route("**/*", lambda route: route.continue_()
                                 if route.request.url.startswith(base + "/")
                                 else route.abort())
                for path in ["/"] + [f"/site-{key}/" for key in "abcdef"]:
                    url = base + path
                    response = await page.goto(url, wait_until="load")
                    assert response and response.ok and page.url == url, (url, page.url)
                    assert await page.locator("h1").count() >= 1, url
                    assert await page.evaluate("document.documentElement.scrollWidth <= innerWidth"), (engine, width, url)
                    if path == "/":
                        assert not await page.locator("nav ul > ul").count(), "Nested navigation list without a list item"
                    if path == "/site-e/" and width == 390:
                        toggle = page.locator(".xe-header-main-nav__toggle")
                        box = await toggle.bounding_box()
                        assert box and min(box["width"], box["height"]) >= 24, (url, box)
                        for expanded in ("true", "false"):
                            await toggle.click()
                            assert await toggle.get_attribute("aria-expanded") == expanded, url
                    assert not errors, (engine, width, url, errors)
                    print(f"PASS {engine} {width}px {url}")
                for key in ("a", "b"):
                    url = f"{base}/site-{key}/franchises/marvel-cinematic-universe/"
                    response = await page.goto(url, wait_until="load")
                    assert response and response.ok, url
                    cards = page.locator(".franchise-title")
                    assert await cards.count(), url
                    for card in await cards.all():
                        title = await card.locator("h3").inner_text()
                        assert await card.locator("a").count() == 1, (url, title)
                        assert await card.get_by_role("link", name=title, exact=True).count() == 1, title
                    # The title link also covers the poster, including a placeholder.
                    poster = cards.first.locator(".franchise-title-art")
                    await poster.evaluate("el => el.scrollIntoView({block: 'center', behavior: 'instant'})")
                    assert await poster.evaluate("""el => {
                        const r = el.getBoundingClientRect();
                        return document.elementFromPoint(r.x + r.width/2, r.y + r.height/2)?.closest('a')
                            === el.parentElement.querySelector('h3 a');
                    }"""), url
                    print(f"PASS {engine} {width}px single poster and title link {url}")
                response = await page.goto(base + "/site-e/sample-page/", wait_until="load")
                assert response and response.ok, "DogTime sample page"
                inline = page.locator("#primary article p a")
                assert await inline.count(), "Missing inline link fixture"
                assert await inline.evaluate_all("""links => links.every(
                    el => getComputedStyle(el).textDecorationLine.includes('underline')
                )"""), "DogTime inline links must be distinguishable without color"
                assert not errors, (engine, width, errors)
                print(f"PASS {engine} {width}px DogTime inline links")
                await page.close()
        finally:
            await browser.close()


asyncio.run(main())
