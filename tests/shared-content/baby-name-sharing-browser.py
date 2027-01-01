"""Account-free sharing on the local network with the baby name pack installed."""
import json
import os
from urllib.parse import urlsplit
from urllib.request import urlopen
from uuid import uuid4

from playwright.sync_api import expect, sync_playwright

base = os.environ.get("WORDPRESS_URL", "http://localhost:8080").rstrip("/")
if urlsplit(base).hostname not in ("localhost", "127.0.0.1"):
    raise SystemExit("Use a local network.")


def inbox(path):
    port = int(os.getenv("MSC_NAMES_MAIL_PORT", "8025"))
    with urlopen(f"http://127.0.0.1:{port}/api/v1/{path}", timeout=5) as response:
        return json.load(response)


def emailed(page, action, *, preview=None):
    dialog = page.locator(".bn-email-dialog")
    expect(dialog).to_have_attribute("data-local", "1")
    if isinstance(action, str):
        action = page.locator(f'.bn-permanent [data-action="{action}"]')
    address = dialog.locator("input[type=email]")
    if not dialog.is_visible():
        action.click()
        expect(address).to_be_focused()
    expect(address).to_have_value("")
    review = dialog.locator(".bn-mail-preview")
    if preview is not None:
        expect(review).to_be_visible()
        expect(review.locator("li")).to_have_text(preview)
        assert "Private Family" not in review.inner_text()
    assert dialog.evaluate("d => d.scrollWidth <= d.clientWidth && d.offsetWidth <= innerWidth")
    recipient = uuid4().hex + "@example.test"
    address.fill(recipient)
    with page.expect_response("**/baby-names/email") as response:
        dialog.locator("[type=submit]").click()
    assert response.value.status == 200, response.value.status
    data = response.value.json()
    payload = response.value.request.post_data_json
    starting = "start" in payload
    kind = payload["fragment"].split("=")[0]
    expect(address).to_have_attribute("autocomplete", "email" if kind == "#edit" else "off")
    assert data["sent"] and set(data) <= {"sent", "version", "connection"}
    if starting:
        assert data["version"] == 1
    expect(dialog).to_be_hidden()
    receipt = page.locator(".bn-mail-receipt")
    expect(receipt).to_be_visible()
    expect(receipt).to_contain_text(dialog.get_attribute("data-sent"))
    assert recipient not in receipt.inner_text()
    expect(address).to_have_value("")
    messages = inbox("search?query=to:" + recipient)["messages"]
    assert len(messages) == 1
    message = inbox("message/" + messages[0]["ID"])
    assert [entry["Address"] for entry in message["To"]] == [recipient]
    assert not message["Cc"] and not message["Bcc"]
    assert ("Nombres de bebés" if "/mamaslatinas/" in page.url else "Baby names") in message["Subject"]
    body = message["Text"].strip()
    policy = page.locator(".bn-mail-privacy a").get_attribute("href")
    local_links = 1 + int(policy.startswith(base + "/"))
    assert body.count(base + "/") == local_links and "Private Family" not in body
    site = urlsplit(page.url).path.split("/")[1]
    brand = {"cafemom": "CafeMom", "momtastic": "Momtastic", "mamaslatinas": "MamásLatinas"}[site]
    assert message["Subject"].endswith(" · " + brand)
    assert len(message["Inline"]) == 1 and not message["Attachments"]
    header = message["Inline"][0]
    assert header["ContentType"] == "image/png" and header["FileName"] == f"baby-names-{site}.png"
    html = message["HTML"]
    assert "Private Family" not in html and html.count(base + "/") == local_links
    rendered = page.evaluate("""html => {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        return {
            lang: doc.documentElement.lang,
            preview: doc.querySelector('[role=article] > [aria-hidden=true]').textContent,
            images: [...doc.images].map(image => [image.getAttribute('src'), image.alt]),
            links: [...doc.links].map(link => link.getAttribute('href')),
            button: doc.querySelector('a').textContent.trim(),
            note: doc.querySelector('strong').textContent.trim()
        };
    }""", html)
    assert rendered["lang"] == ("es" if site == "mamaslatinas" else "en")
    assert rendered["preview"] and base not in rendered["preview"] and recipient not in rendered["preview"]
    assert rendered["images"] == [["cid:" + header["ContentID"], brand]]
    assert policy in body and policy.startswith((base + "/" + site + "/", "https://cafemom.com/", "https://www.momtastic.com/"))
    assert rendered["links"] == [body.splitlines()[-1], policy]
    assert rendered["button"].startswith(body.splitlines()[-2])
    assert rendered["note"] and rendered["note"] in body
    if starting:
        assert "#edit=" in body
        assert not page.evaluate("email => [localStorage,sessionStorage].some(s => JSON.stringify(s).includes(email))", recipient)
    return rendered["links"][0]


