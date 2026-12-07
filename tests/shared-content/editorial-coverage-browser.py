"""Real-browser checks for moving, hiding and resetting a homepage coverage module."""
import asyncio
import json
import os
import sys
from pathlib import Path
from urllib.parse import urlparse

from playwright.async_api import async_playwright, expect

if os.environ.get('MSC_DISPOSABLE_TESTS') != '1':
    raise SystemExit('Run this browser test only on a disposable network.')
records = Path(sys.argv[1]).read_text().splitlines()
fixture = json.loads(next(row.removeprefix('EDITORIAL_BROWSER_JSON:') for row in records if row.startswith('EDITORIAL_BROWSER_JSON:')))
if any(urlparse(url).hostname not in ('localhost', '127.0.0.1') for url in fixture.values()):
    raise SystemExit('Browser tests require a local network.')
root = Path(__file__).resolve().parents[2]
config = dict(line.split('=', 1) for line in (root / '.env').read_text().splitlines() if '=' in line and not line.startswith('#'))


async def main():
    async with async_playwright() as playwright:
        options = {'headless': True, 'args': ['--no-sandbox']}
        if os.environ.get('MSC_BROWSER_EXECUTABLE'):
            options['executable_path'] = os.environ['MSC_BROWSER_EXECUTABLE']
        browser = await playwright.chromium.launch(**options)
        page = await browser.new_page(viewport={'width': 1440, 'height': 900})
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        await page.goto(fixture['home'])
        await expect(page.locator('#get-the-tea .msc-coverage--tea')).to_have_count(1)
        await page.goto(fixture['hub'])
        await expect(page.locator('.msc-coverage--full li')).to_have_count(5)
        await page.goto(fixture['article'])
        await expect(page.locator('.msc-coverage--embed li')).to_have_count(4)

        await page.goto(config['WORDPRESS_URL'].rstrip('/') + '/wp-login.php')
        await page.fill('#user_login', config['WORDPRESS_ADMIN_USER'])
        await page.fill('#user_pass', config['WORDPRESS_ADMIN_PASSWORD'])
        await page.click('#wp-submit')
        await page.wait_for_url('**/wp-admin/**')
        await page.goto(fixture['layout'])
        async def save_and_view_layout():
            await page.get_by_role('button', name='Save homepage layout', exact=True).click()
            await page.wait_for_url('**layout=saved')
            await page.goto(fixture['home'])

        await page.locator('#msc-tea-spotlight').get_by_role('button', name='Remove', exact=True).click()
        first_row = page.get_by_role('region', name='Row 1', exact=True)
        await first_row.get_by_role('button', name='2 columns', exact=True).click()
        await first_row.get_by_role('button', name='Add section to row 1, column 2').click()
        chooser = page.get_by_role('dialog')
        await chooser.get_by_label('Find a published coverage timeline').fill('Alex Cho')
        await chooser.get_by_role('button', name='Alex Cho’s Baking School', exact=True).click()
        await save_and_view_layout()
        await expect(page.locator('main > .csd-home-row[data-columns="2"] > .csd-home-panel')).to_have_count(2)

        await page.goto(fixture['layout'])
        await first_row.get_by_role('button', name='3 columns', exact=True).click()
        weekly = page.locator('.msc-home-slot').filter(has_text='What’s On This Week')
        await weekly.locator('[data-home-grip]').drag_to(first_row.locator('[data-column="2"]'))
        await save_and_view_layout()
        await expect(page.locator('main > .csd-home-row[data-columns="3"] > .csd-home-panel')).to_have_count(3)

        await page.goto(fixture['layout'])
        await first_row.get_by_role('button', name='4 columns', exact=True).click()
        await page.get_by_role('button', name='Move Latest', exact=True).press('Enter')
        await first_row.get_by_role('button', name='Move here in row 1, column 4').press('Enter')
        await expect(first_row.get_by_role('button', name='3 columns', exact=True)).to_be_disabled()
        await page.get_by_role('button', name='Move Latest', exact=True).click()
        await first_row.get_by_role('button', name='Swap here in row 1, column 1').click()
        await expect(first_row.locator('[data-column="0"] .msc-home-card-title')).to_have_text('Latest')
        await page.get_by_role('button', name='Move Latest', exact=True).click()
        await first_row.get_by_role('button', name='Swap here in row 1, column 4').click()
        await page.get_by_role('button', name='Move Trending', exact=True).press('Enter')
        await page.get_by_role('button', name='Cancel move', exact=True).press('Escape')
        await expect(first_row.locator('[data-column="0"] .msc-home-card-title')).to_have_text('Trending')
        featured = page.locator('.msc-home-slot').filter(has_text='Featured')
        featured_row = page.get_by_role('region', name='Row 3', exact=True)
        await featured.get_by_role('button', name='Remove Featured', exact=True).click()
        await featured_row.get_by_role('button', name='Add section to row 3, column 1').click()
        await chooser.get_by_role('button', name='Featured', exact=True).click()
        await page.get_by_role('button', name='Add row', exact=True).click()
        await page.get_by_role('button', name='Remove row 6', exact=True).click()
        await save_and_view_layout()
        panel = page.locator('main > .csd-home-row[data-columns="4"] > .csd-home-panel')
        await expect(panel).to_have_count(4)
        await expect(panel.nth(0).locator('.csd-trending')).to_have_count(1)
        await expect(panel.nth(1).locator('.msc-coverage--home')).to_have_count(1)
        await expect(panel.nth(2).locator('.csd-week')).to_have_count(1)
        await expect(panel.nth(3).locator('#latest')).to_have_count(1)
        milestones = page.locator('.msc-coverage--home .msc-coverage-marker')
        await expect(milestones).to_have_count(5)
        for width in (320, 390, 768, 1440):
            await page.set_viewport_size({'width': width, 'height': 900})
            assert await page.evaluate('document.documentElement.scrollWidth <= innerWidth'), width
            positions = await milestones.evaluate_all('nodes => nodes.map(node => node.getBoundingClientRect().top)')
            assert len(set(positions)) == 1, (width, positions)
            positions = await panel.evaluate_all('nodes => nodes.map(node => Math.round(node.getBoundingClientRect().top))')
            assert len(set(positions)) == {320: 4, 390: 4, 768: 2, 1440: 1}[width], (width, positions)
        await page.set_viewport_size({'width': 390, 'height': 900})
        rail = page.locator('.msc-coverage--home [data-coverage-rail]')
        earlier = page.get_by_role('button', name='Show earlier updates')
        newer = page.get_by_role('button', name='Show newer updates')
        await expect(earlier).to_be_visible()
        await expect(newer).to_have_attribute('aria-disabled', 'true')
        await earlier.press('Enter')
        await expect(newer).to_have_attribute('aria-disabled', 'false')
        assert await rail.evaluate('element => element.scrollLeft > 0')

        await page.goto(fixture['layout'])
        await page.get_by_role('button', name='Restore original layout', exact=True).click()
        await page.wait_for_url('**layout=reset')
        await page.goto(fixture['home'])
        await expect(page.locator('main > .msc-coverage--home')).to_have_count(0)
        await expect(page.locator('main > .csd-trending + .csd-week')).to_have_count(1)
        await page.goto(fixture['layout'])
        await page.get_by_role('button', name='Add row', exact=True).click()
        await page.get_by_role('button', name='Add section to row 6, column 1').click()
        await expect(chooser.get_by_role('heading', name='Optional sections')).to_be_visible()
        await chooser.get_by_role('button', name='Interviews', exact=True).click()
        await save_and_view_layout()
        interviews = page.locator('[data-home-module="interviews"]')
        await expect(interviews.get_by_role('link', name='Homepage interview fixture')).to_be_visible()
        await expect(interviews.get_by_text('Private homepage interview fixture')).to_have_count(0)
        await page.goto(fixture['layout'])
        await page.get_by_role('button', name='Restore original layout', exact=True).click()
        await page.wait_for_url('**layout=reset')
        assert not errors, errors
        await browser.close()
    print('PASS: Public hub and article embed, add/remove and reorder sections, two through four columns, responsive stacking, timeline controls, optional modules, and reset.')


asyncio.run(main())
