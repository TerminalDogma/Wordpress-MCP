"""Exercise site-specific layouts and responsive ads on a fresh CI network."""
import os
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

root = Path(__file__).resolve().parents[2]
config = dict(line.split('=', 1) for line in (root / '.env').read_text().splitlines()
              if '=' in line and not line.startswith('#'))
base = os.environ.get('WORDPRESS_URL', config['WORDPRESS_URL']).rstrip('/')
if os.environ.get('MSC_DISPOSABLE_TESTS') != '1' or urlsplit(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use a disposable local network.')
site = base + '/site-a/'
settings = site + 'wp-admin/admin.php?page=msc-ad-placements'
errors = []


def local(route):
    if route.request.url.startswith(base + '/'):
        route.continue_()
    else:
        route.abort()


def placeholders(path, width, expected):
    page.set_viewport_size({'width': width, 'height': 960})
    assert page.goto(site + path).ok
    sizes = {}
    for slot in page.locator('[data-placement]:visible').all():
        image = slot.locator('img')
        image.evaluate("el => el.decode()")
        key = slot.get_attribute('data-placement')
        assert key not in sizes, (path, key)
        sizes[key] = image.evaluate(
            "el => [el.naturalWidth,el.naturalHeight,el.clientWidth,el.clientHeight]")
    assert sizes == {key: value * 2 for key, value in expected.items()}, (path, width, sizes)
    assert page.evaluate('document.documentElement.scrollWidth <= innerWidth'), path


def save():
    admin.get_by_role('button', name='Save ad placements').click()
    expect(admin.locator('.notice-success')).to_contain_text('Ad placements saved.')


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('MSC_BROWSER_BINARY'))
    page = browser.new_page(reduced_motion='reduce')
    page.route('**/*', local)
    page.on('pageerror', lambda e: errors.append(str(e)))
    banner, small, box, tower = [970, 250], [320, 150], [300, 250], [300, 600]
    placeholders('', 1440, dict(top=banner, rail_a=box, bottom=banner))
    article = page.locator('#latest .csd-story a').first.get_attribute('href')
    assert article.startswith(site)
    placeholders(article[len(site):], 1440, dict(top=banner, rail_a=box, rail_b=tower))
    expect(page.locator('.news-article h1')).to_be_visible()
    placeholders('', 390, dict(top=small, rail_a=box))
    placeholders('catalog/show', 1440, dict(top=banner, rail_a=box))
    placeholders('catalog/movie', 320, dict(top=small))
    placeholders('catalog/show/wandavision', 1440, dict(top=banner, rail_a=box, rail_b=tower))
    placeholders('catalog/show/wandavision', 390, dict(top=small))
    placeholders('?s=movie', 1440, dict(top=banner, rail_a=box, rail_b=tower))
    print('PASS homepage, search, catalogs and series placements at desktop and phone sizes')

    admin = browser.new_page()
    admin.route('**/*', local)
    admin.goto(base + '/wp-login.php')
    admin.locator('#user_login').fill(config['WORDPRESS_ADMIN_USER'])
    admin.locator('#user_pass').fill(config['WORDPRESS_ADMIN_PASSWORD'])
    admin.locator('#wp-submit').click()
    admin.wait_for_url('**/wp-admin/**')
    admin.on('pageerror', lambda e: errors.append(str(e)))
    sidebar = 'wp-admin/admin.php?page=msc-article-sidebar'
    for path in ['/'] + [f'/site-{letter}/' for letter in 'abcdef']:
        assert admin.goto(base + path + sidebar).ok
        menu = admin.locator('#adminmenu li.wp-has-current-submenu').filter(has_text='Layouts')
        expect(menu.get_by_role('link', name='Article Sidebar', exact=True)).to_be_visible()
        expect(menu.get_by_role('link', name='Ads', exact=True)).to_be_visible()
        has_home = path not in ('/', '/site-e/')
        expect(menu.get_by_role('link', name='Homepage Layout', exact=True)).to_have_count(int(has_home))
        expect(admin.locator('#msc-side-list li')).to_have_count(3)
        assert admin.goto(base + path + 'wp-admin/admin.php?page=msc-ad-placements').ok
        expect(admin.locator('#cs-ad-head')).to_be_visible()
    assert admin.goto(site + 'wp-admin/admin.php?page=msc-homepage-layout').ok
    expect(admin.locator('h1').filter(has_text='Homepage Layout')).to_be_visible()
    expect(admin.locator('#msc-side-form')).to_have_count(0)
    assert admin.goto(settings).ok
    assert admin.locator('textarea[id^=cs-ad-]').evaluate_all('els => els.every(e => !e.value)'), 'Expected fresh settings'
    assert admin.request.post(site + 'wp-admin/admin-post.php', form={'action': 'msc_save_ad_placements'}).status == 403
    snippet = r'<script>window.railStarts=(window.railStarts||0)+1;window.slotText="A & B \\ demo"</script>'
    admin.locator('#cs-ad-head').fill('<script>window.providerLoaded=true</script>')
    admin.get_by_label('Top banner display').select_option('off')
    admin.get_by_label('Right rail A display').select_option('code')
    admin.locator('#cs-ad-rail_a').fill(snippet)
    admin.get_by_label('Right rail B desktop size').select_option('300x250')
    admin.get_by_label('Homepage bottom banner display').select_option('code')
    admin.locator('#cs-ad-bottom').fill('<script>window.bannerStarts=(window.bannerStarts||0)+1</script>')
    save()
    expect(admin.locator('#cs-ad-rail_a')).to_have_value(snippet)
    assert not admin.evaluate('window.railStarts || window.providerLoaded')
    page.set_viewport_size({'width': 390, 'height': 900})
    page.goto(site)
    assert page.evaluate('window.providerLoaded && window.railStarts===1 && !window.bannerStarts')
    expect(page.locator('[data-placement=top]')).to_have_count(0)
    page.set_viewport_size({'width': 1440, 'height': 900})
    page.wait_for_function('window.bannerStarts === 1')
    page.goto(site + 'catalog/show')
    page.wait_for_function('window.railStarts === 1')
    page.evaluate('document.querySelector("[data-placement=rail_a]").dataset.initial = "yes"')
    page.locator('#catalog-query').fill('WandaVision')
    page.locator('.catalog-apply').click()
    expect(page.locator('.archive-card')).to_have_count(1)
    expect(page.locator('[data-placement=rail_a]')).to_have_attribute('data-initial', 'yes')
    assert page.evaluate('window.railStarts === 1')
    page.goto(site + 'catalog/show/wandavision')
    expect(page.locator('[data-placement=rail_b] img')).to_have_attribute('height', '250')
    for path in ['/'] + [f'/site-{letter}/' for letter in 'bcdef']:
        assert page.goto(base + path).ok
        expect(page.locator('[data-placement=top] img')).to_be_visible()
        expect(page.locator('[data-placement=bottom] img')).to_be_visible()
        expect(page.locator('[data-placement=rail_a] img')).to_be_visible()
        assert not page.evaluate('window.providerLoaded || window.railStarts')
    for name in ['Top banner', 'Right rail A', 'Homepage bottom banner']:
        admin.get_by_label(name + ' display').select_option('placeholder')
    admin.get_by_label('Right rail B desktop size').select_option('300x600')
    save()
    placeholders('', 1440, dict(top=banner, rail_a=box, bottom=banner))
    assert not page.evaluate('window.providerLoaded || window.railStarts || window.bannerStarts')
    for field in admin.locator('textarea[id^=cs-ad-]').all():
        field.fill('')
    save()
    assert admin.goto(site + sidebar).ok
    assert admin.request.post(site + 'wp-admin/admin-post.php', form={'action': 'msc_save_article_sidebar'}).status == 403
    form = admin.locator('#msc-side-form')
    data = form.evaluate('form => Object.fromEntries(new FormData(form))')
    data['modules'] = '[{"type":"rail_a"},{"type":"rail_a"}]'
    assert admin.request.post(site + 'wp-admin/admin-post.php', form=data).status == 400
    expect(form.locator('[data-add=rail_a]')).to_be_disabled()
    assert page.goto(article).ok
    expect(page.locator('.msc-side-feed h2')).to_have_text('Movie News')
    assert article not in page.locator('.msc-side-feed a').evaluate_all('els => els.map(e=>e.href)')
    rows = form.locator('#msc-side-list li')
    rows.nth(1).get_by_role('button', name='Remove').click()
    form.locator('[data-add=latest]').click()
    feed = form.locator('[data-type=latest]')
    feed.get_by_label('Heading').fill('Editor picks & news')
    feed.get_by_label('Items').select_option('2')
    feed.get_by_label('Display').select_option('headlines')
    feed.get_by_role('button', name='Move up').click()
    feed.get_by_role('button', name='Move up').click()
    form.get_by_role('button', name='Save sidebar').click()
    expect(admin.locator('.notice-success')).to_contain_text('Article sidebar saved.')
    assert page.goto(article).ok
    expect(page.locator('.msc-article-sidebar > :first-child h2')).to_have_text('Editor picks & news')
    expect(page.locator('.msc-side-feed li')).to_have_count(2)
    expect(page.locator('.msc-side-feed img')).to_have_count(0)
    data['modules'] = '[]'
    stale = admin.request.post(site + 'wp-admin/admin-post.php', form=data)
    assert 'sidebar=changed' in stale.url
    assert admin.goto(base + '/site-e/' + sidebar).ok
    expect(admin.locator('#msc-side-list li').first).to_have_attribute('data-type', 'rail_a')
    assert admin.goto(site + sidebar).ok
    for _ in range(3):
        rows.first.get_by_role('button', name='Remove').click()
    form.get_by_role('button', name='Save sidebar').click()
    expect(admin.locator('.notice-success')).to_be_visible()
    assert page.goto(article).ok
    expect(page.locator('.cs-news-layout, .msc-article-sidebar')).to_have_count(0)
    expect(page.locator('[data-placement=top]')).to_be_visible()
    form.locator('[data-add=category]').click()
    form.get_by_role('combobox', name='Category').select_option(label='Movies')
    form.get_by_role('button', name='Save sidebar').click()
    expect(admin.locator('.notice-success')).to_be_visible()
    placeholders(article[len(site):], 390, dict(top=small))
    expect(page.locator('.msc-side-feed h2')).to_have_text('Movies')
    expect(page.locator('.msc-side-feed img').first).to_be_visible()
    form.get_by_role('button', name='Restore defaults').click()
    form.get_by_role('button', name='Save sidebar').click()
    expect(admin.locator('.notice-success')).to_be_visible()
    placeholders(article[len(site):], 1440, dict(top=banner, rail_a=box, rail_b=tower))
    assert not errors, errors
    print('PASS separate layout pages, module editing and ordering, stale saves, empty layout and restore')
    print('PASS settings, nonce, saved code, responsive activation, AJAX filtering and site isolation')
    browser.close()
