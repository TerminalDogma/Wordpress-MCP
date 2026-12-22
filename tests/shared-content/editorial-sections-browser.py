"""Verify live section labels, one type per article and separate archives with Yoast enabled."""
import json
import os
import re
import sys
from pathlib import Path
from urllib.parse import urlencode, urlsplit

from playwright.sync_api import expect, sync_playwright

root = Path(__file__).resolve().parents[2]
config = dict(s.split('=', 1) for s in (root / '.env').read_text().splitlines() if '=' in s and not s.startswith('#'))
base = os.getenv('WORDPRESS_URL', config['WORDPRESS_URL']).rstrip('/')
if os.getenv('MSC_DISPOSABLE_TESTS') != '1' or urlsplit(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use the disposable local network.')
fixtures = json.loads(Path(sys.argv[1]).read_text().splitlines()[-1])
site = base + '/site-a/'
errors = []


def masthead():
    bar = public.locator('header.csd-masthead')
    expect(bar).to_be_visible()
    public.evaluate('document.fonts.ready')
    return bar.evaluate("""bar => {
        const logo = bar.querySelector('.csd-brand img');
        const nav = getComputedStyle(bar.querySelector('.csd-masthead-inner nav'));
        const buttons = Array.from(bar.querySelectorAll('.csd-masthead-actions a'),
            a => [a.textContent, a.href, getComputedStyle(a).backgroundColor]);
        return [logo.src, logo.width, bar.querySelector('.csd-brand').href,
            getComputedStyle(bar).backgroundColor, nav.font, nav.color, nav.columnGap, buttons];
    }""")


def check_article(url, title, label, tag_url=None, headline_label=None):
    assert public.goto(url).ok
    article = public.locator('article.news-article, article.dogtime-article')
    trail = article.locator('nav[aria-label="Breadcrumb"]')
    expect(trail).to_have_text(f'Home / {label}')
    expect(trail.locator('a')).to_have_text(['Home', label])
    expect(trail).not_to_contain_text(title)
    expect(article.locator('h1')).to_have_text(title)
    if '/site-e/' in url:
        expect(article.locator('.dogtime-breadcrumbs + .dogtime-article-heading h1')).to_have_text(title)
    else:
        section = article.locator('.breadcrumbs + .eyebrow a')
        expect(section).to_have_text(headline_label or label)
        expect(section).to_have_attribute('href', trail.locator('a').last.get_attribute('href'))
        expect(article.locator('.eyebrow + h1 + .article-byline')).to_contain_text(' · ')
    tags = article.locator('nav.article-tags')
    if tag_url:
        expect(tags.locator('a[rel=tag]')).to_have_count(1)
        expect(tags.locator('a')).to_have_attribute('href', tag_url)
        expect(tags.locator('a')).to_have_text(tag_url.rstrip('/').split('/')[-1])
        assert tags.evaluate("el => el === el.parentElement.lastElementChild")
        assert article.evaluate("""el => {
            const tags = el.querySelector('.article-tags');
            const copy = el.querySelector('.prose p, .entry-content p');
            return copy && tags.getBoundingClientRect().top >= copy.getBoundingClientRect().bottom;
        }""")
    else:
        expect(tags).to_have_count(0)
    assert public.evaluate('document.documentElement.scrollWidth <= innerWidth'), url


def check_archive(url, label, included, excluded):
    assert public.goto(url).ok
    expect(public.locator('.archive-heading h1')).to_have_text(label)
    expect(public.locator('link[rel=canonical]')).to_have_attribute('href', url)
    expect(public.locator('.archive-grid')).to_contain_text(included['title']['rendered'])
    expect(public.locator('.archive-grid')).not_to_contain_text(excluded['title']['rendered'])


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('MSC_BROWSER_EXECUTABLE'))
    public = browser.new_page(viewport={'width': 360, 'height': 800})
    page = browser.new_page(viewport={'width': 1440, 'height': 980})
    for tab in [public, page]:
        tab.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
        tab.on('pageerror', lambda error: errors.append(str(error)))
    for brand, label in zip('abcdef', ['TV', 'Comics', 'Guides', 'Features', 'Dog Health', 'Reality News']):
        article = next(f for f in fixtures if f['url'].startswith(base + f'/site-{brand}/'))
        tag = next(f for f in fixtures if f['url'].startswith(base + f'/site-{brand}/tag/'))
        assert public.goto(base + f'/site-{brand}/').ok
        if brand != 'e':
            home_bar = masthead()
        check_article(article['url'], article['title'], label, tag['url'], 'TV News' if brand == 'a' else None)
        if brand == 'e':
            expect(public.locator('header#masthead')).to_be_visible()
        else:
            assert masthead() == home_bar, brand
    print('PASS site-specific mobile article headers', flush=True)
    print('PASS mobile article layout, category-only breadcrumbs and linked footer tags on six sites', flush=True)

    editor = site + 'wp-admin/post-new.php'
    page.goto(base + '/wp-login.php?' + urlencode({'redirect_to': editor}))
    page.fill('#user_login', config['WORDPRESS_ADMIN_USER'])
    page.fill('#user_pass', config['WORDPRESS_ADMIN_PASSWORD'])
    page.click('#wp-submit')
    page.wait_for_url(editor, wait_until='domcontentloaded', timeout=60000)
    page.wait_for_function("window.wp?.data?.select('core/editor')?.getCurrentPostId()")
    page.wait_for_function("window.mscArticleTypes?.length === 5")
    news, feature = page.evaluate("""async () => {
        const [topic] = await wp.apiFetch({path: '/wp/v2/categories?slug=movies'});
        const stories = [];
        for (let n = 0; n < 2; n++) {
            const data = { title: 'Section check ' + Date.now() + ' ' + n, status: 'publish', categories: [topic.id] };
            stories.push(await wp.apiFetch({path: '/wp/v2/posts', method: 'POST', data}));
        }
        return stories;
    }""")
    assert len(news['article_type']) == 1 and '/movies/news/' in news['link'], news['link']
    page.goto(site + f"wp-admin/post.php?post={feature['id']}&action=edit")
    page.wait_for_function("window.wp?.data?.select('core/editor')?.getCurrentPostId()")
    dialog = page.get_by_role('dialog', name=re.compile('Welcome'))
    settings = page.get_by_role('button', name='Settings', exact=True)
    expect(settings.or_(dialog).first).to_be_visible(timeout=15000)
    if dialog.is_visible():
        dialog.get_by_role('button', name='Close', exact=True).click()
    if settings.get_attribute('aria-pressed') == 'false':
        settings.click()
    button = page.locator('button.components-panel__body-toggle').filter(has_text='Article Types')
    expect(button).to_be_visible(timeout=15000)
    if button.get_attribute('aria-expanded') != 'true':
        button.click()
    control = page.locator('.components-panel__body').filter(has=button).locator('select')
    expect(control.locator('option')).to_have_text(['News', 'Features', 'Reviews', 'Guides', 'Trailers'])
    expect(control.locator('option:checked')).to_have_text('News')
    control.select_option(label='Features')
    with page.expect_response(lambda response: response.request.method == 'POST' and
                              urlsplit(response.url).path.endswith(f"/wp/v2/posts/{feature['id']}")) as saved:
        page.evaluate("void wp.data.dispatch('core/editor').savePost()")
    assert saved.value.ok
    feature = saved.value.json()
    assert len(feature['article_type']) == 1 and '/movies/features/' in feature['link'], feature['link']
    assert news['categories'] == feature['categories']
    for story, kind in [(news, 'News'), (feature, 'Feature')]:
        check_article(story['link'], story['title']['rendered'], 'Movies', headline_label='Movie ' + kind)
    assert public.goto(site).ok
    for name, story, other in [('News', news, feature), ('Features', feature, news)]:
        slug = name.lower()
        url = site + '?taxonomy=article_type&term=' + slug
        expect(public.locator('nav[aria-label=Editorial] a').filter(has_text=name)).to_have_attribute('href', url)
        check_archive(url, name, story, other)
        check_archive(site + 'hub/movie-' + slug, 'Movie ' + name, story, other)
        expect(public.locator('.article-sections [aria-current]')).to_have_text(name)
        public.goto(site)
    control.select_option(label='Guides')
    with page.expect_response(lambda response: response.request.method == 'POST' and
                              urlsplit(response.url).path.endswith(f"/wp/v2/posts/{feature['id']}")) as saved:
        page.evaluate("void wp.data.dispatch('core/editor').savePost()")
    assert saved.value.ok
    guide = saved.value.json()
    assert guide['categories'] == news['categories'] and len(guide['article_type']) == 1
    assert '/movies/guides/' in guide['link']
    check_article(guide['link'], guide['title']['rendered'], 'Movies', headline_label='Movie Guide')
    check_archive(site + 'guides', 'Guides', guide, news)
    check_archive(site + '?taxonomy=article_type&term=guides', 'Guides', guide, news)
    check_archive(site + 'hub/movie-guides', 'Movie Guides', guide, news)
    expect(public.locator('.article-sections [aria-current]')).to_have_text('Guides')
    for archive in ('movie-news', 'movie-features', 'movie-reviews'):
        assert public.goto(site + 'hub/' + archive).ok
        expect(public.locator('.archive-grid')).not_to_contain_text(guide['title']['rendered'])
    page.goto(editor)
    page.wait_for_function("window.wp?.apiFetch && window.mscArticleTypes")
    television = page.evaluate("""async ids => {
        const [topic] = await wp.apiFetch({path: '/wp/v2/categories?slug=tv'});
        return Promise.all(ids.map(id => wp.apiFetch({
            path: '/wp/v2/posts/' + id, method: 'POST', data: {categories: [topic.id]}
        })));
    }""", [news['id'], guide['id']])
    for story, kind in zip(television, ['News', 'Guide']):
        check_article(story['link'], story['title']['rendered'], 'TV', headline_label='TV ' + kind)
    check_archive(site + 'hub/tv-guides', 'TV Guides', television[1], television[0])
    tv_feature = page.evaluate("""post => wp.apiFetch({
        path: '/wp/v2/posts/' + post.id, method: 'POST', data: {article_type: post.article_type}
    })""", feature)
    check_article(tv_feature['link'], tv_feature['title']['rendered'], 'TV', headline_label='TV Feature')
    assert public.goto(site + 'hub/tv-guides').ok
    expect(public.locator('.archive-grid')).not_to_contain_text(tv_feature['title']['rendered'])
    page.evaluate("""async ids => {
        for (const id of ids) {
            await wp.apiFetch({path: '/wp/v2/posts/' + id, method: 'DELETE'});
        }
    }""", [news['id'], guide['id']])
    # The root uses the WordPress post terms block instead of the branded article template.
    page.goto(base + '/wp-admin/post-new.php')
    page.wait_for_function("window.wp?.data?.select('core/editor')?.getCurrentPostId()")
    tag, article = page.evaluate("""async () => {
        const tag = await wp.apiFetch({path: '/wp/v2/tags', method: 'POST',
            data: {name: 'Editorial' + Date.now() + 'Sample'.repeat(12)}});
        const article = await wp.apiFetch({path: '/wp/v2/posts', method: 'POST',
            data: {title: 'Main site tag layout', status: 'publish', tags: [tag.id]}});
        return [tag, article];
    }""")
    try:
        assert public.goto(article['link']).ok
        link = public.locator('.taxonomy-post_tag a[rel="tag"]').filter(has_text=tag['name']).first
        expect(link).to_have_attribute('href', tag['link'])
        for width in (320, 390, 1440):
            public.set_viewport_size({'width': width, 'height': 900})
            public.evaluate('document.fonts.ready')
            assert public.evaluate('document.documentElement.scrollWidth <= innerWidth')
            assert link.evaluate('el => el.getBoundingClientRect().right <= innerWidth')
    finally:
        page.evaluate("""async ([post, tag]) => {
            await wp.apiFetch({path: '/wp/v2/posts/' + post + '?force=true', method: 'DELETE'});
            await wp.apiFetch({path: '/wp/v2/tags/' + tag + '?force=true', method: 'DELETE'});
        }""", [article['id'], tag['id']])
    print('PASS long article tags wrap on the main site')
    assert not errors, errors
    browser.close()
    print('PASS editor type selection, topic labels, News, Features and Guides archives and canonicals')
