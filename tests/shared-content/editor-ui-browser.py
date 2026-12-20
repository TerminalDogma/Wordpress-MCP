"""Verify editorial selection cards, scope navigation, and live WordPress saves."""
import json
import os
from pathlib import Path
import re
import sys
from urllib.parse import urlencode, urlparse

from playwright.sync_api import TimeoutError, expect, sync_playwright

root = Path(__file__).resolve().parents[2]
if os.environ.get('MSC_DISPOSABLE_TESTS') != '1':
    raise SystemExit('Disposable local network required.')
config = dict(line.split('=', 1) for line in (root / '.env').read_text().splitlines()
              if '=' in line and not line.startswith('#'))
base = config['WORDPRESS_URL'].rstrip('/')
if urlparse(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Local installation required.')
fixture = json.loads(re.search(r'^EDITOR_UI=(.+)$', Path(sys.argv[1]).read_text(), re.MULTILINE)[1])
post = fixture['article']

def local_only(route):
    if urlparse(route.request.url).hostname in ('localhost', '127.0.0.1'):
        route.continue_()
    else:
        route.abort()

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(args=['--no-sandbox'])
    page = browser.new_page(viewport={'width': 1440, 'height': 960})
    page.route('**/*', local_only)
    editor = f'{base}/site-a/wp-admin/post.php?post={post}&action=edit'
    page.goto(base + '/wp-login.php?' + urlencode({'redirect_to': editor}))
    page.locator('#user_login').fill(config['WORDPRESS_ADMIN_USER'])
    page.locator('#user_pass').fill(config['WORDPRESS_ADMIN_PASSWORD'])
    page.locator('#wp-submit').click()
    page.wait_for_url(editor, wait_until='domcontentloaded', timeout=60000)
    dialog = page.get_by_role('dialog', name=re.compile('Welcome'))
    try:
        dialog.wait_for(timeout=3000)
        dialog.get_by_role('button', name='Close', exact=True).click()
    except TimeoutError:
        pass
    page.wait_for_function("window.wp?.plugins?.getPlugin('msc-article-mentions')")
    panel = page.get_by_role('button', name='Media Mentioned', exact=True)
    search = page.get_by_label('Find movies or TV shows', exact=True)
    if not panel.is_visible() and not search.is_visible():
        settings = page.get_by_role('button', name='Settings', exact=True)
        if settings.get_attribute('aria-pressed') == 'false':
            settings.click()
    expect(panel).to_be_visible()
    if not search.is_visible():
        panel.click()

    selected = page.get_by_role('list', name='Selected titles', exact=True)
    card = selected.get_by_role('listitem')
    expect(card.get_by_text(fixture['movie_title'], exact=True)).to_be_visible()
    expect(card.get_by_text('Movie · 2008', exact=True)).to_be_visible()
    expect(card).to_have_css('border-top-width', '1px')
    assert card.evaluate("(row) => row.scrollWidth <= row.clientWidth")
    card.get_by_role('button', name='Remove ' + fixture['movie_title'], exact=True).click()
    expect(search).to_be_focused()
    expect(page.get_by_text('No titles selected.', exact=True)).to_be_visible()
    search.fill(fixture['show_title'])
    page.get_by_role('option', name=re.compile(re.escape(fixture['show_title']))).click()
    expect(selected.get_by_text(fixture['show_title'], exact=True)).to_be_visible()
    with page.expect_response(lambda response: response.request.method in ('POST', 'PUT') and
                              f'/wp/v2/posts/{post}' in response.url) as saved:
        page.get_by_role('button', name='Save', exact=True).click()
    assert saved.value.ok, saved.value.text()
    assert saved.value.json()['msc_article_titles'][0]['title'] == fixture['show_title']

    page.goto(f"{base}/site-a/wp-admin/admin.php?page=msc-acf&record={fixture['movie']}")
    expect(page.locator('.msc-workspace-header').get_by_role('heading', name=fixture['movie_title'], exact=True)).to_be_visible()
    expect(page.locator('.msc-workspace-scope')).to_contain_text('Global editing')
    expect(page.locator('.msc-acf-publication-status')).to_contain_text('Published')
    page.goto(base + '/site-a/wp-admin/admin.php?page=msc&type=msc_movie')
    expect(page.get_by_role('navigation', name='Shared content types').get_by_role('link', name='Movies', exact=True)).to_have_attribute('aria-current', 'page')
    page.goto(base + '/wp-admin/network/admin.php?page=msc-network')
    expect(page.get_by_text('Pending jobs', exact=True)).to_be_visible()
    expect(page.get_by_text('Failed jobs', exact=True)).to_be_visible()
    print('PASS: Bordered title rows, metadata, focus, article saving, editorial scope and network status.')
    browser.close()
