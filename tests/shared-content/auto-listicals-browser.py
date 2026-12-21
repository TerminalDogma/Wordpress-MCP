"""Run after auto-listicals.php on the isolated seven-site network."""
import json
import os
import sys
from pathlib import Path
from urllib.parse import urlencode, urlsplit

from playwright.sync_api import expect, sync_playwright

root = Path(__file__).resolve().parents[2]
config = dict(s.split('=', 1) for s in (root / '.env').read_text().splitlines() if '=' in s and not s.startswith('#'))
base = os.getenv('WORDPRESS_URL', config['WORDPRESS_URL']).rstrip('/')
if os.getenv('MSC_DISPOSABLE_TESTS') != '1' or urlsplit(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use a disposable local network.')
fixture = json.loads(next(line[9:] for line in Path(sys.argv[1]).read_text().splitlines() if line.startswith('LISTICAL=')))
site = base + '/site-a/'
dashboard = 'wp-admin/admin.php?page=msc-auto-listicals'
errors = []


def local(route):
    if route.request.url.startswith(base + '/'):
        route.continue_()
    else:
        route.abort()


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('MSC_BROWSER_EXECUTABLE'))
    page = browser.new_page(viewport={'width': 1440, 'height': 980})
    reader = browser.new_page()
    for tab in (page, reader):
        tab.route('**/*', local)
        tab.on('pageerror', lambda error: errors.append(str(error)))
    for width in (320, 390, 1440):
        reader.set_viewport_size({'width': width, 'height': 900})
        response = reader.goto(fixture['feature'])
        assert response.ok and response.url == fixture['feature']
        expect(reader.locator('.msc-ranked-entry')).to_have_count(2)
        expect(reader.locator('.msc-ranked-entry').first.locator('h2')).to_contain_text('Night Shift')
        expect(reader.locator('.msc-ranked-blurb strong')).to_have_text('carefully paced')
        assert reader.evaluate('document.documentElement.scrollWidth <= innerWidth + 1')
        assert reader.locator('.msc-ranked-main a').last.get_attribute('href').startswith(site + 'catalog/movie/')
        assert reader.locator('.msc-ranked-edit').count() == 0
    print('PASS Published article, poster cards, rich copy, score order and mobile widths.')

    page.goto(base + '/wp-login.php?' + urlencode({'redirect_to': site + dashboard}))
    page.fill('#user_login', config['WORDPRESS_ADMIN_USER'])
    page.fill('#user_pass', config['WORDPRESS_ADMIN_PASSWORD'])
    page.click('#wp-submit')
    page.wait_for_url(site + dashboard, wait_until='domcontentloaded', timeout=60000)
    for key in 'bcdfa':
        assert page.goto(base + '/site-' + key + '/' + dashboard).ok
        menu = page.locator('#adminmenu .wp-has-current-submenu')
        expect(menu.get_by_text('All Auto-Listicals', exact=True)).to_be_visible()
        if key in 'cd':
            expect(page.locator('[name=type] option')).to_have_text(['Games'])
            expect(page.locator('[name=platform]')).to_be_visible()
            expect(page.locator('[name=source] option')).to_have_text(['Internal reviews', 'Metacritic'])
        if key == 'f':
            expect(page.locator('[name=type] option')).to_have_text(['TV Shows'])
    assert page.request.post(site + 'wp-admin/admin-post.php', form={'action': 'msc_generate_listical'}).status == 403
    print('PASS Eligible sites, source menus, separate post list and nonce checks.')

    page.goto(site + 'wp-admin/admin.php?page=msc&record=' + fixture['movie'] + '&mode=local')
    page.wait_for_function("window.tinymce?.get('msc-listical_blurb')?.initialized")
    page.locator('[name="override[listical_blurb]"]').check()
    page.evaluate("""tinymce.get('msc-listical_blurb').setContent('<p>A <strong>new local blurb</strong> from the editor.</p>')""")
    page.get_by_role('button', name='Save local overrides', exact=True).click()
    page.wait_for_load_state('domcontentloaded')
    page.goto(site + 'wp-admin/admin.php?page=msc-acf&record=' + fixture['movie'] + '&scope=local')
    expect(page.locator('.acf-field[data-name=msc_listical_blurb] .acf-editor-wrap')).to_have_count(1)
    page.goto(site + dashboard)
    page.select_option('select[name=type]', 'screen')
    page.select_option('select[name=source]', 'imdb')
    page.fill('input[name=genre]', fixture['genre'])
    page.fill('input[name=person]', fixture['person'])
    page.select_option('select[name=role]', 'actors')
    page.select_option('select[name=ranking]', 'worst')
    page.fill('input[name=maximum]', '8')
    page.get_by_role('button', name='Preview list').click()
    expect(page.locator('.msc-ranked-entry')).to_have_count(1)
    expect(page.locator('.msc-ranked-score strong')).to_have_text('7.5/10')
    assert 'Worst' in page.locator('input[name=headline]').input_value()
    page.select_option('select[name=ranking]', 'best')
    page.fill('input[name=maximum]', '')
    expect(page.locator('#msc-listical-confirm button')).to_be_disabled()
    page.get_by_role('button', name='Preview list').click()
    expect(page.locator('.msc-ranked-entry')).to_have_count(2)
    expect(page.locator('.msc-ranked-score strong').first).to_have_text('8.2/10')
    expect(page.locator('.msc-ranked-blurb strong')).to_have_text('new local blurb')
    reader.reload()
    expect(reader.locator('.msc-ranked-blurb strong')).to_have_text('carefully paced')
    page.fill('input[name=service]', 'Netflix')
    expect(page.locator('#msc-listical-confirm button')).to_be_disabled()
    page.get_by_role('button', name='Preview list').click()
    expect(page.locator('.msc-ranked-entry')).to_have_count(1)
    print('PASS Both catalog editors, local blurb, fixed published copy, service filters and stale previews.')

    title = 'Editors’ picks ' + fixture['genre']
    page.fill('input[name=headline]', title)
    page.get_by_role('button', name='Generate feature draft').click()
    page.wait_for_url('**/wp-admin/post.php?post=**', wait_until='domcontentloaded')
    page.wait_for_function("window.wp?.data?.select('core/editor')?.getCurrentPostType() === 'msc_auto_listical'")
    assert page.evaluate("wp.data.select('core/editor').getEditedPostAttribute('status')") == 'draft'
    assert page.evaluate("wp.data.select('core/editor').getEditedPostAttribute('title')") == title
    draft_id = page.evaluate("wp.data.select('core/editor').getCurrentPostId()")
    expect(page.locator('#msc-listical-entries .msc-ranked-entry')).to_have_count(1)
    page.evaluate("""async () => {
        const {data, blocks} = wp;
        data.dispatch('core/block-editor').resetBlocks([
            blocks.createBlock('core/paragraph', {content: 'Our editorial introduction.'})
        ]);
        await data.dispatch('core/editor').savePost();
    }""")
    page.reload(wait_until='domcontentloaded')
    page.wait_for_function("window.wp?.data?.select('core/editor')?.getEditedPostContent()?.includes('Our editorial introduction.')")
    expect(page.locator('#msc-listical-entries .msc-ranked-entry')).to_have_count(1)
    page.goto(site + 'wp-admin/edit.php?post_type=msc_auto_listical')
    row = page.locator(f'#the-list > tr#post-{draft_id}')
    expect(row.locator('.row-title')).to_have_text(title)
    row.get_by_role('link', name='Preview a refresh').click()
    expect(page.locator('input[name=service]')).to_have_value('Netflix')
    expect(page.locator('select[name=source]')).to_have_value('imdb')
    page.get_by_role('button', name='Preview list').click()
    page.get_by_role('button', name='Replace ranking').click()
    page.wait_for_url('**/wp-admin/post.php?post=**', wait_until='domcontentloaded')
    page.wait_for_function("window.wp?.data?.select('core/editor')?.getEditedPostContent()?.includes('Our editorial introduction.')")
    page.goto(site + 'wp-admin/edit.php?' + urlencode({'s': title}))
    expect(page.locator(f'#the-list > tr#post-{draft_id}')).to_have_count(0)
    assert not errors, errors
    print('PASS Confirmed draft, Gutenberg editor, saved filters, and separation from ordinary posts.')
    browser.close()
