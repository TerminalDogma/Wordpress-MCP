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
        await page.get_by_label('Add a published coverage timeline').fill('Alex Cho')
        await page.get_by_role('button', name='Alex Cho’s Baking School', exact=True).click()
        sections = page.locator('#msc-home-sections')
        coverage = sections.locator('li').filter(has_text='Coverage: Alex Cho’s Baking School')
        weekly = sections.locator('li').filter(has_text='What’s On This Week')
        await coverage.locator('[data-msc-drag]').drag_to(weekly, target_position={'x': 25, 'y': 4})
        order = await sections.locator('[name="msc_home_order[]"]').evaluate_all('inputs => inputs.map(input => input.value)')
        assert order[0] == 'trending' and order[1].startswith('coverage:') and order[2] == 'weekly', order
        await coverage.get_by_role('button', name='Move down', exact=True).press('Enter')
        await coverage.get_by_role('button', name='Move up', exact=True).press('Enter')
        await coverage.get_by_label('Beside previous section').check()
        await save_and_view_layout()
        await expect(page.locator('main > .csd-home-row[data-columns="2"] > .csd-home-panel')).to_have_count(2)
        await page.goto(fixture['layout'])
        await weekly.get_by_label('Beside previous section').check()
        await save_and_view_layout()
        await expect(page.locator('main > .csd-home-row[data-columns="3"] > .csd-home-panel')).to_have_count(3)
        await page.goto(fixture['layout'])
        await sections.locator('li').filter(has_text='Featured').get_by_role('button', name='Remove', exact=True).click()
        await page.get_by_label('Available sections').select_option('featured')
        await page.get_by_role('button', name='Add section', exact=True).click()
        await sections.locator('li').filter(has_text='Latest').get_by_role('button', name='Remove', exact=True).click()
        await sections.locator('li').filter(has_text='Featured').get_by_role('button', name='Move up', exact=True).click()
        await sections.locator('li').filter(has_text='Featured').get_by_label('Beside previous section').check()
        # Join a section with public content to the first three columns.
        await page.get_by_label('Available sections').select_option('latest')
        await page.get_by_role('button', name='Add section', exact=True).click()
        latest = sections.locator('li').filter(has_text='Latest')
        await latest.get_by_role('button', name='Move up', exact=True).click()
        await latest.get_by_role('button', name='Move up', exact=True).click()
        await latest.get_by_label('Beside previous section').check()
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
        assert not errors, errors
        await browser.close()
    print('PASS: Public hub and article embed, add/remove and reorder sections, two through four columns, responsive stacking, timeline controls, and reset.')


asyncio.run(main())
