"""Verify the Gutenberg schema editor and the public Yoast graph on the test network."""
import json
import os
from pathlib import Path
import re
import sys
from urllib.parse import urlparse

from playwright.sync_api import TimeoutError, expect, sync_playwright

root = Path(__file__).resolve().parents[2]
if os.environ.get('MSC_DISPOSABLE_TESTS') != '1':
    raise SystemExit('Disposable local network required.')
config = dict(line.split('=', 1) for line in (root / '.env').read_text().splitlines()
              if '=' in line and not line.startswith('#'))
base = config['WORDPRESS_URL'].rstrip('/')
if urlparse(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Local installation required.')
log = Path(sys.argv[1]).read_text()
post = int(re.search(r'^SCHEMA_BROWSER_ARTICLE=(\d+)$', log, re.MULTILINE)[1])

def local_only(route):
    if urlparse(route.request.url).hostname in ('localhost', '127.0.0.1'):
        route.continue_()
    else:
        route.abort()


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(args=['--no-sandbox'])
    page = browser.new_page(viewport={'width': 1440, 'height': 960})
    page.route('**/*', local_only)
    page.goto(base + '/wp-login.php')
    page.locator('#user_login').fill(config['WORDPRESS_ADMIN_USER'])
    page.locator('#user_pass').fill(config['WORDPRESS_ADMIN_PASSWORD'])
    page.locator('#wp-submit').click()
    page.wait_for_url('**/wp-admin/**')
    page.goto(f'{base}/site-a/wp-admin/post.php?post={post}&action=edit')
    # WordPress may show its first-time editor welcome dialog.
    dialog = page.get_by_role('dialog', name=re.compile('Welcome'))
    try:
        dialog.wait_for(timeout=3000)
        dialog.get_by_role('button', name='Close', exact=True).click()
    except TimeoutError:
        pass

    page.wait_for_function("window.wp?.plugins?.getPlugin('msc-structured-data')")
    panel_button = page.get_by_role('button', name='Structured Data', exact=True)
    opener = page.get_by_role('button', name='View or edit structured data', exact=True)
    if not panel_button.is_visible() and not opener.is_visible():
        settings = page.get_by_role('button', name='Settings', exact=True)
        if settings.get_attribute('aria-pressed') == 'false':
            settings.click()
    if not opener.is_visible():
        panel_button.click()
    opener.click()
    panel = page.get_by_role('dialog', name='Structured Data', exact=True)
    expect(panel.get_by_role('status')).to_have_text('Custom values for this site.', timeout=15000)
    expect(panel.get_by_text('Headline', exact=True)).to_be_visible()
    assert panel.locator('textarea').count() == 0

    visitor = browser.new_page()
    visitor.route('**/*', local_only)
    visitor.goto(f'{base}/site-a/?p={post}')
    script = visitor.locator('script.yoast-schema-graph')
    expected = json.loads(script.text_content())
    article = next(node for node in expected['@graph'] if 'headline' in node)
    original = article['headline']

    panel.get_by_role('button', name='View Yoast defaults').click()
    expect(panel.get_by_role('status')).to_have_text('Yoast defaults for the saved post.')
    panel.get_by_role('button', name='View current values').click()

    panel.get_by_role('button', name='Edit fields').click()
    headline = panel.get_by_label('Headline', exact=True)
    expect(headline).to_have_value(original)
    name = 'Editorially updated schema for this article'
    headline.fill(name)
    panel.get_by_role('button', name='Save changes').click()
    expect(panel.get_by_role('status')).to_have_text('Custom values saved for this site.')
    expect(panel.get_by_text(name, exact=True)).to_be_visible()

    visitor.reload()
    article['headline'] = name
    assert json.loads(script.text_content()) == expected

    panel.get_by_role('button', name='Restore Yoast defaults').click()
    expect(panel.get_by_role('status')).to_have_text('Yoast defaults restored.')
    visitor.reload()
    automatic = json.loads(script.text_content())['@graph']
    assert any(node.get('headline') == original for node in automatic)
    assert not any(node.get('name') == 'Related editorial record' for node in automatic)

    # With no override, editors can start directly from the automatically generated values.
    panel.get_by_role('button', name='Edit fields').click()
    expect(panel.get_by_label('Headline', exact=True)).to_have_value(original)
    panel.get_by_role('button', name='Cancel').click()
    expect(panel.get_by_role('status')).to_have_text('Automatic values from Yoast.')
    print('PASS: Readable schema, exact field edits, preserved legacy data, and automatic restore.')
    browser.close()