def settings(page):
    manage = page.locator(".bn-manage")
    expect(manage).to_be_visible()
    if not manage.evaluate("node => node.open"):
        manage.locator("summary").click()


def saved(page):
    panel = page.locator(".bn-permanent")
    expect(panel.locator("[role=status]")).to_have_text(panel.get_attribute("data-saved"), timeout=10000)


def legacy_favorites(page):
    # Existing local lists must remain available and require an email to become permanent.
    page.evaluate("""() => {
        const path = new URL(document.querySelector('.bn-saved').dataset.directory).pathname;
        const entries = Array.from(document.querySelectorAll('.bn-result .bn-heart'),
            heart => [heart.dataset.link, heart.dataset.name]);
        localStorage.setItem('msc-names:' + path, JSON.stringify(entries));
        window.dispatchEvent(new StorageEvent('storage', {key: 'msc-names:' + path}));
    }""")


def mail_checks(browser):
    page = browser.new_page(viewport={"width": 360, "height": 740})
    page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    page.goto(base + "/cafemom/baby-names?bn_q=emma&bn_length=4")
    dialog = page.locator(".bn-email-dialog")
    expect(dialog).to_have_attribute("data-local", "1")
    endpoint = dialog.get_attribute("data-api")
    heart = page.locator(".bn-result .bn-heart")
    def unsaved():
        expect(heart).to_have_attribute("aria-pressed", "false")
        expect(page.locator(".bn-count")).to_have_text("0")
        assert page.evaluate("() => ![...Object.keys(localStorage), ...Object.keys(sessionStorage)].some(k => k.startsWith('msc-names:'))")
    recipient = uuid4().hex + "@example.test"
    unsaved()
    heart.click()
    address = dialog.locator("input[type=email]")
    expect(dialog.locator("h2")).to_contain_text("Emma")
    address.fill("invalid")
    dialog.locator("[type=submit]").click()
    expect(dialog).to_be_visible()
    address.fill(recipient)
    dialog.locator("[type=button]").click()
    expect(dialog).to_be_hidden()
    unsaved()
    heart.click()
    expect(address).to_have_value("")
    address.fill(recipient)
    page.route("**/baby-names/email", lambda route: route.fulfill(status=503), times=1)
    dialog.locator("[type=submit]").click()
    expect(dialog.locator("[role=status]")).to_have_text(dialog.get_attribute("data-error"))
    expect(address).to_have_value(recipient)
    expect(dialog.locator("[type=submit]")).to_be_enabled()
    page.keyboard.press("Escape")
    expect(dialog).to_be_hidden()

    unsaved()
    lists = page.locator(".bn-permanent").get_attribute("data-api")
    for action in ("create", "join"):
        result = page.request.post(lists, data={"action": action, "id": "a" * 64, "key": "b" * 64,
                                               "items": ["c" * 64 + ":" + "d" * 60]})
        assert result.status == 400 and (action == "join" or result.json()["code"] == "email_required")

    def submit(status, fragment="#ranked=emma", email=recipient, origin=base, **extra):
        response = page.request.post(endpoint, headers={"Origin": origin},
                                     data={"fragment": fragment, "email": email, **extra})
        assert response.status == status, response.status
        assert response.json() == {"sent": status == 200}
        assert "no-store" in response.headers["cache-control"]

    submit(400, email="", start="create")
    submit(400, email="", start="join")
    submit(403, origin="https://example.test")
    submit(400, email=recipient + ",another@example.test")
    submit(400, email=recipient + "\r\nBcc: another@example.test")
    submit(410, fragment="https://example.test")
    submit(410, fragment="#alpha=nonexistent-name-slug")
    submit(410, fragment="#edit=" + "0" * 64 + "." + "1" * 64)
    assert not inbox("search?query=to:" + recipient)["messages"]
    for _ in range(6):
        submit(200, subject="Custom subject", body="Custom body")
    submit(429, email=recipient.upper())
    messages = inbox("search?query=to:" + recipient)["messages"]
    assert len(messages) == 6
    message = inbox("message/" + messages[0]["ID"])
    assert "Custom" not in message["Subject"] + message["Text"]
    page.close()
    print("Mail form, validation and rate limits PASS", flush=True)


