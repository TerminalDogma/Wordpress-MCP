"""Render local WordPress email templates in Chromium without sending mail."""
import json
import os
import re
import subprocess
from pathlib import Path

from playwright.sync_api import sync_playwright

# Render the actual template, including the logo. Never use a reader's link or inbox.
fixtures = r"""<?php
if ( 'local' !== wp_get_environment_type() ) { WP_CLI::error( 'Use the local demo.' ); }
require_once get_template_directory() . '/inc/baby-name-email-template.php';
$messages = array();
foreach ( array( 'cafemom', 'momtastic', 'mamaslatinas' ) as $site ) {
    $blog = get_sites( array( "path" => "/$site/", "number" => 1 ) )[0] ?? null;
    if ( ! $blog || "/$site/" !== $blog->path ) { WP_CLI::error( "Missing $site" ); }
    switch_to_blog( $blog->blog_id );
    foreach ( array( 'edit', 'join', 'combined', 'live', 'alpha', 'ranked' ) as $kind ) {
        $message = msc_names_mail_content( "#$kind", "https://example.test/#$kind=sample" );
        $cid = array_key_first( $message['embeds'] );
        $image = base64_encode( file_get_contents( $message['embeds'][ $cid ] ) );
        $messages["$site/$kind"] = str_replace( "cid:$cid", "data:image/png;base64,$image", $message['html'] );
    }
    restore_current_blog();
}
echo wp_json_encode( $messages );
"""
result = subprocess.run(
    ["docker", "compose", "-f", "compose.yaml", "-f", "compose.shared-content.yaml", "exec", "-T",
     "--user", "33:33", "wordpress", "sh", "-c", 'wp --url="$WORDPRESS_URL/cafemom" eval-file -'],
    cwd=Path(__file__).resolve().parents[2], input=fixtures, text=True, stdout=subprocess.PIPE, check=True,
)
messages = json.loads(result.stdout)
assert len(messages) == 18

with sync_playwright() as playwright:
    browser = playwright.chromium.launch(executable_path=os.getenv("CHROMIUM_PATH"))
    page = browser.new_page()
    page.route("**/*", lambda route: route.abort())
    for key, html in messages.items():
        lang = "es" if key.startswith("mamaslatinas/") else "en"
        for mode, width in (("light", 900), ("dark", 375), ("forced", 320), ("inline", 320)):
            page.set_viewport_size({"width": width, "height": 720})
            page.emulate_media(color_scheme="dark" if mode == "dark" else "light",
                               forced_colors="active" if mode == "forced" else "none")
            markup = html
            if mode == "inline":
                # Mimic an inbox that strips head styles and blocks images.
                markup = re.sub(r"<style>.*?</style>", "", html, flags=re.S)
                markup = re.sub('src="data:[^"]+"', 'src="data:,"', markup)
            page.set_content(markup)
            assert page.locator('[role=article]').get_attribute("lang") == lang
            assert page.locator("img").get_attribute("alt")
            if mode != "inline":
                assert page.evaluate("document.images[0].naturalWidth > 0")
            if mode in ("light", "dark"):
                color = page.locator(".bn-card").evaluate("e => getComputedStyle(e).backgroundColor")
                if mode == "light":
                    light = color
                else:
                    assert color != light, key
            page.keyboard.press("Tab")
            assert page.evaluate("document.activeElement === document.querySelector('a')"), (key, mode)
            assert page.locator("a").count() == 2
            assert page.locator("a").first.bounding_box()["height"] >= 44, (key, mode)
            assert page.evaluate("document.documentElement.scrollWidth <= innerWidth"), (key, mode)
            if width == 320:
                # Double text independently of viewport width, including inline font sizes.
                assert page.evaluate("""() => {
                    const sizes = [...document.querySelectorAll('body *')].map(e =>
                        [e, parseFloat(getComputedStyle(e).fontSize)]);
                    for (const [e, size] of sizes) e.style.setProperty('font-size', size * 2 + 'px', 'important');
                    return document.documentElement.scrollWidth <= innerWidth &&
                        [...document.querySelectorAll('h1,p,strong,a,td')].every(e => {
                            const s = getComputedStyle(e);
                            return e.scrollWidth <= e.clientWidth + 1 &&
                                !(parseFloat(s.lineHeight) < parseFloat(s.fontSize));
                        });
                }"""), (key, mode)
        print(key, "PASS")
    browser.close()
