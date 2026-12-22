"""Edit the two primary menus on the disposable CI network after the TV demo import."""
import json
import os
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

root = Path(__file__).resolve().parents[2]
config = dict(line.split('=', 1) for line in (root / '.env').read_text().splitlines()
              if '=' in line and not line.startswith('#'))
base = os.getenv('WORDPRESS_URL', config['WORDPRESS_URL']).rstrip('/')
if os.getenv('MSC_DISPOSABLE_TESTS') != '1' or urlsplit(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use a disposable local network.')
site = base + '/site-a/'
dashboard = 'wp-admin/admin.php?page=msc-top-menu'
errors = []


def local(route):
    if route.request.url.startswith(base + '/'):
        route.continue_()
    else:
        route.abort()


def links(selector):
    return page.locator(selector + ' a').evaluate_all('els => els.map(el => [el.textContent.trim(), el.href])')


def add(kind, label, parent='', search='', value=''):
    admin.locator('#msc-menu-type').select_option(kind)
    if search:
        admin.locator('#msc-menu-query').fill(search)
        target = admin.locator('#msc-menu-target')
        expect(target.locator('option').nth(1)).to_have_text(search + ' — ' + search.lower())
        target.select_option(index=1)
    if kind == 'url':
        admin.locator('#msc-menu-url').fill(value)
    elif value:
        admin.locator('#msc-menu-target').select_option(value)
    admin.locator('#msc-menu-label').fill(label)
    if parent:
        admin.locator('#msc-menu-parent').select_option(label=parent)
    admin.locator('#msc-menu-item button[type=submit]').click()
    expect(admin.locator('#msc-menu-error')).to_be_empty()
    expect(admin.locator('#msc-menu-tree').get_by_text(label, exact=True).first).to_be_visible()


def save():
    admin.locator('#msc-menu-save button').click()
    expect(admin.locator('.notice-success')).to_contain_text('Top menu saved.')


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('MSC_BROWSER_BINARY'))
    admin = browser.new_page()
    page = browser.new_page(viewport={'width': 1440, 'height': 900})
    for tab in (page, admin):
        tab.route('**/*', local)
        tab.on('pageerror', lambda error: errors.append(str(error)))
    admin.goto(base + '/wp-login.php')
    admin.locator('#user_login').fill(config['WORDPRESS_ADMIN_USER'])
    admin.locator('#user_pass').fill(config['WORDPRESS_ADMIN_PASSWORD'])
    admin.locator('#wp-submit').click()
    admin.wait_for_url('**/wp-admin/**')
    for path in ['/'] + [f'/site-{key}/' for key in 'bcdefa']:
        assert admin.goto(base + path + dashboard).ok
        expect(admin.locator('#adminmenu .wp-has-current-submenu a.current').filter(has_text='Top Menu')).to_be_visible()
        expect(admin.locator('#msc-menu-save button')).to_be_enabled()
        assert admin.locator('#msc-menu-tree li').count() > 0
    assert page.goto(site).ok
    homepage = links('.csd-masthead-inner nav')
    buttons = links('.csd-masthead-actions')
    article = page.locator('#latest .csd-story a').first.get_attribute('href')
    assert article.startswith(site)
    assert page.goto(site + 'catalog/show').ok
    original = links('.csd-masthead-inner nav')
    strip = links('.catalog-navigation')
    assert [label for label, _ in original] == ['Streaming', 'Movies', 'TV', 'Games', 'Trailers']
    assert links('.csd-masthead-actions') == buttons
    expect(page.locator('.catalog-navigation a', has_text='Release Calendar')).to_have_count(0)
    expect(page.locator('.catalog-navigation .header-search')).to_be_visible()
    assert page.goto(article).ok
    assert links('.csd-masthead-actions') == buttons
    assert links('.csd-masthead-inner nav') == original
    assert links('.catalog-navigation') == strip
    expect(page.locator('.header-search')).to_be_visible()
    expect(page.locator('.header-search')).to_have_attribute('action', site)
    endpoint = site + 'wp-admin/admin-post.php'
    data = admin.locator('#msc-menu-save').evaluate('el => Object.fromEntries(new FormData(el))')
    assert admin.request.post(endpoint, form={'action': data['action']}).status == 403
    data['items'] = json.dumps(dict(match=False, main=[dict(label='Missing', type='section', value='', children=[])]))
    assert admin.request.post(endpoint, form=data).status == 400
    admin.locator('[data-area=home]').click()
    add('anchor', 'Jump to news', value='latest')
    add('tax:article_type', 'All features', search='Features')
    admin.locator('[data-area=main]').click()
    add('section', 'Discover')
    add('post:msc_show', 'Series profile', 'Discover', search='WandaVision')
    add('archive', 'All shows', 'Discover', value='msc_show')
    add('tax:category', 'Film news', '— All shows', search='Movies')
    add('tax:post_tag', 'Marvel tag', 'Discover', search='MCU')
    add('url', 'Partner', value='https://example.org/features/')
    partner = admin.locator('.msc-menu-card').filter(has_text='Partner')
    partner.get_by_role('button', name='Nest under previous item').click()
    partner.get_by_role('button', name='Move up').click()
    save()
    data['items'] = json.dumps(dict(match=True))
    assert 'result=changed' in admin.request.post(endpoint, form=data).url
    assert page.goto(site).ok
    expect(page.locator('.msc-top-menu a', has_text='Jump to news')).to_have_attribute('href', site + '#latest')
    expect(page.locator('.msc-top-menu a', has_text='All features')).to_have_attribute(
        'href', site + '?taxonomy=article_type&term=features')
    assert links('.csd-masthead-actions') == buttons
    assert page.goto(article).ok
    expect(page.locator('.csd-masthead summary', has_text='Discover')).to_be_visible()
    expect(page.locator('.csd-masthead a', has_text='Jump to news')).to_have_count(0)
    assert links('.csd-masthead-actions') == buttons
    assert page.goto(site + 'catalog/show').ok
    assert links('.catalog-navigation') == strip
    root_menu = page.locator('.csd-masthead-inner .msc-top-menu')
    discover = root_menu.locator('summary').filter(has_text='Discover')
    discover.press('Enter')
    expect(root_menu.get_by_role('link', name='Series profile')).to_have_attribute('href', site + 'catalog/show/wandavision')
    expect(root_menu.get_by_role('link', name='All shows')).to_have_attribute('href', site + 'catalog/show')
    expect(root_menu.locator('a', has_text='Film news')).to_have_attribute('href', site + 'movies')
    nested = root_menu.locator('summary').filter(has_text='All shows')
    nested.press('Space')
    expect(root_menu.get_by_role('link', name='Film news')).to_be_visible()
    nested.press('Escape')
    expect(root_menu.get_by_role('link', name='Film news')).to_have_count(0)
    expect(root_menu.get_by_role('link', name='Partner')).to_have_attribute('href', 'https://example.org/features/')
    assert root_menu.locator('.msc-menu-sub a').all_text_contents()[-2:] == ['Partner', 'Marvel tag']
    for title in ['Film news', 'Marvel tag']:
        assert page.request.get(root_menu.locator('a', has_text=title).get_attribute('href')).ok
    print('PASS independent menus, nested terms, custom pages, archives, order, keyboard and stale saves')
    admin.get_by_label('Match main menu').check()
    save()
    for width in (1440, 390, 320):
        page.set_viewport_size({'width': width, 'height': 900})
        for path in ['', article[len(site):], 'catalog/show/wandavision']:
            assert page.goto(site + path).ok
            if width <= 760:
                toggle = page.locator('.csd-masthead .msc-menu-open')
                toggle.click()
                expect(toggle).to_have_attribute('aria-expanded', 'true')
                toggle.press('Escape')
                expect(toggle).to_have_attribute('aria-expanded', 'false')
                expect(toggle).to_be_focused()
                toggle.click()
            page.locator('.msc-top-menu summary').filter(has_text='Discover').click()
            expect(page.get_by_role('link', name='Series profile', exact=True)).to_be_visible()
            assert page.evaluate('document.documentElement.scrollWidth <= innerWidth')
            page.locator('h1').first.evaluate('el => el.click()')
            expect(page.locator('.msc-top-menu details[open]')).to_have_count(0)
    assert page.goto(base + '/site-b/').ok
    expect(page.locator('.msc-top-menu')).to_have_count(0)
    admin.get_by_label('Separate menu').check()
    save()
    assert page.goto(site).ok
    expect(page.locator('.msc-top-menu a', has_text='Jump to news')).to_have_count(1)
    for area in ['main', 'home']:
        admin.locator('[data-area=' + area + ']').click()
        admin.locator('#msc-menu-restore').click()
    save()
    page.set_viewport_size({'width': 1440, 'height': 900})
    page.goto(site)
    assert links('.csd-masthead-inner nav') == homepage
    page.goto(site + 'catalog/show')
    assert links('.csd-masthead-inner nav') == original
    assert not errors, errors
    print('PASS shared menu, mobile navigation, site isolation, preserving separate settings and restoring defaults')
    browser.close()