def lost_responses(browser):
    page = browser.new_page(viewport={"width": 360, "height": 800})
    page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    page.goto(base + "/cafemom/baby-names/emma")
    dialog = page.locator(".bn-email-dialog")
    expect(dialog).to_have_attribute("data-local", "1")
    heart = page.locator(".bn-heart").first
    heart.click()
    recipient = uuid4().hex + "@example.test"
    dialog.locator("input[type=email]").fill(recipient)

    def lose_response(route):
        assert route.fetch().ok
        route.abort()

    page.route("**/baby-names/email", lose_response, times=1)
    dialog.locator("[type=submit]").click()
    expect(dialog).to_be_hidden(timeout=10000)
    expect(heart).to_have_attribute("aria-pressed", "true")
    messages = inbox("search?query=to:" + recipient)["messages"]
    assert len(messages) == 1
    private = inbox("message/" + messages[0]["ID"])["Text"].strip().splitlines()[-1]
    assert "#edit=" in private
    page.route("**/baby-names/lists", lose_response, times=1)
    heart.click()
    saved(page)
    page.goto(private)
    settings(page)
    expect(page.locator(".bn-permanent [data-action=edit]")).to_be_visible()
    expect(page.locator(".bn-personal li")).to_have_count(0)
    assert len(inbox("search?query=to:" + recipient)["messages"]) == 1
    page.close()
    print("Profile first save and autosave after lost responses PASS", flush=True)


def remembered_access(browser):
    context = browser.new_context(viewport={"width": 360, "height": 800})
    context.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    directory = base + "/cafemom/baby-names"
    page = context.new_page()
    page.goto(directory + "?bn_q=emma&bn_length=4")
    private = emailed(page, page.locator(".bn-result .bn-heart"))
    expect(page.locator(".bn-result .bn-mail-receipt")).to_be_in_viewport()
    page.locator(".bn-mail-receipt button").click()
    expect(page.locator("#bn-list-heading")).to_be_focused()
    expect(page.locator(".bn-personal li a")).to_be_in_viewport()
    settings(page)
    with page.expect_download() as export:
        page.locator(".bn-download").click()
    with open(export.value.path()) as file:
        assert json.load(file) == [{"name": "Emma", "rank": 1}]
    page.close()

    page = context.new_page()
    page.goto(directory + "?bn_q=sofia&bn_length=5&bn_sort=az")
    expect(page.locator(".bn-personal li a")).to_have_text(["Emma"])
    page.locator(".bn-result .bn-choose").click()
    page.locator(".bn-result .bn-heart").first.click()
    saved(page)
    other = context.new_page()
    other.goto(private)
    expect(other.locator(".bn-personal li a")).to_have_text(["Emma", "Sofia"])
    settings(page)
    page.locator('.bn-permanent [data-action="exit"]').click()
    for tab in (page, other):
        expect(tab.locator('.bn-permanent [data-action="edit"]')).to_be_hidden()
        expect(tab.locator(".bn-personal li")).to_have_count(0)
        assert "#edit=" not in tab.url
        assert tab.evaluate("() => ![...Object.keys(localStorage), ...Object.keys(sessionStorage)].some(k => k.startsWith('msc-names:'))")
    other.reload()
    expect(other.locator(".bn-count")).to_have_text("0")
    other.goto(private)
    expect(other.locator(".bn-personal li a")).to_have_text(["Emma", "Sofia"])
    context.close()
    print("Browser access, cross-tab sign-out and link reopening PASS", flush=True)


