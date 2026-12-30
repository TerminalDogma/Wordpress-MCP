"""Account-free sharing on the local network with the baby name pack installed."""
import os
from urllib.parse import urlsplit

from playwright.sync_api import expect, sync_playwright

base = os.environ.get("WORDPRESS_URL", "http://localhost:8080").rstrip("/")
if urlsplit(base).hostname not in ("localhost", "127.0.0.1"):
    raise SystemExit("Use a local network.")


def check(browser, site, width):
    directory = base + "/" + site + "/baby-names" + ("/" if site == "momtastic" else "")
    sender = browser.new_page()
    partner = browser.new_page(viewport={"width": width, "height": 840})
    for page in (sender, partner):
        page.route("**/*", lambda route: route.continue_() if route.request.url.startswith(base + "/") else route.abort())
    sender.context.grant_permissions(["clipboard-write", "clipboard-read"], origin=base)
    sender.goto(directory + "?bn_q=sofia&bn_length=5")
    sender.locator(".bn-saved summary").click()
    expect(sender.locator(".bn-share")).to_be_hidden()
    hearts = sender.locator(".bn-result .bn-heart")
    expect(hearts).to_have_count(2)
    for index in (1, 0):
        hearts.nth(index).click()
    order = sender.locator(".bn-saved li a").all_text_contents()
    assert set(order) == {"Sofia", "Sofía"}
    ranks = sender.locator(".bn-rank")
    names = sender.locator(".bn-saved li a")
    ranks.last.drag_to(ranks.first)
    order.reverse()
    expect(names).to_have_text(order)
    ranks.first.press("ArrowDown")
    expect(names).to_have_text(order[::-1])
    ranks.first.click()
    ranks.last.click()
    expect(names).to_have_text(order)
    sender.reload()
    if not sender.locator(".bn-saved").evaluate("panel => panel.open"):
        sender.locator(".bn-saved summary").click()
    expect(names).to_have_text(order)
    sender.locator(".bn-saved input[type=text]").fill("Private Family")
    sender.locator(".bn-copy").click()
    expect(sender.locator(".bn-share [role=status]")).to_have_text(
        "Enlace copiado" if site == "mamaslatinas" else "Link copied")
    link = sender.evaluate("navigator.clipboard.readText()")
    assert link.startswith(directory + "#names=") and "Private" not in link and "?" not in link
    sender.locator(".bn-saved .bn-remove").first.click()
    partner.context.grant_permissions(["clipboard-write", "clipboard-read"], origin=base)
    partner.add_init_script("Object.defineProperty(navigator, 'share', {value: undefined, configurable: true})")

    # A different browser profile with an existing saved name.
    partner.goto(directory + "?bn_q=emma&bn_length=4")
    partner.locator(".bn-result .bn-heart").click()
    partner.goto(link)
    shared = partner.locator(".bn-shared")
    expect(shared.locator("h3 a")).to_have_text(order)
    expect(partner.locator(".bn-saved summary span")).to_have_text("1")
    match_share = shared.locator(".bn-share-matches")
    match_button = match_share.locator("button")
    expect(match_button).to_be_hidden()
    summary = shared.locator(".bn-comparison")
    matches = shared.locator(".bn-match h3 a")
    spanish = site == "mamaslatinas"
    expect(summary).to_have_text("Aún no tienen nombres en común." if spanish else "No names in common yet.")
    expect(matches).to_have_count(0)
    expect(shared.locator(".bn-ranks:visible")).to_have_count(0)
    shared.locator(".bn-heart").last.press("Enter")
    expect(shared.locator("h3 a")).to_have_text(order[::-1])
    expect(shared.locator(".bn-sender-rank")).to_have_text(["#2", "#1"])
    expect(shared.locator(".bn-heart").first).to_be_focused()
    expect(matches).to_have_text([order[1]])
    expect(shared.locator(".bn-ranks:visible")).to_have_count(1)
    expect(shared.locator(".bn-match-label:visible")).to_have_text("Les gusta a ambos" if spanish else "You both like this")
    expect(summary).to_have_text("Tienen un nombre en común." if spanish else "You have one name in common.")
    partner.locator(".bn-saved summary").click()
    expect(partner.locator(".bn-saved li a")).to_have_text(["Emma", order[1]])
    partner.locator(".bn-saved input[type=text]").fill("Private Family")
    expect(match_button).to_be_visible()
    copy_status = match_share.locator("span")
    match_button.click()
    expect(copy_status).not_to_be_empty()
    reply = partner.evaluate("navigator.clipboard.readText()")
    assert reply == directory + "#names=" + link.split(",")[-1], reply
    assert "emma" not in reply and "Private" not in reply
    assert partner.evaluate("document.documentElement.scrollWidth <= innerWidth")
    sender.goto(reply)
    expect(sender.locator(".bn-shared h3 a")).to_have_text([order[1]])
    sender.close()
    partner.reload()
    expect(shared.locator(".bn-heart").first).to_have_attribute("aria-pressed", "true")
    expect(matches).to_have_text([order[1]])
    expect(shared.locator("h3 a")).to_have_text(order[::-1])
    shared.locator(".bn-heart").last.click()
    expect(matches).to_have_text(order)
    partner.evaluate("Object.defineProperty(navigator, 'share', {value: async ({url}) => window.sent = url})")
    match_button.click()
    assert partner.evaluate("window.sent") == directory + "#names=" + ",".join(link.split("#names=")[1].split(",")[::-1])
    expect(summary).to_have_text("Tienen 2 nombres en común." if spanish else "You have 2 names in common.")
    partner.locator(".bn-saved summary").click()
    # The original totals tie at four, so sender order wins. Move the second
    # choice ahead of private favorite Emma and it wins by three to four.
    ours = shared.locator(".bn-match .bn-yours")
    theirs = shared.locator(".bn-match .bn-partner")
    expect(ours).to_have_text(["#3", "#2"])
    expect(theirs).to_have_text(["#1", "#2"])
    expect(shared.locator(".bn-rank-note")).to_be_visible()
    partner.locator(".bn-rank").nth(1).press("Home")
    expect(matches).to_have_text(order[::-1])
    expect(ours).to_have_text(["#1", "#3"])
    expect(theirs).to_have_text(["#2", "#1"])
    assert partner.evaluate("document.documentElement.scrollWidth <= innerWidth")
    partner.locator(".bn-rank").first.press("ArrowDown")
    expect(matches).to_have_text(order)
    partner.locator(".bn-saved .bn-remove").last.click()
    expect(shared.locator(".bn-rank-note")).to_be_hidden()
    expect(matches).to_have_text([order[1]])
    match_button.click()
    assert partner.evaluate("window.sent") == reply
    partner.goto(link + ",not-a-real-name,not-a-real-name")
    expect(shared.locator("[role=status]")).not_to_be_empty()
    expect(shared.locator("h3 a")).to_have_text(order[::-1])
    shared.locator(".bn-heart").first.press("Enter")
    expect(shared.locator("h3 a")).to_have_text(order)
    expect(shared.locator(".bn-heart").last).to_be_focused()
    expect(matches).to_have_count(0)
    expect(match_button).to_be_hidden()
    partner.goto(directory + "#names=../invalid")
    expect(shared.locator("h3 a")).to_have_count(0)
    expect(summary).to_be_empty()
    expect(shared.locator("[role=status]")).not_to_be_empty()
    partner.close()
    print(site, "PASS", flush=True)


with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv("CHROMIUM_PATH"))
    for brand, size in (("cafemom", 1280), ("momtastic", 820), ("mamaslatinas", 360)):
        check(browser, brand, size)
    browser.close()
