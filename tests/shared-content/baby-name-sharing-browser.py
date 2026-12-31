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


def emailed(page, action, *, expired=False, preview=None):
    dialog = page.locator(".bn-email-dialog")
    expect(dialog).to_have_attribute("data-local", "1")
    if action == "email_invite":
        assert page.evaluate("getComputedStyle(document.documentElement).scrollBehavior") == "auto"
    if isinstance(action, str):
        action = page.locator(f'.bn-permanent [data-action="{action}"]')
    if not dialog.is_visible():
        action.click()
    address = dialog.locator("input")
    expect(address).to_be_focused()
    expect(address).to_have_value("")
    review = dialog.locator(".bn-mail-preview")
    if preview is not None:
        expect(review).to_be_visible()
        review.locator("summary").click()
        expect(review.locator("li")).to_have_text(preview)
        assert "Private Family" not in review.inner_text()
        review.locator("summary").click()
    assert dialog.evaluate("d => d.scrollWidth <= d.clientWidth && d.offsetWidth <= innerWidth")
    recipient = uuid4().hex + "@example.test"
    address.fill(recipient)
    with page.expect_response("**/baby-names/email") as response:
        dialog.locator("[type=submit]").click()
    if expired:
        assert response.value.status == 410
        expect(dialog).to_be_hidden()
        assert not inbox("search?query=to:" + recipient)["messages"]
        return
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
    if kind == "#join":
        assert ("Úsala antes del " if site == "mamaslatinas" else "Use it before ") in body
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
    address = dialog.locator("input")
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
        assert result.status == 400 and result.json()["code"] == "email_required"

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
    dialog.locator("input").fill(recipient)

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


def link_refresh_during_email(browser):
    # Pause the explicit send's state read while a stale background comparison
    # learns the same new link. No messages or real edit keys are used.
    page = browser.new_page()
    page.route("**/*", lambda r: r.continue_() if r.request.url.startswith(base + "/") else r.abort())
    page.add_init_script("""
        const realFetch = window.fetch;
        let releaseComparison, releaseState;
        const sending = new Promise(resolve => { releaseComparison = resolve; });
        const refreshed = new Promise(resolve => { releaseState = resolve; });
        const state = {version: 1, paired: true, waiting: false, connection: 'a'.repeat(64)};
        window.fetch = async (url, opts) => {
            if (!String(url).endsWith('/baby-names/lists')) return realFetch(url, opts);
            const data = JSON.parse(opts.body);
            if (data.action === 'read') return Response.json({...state, connection: '', items: []});
            if (data.action === 'compare') {
                if (data.connection === 'original') {
                    window.checking = true;
                    await sending;
                    return Response.json({}, {status: 409});
                }
                return Response.json({allowed: false, both: false, revision: 0, matches: []});
            }
            if (data.action === 'state' && !window.sendingLink) {
                window.sendingLink = true;
                releaseComparison();
                await refreshed;
            } else if (data.action === 'state') {
                setTimeout(releaseState, 50);
            }
            return Response.json(state);
        };
    """)
    page.goto(base + "/cafemom/baby-names#edit=" + "b" * 64 + "." + "c" * 64)
    expect(page.locator(".bn-live-tools")).to_be_visible()
    page.wait_for_function("window.checking", timeout=5000)
    page.locator('[data-action="partner"]').click()
    expect(page.locator(".bn-email-dialog input")).to_be_focused()
    assert page.locator(".bn-live-tools .bn-link").get_attribute("href").endswith("." + "a" * 64)
    page.close()
    print("Concurrent comparison and live email refresh PASS", flush=True)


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
    expect(names).to_have_count(18)
    expect(page.locator(".bn-switch, [data-view], [role=tablist]")).to_have_count(0)
    expect(results).to_be_visible()
    expect(picks).to_be_visible()
    expect(counts).to_have_text("0")
    order = names.all_text_contents()
    legacy_favorites(page)
    expect(counts).to_have_text("18")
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
    expect(counts).to_have_text("17")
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
    expect(counts).to_have_text("17")
    page.close()
    print(site, "inline saved names, ranking and profile PASS", flush=True)


def no_matches_option(page):
    mode = page.locator(".bn-share-mode")
    expect(mode.locator("[value=combined]")).to_have_count(0)
    expect(mode.locator("option:enabled")).to_have_count(2)
    expect(page.locator(".bn-share-help")).to_be_hidden()
    expect(mode).to_have_accessible_description("")