def browse_favorites(browser, site, width):
    directory = base + "/" + site + "/baby-names" + ("/" if site == "momtastic" else "")
    page = browser.new_page(viewport={"width": width, "height": 720})
    page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    address = directory + "?bn_first=A&bn_sort=random&bn_seed=321#bn-results"
    page.goto(address)
    page.evaluate("document.fonts.ready")
    results = page.locator(".bn-results")
    picks = page.locator(".bn-personal")
    counts = page.locator(".bn-count")
    names = results.locator(".bn-result h3 a")
    expect(results.locator(".bn-result")).to_have_count(18)
    expect(page.locator(".bn-switch, [data-view], [role=tablist]")).to_have_count(0)
    expect(results).to_be_visible()
    expect(picks).to_be_visible()
    expect(counts).to_have_text("0")
    order = names.all_text_contents()
    legacy_favorites(page)
    expect(counts).to_have_text(str(len(order)))
    skip = page.locator(".bn-skip-results")
    skip.focus()
    skip.press("Enter")
    expect(page.locator("#bn-results")).to_be_focused()
    expect(page.locator("#bn-results")).to_be_in_viewport()
    names.nth(12).evaluate("a => a.scrollIntoView({block:'center', behavior:'instant'})")
    expect(picks).to_be_in_viewport()
    expect(picks.locator("li a").first).to_be_in_viewport()
    top = names.nth(12).bounding_box()["y"]
    ranks = picks.locator(".bn-rank")
    ranks.nth(1).drag_to(ranks.first)
    expect(picks.locator("li a").first).to_have_text(order[1])
    expect(results.locator(".bn-pick").first).to_contain_text("2")
    ranks.first.press("ArrowRight" if width <= 840 else "ArrowDown")
    expect(picks.locator("li a").first).to_have_text(order[0])
    picks.locator(".bn-remove").first.click()
    expect(counts).to_have_text(str(len(order) - 1))
    expect(results.locator(".bn-heart").first).to_have_attribute("aria-pressed", "false")
    expect(results.locator(".bn-pick").first).to_be_hidden()
    expect(results.locator(".bn-heart").nth(1)).to_have_attribute("aria-pressed", "true")
    expect(results.locator(".bn-pick").nth(1)).to_contain_text("1")
    assert abs(names.nth(12).bounding_box()["y"] - top) <= 1
    assert page.url == address and names.all_text_contents() == order
    assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")
    expect(page.locator("select[name=bn_first]")).to_have_value("A")
    page.goto(names.nth(1).get_attribute("href"))
    expect(page.locator(".bn-profile .bn-heart")).to_have_attribute("aria-pressed", "true")
    expect(page.locator(".bn-profile .bn-pick")).to_contain_text("1")
    expect(picks).to_be_visible()
    expect(counts).to_have_text(str(len(order) - 1))
    page.close()
    print(site, "inline saved names, ranking and profile PASS", flush=True)



def add_name(page, name):
    quick = page.locator('.bn-add')
    quick.locator('input').fill(name)
    quick.locator('button').click()
    expect(page.locator('.bn-personal li a').last).to_have_text(name)
    saved(page)


