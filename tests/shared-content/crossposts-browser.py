"""Check the live Yoast canonical and send a draft through the WordPress editor."""
import json
from pathlib import Path
import re
import sys
from urllib.parse import urlparse

from playwright.sync_api import TimeoutError, expect, sync_playwright

root = Path(__file__).resolve().parents[2]
settings = dict(line.split('=', 1) for line in (root / '.env').read_text().splitlines()
                if '=' in line and not line.startswith('#'))
base = settings['WORDPRESS_URL'].rstrip('/')
if urlparse(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use a disposable local network.')
fixture = json.loads(re.search(r'^CROSSPOST_FIXTURE=(.+)$', Path(sys.argv[1]).read_text(), re.MULTILINE)[1])

def open_editor(page, url):
    page.goto(url)
    page.wait_for_function("Boolean(window.wp?.data?.select('core/editor')?.getCurrentPostId())")
    welcome = page.get_by_role('dialog').filter(has_text=re.compile(r'welcome to the editor', re.I))
    try:
        welcome.get_by_role('button', name='Close', exact=True).click(timeout=5000)
    except TimeoutError:
        pass

def open_crossposts(page):
    panel = page.get_by_role('button', name='Crossposts', exact=True)
    fields = page.locator('.evolve-crossposts')
    if not panel.is_visible() and not fields.is_visible():
        settings = page.get_by_role('button', name='Settings', exact=True)
        if settings.get_attribute('aria-pressed') == 'false':
            settings.click()
    expect(panel).to_be_visible()
    if panel.get_attribute('aria-expanded') != 'true':
        panel.click()


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(args=['--no-sandbox'])
    page = browser.new_page(viewport={'width': 1440, 'height': 960})
    page.route('**/*', lambda route: route.continue_()
               if urlparse(route.request.url).hostname in ('localhost', '127.0.0.1') else route.abort())
    page.goto(fixture['copy'])
    expect(page.locator('link[rel="canonical"]')).to_have_attribute('href', fixture['canonical'])
    expect(page.locator('meta[property="og:url"]')).to_have_attribute('content', fixture['canonical'])

    page.goto(base + '/wp-login.php')
    page.locator('#user_login').fill(settings['WORDPRESS_ADMIN_USER'])
    page.locator('#user_pass').fill(settings['WORDPRESS_ADMIN_PASSWORD'])
    page.locator('#wp-submit').click()
    page.wait_for_url('**/wp-admin/**')
    open_editor(page, fixture['copy_edit'])
    page.wait_for_function("window.wp?.data?.select('core/block-editor')?.getBlocks().length > 0")
    assert page.evaluate("""() => {
        const descendants = (blocks) => blocks.flatMap(block => [block, ...descendants(block.innerBlocks)]);
        const blocks = descendants(wp.data.select('core/block-editor').getBlocks());
        return [['Lead', 'core/paragraph'], ['Photo', 'core/image']].every(([label, name]) =>
            blocks.some(block => block.attributes.metadata?.name === label && block.name === name && block.isValid));
    }"""), 'WordPress should recognize the expanded overrides as valid editable blocks.'
    advanced = page.get_by_role('button', name='Advanced', exact=True).filter(visible=True).first
    if not advanced.is_visible():
        page.get_by_role('button', name='Yoast SEO', exact=True).filter(visible=True).first.click()
    expect(advanced).to_be_visible()
    advanced.click()
    expect(page.get_by_label('Canonical URL', exact=True).filter(visible=True).first).to_have_value(fixture['canonical'])

    open_editor(page, f"{base}/site-a/wp-admin/post.php?post={fixture['post']}&action=edit")
    open_crossposts(page)
    panel = page.locator('.evolve-crossposts')
    expect(panel).to_be_visible()
    panel.get_by_label('Mark this post for crossposting').check()
    destination = panel.locator(f"[data-crosspost-site='{fixture['site']}']")
    destination.get_by_role('checkbox').check()
    panel.get_by_role('button', name='Send drafts', exact=True).click()
    expect(destination.get_by_role('link')).to_have_text('Draft created · draft')
    panel.get_by_role('button', name='Send drafts', exact=True).click()
    expect(destination.get_by_role('link')).to_have_text('Existing crosspost · draft')
    destination.get_by_role('link').click()
    open_crossposts(page)
    expect(page.get_by_text('This post is a crosspost.', exact=False)).to_be_visible()
    print('PASS: Yoast uses the source canonical and the editor sends exactly one draft.')
    browser.close()