def matches_option(page, reason=None):
    mode = page.locator(".bn-share-mode")
    hint = page.locator(".bn-share-help")
    expect(mode.locator("[value=combined]")).to_have_js_property("disabled", reason is not None)
    if reason is None:
        expect(hint).to_be_hidden()
        expect(mode).to_have_accessible_description("")
    else:
        expect(hint).to_be_visible()
        expect(hint).to_have_text(reason)
        expect(mode).to_have_accessible_description(reason)


def check(browser, site, width):
    directory = base + "/" + site + "/baby-names" + ("/" if site == "momtastic" else "")
    sender = browser.new_page()
    partner = browser.new_page(viewport={"width": width, "height": 840})
    for page in (sender, partner):
        page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    sender.goto(directory + "?bn_q=sofia&bn_length=5&bn_sort=az")
    expect(sender.locator(".bn-share")).to_be_hidden()
    expect(sender.locator(".bn-manage")).to_be_hidden()
    hearts = sender.locator(".bn-result .bn-heart")
    expect(hearts).to_have_count(2)
    private = emailed(sender, hearts.nth(1))
    expect(hearts.nth(1)).to_have_attribute("aria-pressed", "true")
    spanish = site == "mamaslatinas"
    expect(sender.locator(".bn-share-mode")).to_have_value("ranked")
    no_matches_option(sender)
    expect(sender.locator(".bn-invite-help")).to_contain_text("automáticamente" if spanish else "automatically")
    expect(sender.locator(".bn-manage")).to_be_visible()
    settings(sender)
    actions = sender.locator(".bn-setting:visible button[data-action]")
    expect(actions.first).to_have_attribute("data-action", "exit")
    expect(actions.last).to_have_attribute("data-action", "delete")
    for button in actions.all():
        expect(sender.locator("#" + button.get_attribute("aria-describedby"))).to_be_visible()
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
    sender.locator(".bn-saved input[type=text]").fill("Private Family")
    link = emailed(sender, sender.locator(".bn-email"), preview=order)
    assert link.startswith(directory + "#ranked=") and "Private" not in link and "?" not in link
    sender.locator(".bn-saved .bn-remove").first.click()

    # A different browser profile with an existing saved name.
    partner.goto(directory + "?bn_q=emma&bn_length=4")
    emailed(partner, partner.locator(".bn-result .bn-heart"))
    partner.goto(link)
    shared = partner.locator(".bn-shared")
    expect(shared.locator("h3 a")).to_have_text(order)
    expect(partner.locator(".bn-count")).to_have_text("1")
    match_share = shared.locator(".bn-share-matches")
    match_button = match_share.locator("button")
    expect(match_button).to_be_hidden()
    summary = shared.locator(".bn-comparison")
    matches = shared.locator(".bn-match h3 a")
    ranked_hint = ("Guarda un nombre de esta lista para usar «Solo coincidencias»." if spanish
                   else "To use “Matches only,” save a name from this list.")
    matches_option(partner, ranked_hint)
    expect(summary).to_have_text("Aún no tienen nombres en común." if spanish else "No names in common yet.")
    expect(matches).to_have_count(0)
    expect(shared.locator(".bn-ranks:visible")).to_have_count(0)
    shared.locator(".bn-heart").last.press("Enter")
    expect(shared.locator("h3 a")).to_have_text(order)
    expect(shared.locator(".bn-sender-rank")).to_have_text(["#1", "#2"])
    expect(shared.locator(".bn-heart").last).to_be_focused()
    expect(matches).to_have_text([order[1]])
    matches_option(partner)
    expect(shared.locator(".bn-ranks:visible")).to_have_count(1)
    expect(shared.locator(".bn-match-label:visible")).to_have_text("Les gusta a ambos" if spanish else "You both like this")
    expect(summary).to_have_text("Tienen un nombre en común." if spanish else "You have one name in common.")
    expect(shared.locator('[data-show="all"]')).to_have_attribute("aria-pressed", "true")
    shared.locator('[data-show="matches"]').click()
    expect(shared.locator("h3:visible a")).to_have_text([order[1]])
    shared.locator('[data-show="all"]').click()
    expect(shared.locator("h3:visible a")).to_have_text(order)
    expect(partner.locator(".bn-personal li a")).to_have_text(["Emma", order[1]])
    partner.locator(".bn-saved input[type=text]").fill("Private Family")
    expect(match_button).to_be_visible()
    reply = emailed(partner, match_button, preview=[order[1]])
    assert reply == directory + "#combined=" + link.split(",")[-1], reply
    assert "emma" not in reply and "Private" not in reply
    assert partner.evaluate("document.documentElement.scrollWidth <= innerWidth")
    sender.goto(reply)
    expect(sender.locator(".bn-shared h3 a")).to_have_text([order[1]])
    expect(sender.locator(".bn-shared .bn-ranks:visible")).to_have_count(0)
    no_matches_option(sender)
    mode = partner.locator(".bn-share-mode")
    mode.select_option("combined")
    assert emailed(partner, partner.locator(".bn-email")) == reply
    saved(partner)
    partner.reload()
    expect(shared.locator(".bn-heart").last).to_have_attribute("aria-pressed", "true")
    expect(matches).to_have_text([order[1]])
    expect(shared.locator("h3 a")).to_have_text(order)
    shared.locator(".bn-heart").first.click()
    expect(matches).to_have_text(order)
    combined = emailed(partner, match_button)
    assert combined == link.replace("#ranked=", "#combined=")
    expect(shared.locator(".bn-preview")).to_have_attribute("href", combined)
    sender.goto(combined)
    expect(sender.locator(".bn-shared h3 a")).to_have_text(order)
    expect(sender.locator(".bn-sender-rank")).to_have_text(["#1", "#2"])
    expect(sender.locator(".bn-ranks:visible")).to_have_count(0)
    expect(summary).to_have_text("Tienen 2 nombres en común." if spanish else "You have 2 names in common.")
    # The original totals tie at four. Move the second
    # choice ahead of private favorite Emma and it wins by three to four.
    ours = shared.locator(".bn-match .bn-yours")
    theirs = shared.locator(".bn-match .bn-partner")
    expect(ours).to_have_text(["#3", "#2"])
    expect(theirs).to_have_text(["#1", "#2"])
    expect(shared.locator(".bn-rank-note")).to_be_visible()
    partner.locator(".bn-rank").nth(1).press("Home")
    expect(matches).to_have_text(order)
    expect(ours).to_have_text(["#3", "#1"])
    reordered = emailed(partner, match_button, preview=order[::-1])
    assert reordered == directory + "#combined=" + ",".join(link.split("#ranked=")[1].split(",")[::-1])
    sender.goto(reordered)
    expect(sender.locator(".bn-shared h3 a")).to_have_text(order[::-1])
    mode.select_option("alpha")
    alphabetical = emailed(partner, partner.locator(".bn-email"), preview=["Emma", "Sofia", "Sofía"])
    assert alphabetical == directory + "#alpha=emma," + link.split("#ranked=")[1]
    sender.goto(alphabetical)
    expect(sender.locator(".bn-shared h3 a")).to_have_text(["Emma", "Sofia", "Sofía"])
    no_matches_option(sender)
    expect(sender.locator(".bn-sender-rank:visible")).to_have_count(0)
    expect(sender.locator(".bn-ranks:visible")).to_have_count(0)
    sender.close()
    mode.select_option("combined")
    expect(theirs).to_have_text(["#1", "#2"])
    assert partner.evaluate("document.documentElement.scrollWidth <= innerWidth")
    partner.locator(".bn-rank").first.press("ArrowDown")
    expect(matches).to_have_text(order)
    partner.locator(".bn-saved .bn-remove").last.click()
    expect(shared.locator(".bn-rank-note")).to_be_hidden()
    expect(matches).to_have_text([order[1]])
    assert emailed(partner, match_button) == reply
    partner.goto(link + ",not-a-real-name,not-a-real-name")
    expect(shared.locator("[role=status]")).not_to_be_empty()
    expect(shared.locator("h3 a")).to_have_text(order)
    shared.locator(".bn-heart").last.press("Enter")
    expect(shared.locator("h3 a")).to_have_text(order)
    expect(shared.locator(".bn-heart").last).to_be_focused()
    expect(partner.locator(".bn-email")).to_be_disabled()
    expect(mode).to_have_value("combined")
    matches_option(partner, ranked_hint)
    expect(matches).to_have_count(0)
    expect(match_button).to_be_hidden()
    # Closing a comparison must not silently switch to sending the full private list.
    shared.locator(".bn-quit-copy").click()
    no_matches_option(partner)
    expect(mode).to_have_value("")
    expect(partner.locator(".bn-email")).to_be_disabled()
    mode.select_option("alpha")
    expect(partner.locator(".bn-email")).to_be_enabled()
    partner.goto(directory + "#names=../invalid")
    expect(shared.locator("h3 a")).to_have_count(0)
    expect(summary).to_be_empty()
    expect(shared.locator("[role=status]")).not_to_be_empty()
    no_matches_option(partner)
    partner.goto(link.replace("#ranked=", "#names="))
    expect(shared.locator("h3 a")).to_have_text(order)
    matches_option(partner, ranked_hint)
    partner.close()
    print(site, "PASS", flush=True)