def check(browser, site, width):
    directory = base + "/" + site + "/baby-names" + ("/" if site == "momtastic" else "")
    sender = browser.new_page()
    partner = browser.new_page(viewport={"width": width, "height": 840})
    for page in (sender, partner):
        page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    sender.goto(directory + "?bn_q=sofia&bn_length=5&bn_sort=az")
    expect(sender.locator(".bn-share")).to_be_hidden()
    expect(sender.locator(".bn-manage")).to_be_hidden()
    expect(sender.locator(".bn-result")).to_have_count(1)
    expect(sender.locator(".bn-result h3 a")).to_have_text(["Sofia", "Sofía"])
    expect(sender.locator(".bn-result h3")).to_have_text("Sofia, Sofía")
    chooser = sender.locator(".bn-result .bn-choose")
    hearts = sender.locator(".bn-result .bn-heart")
    expect(hearts).to_have_count(2)
    expect(hearts.first).to_be_hidden()
    chooser.press("Enter")
    expect(chooser).to_have_attribute("aria-expanded", "true")
    expect(hearts).to_have_text(["Sofia", "Sofía"])
    hearts.first.press("Escape")
    expect(chooser).to_be_focused()
    expect(hearts.first).to_be_hidden()
    chooser.click()
    private = emailed(sender, hearts.nth(1))
    expect(chooser).to_have_attribute("aria-expanded", "false")
    expect(hearts.nth(1)).to_have_attribute("aria-pressed", "true")
    expect(hearts.first).to_have_attribute("aria-pressed", "false")
    expect(sender.locator(".bn-spelling .bn-pick")).to_contain_text("Sofía")
    expect(sender.locator(".bn-spelling .bn-pick")).to_contain_text("1")
    spanish = site == "mamaslatinas"
    expect(sender.locator(".bn-connect, .bn-paired, .bn-live-tools, .bn-share-mode, [data-action=invite]")).to_have_count(0)
    expect(sender.locator(".bn-manage")).to_be_visible()
    settings(sender)
    actions = sender.locator(".bn-setting:visible button[data-action]")
    expect(actions.first).to_have_attribute("data-action", "exit")
    expect(actions.last).to_have_attribute("data-action", "delete")
    for button in actions.all():
        expect(sender.locator("#" + button.get_attribute("aria-describedby"))).to_be_visible()
    chooser.click()
    hearts.nth(0).click()
    saved(sender)
    order = sender.locator(".bn-personal li a").all_text_contents()
    assert set(order) == {"Sofia", "Sofía"}
    ranks = sender.locator(".bn-rank")
    names = sender.locator(".bn-personal li a")
    ranks.last.drag_to(ranks.first)
    order.reverse()
    expect(names).to_have_text(order)
    ranks.first.press("ArrowDown")
    expect(names).to_have_text(order[::-1])
    ranks.first.click()
    ranks.last.click()
    expect(names).to_have_text(order)
    saved(sender)
    reopened = browser.new_page()
    reopened.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    reopened.goto(private)
    expect(reopened.locator(".bn-personal li a")).to_have_text(order)
    reopened.close()
    sender.reload()
    expect(names).to_have_text(order)
    add_name(sender, 'Emma')
    add_name(sender, 'Isla')
    order += ['Emma', 'Isla']
    quick = sender.locator('.bn-add')
    for query, error in [('emma', 'duplicate'), ('NotInTheNameDatabase', 'unknown')]:
        quick.locator('input').fill(query)
        quick.locator('input').press('Enter')
        expect(quick.locator('[role=status]')).to_have_text(quick.get_attribute('data-' + error))
    expect(names).to_have_text(order)
    # Tapping swaps two non-adjacent names, dragging inserts at the target.
    ranks.first.click()
    ranks.last.click()
    order[0], order[-1] = order[-1], order[0]
    expect(names).to_have_text(order)
    saved(sender)
    sender.locator(".bn-saved input[type=text]").fill("Private Family")
    expect(sender.locator('.bn-email')).to_have_text('Enviar mi lista' if spanish else 'Send my list')
    sender.locator('.bn-email').click()
    expect(sender.locator('.bn-email-dialog input[type=email]')).to_be_focused()
    expect(sender.locator('.bn-formats input')).to_have_count(2)
    expect(sender.locator('.bn-formats [value=ranked]')).to_be_checked()
    expect(sender.locator('.bn-mail-preview li')).to_have_text(order)
    sender.locator('.bn-formats [value=alpha]').check()
    alpha = ['Emma', 'Isla', 'Sofia', 'Sofía']
    expect(sender.locator('.bn-mail-preview li')).to_have_text(alpha)
    assert sender.locator('.bn-mail-preview ol').evaluate("ol => getComputedStyle(ol).listStyleType") == 'none'
    alphabetical = emailed(sender, sender.locator('.bn-email'), preview=alpha)
    expect(names).to_have_text([name + ' Private Family' for name in order])
    slugs = {n: urlsplit(url).path.rstrip('/').split('/')[-1] for n,url in zip(order, names.evaluate_all("links=>links.map(a=>a.href)"))}
    assert alphabetical == directory + '#alpha=' + ','.join(slugs[n] for n in alpha)
    link = emailed(sender, sender.locator('.bn-email'), preview=order)
    assert link == directory + '#ranked=' + ','.join(slugs[n] for n in order)
    sender.locator('.bn-remove').first.click()
    saved(sender)

    # A visitor without a saved list sees the original copy and can start their own.
    partner.goto(link)
    shared = partner.locator('.bn-shared')
    expect(shared.locator('.bn-cell a')).to_have_text(order)
    expect(shared.locator('thead')).to_be_hidden()
    expect(shared.locator('.bn-key')).to_be_hidden()
    expect(shared.locator('.bn-heart')).to_have_count(4)
    shared.locator('.bn-heart').first.click()
    expect(partner.locator('.bn-email-dialog h2')).to_contain_text(order[0])
    partner.keyboard.press('Escape')
    expect(partner.locator('.bn-count')).to_have_text('0')
    partner.goto(directory + '?bn_q=emma&bn_length=4')
    partner.locator('.bn-add input').fill('Emma')
    own = emailed(partner, partner.locator('.bn-add button'))
    add_name(partner, order[1])
    add_name(partner, 'Violet')
    # Compare in a fresh tab load using remembered access, with unequal lengths,
    # one exact match, one different position and two distinct spellings.
    partner.goto(link)
    mine = shared.locator('td:nth-child(1) a')
    theirs = shared.locator('td:nth-child(2) a')
    expect(mine).to_have_text(['Emma', order[1], 'Violet'])
    expect(theirs).to_have_text(order)
    expect(shared.locator('.bn-joined a')).to_have_text([order[1], order[1]])
    expect(shared.locator('.bn-star')).to_have_count(1)
    expect(shared.locator('.bn-both a')).to_have_text(['Emma','Emma',order[3]])
    expect(shared.locator('.bn-comparison')).to_contain_text('2')
    expect(shared.locator('.bn-cell.bn-solo a')).to_have_text(['Isla','Violet'])
    expect(shared.locator('thead th')).to_have_text(['Mi lista','Lista compartida'] if spanish else ['My list','Shared list'])
    assert partner.evaluate('document.documentElement.scrollWidth <= innerWidth')
    assert mine.first.bounding_box()['x'] < theirs.first.bounding_box()['x']
    assert abs(mine.nth(1).bounding_box()['y'] - theirs.nth(1).bounding_box()['y']) < 1
    assert shared.locator('.bn-both').first.evaluate('e=>getComputedStyle(e).backgroundColor') != shared.locator('.bn-same').first.evaluate('e=>getComputedStyle(e).backgroundColor')
    # Only the opposite spelling appears in this copy. Its link and the ranking must stay intact.
    other = slugs[order[3]]
    partner.goto(directory + '#ranked=isla,' + other)
    expect(shared.locator('.bn-joined a')).to_have_text([order[1], order[3]])
    expect(shared.locator('.bn-star')).to_have_count(1)
    expect(shared.locator('.bn-key .bn-both')).to_be_hidden()
    partner.goto(directory + '#ranked=' + other)
    expect(shared.locator('.bn-both a')).to_have_text([order[3], order[1]])
    expect(shared.locator('.bn-star')).to_have_count(0)
    partner.goto(directory + '#alpha=' + other)
    expect(shared.locator('.bn-both a')).to_have_text([order[3], order[1]])
    expect(shared.locator('.bn-star,.bn-number')).to_have_count(0)
    partner.goto(alphabetical)
    expect(theirs).to_have_text(alpha)
    expect(mine).to_have_text(['Emma',order[1],'Violet'])
    expect(shared.locator('.bn-both a')).to_have_count(5)
    expect(shared.locator('.bn-star,.bn-number,.bn-joined')).to_have_count(0)
    expect(shared.locator('.bn-key .bn-same')).to_be_hidden()
    partner.locator('.bn-rank').last.press('Home')
    saved(partner)
    expect(mine).to_have_text(['Emma', order[1], 'Violet'])
    expect(theirs).to_have_text(alpha)
    partner.goto(link.replace('#ranked=', '#names='))
    expect(mine).to_have_text(['Violet','Emma',order[1]])
    expect(theirs).to_have_text(order)
    expect(shared.locator('.bn-both a')).to_have_count(5)
    expect(shared.locator('.bn-star')).to_have_count(0)
    partner.goto(directory + '#ranked=unknown-name-not-public,emma')
    expect(shared.locator('.bn-joined a')).to_have_text(['Emma','Emma'])
    expect(shared.locator('[role=status]')).to_have_text(shared.get_attribute('data-missing'))
    partner.goto(directory + '#ranked=isla')
    expect(shared.locator('.bn-comparison')).to_contain_text('Aún no' if spanish else 'No names')
    expect(shared.locator('.bn-key')).to_be_hidden()
    partner.goto(directory + '#combined=emma,isla')
    expect(shared.locator('thead')).to_be_hidden()
    expect(shared.locator('.bn-cell a')).to_have_text(['Emma', 'Isla'])
    for fragment in ['#ranked=../invalid','#join='+'a'*64+'.'+'b'*64,'#live='+'a'*64]:
        partner.goto(directory + fragment)
        attr = 'data-error' if fragment.startswith('#ranked=') else 'data-retired'
        expect(shared.locator('[role=status]')).to_have_text(shared.get_attribute(attr))
        expect(shared.locator('table')).to_be_hidden()
    shared.locator('.bn-quit-copy').click()
    expect(shared).to_be_hidden()
    partner.goto(own)
    expect(partner.locator('.bn-personal li a')).to_have_text(['Violet','Emma',order[1]])
    for page in (sender,partner):
        settings(page)
        page.once('dialog',lambda dialog: dialog.accept())
        page.locator('[data-action=delete]').click()
        expect(page.locator('.bn-manage')).to_be_hidden()
        page.close()
    print(site, 'ranked and alphabetical email, comparison and legacy links PASS', flush=True)


