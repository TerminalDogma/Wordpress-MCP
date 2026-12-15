"""Exercise the public network at phone and desktop widths in each CI browser."""
import asyncio
import os
from playwright.async_api import async_playwright


async def main():
    engine = os.environ["MSC_BROWSER_ENGINE"]
    async with async_playwright() as playwright:
        browser = await getattr(playwright, engine).launch()
        try:
            for width in (390, 1440):
                page = await browser.new_page(viewport={"width": width, "height": 960})
                errors = []
                page.on("pageerror", lambda error: errors.append(str(error)))
                await page.route("**/*", lambda route: route.continue_()
                                 if route.request.url.startswith("http://localhost:8080/")
                                 else route.abort())
                for site in "abcdef":
                    url = f"http://localhost:8080/site-{site}/"
                    response = await page.goto(url, wait_until="load")
                    assert response and response.ok, url
                    assert await page.locator("h1").count() >= 1, url
                    assert await page.evaluate("document.documentElement.scrollWidth <= innerWidth"), (engine, width, url)
                    assert not errors, (engine, width, url, errors)
                    print(f"PASS {engine} {width}px {url}")
                await page.close()
        finally:
            await browser.close()


asyncio.run(main())
