"""Exercise publication history in the post editor on a disposable seven-site installation."""
import json
import os
import re
import sys
from pathlib import Path
from urllib.parse import urlencode, urlsplit

from playwright.sync_api import TimeoutError, expect, sync_playwright

root = Path(__file__).resolve().parents[2]
config = dict(s.split('=', 1) for s in (root / '.env').read_text().splitlines() if '=' in s and not s.startswith('#'))
base = os.getenv('WORDPRESS_URL', config['WORDPRESS_URL']).rstrip('/')
if os.getenv('MSC_DISPOSABLE_TESTS') != '1' or urlsplit(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use a disposable local network.')
data = json.loads(next(s[8:] for s in Path(sys.argv[1]).read_text().splitlines() if s.startswith('HISTORY=')))
errors = []


def edit_link(site, post):
    return f'{base}{site}wp-admin/post.php?post={post}&action=edit'


def open_panel():
    page.wait_for_function("window.wp?.plugins?.getPlugin('msc-publication-history')")
    page.wait_for_function("window.wp?.data?.select('core/editor')?.getCurrentPostId()")
    dialog = page.get_by_role('dialog', name=re.compile('Welcome'))
    settings = page.get_by_role('button', name='Settings', exact=True)
    try:
        dialog.wait_for(timeout=1800)
        dialog.get_by_role('button', name='Close', exact=True).click()
    except TimeoutError:
        pass
    expect(settings).to_be_attached(timeout=15000)
    if settings.get_attribute('aria-pressed') == 'false':
        settings.click()
    panel = page.get_by_role('button', name='Publication History', exact=True)
    expect(panel).to_be_visible(timeout=15000)
    if panel.get_attribute('aria-expanded') != 'true':
        panel.click()
    expect(events.first).to_be_visible(timeout=15000)


def save(changes):
    page.evaluate("""async changes => {
        const editor = wp.data.dispatch('core/editor');
        editor.editPost(changes);
        await editor.savePost();
    }""", changes)
    page.wait_for_function("!wp.data.select('core/editor').isSavingPost() && wp.data.select('core/editor').didPostSaveRequestSucceed()")


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('MSC_BROWSER_EXECUTABLE'))
    page = browser.new_page(viewport={'width': 1440, 'height': 980})
    page.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
    page.on('pageerror', lambda error: errors.append(str(error)))
    editor = edit_link('/site-a/', data['article'])
    page.goto(base + '/wp-login.php?' + urlencode({'redirect_to': editor}))
    page.fill('#user_login', config['WORDPRESS_ADMIN_USER'])
    page.fill('#user_pass', config['WORDPRESS_ADMIN_PASSWORD'])
    page.click('#wp-submit')
    page.wait_for_url(editor, wait_until='domcontentloaded', timeout=60000)
    events = page.locator('.msc-history-event')
    open_panel()
    expect(events).to_have_count(1)
    expect(events.first).to_contain_text(data['actor'])
    expect(events.first.locator('time')).to_have_attribute('datetime', re.compile('T.*[+]00:00'))
    save({'title': 'A new headline'})
    expect(events.locator('strong')).to_have_text(['Draft updated', 'Draft created'])
    save({'status': 'publish'})
    expect(events.first.locator('strong')).to_have_text('Published')
    save({'title': 'The published update'})
    expected = ['Updated', 'Published', 'Draft updated', 'Draft created']
    expect(events.locator('strong')).to_have_text(expected)
    page.reload()
    open_panel()
    expect(events.locator('strong')).to_have_text(expected)
    assert events.first.evaluate('node => node.scrollWidth <= node.clientWidth')
    print('PASS One entry per Gutenberg save, immediate refresh, actor, time, publication and persistence.')
    page.goto(edit_link('/site-a/', data['archive']))
    open_panel()
    expect(events).to_have_count(10)
    page.get_by_role('button', name='Show older changes').click()
    expect(events).to_have_count(14)
    expect(events.last).to_contain_text('Hana Reed')
    expect(events.last).to_contain_text('Draft created')
    print('PASS Older changes with multiple editors.')
    page.set_viewport_size({'width': 390, 'height': 844})
    page.reload()
    open_panel()
    expect(events).to_have_count(10)
    assert events.first.evaluate('node => node.scrollWidth <= node.clientWidth')
    page.set_viewport_size({'width': 1440, 'height': 980})
    print('PASS History fits the mobile editor.')
    for site, post in data['sites'].items():
        if site == '/site-a/':
            continue
        assert page.goto(edit_link(site, post), wait_until='domcontentloaded', timeout=60000).ok
        open_panel()
        expect(events.locator('strong')).to_have_text(['Draft created'])
        print('PASS Publication History on ' + site)
    assert not errors, errors
    browser.close()
