"""Save site-level rules and a per-article choice through WordPress."""
import json
from pathlib import Path
import re
import sys
from urllib.parse import urlparse
from urllib.request import urlopen

from playwright.sync_api import TimeoutError, expect, sync_playwright

root = Path(__file__).resolve().parents[2]
config = dict(line.split('=', 1) for line in (root / '.env').read_text().splitlines()
              if '=' in line and not line.startswith('#'))
base = config['WORDPRESS_URL'].rstrip('/')
if urlparse(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Disposable local network required.')
fixture = Path(sys.argv[1]).read_text()
post_id = int(re.search(r'^SYNDICATION_BROWSER_POST=(\d+)$', fixture, re.MULTILINE)[1])

tag_id = int(re.search(r'^SYNDICATION_BROWSER_TAG=(\d+)$', fixture, re.MULTILINE)[1])

def local_only(route):
    if urlparse(route.request.url).hostname in ('localhost', '127.0.0.1'):
        route.continue_()
    else:
        route.abort()

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(args=['--no-sandbox'])
    page = browser.new_page(viewport={'width': 1360, 'height': 900})
    page.route('**/*', local_only)
    page.goto(base + '/wp-login.php')
    page.locator('#user_login').fill(config['WORDPRESS_ADMIN_USER'])
    page.locator('#user_pass').fill(config['WORDPRESS_ADMIN_PASSWORD'])
    page.locator('#wp-submit').click()
    page.wait_for_url('**/wp-admin/**')

    page.goto(base + '/site-a/wp-admin/options-general.php?page=evolve-syndication')
    navigation = page.get_by_role('navigation', name='Syndication partners')
    aol = navigation.get_by_role('link', name=re.compile(r'^AOL'))
    page.set_viewport_size({'width': 390, 'height': 850})
    expect(aol).to_be_visible()
    aol.click()
    aol_settings = page.locator('#evolve-partner-aol')
    expect(aol_settings).to_be_visible()
    expect(page.locator('#evolve-partner-yahoo')).to_be_hidden()
    assert aol_settings.bounding_box()['x'] + aol_settings.bounding_box()['width'] <= 390
    page.set_viewport_size({'width': 1360, 'height': 900})
    expect(aol).to_have_attribute('aria-current', 'location')
    link = aol_settings.get_by_label('Feed URL', exact=True)
    expect(link).to_have_value(base + '/site-a/?evolve_syndication=evolve-aol')
    aol_settings.get_by_role('button', name='Copy URL').click()
    expect(aol_settings.locator('.es-copy-status')).to_contain_text('Feed URL')
    expect(aol_settings.get_by_label('Authentication', exact=True)).to_be_hidden()
    aol_settings.get_by_text('Feed format and access', exact=True).click()
    auth = aol_settings.get_by_label('Authentication', exact=True)
    auth.select_option('basic')
    expect(aol_settings.get_by_label('Basic authentication username')).to_be_visible()
    expect(aol_settings.get_by_label('Secret header name')).to_be_hidden()
    auth.select_option('public')
    expect(aol_settings.get_by_label('Basic authentication username')).to_be_hidden()
    aol_settings.get_by_text('Feed format and access', exact=True).click()
    page.locator('input[name="partners[aol][post_types][]"][value=page]').uncheck()
    page.locator('input[name="partners[aol][post_types][]"][value=post]').check()
    page.locator('input[name="partners[aol][default_include]"]').uncheck()
    excluded_categories = aol_settings.get_by_role('searchbox', name='Excluded categories', exact=True)
    excluded_categories.fill('Internal Coverage')
    aol_settings.get_by_role('button', name='Internal Coverage', exact=True).click()
    aol_settings.get_by_role('button', name='Remove Internal Coverage', exact=True).click()

    excluded_tags = aol_settings.get_by_role('searchbox', name='Excluded tags', exact=True)
    excluded_tags.fill('Syndication Hold')
    aol_settings.get_by_role('button', name='Syndication Hold', exact=True).click()
    page.locator('#submit').click()
    expect(page.get_by_text('Syndication settings saved.', exact=True)).to_be_visible()
    expect(aol).to_have_attribute('aria-current', 'location')
    expect(aol_settings.get_by_role('button', name='Remove Syndication Hold', exact=True)).to_be_visible()
    expect(aol_settings.get_by_role('button', name='Remove Internal Coverage', exact=True)).to_have_count(0)
    with urlopen(base + '/site-a/?evolve_syndication=evolve-aol', timeout=15) as response:
        titles = [entry['title'] for entry in json.load(response)['items']]
    assert titles == ['Syndication test article'], titles

    page.goto(f'{base}/site-a/wp-admin/post.php?post={post_id}&action=edit')
    dialog = page.get_by_role('dialog', name=re.compile('Welcome'))
    try:
        dialog.wait_for(timeout=3000)
        dialog.get_by_role('button', name='Close', exact=True).click()
    except TimeoutError:
        pass
    page.wait_for_function("window.wp?.plugins?.getPlugin('evolve-syndication-article')")
    panel = page.get_by_role('button', name='Syndication', exact=True)
    field = page.get_by_label('AOL', exact=True)
    if not panel.is_visible() and not field.is_visible():
        settings = page.get_by_role('button', name='Settings', exact=True)
        if settings.get_attribute('aria-pressed') == 'false':
            settings.click()
    expect(panel).to_be_visible()
    if not field.is_visible():
        panel.click()
    expect(field).to_have_value('include')
    card = page.locator('.es-article-partner').filter(has=field)
    expect(card.locator('.es-badge')).to_have_text('Opted in')
    page.evaluate("(id) => window.wp.data.dispatch('core/editor').editPost({ tags: [id] })", tag_id)
    expect(card.locator('.es-badge')).to_have_text('Tag excluded')
    with page.expect_response(lambda response: response.request.method == 'POST' and
                              f'/wp/v2/posts/{post_id}' in response.url) as saved:
        page.get_by_role('button', name='Save', exact=True).click()
    assert saved.value.ok, saved.value.text()
    with urlopen(base + '/site-a/?evolve_syndication=evolve-aol', timeout=15) as response:
        assert json.load(response)['items'] == []
    field.select_option('exclude')
    expect(card.locator('.es-badge')).to_have_text('Excluded')
    print('PASS: Term selections save, and the editor and live feed enforce the saved rules.')
    browser.close()
