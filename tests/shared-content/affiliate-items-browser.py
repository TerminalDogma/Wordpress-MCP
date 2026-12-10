"""Verify an Amazon preview, ordered guide, and reusable shortcode in WordPress."""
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
fixture = json.loads(re.search(r'^AFFILIATE_FIXTURE=(.+)$', Path(sys.argv[1]).read_text(), re.MULTILINE)[1])

def local_only(route):
    if urlparse(route.request.url).hostname in ('localhost', '127.0.0.1'):
        route.continue_()
    else:
        route.abort()

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(args=['--no-sandbox'])
    visitor = browser.new_page(viewport={'width': 390, 'height': 850})
    visitor.route('**/*', local_only)
    visitor.goto(f"{base}/site-a/?post_type=msc_item_list&p={fixture['list']}")
    intro = visitor.get_by_text('This is the guide introduction.', exact=True)
    expect(intro).to_be_visible()
    cards = visitor.locator('.msc-shopping-list .msc-shopping-card')
    expect(cards).to_have_count(2)
    expect(cards.first.get_by_text('Best for travel')).to_be_visible()
    card_box = cards.first.bounding_box()
    assert card_box['x'] + card_box['width'] <= 390
    expect(cards.first.get_by_role('link', name='View Our test headphones on Amazon').last).to_have_attribute(
        'href', re.compile(r'tag=fixture-20'))
    visitor.goto(f"{base}/site-a/?p={fixture['story']}")
    expect(visitor.locator('.msc-shopping-guide--embed').get_by_role('heading', name='Our test headphones')).to_be_visible()

    page = browser.new_page(viewport={'width': 1440, 'height': 960})
    page.route('**/*', local_only)
    page.goto(base + '/wp-login.php')
    page.locator('#user_login').fill(config['WORDPRESS_ADMIN_USER'])
    page.locator('#user_pass').fill(config['WORDPRESS_ADMIN_PASSWORD'])
    page.locator('#wp-submit').click()
    page.wait_for_url('**/wp-admin/**')
    page.goto(f"{base}/site-a/wp-admin/post.php?post={fixture['item']}&action=edit")
    expect(page.get_by_label('Article shortcode')).to_have_value(f'[affiliate_item id="{fixture["item"]}"]')
    page.get_by_label('Product name, ASIN, or Amazon product URL').fill('B000HZD168')
    page.get_by_role('button', name='Search Amazon', exact=True).click()
    expect(page.get_by_role('heading', name='Manufacturer product title')).to_be_visible()
    page.get_by_role('button', name='Use this product', exact=True).click()
    expect(page.get_by_label('Selected product')).to_have_value('B000HZD168')

    page.get_by_label('Product name, ASIN, or Amazon product URL').fill('travel headphones')
    expect(page.get_by_role('link', name=re.compile('Open Amazon search'))).to_have_attribute(
        'href', 'https://www.amazon.com/s?k=travel+headphones')
    page.get_by_role('button', name='Find listings with Google', exact=True).click()
    expect(page.get_by_role('heading', name='Google fixture headphones')).to_be_visible()
    expect(page.get_by_role('link', name='View Amazon listing')).to_have_attribute('href', 'https://www.amazon.com/dp/B000HZD168')
    page.get_by_role('button', name='Use this product', exact=True).click()
    expect(page.get_by_label('Selected product')).to_have_value('B000HZD168')

    product_url = 'https://www.amazon.com/dp/B000HZD168?tag=fixture-20'
    page.locator('#title').fill('')
    page.get_by_label('Product name, ASIN, or Amazon product URL').fill(product_url)
    expect(page.get_by_role('heading', name='Manufacturer product title')).to_be_visible()
    expect(page.get_by_text('Travel carrying case', exact=True)).to_be_visible()
    expect(page.get_by_label('Selected product')).to_have_value('B000HZD168')
    page.get_by_role('button', name='Use this product', exact=True).click()
    expect(page.get_by_label('Selected product')).to_have_value(product_url)
    expect(page.locator('#title')).to_have_value('Amazon product B000HZD168')

    page.goto(f"{base}/site-a/wp-admin/post.php?post={fixture['list']}&action=edit")
    welcome = page.get_by_role('dialog', name=re.compile('Welcome'))
    try:
        welcome.wait_for(timeout=3000)
        welcome.get_by_role('button', name='Close', exact=True).click()
    except TimeoutError:
        pass
    page.wait_for_function("window.wp?.plugins?.getPlugin('msc-affiliate-list')")
    panel = page.get_by_role('button', name='List items', exact=True)
    manage = page.get_by_role('button', name='Manage list items', exact=True)
    if not panel.is_visible() and not manage.is_visible():
        settings = page.get_by_role('button', name='Settings', exact=True)
        if settings.get_attribute('aria-pressed') == 'false':
            settings.click()
    if not manage.is_visible():
        panel.click()
    manage.click()
    modal = page.get_by_role('dialog', name='Manage list items', exact=True)
    modal.get_by_role('button', name='Move Our test speakers up', exact=True).click()
    expect(modal.get_by_role('list', name='Selected list items').get_by_role('listitem').first).to_contain_text('Our test speakers')
    modal.get_by_role('button', name='Done', exact=True).click()
    with page.expect_response(lambda response: response.request.method in ('POST', 'PUT') and
                              f"/wp/v2/msc_item_list/{fixture['list']}" in response.url) as saved:
        page.get_by_role('button', name='Save', exact=True).click()
    assert saved.value.ok, saved.value.text()
    visitor.goto(f"{base}/site-a/?post_type=msc_item_list&p={fixture['list']}")
    expect(visitor.locator('.msc-shopping-list .msc-shopping-card').first).to_contain_text('Our test speakers')
    print('PASS: Amazon and Google previews, storefront search, affiliate shortcode, responsive item cards, and saved editorial order.')
    browser.close()