def bjorn_variants(browser, site, width):
    directory = base + "/" + site + "/baby-names" + ("/" if site == "momtastic" else "")
    page = browser.new_page(viewport={"width": width, "height": 800})
    page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    page.goto(directory + "?bn_q=bjorn")
    card = page.locator(".bn-result")
    expect(card.locator("h3")).to_have_text("Bjorn, Bjørn")
    expect(card.locator("button:visible")).to_have_count(1)
    expect(card.locator(".bn-meaning")).to_have_count(1)
    card.locator(".bn-choose").click()
    choices = card.locator(".bn-choices button")
    expect(choices).to_have_text(["Bjorn", "Bjørn"])
    assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")
    private = emailed(page, choices.last)
    expect(page.locator(".bn-personal li a")).to_have_text(["Bjørn"])
    for mode in ("ranked", "alpha"):
        page.goto(directory + "#" + mode + "=bjorn")
        shared = page.locator(".bn-shared")
        expect(shared.locator(".bn-cell a")).to_have_text(["Bjørn", "Bjorn"])
        expect(shared.locator(".bn-same a" if mode == "ranked" else ".bn-both a")).to_have_count(2)
    page.goto(private)
    expect(page.locator(".bn-personal li a")).to_have_text(["Bjørn"])
    settings(page)
    page.once("dialog", lambda dialog: dialog.accept())
    page.locator('[data-action=delete]').click()
    expect(page.locator(".bn-manage")).to_be_hidden()
    page.close()
    print(site, "Bjorn and Bjørn spelling choice, saved link and comparison PASS", flush=True)