def permanent_lists(browser, site, width):
    directory = base + "/" + site + "/baby-names" + ("/" if site == "momtastic" else "")
    pages = [browser.new_page(viewport={"width": width, "height": 840}) for _ in range(3)]
    a, b, viewer = pages
    requests = []
    for page in pages:
        page.on("pageerror", lambda error: print(error, flush=True))
        page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
        page.on("request", lambda req: requests.append(req.post_data_json) if req.url.endswith("/baby-names/lists") else None)

    def button(page, action):
        return page.locator(f'.bn-permanent [data-action="{action}"]')

    def seed(page, query, length):
        page.goto(directory + f"?bn_q={query}&bn_length={length}&bn_sort=az")
        legacy_favorites(page)

    a.goto(directory + "?bn_q=emma&bn_length=4")
    edit_a = emailed(a, a.locator(".bn-result .bn-heart"))
    a.goto(directory + "?bn_q=sofia&bn_length=5&bn_sort=az")
    for heart in a.locator(".bn-result .bn-heart").all():
        heart.click()
    saved(a)
    a.locator(".bn-saved input[type=text]").fill("Private Family")
    settings(a)
    assert emailed(a, "edit") == edit_a
    assert "#edit=" in edit_a
    button(a, "invite").click()
    expect(a.locator(".bn-email-dialog input")).to_be_focused()
    pending = a.locator(".bn-pending")
    expect(pending).to_contain_text(pending.get_attribute("data-ready"))
    invitation = emailed(a, "email_invite")
    expect(pending).to_contain_text(pending.get_attribute("data-sent"))
    no_matches_option(a)
    expect(button(a, "email_invite")).to_have_text(button(a, "email_invite").get_attribute("data-resend"))
    assert "#join=" in invitation
    seed(b, "sofia", 5)
    b.goto(invitation)
    edit_b = emailed(b, "join")
    assert "#edit=" in edit_b and edit_b != edit_a
    live = b.locator(".bn-live-tools .bn-link").get_attribute("href")
    assert "#live=" in live and "." not in live.split("#")[1]
    assert all("emma" not in url and "sofia" not in url for url in (edit_a, edit_b, live, invitation))
    assert all("Private" not in str(req) and "emma" not in str(req) and "sofia" not in str(req) for req in requests)
    public_requests = []
    viewer.on("request", lambda req: public_requests.append(req.post_data_json)
              if req.url.endswith("/baby-names/lists") else None)
    viewer.goto(live)
    matches = viewer.locator(".bn-shared h3 a")
    expect(matches).to_have_text(["Sofia", "Sofía"])
    expect(viewer.locator(".bn-saved")).to_be_hidden()
    expect(viewer.locator(".bn-results")).to_be_hidden()
    expect(viewer.locator(".bn-shared .bn-heart:visible")).to_have_count(0)
    assert public_requests and all("key" not in req and req["action"] == "matches" for req in public_requests)
    expect(viewer.locator(".bn-ranks:visible")).to_have_count(0)
    a.goto(edit_a)
    expect(a.locator(".bn-live-tools .bn-link")).to_have_attribute("href", live)
    expect(a.locator(".bn-personal li a")).to_have_text(["Emma", "Sofia", "Sofía"])
    # Only the two editors can opt in. A forwarded matches link never receives unmatched names.
    for page in (a, b):
        expect(page.locator(".bn-choice input")).to_be_enabled()
        expect(page.locator(".bn-pair-main ol a")).to_have_text(["Sofia", "Sofía"])
        expect(page.locator(".bn-pair-main table")).to_be_hidden()
        expect(page.locator(".bn-personal .bn-mutual-label:visible")).to_have_count(2)
        matches_option(page)
        page.locator(".bn-choice input").check()
        expect(page.locator(".bn-choice input")).to_be_enabled()
    for page in (a, b):
        pair = page.locator(".bn-pair-main")
        expect(pair.locator('[data-show="all"]')).to_have_attribute("aria-pressed", "true")
        expect(pair.locator("tbody tr:visible a")).to_have_text(["Sofia", "Sofía", "Emma"], timeout=18000)
        assert page.evaluate("document.documentElement.scrollWidth <= innerWidth")
        pair.locator('[data-show="matches"]').click()
        expect(pair.locator("tbody tr:visible a")).to_have_text(["Sofia", "Sofía"])
    # A partner-only choice can be saved without leaving the shared table.
    pair = b.locator(".bn-pair-main")
    pair.locator('[data-show="all"]').click()
    pair.locator("tbody .bn-heart").click()
    saved(b)
    expect(b.locator(".bn-personal li a")).to_have_text(["Sofia", "Sofía", "Emma"])
    expect(b.locator(".bn-mutual-label:visible")).to_have_count(3)
    expect(pair.locator("tbody .bn-heart")).to_have_count(0)
    b.locator(".bn-remove").last.click()
    saved(b)
    expect(pair.locator("tbody .bn-heart")).to_have_count(1)
    viewer.reload()
    expect(matches).to_have_text(["Sofia", "Sofía"])
    b.locator(".bn-choice input").uncheck()
    expect(b.locator(".bn-pair-main ol a")).to_have_text(["Sofia", "Sofía"])
    expect(a.locator(".bn-pair-main ol a")).to_have_text(["Sofia", "Sofía"], timeout=18000)
    expect(a.locator(".bn-pair-main tbody tr")).to_have_count(0)
    viewer.goto(edit_a)
    expect(viewer.locator(".bn-personal li a")).to_have_text(["Emma", "Sofia", "Sofía"])
    def fail_save(route):
        if route.request.post_data_json["action"] == "save":
            route.abort()
        else:
            route.fallback()
    a.route("**/baby-names/lists", fail_save)
    a.locator(".bn-remove").last.click()
    expect(a.locator(".bn-permanent [role=status]")).to_have_text(a.locator(".bn-permanent").get_attribute("data-error"))
    a.unroute("**/baby-names/lists", fail_save)
    matches_option(a, "Las coincidencias se actualizan al guardar tu lista." if site == "mamaslatinas"
                   else "Matches update after your list is saved.")
    expect(button(a, "save")).to_be_enabled()
    button(a, "save").click()
    expect(button(a, "save")).to_be_disabled()
    expect(a.locator(".bn-permanent [role=status]")).to_have_text(a.locator(".bn-permanent").get_attribute("data-saved"))
    matches_option(a)
    viewer.locator(".bn-remove").first.click()
    expect(viewer.locator(".bn-permanent [role=status]")).to_have_text(viewer.locator(".bn-permanent").get_attribute("data-conflict"))
    viewer.goto(live)
    expect(matches).to_have_text(["Sofia"])
    viewer.goto(edit_b)
    expect(viewer.locator(".bn-personal li a")).to_have_text(["Sofia", "Sofía"])
    viewer.locator(".bn-remove").first.click()
    expect(viewer.locator(".bn-permanent [role=status]")).to_have_text(viewer.locator(".bn-permanent").get_attribute("data-saved"))
    viewer.goto(live)
    expect(viewer.locator(".bn-shared [role=status]")).not_to_be_empty()
    expect(matches).to_have_count(0)
    settings(a)
    button(a, "exit").click()
    expect(a.locator(".bn-personal li a")).to_have_count(0)
    a.goto(invitation)
    emailed(a, a.locator(".bn-result .bn-heart").first, expired=True)
    expect(a.locator(".bn-permanent [role=status]")).to_have_text(a.locator(".bn-permanent").get_attribute("data-expired"))
    assert a.evaluate("document.documentElement.scrollWidth <= innerWidth")
    # Either edit link can end sharing. Cancelling leaves the connection intact.
    a.goto(edit_a)
    settings(a)
    expect(button(a, "disconnect")).to_be_visible()
    expect(a.locator(".bn-pair-empty")).to_be_visible()
    matches_option(a, "Podrás elegir «Solo coincidencias» cuando ambos guarden el mismo nombre." if site == "mamaslatinas"
                   else "You can choose “Matches only” once you both save the same name.")
    a.once("dialog", lambda dialog: dialog.dismiss())
    button(a, "disconnect").click()
    expect(button(a, "disconnect")).to_be_visible()
    a.once("dialog", lambda dialog: dialog.accept())
    button(a, "disconnect").click()
    expect(button(a, "invite")).to_be_visible()
    no_matches_option(a)
    expect(a.locator(".bn-live-tools .bn-link")).not_to_have_attribute("href", live)
    viewer.reload()
    revoked = viewer.locator(".bn-permanent").get_attribute("data-revoked")
    expect(viewer.locator(".bn-shared [role=status]")).to_have_text(revoked)
    expect(matches).to_have_count(0)
    a.reload()
    b.goto(edit_b)
    expect(a.locator(".bn-personal li a")).to_have_text(["Emma", "Sofia"])
    expect(b.locator(".bn-personal li a")).to_have_text(["Sofía"])
    expect(button(b, "invite")).to_be_visible()
    # Create another connection from the second person's original link.
    button(b, "invite").click()
    expect(b.locator(".bn-email-dialog input")).to_be_focused()
    viewer.goto(emailed(b, "email_invite"))
    emailed(viewer, viewer.locator(".bn-result .bn-heart").first)
    settings(viewer)
    expect(button(viewer, "disconnect")).to_be_visible()
    replacement = viewer.locator(".bn-live-tools .bn-link").get_attribute("href")
    assert replacement and replacement != live
    b.reload()
    expect(b.locator(".bn-live-tools .bn-link")).to_have_attribute("href", replacement)
    a.goto(live)
    expect(a.locator(".bn-shared [role=status]")).to_have_text(revoked)
    a.goto(replacement)
    expect(a.locator(".bn-shared [role=status]")).not_to_have_text(revoked)
    viewer.once("dialog", lambda dialog: dialog.accept())
    button(viewer, "disconnect").click()
    expect(button(viewer, "invite")).to_be_visible()
    a.reload()
    expect(a.locator(".bn-shared [role=status]")).to_have_text(revoked)
    a.goto(edit_a)
    expect(a.locator(".bn-personal li a")).to_have_text(["Emma", "Sofia"])
    for page in pages:
        page.close()
    print(site, "permanent links PASS", flush=True)


