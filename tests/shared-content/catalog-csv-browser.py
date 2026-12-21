"""Use a local, disposable network to exercise the complete WordPress upload flow."""
import csv
import os
import re
from pathlib import Path
from urllib.parse import urlencode, urlsplit
from uuid import uuid4

from playwright.sync_api import expect, sync_playwright

root = Path(__file__).resolve().parents[2]
config = dict(s.split('=', 1) for s in (root / '.env').read_text().splitlines() if '=' in s and not s.startswith('#'))
base = os.getenv('WORDPRESS_URL', config['WORDPRESS_URL']).rstrip('/')
if os.getenv('MSC_DISPOSABLE_TESTS') != '1' or urlsplit(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Use a disposable local network.')
site = base + '/site-a/'
route = 'wp-admin/admin.php?page=msc-catalog-csv'
tag = uuid4().hex[:8]
errors = []


def upload(text, mode='create'):
    page.goto(site + route)
    page.locator('[name=catalog_csv]').set_input_files({
        'name': 'catalog.csv', 'mimeType': 'text/csv', 'buffer': text.encode('utf-8-sig')
    })
    page.locator(f'input[name=mode][value={mode}]').check()
    page.get_by_role('button', name='Preview import').click()
    page.wait_for_load_state('domcontentloaded')


with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.getenv('MSC_BROWSER_EXECUTABLE'))
    page = browser.new_page(viewport={'width': 1440, 'height': 980})
    page.route('**/*', lambda r: r.continue_() if r.request.url.startswith(base + '/') else r.abort())
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(base + '/wp-login.php?' + urlencode({'redirect_to': site + route}))
    page.fill('#user_login', config['WORDPRESS_ADMIN_USER'])
    page.fill('#user_pass', config['WORDPRESS_ADMIN_PASSWORD'])
    page.click('#wp-submit')
    page.wait_for_url(site + route, wait_until='domcontentloaded', timeout=60000)
    expect(page.get_by_role('heading', name='Catalog CSV import', exact=True)).to_be_visible()
    expect(page.locator('#adminmenu').get_by_text('CSV Import', exact=True)).to_be_attached()
    for key, kind in zip('abcdef', ['msc_movie', 'msc_comic_issue', 'msc_game', 'msc_game', 'msc_dog_breed', 'msc_show']):
        assert page.goto(base + '/site-' + key + '/' + route).ok
        page.select_option('select[name=catalog]', kind)
        with page.expect_download() as download:
            page.get_by_role('button', name='Download template').click()
        with download.value.path().open(encoding='utf-8-sig') as f:
            columns = next(csv.reader(f))
            assert {'type', 'key', 'record_id', 'title'} <= set(columns)
            assert len(columns) == len(set(columns))
            if kind in ('msc_movie', 'msc_show', 'msc_game'):
                assert {'listical_blurb', 'poster', 'metacritic_score'} <= set(columns)
    print('PASS Site-specific templates across all six catalog sites.')
    page.goto(site + route)
    for width in (390, 1440):
        page.set_viewport_size({'width': width, 'height': 960})
        if os.getenv('CSV_CAPTURE'):
            page.screenshot(path=f"{os.environ['CSV_CAPTURE']}/csv-{width}.png")
        assert page.evaluate("document.documentElement.scrollWidth<=innerWidth+1")
    upload('type,title,release_date\nmovie,Bad date,2026-02-31\n')
    expect(page.locator('.msc-csv .notice-error')).to_contain_text('Row 2')
    expect(page.locator('#msc-csv-confirm')).to_have_count(0)
    upload(f'type,key,title,actors,blurb,genres,imdb_score\nmovie,m,Film {tag},@a,"Two, words\nin a second line",Action|Drama,7.1\nperson,a,Actor {tag},,,,\n')
    expect(page.locator('.msc-csv-row')).to_have_count(2)
    page.locator('.msc-csv-row summary').first.click()
    expect(page.locator('.msc-csv-row').first).to_contain_text('Two, words')
    page.get_by_role('button', name='Confirm import').click()
    expect(page.locator('.msc-csv tbody tr')).to_have_count(2)
    row = page.locator('.msc-csv tbody tr').first
    expect(row).to_contain_text('Draft created')
    record = re.search(r'#(\d+)', row.inner_text()).group(1)
    upload(f'type,record_id,blurb,imdb_score\nmovie,{record},Replacement text,2.1\n', 'update')
    page.locator('.msc-csv-row summary').first.click()
    expect(page.locator('.msc-csv-row')).to_contain_text('Two, words')
    expect(page.locator('.msc-csv-row')).to_contain_text('Replacement text')
    page.get_by_role('button', name='Confirm import').click()
    expect(page.locator('.msc-csv tbody tr')).to_contain_text('Updated')
    expect(page.locator('.msc-csv tbody tr')).to_contain_text('#' + record)
    page.locator('.msc-csv tbody tr a').click()
    expect(page.get_by_text('Global revision history and recovery', exact=True)).to_be_attached()
    with page.expect_download() as download:
        page.get_by_role('link', name='Download update CSV').click()
    with download.value.path().open(encoding='utf-8-sig') as f:
        template = next(csv.DictReader(f))
        assert template['record_id'] == record and template['type'] == 'movie' and template['title'] == ''
    assert not errors, errors
    print('PASS CSV validation, preview, linked drafts, update by shared ID, revision recovery and mobile layout.')
    browser.close()
