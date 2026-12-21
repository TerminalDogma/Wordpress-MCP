"""Exercise the public network at phone and desktop widths in each CI browser."""
import asyncio
import os
from pathlib import Path
from urllib.parse import urlsplit
from playwright.async_api import async_playwright


async def verify_public_routes(request, base):
    for path, marker in {
        'a/movies': 'category-movies', 'a/tv': 'category-tv', 'a/catalog/movie': 'post-type-archive-msc_movie',
        'b/comics': 'category-comics', 'b/catalog/comic': 'post-type-archive-msc_comic',
        'c/games': 'post-type-archive-msc_game', 'c/category/games': 'category-games',
        'd/ps5-playstation-5': 'category-ps5', 'd/catalog/game': 'post-type-archive-msc_game',
        'e/dog-breeds': 'post-type-archive-msc_dog_breed', 'e/reference/dog-training': 'category-dog-training',
        'f/category/reality-news/': 'category-reality-news', 'f/category/news/': 'category-news',
        'f/category/feature/': 'category-features', 'f/shows/': 'post-type-archive-msc_show',
        'f/show/weekend-bakeoff/': 'single-msc_show', 'f/person/alex-cho/': 'single-msc_person',
    }.items():
        url = base + '/site-' + path
        response = await request.get(url, max_redirects=0)
        assert response.status == 200 and marker in await response.text(), (url, response.status, marker)
    for old, target in (
        ('a/franchises/marvel-cinematic-universe/', 'a/catalog/franchise/marvel-cinematic-universe'),
        ('b/shows/', 'b/catalog/show'), ('f/shows/weekend-bakeoff/', 'f/show/weekend-bakeoff/'),
        ('f/people/alex-cho/', 'f/person/alex-cho/'),
    ):
        response = await request.get(base + '/site-' + old + '?utm_source=test', max_redirects=0)
        assert response.status == 301 and response.headers['location'] == base + '/site-' + target + '?utm_source=test', old
    print('PASS live sections, separate catalogs, detail pages and bookmark redirects')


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
                if engine == 'chromium' and width == 390:
                    await verify_public_routes(page.request, base)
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
                        await page.route("**/uploads/**", lambda route: route.abort())
                        await page.reload(wait_until="load")
                        assert await page.evaluate("document.documentElement.scrollWidth <= innerWidth"), "DogTime without thumbnails"
                        await page.unroute("**/uploads/**")
                    assert not errors, (engine, width, url, errors)
                    print(f"PASS {engine} {width}px {url}")
                for key in ("a", "b"):
                    url = f"{base}/site-{key}/catalog/franchise/marvel-cinematic-universe"
                    response = await page.goto(url, wait_until="load")
                    assert response and response.ok and page.url == url, url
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
                response = await page.goto(base + "/site-e/dog-breeds", wait_until="load")
                assert response and response.ok
                await page.check('[name=fit_kid_friendliness]')
                await page.check('[name=fit_shedding]')
                await page.locator('.dog-finder button').click()
                await page.wait_for_selector('.dog-matrix tbody tr')
                assert await page.evaluate("document.documentElement.scrollWidth <= innerWidth"), "Breed comparison overflow"
                rows = await page.locator('.dog-matrix tbody tr').all()
                hits = []
                for row in rows:
                    link = await row.locator('th a').get_attribute('href')
                    assert link.startswith(base + '/site-e/dog-breeds/'), link
                    count = 0
                    for index, cell in enumerate(await row.locator('td:not(.dog-score)').all()):
                        value = (await cell.locator('> span:last-child').inner_text()).strip()
                        score = int(value[-3]) if value.endswith('/5') else 0
                        match = score >= 4 if index == 0 else 0 < score <= 2
                        assert bool(await cell.locator('.dog-hit').count()) == match, value
                        count += match
                    assert count and await row.locator('.dog-score').inner_text() == f"{count} of 2"
                    hits.append(count)
                assert hits == sorted(hits, reverse=True)
                await page.locator('.dog-finder-controls a').click()
                await page.wait_for_url('**#breed-finder')
                assert not await page.locator('.dog-matrix').count()
                full_matrix = await page.locator('.dog-finder input[type=checkbox]').evaluate_all(
                    "boxes => boxes.map(box => box.name + '=1').join('&')")
                await page.goto(base + '/site-e/dog-breeds?fit_activity=low&' + full_matrix, wait_until="load")
                assert await page.locator('.dog-matrix thead th').count() == 15
                assert await page.evaluate("document.documentElement.scrollWidth <= innerWidth"), "All traits must fit the viewport"
                print(f"PASS {engine} {width}px DogTime ratings, ranking and reset")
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
