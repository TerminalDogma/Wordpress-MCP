"""Verify the Affiliate Items library, post blocks, ordered guide and shortcode in WordPress."""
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
base = os.environ.get('WORDPRESS_URL', config['WORDPRESS_URL']).rstrip('/')
if urlparse(base).hostname not in ('localhost', '127.0.0.1'):
    raise SystemExit('Local installation required.')
fixture = json.loads(re.search(r'^AFFILIATE_FIXTURE=(.+)$', Path(sys.argv[1]).read_text(), re.MULTILINE)[1])

speaker_title = fixture['speaker_title']
review_title = fixture['review_title']

def local_only(route):
    if urlparse(route.request.url).hostname in ('localhost', '127.0.0.1'):
        route.continue_()
    else:
        route.abort()

def check_footer(page, mixed=False):
    expect(page.locator('.msc-shopping-disclosure')).to_have_count(1)
    footer = page.locator('.prose > .msc-shopping-disclosure:last-child')
    expect(footer).to_be_visible()
    assert footer.inner_text().count('Amazon Associate') == 1
    assert footer.inner_text().count('commission') == int(mixed)


def check_card_layout(card):
    pick = card.locator('.msc-shopping-header > .msc-shopping-pick')
    expect(pick).to_have_text('Best for travel')
    expect(card.get_by_text('Headphones & earbuds', exact=True)).to_have_count(0)
    review = card.locator('.msc-shopping-media > .msc-shopping-review')
    expect(review).to_have_attribute('data-award', 'bronze')
    expect(review.locator('.msc-shopping-medal')).to_have_text(re.compile('bronze', re.I))
    # A responsive header can move the entire card between separate browser calls.
    # Compare every position in the same frame, including inside the editor iframe.
    layout = card.evaluate("""async card => {
        await document.fonts.ready;
        await new Promise(requestAnimationFrame);
        const label = card.querySelector('.msc-shopping-pick');
        const box = label.getBoundingClientRect();
        const title = card.querySelector('.msc-shopping-title').getBoundingClientRect();
        const photo = card.querySelector('.msc-shopping-image').getBoundingClientRect();
        const review = card.querySelector('.msc-shopping-review').getBoundingClientRect();
        return {
            font: parseFloat(getComputedStyle(label).fontSize),
            inset: box.left - card.getBoundingClientRect().left,
            titleGap: title.top - box.bottom,
            reviewGap: review.top - photo.bottom,
            reviewOffset: review.left - photo.left,
        };
    }""")
    assert layout['font'] >= 24 and 0 < layout['inset'] < 40, layout
    assert layout['titleGap'] >= 0, layout
    assert layout['reviewGap'] >= 0 and abs(layout['reviewOffset']) < 1, layout


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.environ.get('MSC_BROWSER_EXECUTABLE'), args=['--no-sandbox'])
    visitor = browser.new_page(viewport={'width': 390, 'height': 850})
    visitor.route('**/*', local_only)
    assert '/post/' in fixture['list_url']
    archive_url = base + '/site-a/post/'
    for slug in ('affiliate-posts', 'item-lists'):
        legacy_url = fixture['list_url'].replace('/post/', f'/{slug}/')
        response = visitor.goto(legacy_url + '?utm_source=legacy')
        assert response.ok and response.request.redirected_from.response().status == 301
        assert visitor.url == fixture['list_url'] + '?utm_source=legacy'
        expect(visitor.get_by_role('link', name='Affiliate Posts', exact=True)).to_have_attribute('href', archive_url)
        response = visitor.goto(f'{base}/site-a/{slug}/')
        assert response.ok and response.request.redirected_from.response().status == 301
        assert visitor.url == archive_url
    visitor.goto(f"{base}/site-a/?post_type=msc_item_list&p={fixture['duplicate_list']}")
    for _ in range(2):
        expect(visitor.locator('.msc-shopping-list')).to_have_count(1)
        repeated_cards = visitor.locator('.msc-shopping-list .msc-shopping-card')
        expect(repeated_cards).to_have_count(2)
        expect(repeated_cards.first.get_by_text('Best for travel')).to_be_visible()
        expect(visitor.get_by_text('The closing paragraph stays below the list.')).to_be_visible()
        check_footer(visitor)
        visitor.reload()

    visitor.goto(f"{base}/site-a/?post_type=msc_item_list&p={fixture['list']}")
    intro = visitor.get_by_text('This is the guide introduction.', exact=True)
    expect(intro).to_be_visible()
    check_footer(visitor)
    cards = visitor.locator('.msc-shopping-list .msc-shopping-card')
    expect(cards).to_have_count(2)
    expect(cards.first.get_by_text('Best for travel')).to_be_visible()
    expect(cards.first).not_to_contain_text('Test Manufacturer')
    # The fixture blocks third-party photos. The fallback keeps the product link usable.
    failed_photo = cards.first.locator('.msc-shopping-image img')
    failed_photo.scroll_into_view_if_needed()
    expect(failed_photo).to_have_attribute('data-unavailable', '')
    expect(failed_photo).to_have_css('opacity', '0')
    expect(cards.first.get_by_role('link', name='View Our test headphones on Amazon')).to_be_visible()
    expect(cards.first.locator('.msc-shopping-tradeoffs')).to_have_count(0)
    expect(cards.first).to_have_attribute('data-profile', 'headphones')
    check_card_layout(cards.first)
    visitor.set_viewport_size({'width': 1280, 'height': 900})
    check_card_layout(cards.first)
    visitor.set_viewport_size({'width': 390, 'height': 850})
    expect(cards.first.locator('.msc-shopping-specs')).to_contain_text('Up to 30 hours')
    review_link = cards.first.get_by_role('link', name=re.compile('Read our review'))
    expect(review_link).to_have_accessible_name(f'8.5/10 Bronze Read our review · {review_title}')
    expect(review_link).to_have_attribute('href', fixture['review_url'])
    expect(review_link).to_contain_text('8.5/10')
    graphs = [json.loads(script) for script in visitor.locator('script[type="application/ld+json"]').all_text_contents()]
    products = [node for graph in graphs for node in graph.get('@graph', []) if node.get('@type') == 'Product']
    assert len(products) == 2
    assert any(product.get('review', {}).get('@id') == fixture['review_url'] + '#product-review' for product in products)
    review_response = visitor.goto(fixture['review_url'])
    assert review_response.ok
    expect(visitor.get_by_role('heading', name=review_title)).to_be_visible()
    expect(visitor.locator('.review-featured-image .item-score-badge strong')).to_have_text('8.5/10')
    expect(visitor.locator('.review-catalog-link, .review-summary')).to_have_count(0)
    graphs = [json.loads(script) for script in visitor.locator('script[type="application/ld+json"]').all_text_contents()]
    reviews = [node for graph in graphs for node in graph.get('@graph', []) if node.get('@type') == 'Review']
    assert len(reviews) == 1 and reviews[0]['reviewRating']['ratingValue'] == 8.5
    visitor.goto(f"{base}/site-a/?post_type=msc_item_list&p={fixture['list']}")
    amazon = cards.first.get_by_role('link', name='Available at Amazon · Our test headphones')
    amazon_url = amazon.get_attribute('href')
    assert 'linkCode=ogi' in amazon_url
    expect(amazon.get_by_alt_text('Amazon')).to_be_visible()
    assert amazon.locator('img').evaluate('image => image.complete && image.naturalWidth > 0')
    card_box = cards.first.bounding_box()
    assert card_box['x'] + card_box['width'] <= 390
    expect(cards.first.get_by_role('link', name='View Our test headphones on Amazon').last).to_have_attribute(
        'href', re.compile(r'tag=fixture-20'))
    visitor.goto(f"{base}/site-a/?p={fixture['story']}")
    expect(visitor.locator('.msc-shopping-guide--embed').get_by_role('heading', name='Our test headphones')).to_be_visible()
    check_footer(visitor)

    visitor.goto(f"{base}/site-a/?p={fixture['matrix']}")
    rows = visitor.locator('.msc-shopping-guide--inline')
    expect(rows).to_have_count(9)
    check_footer(visitor)
    expect(visitor.locator('.msc-shopping-brand')).to_have_count(0)
    expect(rows.first.locator('.msc-shopping-review')).to_have_accessible_name(f'8.5/10 Bronze Read our review · {review_title}')
    graphs = [json.loads(script) for script in visitor.locator('script[type="application/ld+json"]').all_text_contents()]
    assert len([node for graph in graphs for node in graph.get('@graph', []) if node.get('@type') == 'Product']) == 3
    for width in (320, 390, 768, 1440):
        visitor.set_viewport_size({'width': width, 'height': 900})
        assert visitor.evaluate("document.documentElement.scrollWidth <= window.innerWidth")
        sizes = rows.evaluate_all("""rows => rows.map(row => {
            const list = row.querySelector('.msc-shopping-list');
            const cards = [...list.children].map(li => li.getBoundingClientRect());
            const aligned = selector => {
                const positions = [...list.querySelectorAll(selector)].map(el => el.getBoundingClientRect().top);
                return positions.every(y => Math.abs(y - positions[0]) < 1);
            };
            const hint = row.querySelector('.msc-shopping-scroll');
            return {
                count: cards.length,
                titles: aligned('.msc-shopping-title'),
                actions: aligned('.msc-shopping-link'),
                aligned: cards.every((card, i) => !i || (card.left >= cards[i-1].right - 1 && card.top === cards[0].top)),
                overflow: list.scrollWidth > list.clientWidth,
                hint: !!hint?.offsetHeight,
                fits: [...row.querySelectorAll('article')].every(card => card.scrollWidth <= card.clientWidth + 1),
            };
        })""")
        for index, size in enumerate(sizes):
            assert size['count'] == index % 3 + 1 and size['aligned'] and size['fits'], (width, index, size)
            assert size['titles'] and size['actions'], (width, index, size)
            assert size['overflow'] == size['hint'], (width, index, size)
            if width == 1440 or size['count'] == 1:
                assert not size['overflow'], (width, index, size)
    print('PASS: All nine card layouts stay side by side and contain scrolling within narrow rows.')

    page = browser.new_page(viewport={'width': 1440, 'height': 960})
    page.route('**/*', local_only)
    page.goto(base + '/wp-login.php')
    page.locator('#user_login').fill(config['WORDPRESS_ADMIN_USER'])
    page.locator('#user_pass').fill(config['WORDPRESS_ADMIN_PASSWORD'])
    page.locator('#wp-submit').click()
    page.wait_for_url('**/wp-admin/**')
    page.goto(f"{base}/site-a/wp-admin/edit.php?post_type=msc_affiliate_item&s=Test+Manufacturer")
    expect(page.locator(f"#post-{fixture['item']} .row-title")).to_have_text('Our test headphones')
    page.goto(f"{base}/site-a/wp-admin/post.php?post={fixture['item']}&action=edit")
    expect(page.get_by_label('Article shortcode')).to_have_value(f'[affiliate_item id="{fixture["item"]}"]')
    expect(page.locator('.msc-amazon-lookup input[type=search]')).to_have_count(1)
    amazon_row = page.locator('[data-msc-retailers] > [data-msc-amazon-retailer]:first-child')
    amazon_link = amazon_row.locator('[data-msc-amazon-url]')
    expect(amazon_link).to_be_visible()
    expect(amazon_link).to_have_text(amazon_url)
    expect(amazon_link).to_have_attribute('href', amazon_url)
    expect(amazon_row.locator('img')).to_be_visible()
    expect(amazon_row.get_by_role('link', name='Change Amazon link')).to_have_attribute('href', '#msc-amazon-lookup')
    review_search = page.get_by_role('searchbox', name='Find a published review')
    review_search.fill(review_title)
    page.get_by_role('button', name=review_title, exact=True).click()
    expect(page.locator('input[name="msc_affiliate_review"]')).to_have_value(str(fixture['review']))
    product_url = 'https://www.amazon.com/dp/B000HZD168?tag=fixture-20'
    page.get_by_label('Amazon product URL, name, or ASIN').fill(product_url)
    expect(page.get_by_label('Brand')).to_have_value('Test Manufacturer')
    expect(page.get_by_label('Key features')).to_have_value(re.compile('Travel carrying case'))
    expect(page.locator('[data-msc-amazon-status]')).to_contain_text('Review the product details')
    expect(page.get_by_label('Battery life')).to_have_value('Up to 30 hours')
    page.get_by_label('Card type').select_option('display')
    expect(page.get_by_label('Screen size')).to_be_visible()
    expect(page.get_by_label('Battery life')).to_be_hidden()
    page.get_by_label('Card type').select_option('')
    expect(page.get_by_label('Battery life')).to_be_visible()
    expect(page.get_by_alt_text('Product preview')).to_have_attribute('src', re.compile('fixture.jpg'))
    expect(page.locator('#msc-amazon-reference')).to_have_value(product_url)
    expect(amazon_link).to_have_attribute('href', amazon_url)

    blurb = 'A compact pick for travelers who want a comfortable fit.'
    pros = ['Folds flat for packing', 'Cushions are easy to replace']
    cons = ['Carrying case takes up space']
    page.get_by_label('Blurb', exact=True).fill(blurb)
    page.get_by_label('Pros', exact=True).fill('\n\n'.join(pros))
    page.get_by_label('Cons', exact=True).fill('\n'.join(cons))
    page.get_by_role('button', name='Add retailer').click()
    retailer = page.locator('fieldset.msc-retailer')
    tracked = 'https://shop.example/product?ref=article&sku=100%2FAB'
    retailer.get_by_label('Retailer name').fill('Audio Store')
    open_link = retailer.get_by_role('link', name='Open link')
    expect(open_link).to_be_hidden()
    retailer.get_by_label('Affiliate URL').fill(tracked)
    expect(open_link).to_have_attribute('href', tracked)
    retailer.get_by_role('button', name='Choose logo').click()
    picker = page.locator('.media-modal')
    picker.get_by_text('Media Library', exact=True).click()
    picker.locator('li.attachment').first.click()
    picker.get_by_role('button', name='Use this logo').click()
    expect(retailer.locator('img')).to_be_visible()
    logo = retailer.locator('img').get_attribute('src')
    with page.expect_navigation(wait_until='domcontentloaded'):
        page.locator('#publish').click()
    expect(page.get_by_label('Blurb', exact=True)).to_have_value(blurb)
    expect(page.get_by_label('Pros', exact=True)).to_have_value('\n'.join(pros))
    expect(page.get_by_label('Cons', exact=True)).to_have_value('\n'.join(cons))
    expect(retailer.get_by_label('Affiliate URL')).to_have_value(tracked)
    expect(open_link).to_have_attribute('href', tracked)
    expect(retailer.locator('img')).to_have_attribute('src', logo)
    expect(page.locator('[data-msc-retailers] .msc-retailer')).to_have_count(2)
    expect(amazon_link).to_have_attribute('href', amazon_url)

    def check_editorial(card):
        expect(card.locator('.msc-shopping-summary')).to_have_text(blurb)
        expect(card.locator('[data-kind="pros"] li')).to_have_text(pros)
        expect(card.locator('[data-kind="cons"] li')).to_have_text(cons)

    visitor.goto(f"{base}/site-a/?p={fixture['story']}")
    check_editorial(visitor.locator('.msc-shopping-guide--embed .msc-shopping-card'))
    custom = visitor.get_by_role('link', name='Available at Audio Store · Our test headphones')
    expect(custom).to_have_attribute('href', tracked)
    expect(custom).to_have_attribute('rel', 'sponsored nofollow')
    expect(custom.locator('img')).to_have_attribute('src', logo)
    expect(visitor.locator('.msc-shopping-guide--embed .msc-shopping-link')).to_have_count(2)
    check_footer(visitor, mixed=True)

    page.goto(f"{base}/site-a/wp-admin/post.php?post={fixture['list']}&action=edit")
    welcome = page.get_by_role('dialog', name=re.compile('Welcome'))
    try:
        welcome.wait_for(timeout=3000)
        welcome.get_by_role('button', name='Close', exact=True).click()
    except TimeoutError:
        pass
    page.wait_for_function("window.wp?.plugins?.getPlugin('msc-affiliate-list')")
    canvas = page.locator('iframe[name="editor-canvas"]')
    article = page.frame_locator('iframe[name="editor-canvas"]') if canvas.count() else page
    items = article.get_by_role('list', name='Selected list items')
    expect(items.get_by_role('heading', name='Our test headphones')).to_be_visible()
    expect(items.locator('.msc-shopping-card').first).not_to_contain_text('Test Manufacturer')
    check_editorial(items.locator('.msc-shopping-card').first)
    expect(items.locator('.msc-shopping-link img[alt="Audio Store"]')).to_have_count(1)
    check_card_layout(items.locator('.msc-shopping-card').first)
    expect(items.locator('.msc-shopping-review').first).to_contain_text('8.5/10')
    expect(items.locator('.msc-shopping-specs').first).to_contain_text('Up to 30 hours')
    expect(items.locator('.msc-shopping-image img').first).to_have_attribute('src', re.compile('fixture.jpg'))
    items.get_by_role('button', name=f'Remove {speaker_title}', exact=True).click()
    article.get_by_role('combobox', name='Find published affiliate items').fill(speaker_title)
    article.get_by_role('option', name=speaker_title, exact=True).click()
    items.get_by_role('button', name=f'Move up · {speaker_title}', exact=True).click()
    expect(items.get_by_role('listitem').first).to_contain_text(speaker_title)
    with page.expect_response(lambda response: response.request.method in ('POST', 'PUT') and
                              f"/wp/v2/msc_item_list/{fixture['list']}" in response.url) as saved:
        page.get_by_role('button', name='Save', exact=True).click()
    assert saved.value.ok, saved.value.text()
    visitor.goto(f"{base}/site-a/?post_type=msc_item_list&p={fixture['list']}")
    expect(visitor.locator('.msc-shopping-list .msc-shopping-card')).to_have_count(2)
    expect(visitor.locator('.msc-shopping-list .msc-shopping-card').first).to_contain_text(speaker_title)
    check_footer(visitor, mixed=True)
    check_editorial(visitor.locator('.msc-shopping-list .msc-shopping-card').last)
    visitor.reload()
    expect(visitor.locator('.msc-shopping-list .msc-shopping-card')).to_have_count(2)

    page.goto(f"{base}/site-a/wp-admin/post.php?post={fixture['duplicate_list']}&action=edit")
    page.wait_for_function("""() => {
        const editor = window.wp?.data?.select('core/block-editor');
        const countLists = blocks => blocks.reduce((total, block) =>
            total + (block.name === 'msc/affiliate-items') + countLists(block.innerBlocks || []), 0);
        return editor && countLists(editor.getBlocks()) === 1;
    }""")
    canvas = page.locator('iframe[name="editor-canvas"]')
    article = page.frame_locator('iframe[name="editor-canvas"]') if canvas.count() else page
    expect(article.get_by_role('list', name='Selected list items').locator(':scope > li')).to_have_count(2)
    print('PASS: Existing duplicate blocks and saved item IDs produce one ordered list after reload.')

    page.goto(f"{base}/site-a/wp-admin/post.php?post={fixture['article']}&action=edit")
    page.wait_for_function("window.wp?.blocks?.getBlockType('msc/affiliate-items') && wp.data.select('core/block-editor').getBlockCount()")
    article = page.frame_locator('iframe[name="editor-canvas"]') if canvas.count() else page
    blocks = article.locator('.msc-post-affiliates')
    expect(blocks).to_have_count(0)

    def insert_products():
        assert page.evaluate("wp.data.select('core/block-editor').canInsertBlockType('msc/affiliate-items')")
        page.evaluate("""() => {
            const index = wp.data.select('core/block-editor').getBlockCount();
            wp.data.dispatch('core/block-editor').insertBlocks([wp.blocks.createBlock('msc/affiliate-items')], index);
        }""")

    insert_products()
    first = blocks.first
    choices = first.get_by_role('group', name='Published affiliate items')
    travel_case = fixture['third_title']
    choices.get_by_role('button', name=travel_case, exact=True).click()
    expect(first.locator('.msc-shopping-summary')).to_contain_text('A light case')
    first.get_by_role('button', name='Next items').click()
    choices.get_by_role('button', name=speaker_title, exact=True).click()
    first.get_by_role('searchbox').fill('Test Manufacturer')
    choices.get_by_role('button', name='Our test headphones', exact=True).first.click()
    expect(first.locator('.msc-shopping-card')).to_have_count(3)
    first.get_by_role('searchbox').fill('Stand')
    expect(choices.get_by_role('button', name=re.compile('^Stand ')).first).to_be_disabled()
    first.get_by_role('button', name='Move left · Our test headphones', exact=True).click()
    first.get_by_label('Pick label for Our test headphones', exact=True).fill('For flights')
    first.get_by_role('button', name='Compact', exact=True).click()
    expect(first.locator('.msc-shopping-summary')).to_have_count(0)
    first.get_by_role('button', name='Expanded', exact=True).click()
    expect(first.locator('.msc-shopping-specs')).to_contain_text('Up to 30 hours')
    first.get_by_role('button', name='Done', exact=True).click()
    insert_products()
    expect(blocks).to_have_count(2)
    second = blocks.last
    second.get_by_role('button', name=travel_case, exact=True).click()
    second.get_by_role('button', name='Compact', exact=True).click()
    expect(second.locator('.msc-shopping-card')).to_have_count(1)
    with page.expect_response(lambda r: r.request.method in ('POST', 'PUT') and
                              f"/wp/v2/posts/{fixture['article']}" in r.url) as saved:
        page.get_by_role('button', name='Save', exact=True).click()
    assert saved.value.ok, saved.value.text()
    raw = saved.value.json()['content']['raw']
    assert 'For flights' in raw and travel_case not in raw and 'amazon.com' not in raw
    page.reload()
    expect(blocks).to_have_count(2)
    for scope in (article, visitor):
        if scope is visitor:
            visitor.goto(f"{base}/site-a/?p={fixture['article']}")
            check_footer(visitor, mixed=True)
        groups = scope.locator('.msc-shopping-guide--inline')
        expect(groups).to_have_count(2)
        expect(groups.locator('.msc-shopping-disclosure')).to_have_count(0)
        expect(groups.first).to_have_attribute('data-layout', 'expanded')
        expect(groups.first.locator('.msc-shopping-title')).to_have_text([travel_case, 'Our test headphones', speaker_title])
        expect(groups.first).not_to_contain_text('Test Manufacturer')
        expect(groups.first.locator('.msc-shopping-pick')).to_have_text('For flights')
        check_editorial(groups.first.locator('.msc-shopping-card').nth(1))
        expect(groups.last).to_have_attribute('data-layout', 'compact')
        expect(groups.last.locator('.msc-shopping-title')).to_have_text(travel_case)
        expect(groups.last.locator('.msc-shopping-summary, .msc-shopping-tradeoffs')).to_have_count(0)
    print('PASS: Editors can browse, search, order, label and save independent product groups in ordinary posts.')
    page.goto(f"{base}/site-a/wp-admin/post.php?post={fixture['item']}&action=edit")
    retailer.get_by_role('button', name='Remove retailer').click()
    with page.expect_navigation(wait_until='domcontentloaded'):
        page.locator('#publish').click()
    expect(retailer).to_have_count(0)
    expect(amazon_link).to_have_attribute('href', amazon_url)
    visitor.reload()
    check_footer(visitor)
    expect(visitor.locator('.msc-shopping-link img[alt="Audio Store"]')).to_have_count(0)
    expect(visitor.locator('.msc-shopping-link img[alt="Amazon"]').first).to_be_visible()
    print('PASS: Additional retailer logos and tracked links can be selected, saved and removed independently of Amazon.')
    page.goto(f"{base}/site-a/wp-admin/post.php?post={fixture['other']}&action=edit")
    expect(amazon_link).to_have_attribute('href', 'https://www.amazon.com/dp/B09B2SBHQK?tag=fixture-20')
    page.get_by_label('Amazon product URL, name, or ASIN').fill(product_url)
    expect(amazon_link).to_have_attribute('href', amazon_url)
    expect(amazon_link).to_have_text(amazon_url)
    print('PASS: Retailer links show saved and newly imported Amazon URLs and the article has a single final disclosure.')
    browser.close()