def delete_lists(browser, site, width):
    directory = base + "/" + site + "/baby-names" + ("/" if site == "momtastic" else "")
    owner, partner, viewer = pages = [browser.new_page(viewport={"width": width, "height": 840}) for _ in range(3)]
    for page in pages:
        page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())

    def button(page, action):
        return page.locator(f'.bn-permanent [data-action="{action}"]')

    def message(page, label):
        expect(page.locator(".bn-permanent [role=status]")).to_have_text(
            page.locator(".bn-permanent").get_attribute("data-" + label))

    def delete(page):
        page.once("dialog", lambda dialog: dialog.accept())
        settings(page)
        button(page, "delete").click()
        message(page, "deleted")
        expect(button(page, "delete")).to_be_hidden()
        assert "#edit=" not in page.url

    for page in (owner, partner):
        page.goto(directory + "?bn_q=sofia&bn_length=5&bn_sort=az")
        legacy_favorites(page)
    expect(button(owner, "delete")).to_be_hidden()
    edit_owner = emailed(owner, "create")
    owner.goto(edit_owner)
    button(owner, "invite").click()
    expect(owner.locator(".bn-email-dialog input")).to_be_focused()
    partner.goto(emailed(owner, "email_invite"))
    edit_partner = emailed(partner, "join")
    partner.goto(edit_partner)
    live = partner.locator(".bn-live-tools .bn-link").get_attribute("href")
    owner.reload()
    settings(owner)
    expect(button(owner, "disconnect")).to_be_visible()
    owner.once("dialog", lambda dialog: dialog.dismiss())
    button(owner, "delete").click()
    expect(button(owner, "delete")).to_be_visible()
    viewer.goto(live)
    expect(viewer.locator(".bn-shared h3 a")).to_have_text(["Sofia", "Sofía"])
    viewer.goto(edit_owner)
    settings(viewer)
    expect(button(viewer, "delete")).to_be_visible()
    owner.locator(".bn-remove").first.click()
    message(owner, "saved")
    viewer.once("dialog", lambda dialog: dialog.accept())
    button(viewer, "delete").click()
    message(viewer, "conflict")
    delete(owner)
    expect(owner.locator(".bn-personal li a")).to_have_text(["Sofia", "Sofía"])
    viewer.reload()
    message(viewer, "inactive")
    expect(button(viewer, "edit")).to_be_hidden()
    viewer.goto(live)
    expect(viewer.locator(".bn-shared [role=status]")).to_have_text(
        viewer.locator(".bn-permanent").get_attribute("data-revoked"))
    expect(viewer.locator(".bn-shared h3 a")).to_have_count(0)
    partner.reload()
    expect(button(partner, "invite")).to_be_visible()
    expect(partner.locator(".bn-personal li a")).to_have_text(["Sofia", "Sofía"])
    partner.locator(".bn-rank").last.press("Home")
    message(partner, "saved")
    partner.reload()
    expect(partner.locator(".bn-personal li a")).to_have_text(["Sofía", "Sofia"])
    button(partner, "invite").click()
    expect(partner.locator(".bn-email-dialog input")).to_be_focused()
    pending = emailed(partner, "email_invite")
    delete(partner)
    owner.goto(pending)
    emailed(owner, "join", expired=True)
    message(owner, "expired")
    viewer.goto(edit_partner)
    message(viewer, "inactive")
    for page in pages:
        page.close()
    print(site, "list deletion PASS", flush=True)


