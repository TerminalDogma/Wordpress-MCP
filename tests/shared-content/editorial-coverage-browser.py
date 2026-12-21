"""Real-browser checks for moving, hiding and resetting a homepage coverage module."""
import asyncio
import json
import os
import re
import sys
from pathlib import Path
from urllib.parse import urlencode, urlparse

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
        context = await browser.new_context(viewport={'width': 1440, 'height': 900})
        page = await context.new_page()
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))

        async def assert_widescreen_frames(frames, count):
            await expect(frames).to_have_count(count)
            sizes = await frames.evaluate_all('nodes => nodes.map(node => [node.offsetWidth, node.offsetHeight])')
            assert all(height > 0 and abs(height - width * 9 / 16) <= 1 for width, height in sizes), sizes

        await page.goto(fixture['home'])
        tea = page.locator('#get-the-tea')
        tea_headlines = tea.locator('h3')
        lead_headline = 'Nicole Kidman’s Dramatic Divorce!'
        queen_headline = 'Britain Prepares for the Queen’s Funeral'
        await expect(tea.get_by_role('heading', name='Get the Tea')).to_be_visible()
        await expect(tea_headlines).to_have_count(6)
        await expect(tea_headlines.nth(0)).to_have_text(lead_headline)
        cards = tea.locator('.csd-tea-card > a')
        await expect(cards).to_have_count(6)
        assert await cards.evaluate_all('links => links.every(link => link.textContent.trim() === link.querySelector("h3").textContent.trim())')
        await expect(cards.first.locator('img')).to_have_attribute('src', re.compile('coverage-nicole-kidman-portrait'))
        await expect(tea.locator('.msc-coverage')).to_have_count(0)
        await expect(page.locator('head link[id="msc-editorial-coverage-css"]')).to_have_count(0)
        for width in (320, 390, 768, 1440):
            await page.set_viewport_size({'width': width, 'height': 900})
            await assert_widescreen_frames(tea.locator('.csd-tea-art'), 6)
            dimensions = await cards.evaluate_all('''links => links.map(link => {
                const art = link.querySelector('.csd-tea-art').getBoundingClientRect();
                const title = link.querySelector('h3').getBoundingClientRect();
                return [art.width, title.top >= art.bottom - 1 || title.left >= art.right - 1];
            })''')
            assert max(size for size, _ in dimensions) <= 190, (width, dimensions)
            assert max(size for size, _ in dimensions) - min(size for size, _ in dimensions) <= 1, (width, dimensions)
            assert all(separated for _, separated in dimensions), (width, dimensions)
        await tea.get_by_role('link', name=queen_headline, exact=False).click()
        await page.wait_for_url(fixture['royal'])
        await expect(page.locator('#coverage-latest').get_by_role('link', name='What to Know About the Queen’s Funeral and Burial')).to_be_visible()
        await page.goto(fixture['hub'])
        await expect(page.locator('.msc-hub-hero img')).to_have_count(1)
        hub_images = page.locator('.msc-hub-hero-art, .msc-hub-story-art')
        count = await hub_images.count()
        assert 2 <= count <= 3
        for width in (390, 768, 1440):
            await page.set_viewport_size({'width': width, 'height': 900})
            await assert_widescreen_frames(hub_images, count)
        await expect(page.locator('#coverage-latest').get_by_role('link', name='What Is Confirmed in Nicole Kidman’s Divorce Filing?')).to_be_visible()
        await expect(page.get_by_role('heading', name='Where things stand')).to_be_visible()
        await page.locator('#msc-source-footer summary').click()
        await expect(page.locator('#msc-source-footer').get_by_role('link', name='Associated Press · Divorce filing')).to_have_count(1)
        await expect(page.locator('.msc-coverage--full li')).to_have_count(4)
        await expect(page.locator('#more-coverage .msc-coverage-hub-list li')).to_have_count(4)
        await page.goto(fixture['article'])
        await expect(page.locator('.news-article > h1 + .article-byline ~ img.article-art + .prose')).to_have_count(1)
        await assert_widescreen_frames(page.locator('.news-article > img.article-art'), 1)
        await expect(page.locator('.msc-coverage--embed li')).to_have_count(3)
        await expect(page.locator('head link[id="msc-editorial-coverage-css"]')).to_have_count(1)
        await page.locator('#msc-source-footer summary').click()
        await expect(page.locator('#msc-source-footer').get_by_role('link', name='Associated Press · Divorce filing')).to_have_count(1)

        login_query = urlencode({'redirect_to': fixture['layout']})
        await page.goto(config['WORDPRESS_URL'].rstrip('/') + '/wp-login.php?' + login_query)
        await page.fill('#user_login', config['WORDPRESS_ADMIN_USER'])
        await page.fill('#user_pass', config['WORDPRESS_ADMIN_PASSWORD'])
        await page.click('#wp-submit')
        await page.wait_for_url(fixture['layout'], wait_until='domcontentloaded')

        await page.goto(fixture['tea'])
        await expect(page.get_by_role('heading', name='Coverage hub positions')).to_be_visible()
        await page.get_by_role('button', name='Remove coverage hub from position 2').click()
        await page.get_by_role('button', name='Position 2: Add coverage hub').click()
        await page.get_by_label('Search published coverage hubs').fill('Queen Elizabeth II')
        await page.get_by_role('button', name=queen_headline, exact=True).click()
        await page.get_by_role('button', name='Move for position 2').click()
        await page.get_by_role('button', name='Move coverage hub to position 1').click()
        await page.get_by_label('Homepage section heading').fill('Stories We’re Following')
        await page.get_by_role('button', name='Save Changes').click()
        await page.wait_for_url('**updated=1')
        await page.goto(fixture['home'])
        await expect(tea.get_by_role('heading', name='Stories We’re Following')).to_be_visible()
        await expect(tea_headlines.nth(0)).to_have_text(queen_headline)
        await expect(tea_headlines.nth(1)).to_have_text(lead_headline)
        await page.goto(fixture['layout'])

        async def save_and_view_layout():
            await page.get_by_role('button', name='Save homepage layout', exact=True).click()
            await page.wait_for_url('**layout=saved')
            await page.goto(fixture['home'])

        await expect(page.get_by_role('heading', name='Get the Tea spotlight')).to_have_count(0)
        first_row = page.get_by_role('region', name='Row 1', exact=True)
        await first_row.get_by_role('button', name='2 columns', exact=True).click()
        await first_row.get_by_role('button', name='Add section to row 1, column 2').click()
        chooser = page.get_by_role('dialog')
        await chooser.get_by_label('Find a published coverage timeline').fill('Nicole Kidman')
        await chooser.get_by_role('button', name='Nicole Kidman and Keith Urban’s Divorce', exact=True).click()
        await first_row.get_by_label('Desktop widths').select_option('75 / 25')
        await expect(first_row.locator('[data-home-width-badge]')).to_have_text(['75%', '25%'])
        await save_and_view_layout()
        two_columns = page.locator('main > .csd-home-row[data-columns="2"] > .csd-home-panel')
        await expect(two_columns).to_have_count(2)
        sizes = await two_columns.evaluate_all('nodes => nodes.map(node => node.getBoundingClientRect().width)')
        assert abs(sizes[0] / sum(sizes) - 0.75) < 0.01, sizes

        await page.goto(fixture['layout'])
        await expect(first_row.get_by_label('Desktop widths')).to_have_value('75 / 25')
        await first_row.get_by_role('button', name='3 columns', exact=True).click()
        weekly = page.locator('.msc-home-slot').filter(has_text='What’s On This Week')
        await weekly.locator('[data-home-grip]').drag_to(first_row.locator('[data-column="2"]'))
        await first_row.get_by_label('Desktop widths').select_option('custom')
        await first_row.get_by_label('Column 1 width (%)', exact=True).fill('48')
        await expect(page.get_by_role('button', name='Save homepage layout')).to_be_disabled()
        await first_row.get_by_label('Column 2 width (%)', exact=True).fill('30')
        await first_row.get_by_label('Column 3 width (%)', exact=True).fill('22')
        await save_and_view_layout()
        three_columns = page.locator('main > .csd-home-row[data-columns="3"] > .csd-home-panel')
        await expect(three_columns).to_have_count(3)
        sizes = await three_columns.evaluate_all('nodes => nodes.map(node => node.getBoundingClientRect().width)')
        assert all(abs(size / sum(sizes) - expected) < 0.01 for size, expected in zip(sizes, (0.48, 0.30, 0.22))), sizes

        await page.goto(fixture['layout'])
        await expect(first_row.get_by_label('Column 1 width (%)', exact=True)).to_have_value('48')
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
        await first_row.get_by_label('Desktop widths').select_option('20 / 40 / 20 / 20')
        await first_row.get_by_role('button', name='Move row 1 down').click()
        moved_row = page.get_by_role('region', name='Row 2', exact=True)
        await expect(moved_row.get_by_label('Desktop widths')).to_have_value('20 / 40 / 20 / 20')
        await moved_row.get_by_role('button', name='Move row 2 up').click()
        await save_and_view_layout()
        panel = page.locator('main > .csd-home-row[data-columns="4"] > .csd-home-panel')
        await expect(panel).to_have_count(4)
        await expect(panel.nth(0).locator('.csd-trending')).to_have_count(1)
        await expect(panel.nth(1).locator('.msc-coverage--home')).to_have_count(1)
        await expect(panel.nth(2).locator('.csd-week')).to_have_count(1)
        await expect(panel.nth(3).locator('#latest')).to_have_count(1)
        sizes = await panel.evaluate_all('nodes => nodes.map(node => node.getBoundingClientRect().width)')
        assert abs(sizes[1] / sum(sizes) - 0.4) < 0.01, sizes
        milestones = page.locator('.msc-coverage--home .msc-coverage-marker')
        await expect(milestones).to_have_count(4)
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
        await page.get_by_role('button', name='Remove Get the Tea', exact=True).click()
        await save_and_view_layout()
        await expect(tea).to_have_count(0)
        await expect(panel.nth(1).locator('.msc-coverage--home')).to_have_count(1)
        await page.goto(fixture['layout'])
        await page.get_by_role('button', name='Restore original layout', exact=True).click()
        await page.wait_for_url('**layout=reset')
        await page.goto(fixture['home'])
        await expect(page.locator('main > .msc-coverage--home')).to_have_count(0)
        await expect(page.locator('main > .csd-trending + .csd-week')).to_have_count(1)
        await expect(tea_headlines).to_have_count(6)
        await expect(tea_headlines.nth(0)).to_have_text(queen_headline)
        await expect(page.locator('link[id="msc-editorial-coverage-css"]')).to_have_count(0)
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
        stale_tab = await context.new_page()
        await stale_tab.goto(fixture['layout'])
        await page.get_by_role('button', name='Restore original layout', exact=True).click()
        await page.wait_for_url('**layout=reset')
        await stale_tab.get_by_role('button', name='Save homepage layout', exact=True).click()
        await stale_tab.wait_for_url('**layout=conflict')
        await stale_tab.close()
        await page.goto(fixture['home'])
        await expect(page.locator('[data-home-module="interviews"]')).to_have_count(0)
        assert not errors, errors
        await browser.close()
    print('PASS: Separate Get the Tea and timeline sections, public hub and article embed, independent removal, layout controls, responsive stacking, optional modules, and reset.')


asyncio.run(main())
