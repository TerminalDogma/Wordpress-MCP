"""Exercise tag layouts through the dashboard, native editor and public archives."""
import json
import os
import sys
from pathlib import Path
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

root = Path(__file__).resolve().parents[2]
config = dict(line.split('=', 1) for line in (root / '.env').read_text().splitlines()
              if '=' in line and not line.startswith('#'))
base = os.getenv('WORDPRESS_URL', config['WORDPRESS_URL']).rstrip('/')
if os.getenv('MSC_DISPOSABLE_TESTS') != '1' or urlsplit(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use a disposable local network.')
cases = json.loads(Path(sys.argv[1]).read_text().splitlines()[-1])
assert set(cases) == {'/'} | {f'/site-{letter}/' for letter in 'abcdef'}
errors = []


def open_editor():
    admin.wait_for_url('**/wp-admin/post.php?post=*&action=edit*')
    admin.wait_for_function("""() => window.wp?.data?.select('core/editor')?.getCurrentPostId()
        && wp.data.select('core/block-editor').getBlocks().length""")
    return admin.evaluate("""() => { const editor = wp.data.select('core/editor');
        return [editor.getCurrentPostId(), editor.getCurrentPost().status, editor.getEditedPostContent()];
    }""")


def publish(display=None):
    status = admin.evaluate("""async display => {
        const editor = wp.data.dispatch('core/editor');
        if (display) {
            const b = wp.blocks.createBlock;
            wp.data.dispatch('core/block-editor').resetBlocks([
                b('core/columns', {}, [
                    b('core/column', {}, [b('core/paragraph', {content: 'Editors’ picks'})]),
                    b('core/column', {}, [b('msc/hub-articles', {display})])
                ])
            ]);
        }
        editor.editPost({title: 'Festival guide', status: 'publish'});
        await editor.savePost();
        return wp.data.select('core/editor').getCurrentPost().status;
    }""", display)
    assert status == 'publish'


def archive(url):
    assert public.goto(url).ok and public.url == url
    return public.locator('link[rel="canonical"]').evaluate_all('links => links.map(a => a.href)')


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('MSC_BROWSER_EXECUTABLE'))
    admin = browser.new_page()
    public = browser.new_page()
    for tab in (admin, public):
        tab.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
        tab.on('pageerror', lambda error: errors.append(str(error)))
    admin.goto(base + '/wp-login.php')
    admin.fill('#user_login', config['WORDPRESS_ADMIN_USER'])
    admin.fill('#user_pass', config['WORDPRESS_ADMIN_PASSWORD'])
    admin.click('#wp-submit')
    admin.wait_for_url('**/wp-admin/**')

    hub = public.locator('main .msc-tag-hub')
    for index, (path, case) in enumerate(cases.items()):
        dashboard = base + path + 'wp-admin/admin.php?page=msc-hub-pages'
        assert admin.goto(dashboard).ok
        expect(admin.locator('#adminmenu a.current', has_text='Hub Pages')).to_be_visible()
        admin.fill('#msc-hub-search', case['slug'])
        admin.get_by_role('button', name='Search tags').click()
        admin.wait_for_url('**&s=*')
        row = admin.locator('.msc-hubs tbody tr').filter(has_text=case['slug'])
        url = row.get_by_role('link', name='View tag').get_attribute('href')
        assert url.startswith(base + path) and url.rstrip('/').endswith('/' + case['slug'])
        canonical = archive(url)
        expect(hub).to_have_count(0)
        original = public.locator('main').inner_text()
        assert 'Festival day 2' in original
        row.get_by_role('button', name='Create Hub Page').click()
        post_id, status, content = open_editor()
        assert status == 'draft' and 'wp:msc/hub-articles' in content
        assert archive(url) == canonical
        expect(hub).to_have_count(0)
        display = ('cards', 'list', 'headlines')[index % 3]
        publish(display)
        for width in (1366, 360):
            public.set_viewport_size({'width': width, 'height': 850})
            assert archive(url) == canonical
            expect(hub.locator('h1')).to_have_text('Festival guide')
            expect(hub.locator('.wp-block-column')).to_have_count(2)
            expect(hub).to_contain_text('Editors’ picks')
            cards = hub.locator('.msc-hub-stories.is-' + display + ' a strong')
            last = 1 if path == '/site-a/' else 0
            expect(cards).to_have_text([f'Festival day {n}' for n in range(case['published'], last, -1)])
            assert public.evaluate('document.documentElement.scrollWidth <= innerWidth')
        if path == '/site-a/':
            assert public.request.get(base + path + f'wp-json/wp/v2/msc_tag_hub/{post_id}').status == 403
            feed = public.request.get(case['feed']).text()
            assert '<rss' in feed and 'Festival day' in feed and 'Editors’ picks' not in feed
            hub.locator('a.next').click()
            expect(hub).to_have_count(0)
            expect(public.locator('main')).to_contain_text('Festival day 1')
        assert admin.goto(dashboard + '&custom=1&s=' + case['slug']).ok
        expect(row.locator('.msc-hub-state')).to_have_text('Live')
        row.get_by_role('button', name='Restore tag layout').click()
        expect(row.locator('.msc-hub-state')).to_have_text('Draft')
        assert archive(url) == canonical
        expect(hub).to_have_count(0)
        assert public.locator('main').inner_text() == original
        if path == '/site-a/':
            row.get_by_role('link', name='Edit layout').click()
            saved_id, status, content = open_editor()
            assert saved_id == post_id and status == 'draft' and 'wp:columns' in content
            publish()
            archive(url)
            expect(hub.locator('.wp-block-column')).to_have_count(2)
        print('PASS', path, display, 'draft, publish, native tag restoration')
    browser.close()
    assert not errors, errors