def replace_links(browser, site, width):
    directory = base + "/" + site + "/baby-names" + ("/" if site == "momtastic" else "")
    owner, viewer = pages = [browser.new_page(viewport={"width": width, "height": 840}) for _ in range(2)]
    for page in pages:
        page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())

    def button(page, action):
        return page.locator(f'.bn-permanent [data-action="{action}"]')

    def replace(page):
        old = page.url
        page.once("dialog", lambda dialog: dialog.accept())
        settings(page)
        button(page, "rotate").click()
        expect(page.locator(".bn-permanent [role=status]")).to_contain_text(
            page.locator(".bn-permanent").get_attribute("data-rotated"))
        new = emailed(page, "edit")
        assert new != old and new.startswith(directory + "#edit=") and page.url.endswith(new.split("#")[1])
        return new

    def inactive(page, old):
        if page.url == old:
            page.reload()
        else:
            page.goto(old)
        expect(page.locator(".bn-permanent [role=status]")).to_have_text(
            page.locator(".bn-permanent").get_attribute("data-inactive"))
        expect(button(page, "rotate")).to_be_hidden()

    owner.goto(directory + '?bn_q=sofia&bn_length=5&bn_sort=az')
    legacy_favorites(owner)
    expect(button(owner, "rotate")).to_be_hidden()
    first = emailed(owner, "create")
    owner.goto(first)
    owner.once("dialog", lambda dialog: dialog.dismiss())
    settings(owner)
    button(owner, "rotate").click()
    assert emailed(owner, "edit") == first

    second = replace(owner)
    inactive(viewer, first)
    # Lose the successful response and recover the new link without repeating the change.
    def lose_response(route):
        if route.request.post_data_json["action"] != "rotate":
            return route.fallback()
        assert route.fetch().ok
        route.abort()
    owner.route("**/baby-names/lists", lose_response)
    newest = replace(owner)
    owner.unroute("**/baby-names/lists", lose_response)
    expect(owner.locator(".bn-personal li a")).to_have_text(["Sofia", "Sofía"])
    expect(button(owner, "save")).to_be_hidden()
    inactive(viewer, second)
    viewer.goto(newest)
    expect(viewer.locator(".bn-personal li a")).to_have_text(["Sofia", "Sofía"])
    viewer.reload()
    expect(viewer.locator(".bn-personal li a")).to_have_text(["Sofia", "Sofía"])
    # A failed save keeps an editable local copy and a retry control.
    def fail_save(route):
        if route.request.post_data_json['action'] == 'save':
            return route.fulfill(status=503)
        route.continue_()
    viewer.route('**/baby-names/lists', fail_save)
    viewer.locator('.bn-rank').last.press('Home')
    expect(button(viewer,'save')).to_be_visible()
    expect(viewer.locator('.bn-email')).to_be_disabled()
    viewer.unroute('**/baby-names/lists',fail_save)
    button(viewer,'save').click()
    saved(viewer)
    expect(viewer.locator('.bn-personal li a')).to_have_text(['Sofía','Sofia'])
    # Another tab may not delete a newer version.
    settings(owner)
    owner.once('dialog',lambda dialog: dialog.accept())
    button(owner,'delete').click()
    expect(owner.locator('.bn-permanent [role=status]')).to_have_text(owner.locator('.bn-permanent').get_attribute('data-conflict'))
    settings(viewer)
    viewer.once('dialog',lambda dialog: dialog.dismiss())
    button(viewer,'delete').click()
    expect(button(viewer,'delete')).to_be_visible()
    viewer.once('dialog',lambda dialog: dialog.accept())
    button(viewer,'delete').click()
    expect(viewer.locator('.bn-manage')).to_be_hidden()
    inactive(owner, newest)
    for page in pages:
        page.close()
    print(site, 'rotation, failed saves, stale tabs, confirmed deletion PASS', flush=True)


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv("CHROMIUM_PATH"))
    mail_checks(browser)
    lost_responses(browser)
    remembered_access(browser)
    for brand, size in (("cafemom", 1280), ("momtastic", 820), ("mamaslatinas", 360)):
        browse_favorites(browser, brand, size)
        check(browser, brand, size)
        bjorn_variants(browser, brand, size)
        replace_links(browser, brand, size)
    browser.close()
