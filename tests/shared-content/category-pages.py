"""Read-only checks for editorial sections after category-demo and guides-demo."""
import os
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

base = os.getenv('WORDPRESS_URL', 'http://localhost:8080').rstrip('/')
if urlsplit(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use the local seven-site network.')
engine = os.getenv('MSC_BROWSER_ENGINE', 'chromium')
sections = {
    'a': ['movies', 'tv', 'category/streaming', 'games', 'trailers', 'guides',
          '?taxonomy=article_type&term=news', '?taxonomy=article_type&term=features', '?taxonomy=article_type&term=guides'],
    'b': ['movies', 'tv', 'comics', 'news', 'geek-culture', 'features', 'guides'],
    'c': ['category/games', 'category/film', 'category/tv', 'news', 'guides', 'videos', 'category/best-products'],
    'd': ['ps5-playstation-5', 'ps4-playstation-4', 'psvr', 'news', 'features-2', 'guides'],
    'f': ['category/reality-news/', 'category/feature/', 'category/recaps/', 'category/guides/'],
}


def navigate(page, path):
    url = base + '/site-' + path
    response = page.goto(url, wait_until='domcontentloaded')
    assert response and response.ok and page.url == url, (url, page.url)
    page.evaluate('document.fonts.ready')
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), (url, page.viewport_size)


def cards(page):
    stories = page.locator('.section-story a')
    expect(page.locator('.section-copy p, .news-excerpt, .wp-block-post-excerpt')).to_have_count(0)
    urls = stories.evaluate_all('links => links.map(a => a.href)')
    assert len(urls) == len(set(urls)) and urls, (page.url, urls)
    assert not set(urls).intersection(page.locator('.cs-rail-news a').evaluate_all('links => links.map(a => a.href)'))
    return urls


def check_artwork(page, count):
    photos = page.locator('.section-photo img')
    expect(photos).to_have_count(count)
    # Trigger lazy loading as a reader would. Wait for each image at the current width.
    for photo in photos.all():
        photo.scroll_into_view_if_needed()
        photo.evaluate('img => img.decode()')


with sync_playwright() as pw:
    browser = getattr(pw, engine).launch(executable_path=os.getenv('MSC_BROWSER_BINARY'))
    # Keep responsive image requests at a stable size while navigating in WebKit.
    page = browser.new_page(viewport={'width': 1440, 'height': 1024})
    phone = browser.new_page(viewport={'width': 320, 'height': 820})
    errors = []
    for tab in (page, phone):
        tab.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
        tab.on('pageerror', lambda error: errors.append(str(error)))
    for site, paths in sections.items():
        for path in paths:
            navigate(page, site + '/' + path)
            expect(page.locator('.editorial-section h1')).to_have_count(1)
            expect(page.locator('.section-story--lead')).to_be_visible()
            for slot in ('top', 'rail_a', 'rail_b'):
                expect(page.locator(f'[data-placement="{slot}"]')).to_have_count(1)
            urls = cards(page)
            assert len(urls) >= 4, (page.url, urls)
            check_artwork(page, len(urls))
            if site in ('a', 'b') and path in ('movies', 'tv'):
                expect(page.locator('.section-story--pick')).to_have_count(3)
                expect(page.locator('nav[aria-label=Editorial] a', has_text='Genres')).to_have_count(0)
                page.locator('.section-story--lead a').click()
                expect(page.locator('article.news-article h1')).to_be_visible()
                assert page.url == urls[0]
                expect(page.locator('.editorial-section')).to_have_count(0)
            navigate(phone, site + '/' + path)
            assert cards(phone) == urls
            check_artwork(phone, len(urls))
        print(f'PASS {engine} Site {site.upper()} desktop and mobile editorial sections', flush=True)

    for topic in ('movie', 'tv', 'video-game'):
        groups = {}
        for kind in ('news', 'features', 'reviews', 'guides'):
            if topic == 'tv' and kind == 'reviews':
                continue
            navigate(phone, f'a/hub/{topic}-{kind}')
            expect(phone.locator('.article-sections [aria-current]')).to_have_text(kind.title())
            groups[kind] = cards(phone)
            if kind == 'guides':
                prefix = {'movie': 'Movie', 'tv': 'TV', 'video-game': 'Game'}[topic]
                expect(phone.locator('.section-story .section-label')).to_have_text([prefix + ' Guide'] * 4)
                filters = phone.locator('.article-sections a')
                labels = ['All', 'News', 'Features'] + ([] if topic == 'tv' else ['Reviews']) + ['Guides']
                expect(filters).to_have_text(labels)
                assert filters.evaluate_all("links => new Set(links.map(a => a.offsetTop)).size === 1"), phone.url
                phone.locator('.section-story--lead a').click()
                expect(phone.locator('.news-article .eyebrow a')).to_have_text(prefix + ' Guide')
        assert len({url for group in groups.values() for url in group}) == sum(map(len, groups.values()))
    navigate(phone, 'a/movies')
    first = cards(phone)
    phone.locator('.pagination .next').click()
    assert '/movies/page/2' in phone.url
    assert not set(first).intersection(cards(phone))
    expect(phone.locator('.section-story--lead')).to_have_count(0)
    for path in ('a/catalog/movie', 'a/catalog/show', 'a/', 'e/news'):
        navigate(phone, path)
        expect(phone.locator('.editorial-section')).to_have_count(0)
    navigate(phone, 'e/guides')
    dog_guides = phone.locator('.wp-block-xwp-curated-content__card-title a')
    expect(dog_guides).to_have_count(4)
    dog_guides.first.click()
    expect(phone.locator('.dogtime-article-heading .eyebrow')).to_have_text('Dog Training Guide')
    assert not errors, errors
    browser.close()
    print('PASS distinct hubs, paginated stories and unchanged catalog, homepage and DogTime templates')