def replace_links(browser, site, width):
    directory = base + "/" + site + "/baby-names" + ("/" if site == "momtastic" else "")
    owner, partner, viewer = pages = [browser.new_page(viewport={"width": width, "height": 840}) for _ in range(3)]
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

    for page in (owner, partner):
        page.goto(directory + "?bn_q=sofia&bn_length=5&bn_sort=az")
        legacy_favorites(page)
    expect(button(owner, "rotate")).to_be_hidden()
    first = emailed(owner, "create")
    owner.goto(first)
    owner.once("dialog", lambda dialog: dialog.dismiss())
    settings(owner)
    button(owner, "rotate").click()
    assert emailed(owner, "edit") == first

    def cancel(page, notice):
        page.once("dialog", lambda dialog: dialog.accept())
        button(page, "cancel_invite").click()
        expect(page.locator(".bn-permanent [role=status]")).to_contain_text(
            page.locator(".bn-permanent").get_attribute("data-" + notice))

    expect(button(owner, "cancel_invite")).to_be_hidden()
    button(owner, "invite").click()
    expect(owner.locator(".bn-email-dialog input")).to_be_focused()
    old_invite = emailed(owner, "email_invite")
    owner.once("dialog", lambda dialog: dialog.dismiss())
    button(owner, "cancel_invite").click()
    assert emailed(owner, "email_invite") == old_invite
    partner.goto(old_invite)
    expect(button(partner, "join")).to_be_enabled()
    owner.reload()
    expect(button(owner, "cancel_invite")).to_be_visible()
    owner.locator(".bn-rank").last.press("Home")
    saved(owner)
    cancel(owner, "canceled")
    expect(button(owner, "save")).to_be_hidden()
    expect(owner.locator(".bn-personal li a")).to_have_text(["Sofía", "Sofia"])
    expect(button(owner, "cancel_invite")).to_be_hidden()
    expect(button(owner, "email_invite")).to_be_hidden()
    emailed(partner, "join", expired=True)
    expect(partner.locator(".bn-permanent [role=status]")).to_have_text(
        partner.locator(".bn-permanent").get_attribute("data-expired"))
    owner.reload()
    expect(button(owner, "invite")).to_be_visible()
    expect(button(owner, "cancel_invite")).to_be_hidden()
    expect(owner.locator(".bn-personal li a")).to_have_text(["Sofía", "Sofia"])

    # A tab that still has the previous invitation must leave the new one alone.
    button(owner, "invite").click()
    expect(owner.locator(".bn-email-dialog input")).to_be_focused()
    emailed(owner, "email_invite")
    viewer.goto(first)
    expect(button(viewer, "cancel_invite")).to_be_visible()
    button(owner, "invite").click()
    expect(owner.locator(".bn-email-dialog input")).to_be_focused()
    invitation = emailed(owner, "email_invite")
    cancel(viewer, "replaced")
    second = replace(owner)
    inactive(viewer, first)
    partner.goto(invitation)
    partner_edit = emailed(partner, "join")
    partner.goto(partner_edit)
    cancel(owner, "accepted")
    expect(button(owner, "cancel_invite")).to_be_hidden()
    live = partner.locator(".bn-live-tools .bn-link").get_attribute("href")
    owner.reload()
    expect(owner.locator(".bn-live-tools .bn-link")).to_have_attribute("href", live)
    owner.locator(".bn-rank").last.press("Home")
    saved(owner)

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
    expect(viewer.locator(".bn-live-tools .bn-link")).to_have_attribute("href", live)
    partner.reload()
    expect(partner.locator(".bn-personal li a")).to_have_text(["Sofia", "Sofía"])
    expect(partner.locator(".bn-live-tools .bn-link")).to_have_attribute("href", live)
    partner_newest = replace(partner)
    inactive(viewer, partner_edit)
    viewer.goto(live)
    expect(viewer.locator(".bn-shared h3 a")).to_have_text(["Sofia", "Sofía"])
    def replace_live(page):
        page.once("dialog", lambda dialog: dialog.accept())
        settings(page)
        button(page, "rotate_live").click()
        expect(page.locator(".bn-permanent [role=status]")).to_contain_text(
            page.locator(".bn-permanent").get_attribute("data-live-updated"))
        url = emailed(page, "partner")
        assert url.startswith(directory + "#live=")
        expect(page.locator(".bn-live-tools .bn-link")).to_have_attribute("href", url)
        return url

    def revoked(url):
        if viewer.url == url:
            viewer.reload()
        else:
            viewer.goto(url)
        expect(viewer.locator(".bn-shared [role=status]")).to_have_text(
            viewer.locator(".bn-permanent").get_attribute("data-revoked"))
        expect(viewer.locator(".bn-shared h3 a")).to_have_count(0)

    owner.once("dialog", lambda dialog: dialog.dismiss())
    settings(owner)
    button(owner, "rotate_live").click()
    expect(owner.locator(".bn-live-tools .bn-link")).to_have_attribute("href", live)
    owner.locator(".bn-rank").last.press("Home")
    saved(owner)
    owner.route("**/baby-names/lists", lose_response, times=1)
    current = replace_live(owner)
    assert live != current
    expect(button(owner, "save")).to_be_hidden()
    expect(owner.locator(".bn-personal li a")).to_have_text(["Sofía", "Sofia"])
    revoked(live)
    viewer.goto(current)
    expect(viewer.locator(".bn-shared h3 a")).to_have_text(["Sofia", "Sofía"])
    # Emailing from the other tab must use the current URL even before polling.
    assert emailed(partner, "partner") == current
    latest = replace_live(partner)
    assert latest not in (live, current)
    revoked(current)
    revoked(live)
    viewer.goto(latest)
    expect(viewer.locator(".bn-shared h3 a")).to_have_text(["Sofia", "Sofía"])
    for page, private, ranking in ((owner, newest, ["Sofía", "Sofia"]),
                                   (partner, partner_newest, ["Sofia", "Sofía"])):
        assert page.url.endswith(private.split("#")[1])
        page.reload()
        expect(page.locator(".bn-personal li a")).to_have_text(ranking)
        expect(page.locator(".bn-live-tools .bn-link")).to_have_attribute("href", latest)
        settings(page)
        expect(button(page, "disconnect")).to_be_visible()
    assert owner.evaluate("document.documentElement.scrollWidth <= innerWidth")
    for page in pages:
        page.close()
    print(site, "edit and live link replacement PASS", flush=True)


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv("CHROMIUM_PATH"))
    link_refresh_during_email(browser)
    mail_checks(browser)
    lost_responses(browser)
    remembered_access(browser)
    for brand, size in (("cafemom", 1280), ("momtastic", 820), ("mamaslatinas", 360)):
        browse_favorites(browser, brand, size)
        check(browser, brand, size)
        permanent_lists(browser, brand, size)
        delete_lists(browser, brand, size)
        replace_links(browser, brand, size)
    browser.close()
