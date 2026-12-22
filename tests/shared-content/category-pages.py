"""Read-only checks for shared-theme editorial sections after category-demo."""
import os
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

base = os.getenv('WORDPRESS_URL', 'http://localhost:8080').rstrip('/')
if urlsplit(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use the local seven-site network.')
engine = os.getenv('MSC_BROWSER_ENGINE', 'chromium')
sections = {
    'a': ['movies', 'tv', 'category/streaming', 'games', 'trailers',
          '?taxonomy=article_type&term=news', '?taxonomy=article_type&term=features'],
    'b': ['movies', 'tv', 'comics', 'news', 'geek-culture', 'features'],
    'c': ['category/games', 'category/film', 'category/tv', 'news', 'guides', 'videos', 'category/best-products'],
    'd': ['ps5-playstation-5', 'ps4-playstation-4', 'psvr', 'news', 'features-2'],
    'f': ['category/reality-news/', 'category/feature/', 'category/recaps/'],
}


def navigate(path):
    url = base + '/site-' + path
    response = page.goto(url)
    assert response and response.ok and page.url == url, (url, page.url)
    page.evaluate('document.fonts.ready')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), (url, page.viewport_size)


def cards():
    stories = page.locator('.section-story a')
    urls = stories.evaluate_all('links => links.map(a => a.href)')
    assert len(urls) == len(set(urls)) and urls, (page.url, urls)
    assert not set(urls).intersection(page.locator('.cs-rail-news a').evaluate_all('links => links.map(a => a.href)'))
    return urls


with sync_playwright() as pw:
    browser = getattr(pw, engine).launch(executable_path=os.getenv('MSC_BROWSER_BINARY'))
    page = browser.new_page()
    page.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    for site, paths in sections.items():
        for path in paths:
            page.set_viewport_size({'width': 1440, 'height': 1024})
            navigate(site + '/' + path)
            expect(page.locator('.editorial-section h1')).to_have_count(1)
            expect(page.locator('.section-story--lead')).to_be_visible()
            for slot in ('top', 'rail_a', 'rail_b'):
                expect(page.locator(f'[data-placement="{slot}"]')).to_have_count(1)
            urls = cards()
            assert len(urls) >= 4, (page.url, urls)
            assert page.locator('.section-photo img').count() == len(urls)
            page.locator('.section-photo img').evaluate_all("imgs => imgs.forEach(i => i.loading = 'eager')")
            page.wait_for_function("Array.from(document.querySelectorAll('.section-photo img')).every(i => i.naturalWidth)")
            if site in ('a', 'b') and path in ('movies', 'tv'):
                expect(page.locator('.section-story--pick')).to_have_count(3)
                expect(page.locator('nav[aria-label=Editorial] a', has_text='Genres')).to_have_count(0)
                page.locator('.section-story--lead a').click()
                expect(page.locator('article.news-article h1')).to_be_visible()
                assert page.url == urls[0]
                expect(page.locator('.editorial-section')).to_have_count(0)
            page.set_viewport_size({'width': 320, 'height': 820})
            navigate(site + '/' + path)
            assert cards() == urls
        print(f'PASS {engine} Site {site.upper()} desktop and mobile editorial sections', flush=True)

    for topic in ('movie', 'tv', 'video-game'):
        groups = {}
        for kind in ('news', 'features', 'reviews'):
            if topic == 'tv' and kind == 'reviews':
                continue
            navigate(f'a/hub/{topic}-{kind}')
            expect(page.locator('.article-sections [aria-current]')).to_have_text(kind.title())
            groups[kind] = cards()
        assert len({url for group in groups.values() for url in group}) == sum(map(len, groups.values()))
    navigate('a/movies')
    first = cards()
    page.locator('.pagination .next').click()
    assert '/movies/page/2' in page.url
    assert not set(first).intersection(cards())
    expect(page.locator('.section-story--lead')).to_have_count(0)
    for path in ('a/catalog/movie', 'a/catalog/show', 'a/', 'e/news'):
        navigate(path)
        expect(page.locator('.editorial-section')).to_have_count(0)
    assert not errors, errors
    browser.close()
    print('PASS distinct hubs, paginated stories and unchanged catalog, homepage and DogTime templates')
