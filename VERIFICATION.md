# Final regression audit of the local WordPress 7.2 network

The audit covered the main site, ComingSoon.net, SuperHeroHype, GameRevolution, PlayStation LifeStyle, DogTime and Reality Tea. The web server and worker used the rebuilt local image `ab5033a1ea5b`, PHP 8.3.38 and the same mounted plugin source. MariaDB was 11.4.13. The installation used ACF 6.8.10 and Multisite Shared Content 2.12.1.

## Defect and regression coverage

Opening a new global record returned HTTP 200 but generated PHP warnings because the form read the absent record's global fields. The overview, release dates, credits and entity selectors now receive an empty field set until a record exists. Existing global and local forms still select their respective data. No schema migration was needed.

The editor regression now converts PHP warnings and notices into test failures during form rendering. It failed at the original lookup before the fix. Afterward all 35 enabled site and content-type combinations on the seven sites passed. The disposable editor tests also checked saved records, scopes and episode creation.

Three test changes made repeat runs reliable.

- HTTP, ACF and catalog tests now target the local Apache virtual host when run inside the web container. The separate Compose CLI still uses the WordPress service. Both routes and the local hostname check were exercised.
- Affiliate tests clear the previous mock account and fixture-specific caches, isolate each run's search and use its own review and speaker titles. All 77 checks and the browser save and reload workflow passed with Yoast.
- Presentation tests now distinguish a retained draft from a published record on Site C. They require a direct anonymous 404 for draft URLs and still check the public catalog on all three demo sites.

## Installation results

| Check | Result |
| --- | --- |
| Core and runtime | All 4,127 official release files matched. The extra Docker configuration file matched the image. Both bundled plugins and the pinned ACF files verified. All 2,246 installed PHP files passed syntax checks. |
| Data | All 85 tables passed. The inventory matched before and after, including 110 records, 269 mappings, 59 original media files and 157 generated sizes. All 216 media requests returned HTTP 200 with byte counts matching the files. No orphaned or stale mappings, missing revisions, invalid JSON, pending jobs or failed jobs were found. |
| Delivery | Public pages, authenticated dashboards, Network Admin, cron, the shared worker, per-site ACF writes and reads, static conditional requests and login cache headers passed. |
| WordPress.org | Core, checksum, plugin, theme and download requests returned HTTP 200. The native installer downloaded the expected archive through the configured Cloud connection. |
| Crawl and accessibility | 1,060 HTTP 200 responses and one redirect across 1,061 URLs. No horizontal overflow at 320, 390 or 1,440 pixels on 81 sampled pages. Automated axe checks found no violations on those pages at 390 pixels or on the seven homepages at both tested widths. |
| Load | All 1,680 homepage requests succeeded across two 120-second runs, 120 per site per run. The first run had a median of 338 ms and p95 of 851 ms. The second had a median of 181.5 ms and p95 of 1,048 ms. The slowest response took 2,023 ms. Other isolated suites ran concurrently. |
| Original web logs | No PHP warnings, notices, deprecations, fatal errors, database errors or HTTP 5xx responses during the audit window. |

## Regression scope and limits

Tests that modify content used disposable databases and site copies. Local runners used the rebuilt web image, WP-CLI and separate Apache virtual hosts. The suites covered single-site setup and conversion, multisite setup and rewrites, the shared-content integration batch, concurrency, real ACF forms, editorial workflows, publishing, archives, reviews, schedules, media, importers, training recovery and browser workflows. Tests included 500 training titles, a 250-movie publication batch, Yoast 29.1, Syndication and Crossposts. The release test installed the corrected plugin from its ZIP on a separate copy. All 175 integration checks passed both on the mounted installation copy and on the patched ZIP, including the 205-record batching test. The test container, its volume and eight temporary databases were removed. The original inventory still matched its baseline after cleanup.

Initial clone failures included absent uploads, missing provider fixture settings and unavailable mock-host DNS. The missing uploads caused ten HTTP 500 responses on an isolated copy. Restored images subsequently returned 200, and a missing image returned 404. The reruns used restored uploads, configured fixtures and test-process-only DNS answers for mocked media. Live external editorial services were outside the test scope. WordPress.org checks used real HTTPS requests.

Chromium ran under Playwright. Cloud access to the Playwright Firefox and WebKit download hosts was denied. Installed Firefox and Linux WebKitGTK ran through Selenium for desktop, narrow viewport and admin checks. The results do not certify Apple Safari, physical mobile devices, manual accessibility, production performance or the absence of undiscovered bugs.

---


# Docker rebuild and seven-site audit on WordPress 7.2

The original web and worker services now use the rebuilt `wordpress-acf:local` image `ab5033a1ea5b` with PHP 8.3.38 and WP-CLI 2.12.0. The MariaDB container and persistent site volume were retained. The pre-rebuild image has the local tag `wordpress-acf:prior-318bdff`. A new backup of the web files and all 85 tables restored successfully into an isolated copy. The inventory matched before and after the rebuild and on the restored copy, apart from the PHP patch version.

## Build and deployment

- The Cloud VFS storage driver copies the entire filesystem for each layer. I reclaimed unused build artifacts and combined the 24 verified layers of the pinned official WordPress 7.2 amd64 base into a single local layer, retaining its runtime configuration. I checked the registry manifest, the compressed layer digests and the uncompressed layer hashes. The official amd64 manifest starts with `d68beadff0f8`.
- Docker Compose rebuilt the application with `--no-cache` and the local base override `wordpress-acf-base:7.2-amd64-d68beadff0f8`. The private local `.env` selects this base for repeat builds. Remove the override when changing the pinned release or moving to another host. The repository still defaults to the official multi-platform digest. The local build validated the default Dockerfile with BuildKit and used the consolidated base for the full build.
- The Dockerfile now installs the four bootstrap files together, sets Apache’s local server name and checks its configuration. The build verified the ACF source archive. The final Apache configuration check passed without the previous hostname warning. All 4,127 WordPress release files matched the official checksums in both the image and the live volume.
- The new CI check `sh tests/shared-content/image.sh` passed locally. It checks the web and worker image IDs, both WordPress roots in each container, the bootstrap files, Apache and the installed ACF files. A separate test initialized an empty web volume, loaded the copied network configuration and database, and exercised global and local ACF edits, resets and movie saves in Chromium.

## Audit results

- All seven sites retained their inventories. The 85 tables, 110 shared records, 269 mappings, 59 original media files and 157 generated sizes passed. There were no pending or failed shared-content jobs. WP-Cron, the worker, both movie loop checks, the plugin checksums, 2,246 PHP syntax checks, seven ACF database round trips and the WordPress.org installer and metadata checks passed.
- The crawl found 1,060 HTTP 200 responses and one redirect. All public pages, dashboards, Network Admin, static cache checks and login cache headers passed. Chromium, Firefox and Linux WebKitGTK passed the tested workflows. The 81 sampled views fit at 320, 390 and 1440 pixels. Automated accessibility checks found no violations on those views at 390 pixels or on the seven homepages at 390 and 1440 pixels.
- All 840 requests in the two-minute load run succeeded. Median latency was 315.5 ms, p95 was 1,210 ms and the maximum was 2,083 ms while other tests ran. The web log contained no PHP warnings or fatal errors, database errors or HTTP 5xx responses.
- The restored test copy passed 175 shared-content checks with a 205-record batch, 22 Yoast 29.1 schema checks, 21 Crossposts checks, 32 standalone Syndication checks, 29 ACF publication checks, 16 takeover scheduling checks, 15 paragraph checks and six article link checks. Both test copies were removed. The final inventory of the original network was unchanged.

This was a local amd64 rebuild and audit. The tests did not cover production traffic, physical devices or native Apple Safari.

---

# WordPress 7.2 upgrade of the original seven-site network

The local network now runs WordPress 7.2 on PHP 8.3.36 and MariaDB 11.4.13. All seven database schemas moved from 61833 to 64486. The rollback backup contains the original web tree and an 85-table SQL dump. Both compressed archives passed integrity checks. A restore was not rehearsed.

## Upgrade findings

- The core-only upgrade left older bundled theme files, the Hello Dolly plugin and the Akismet readme in place. I verified the full WordPress.org ZIP, compared local files to both release manifests and synchronized 168 stock files, including the new inactive Ipsum theme. All 4,127 release files matched afterward. Akismet and Hello Dolly also passed strict plugin checks. The extra Docker configuration matched its image copy, and ACF matched its pinned source in the container.
- The Cloud proxy can resolve both approved WordPress.org hosts. Local DNS failed before WordPress could pass an installer request to the proxy. The local must-use plugin now gives the proxy only canonical, versioned core, plugin and theme ZIP downloads with verified TLS and no redirects. The Cloud resolver, proxy settings and core files remain unchanged. Other destinations that need local DNS may still fail.
- Five live WordPress.org metadata and header tests passed. The new installer check downloaded, inspected and removed a temporary Akismet ZIP. Native downloads for core, Yoast and Twenty Twenty-Five also succeeded. The downloaded core archive matched the original verified package byte for byte.
- The Dockerfile pins the official 7.2 PHP 8.3 Apache image by digest. Docker validated the build definition and copied all four bootstrap files in a separate build check. The running network uses its upgraded persistent WordPress volume. The full rebuild followed in the subsequent audit recorded above.

## Results

- All seven site inventories retained their names, themes, publication counts, roles and media counts. All 85 database tables passed. The audit checked 110 shared records, 269 site mappings, 59 original media files and 157 image sizes. Both queue counts were zero. Previously overdue cleanup events cleared after traffic resumed. WP-Cron, the worker and ACF write/read tests succeeded.
- The local crawl returned 1,060 HTTP 200 responses and one redirect. Public pages, asset rewrites, the seven dashboards, Network Admin, conditional static requests and login cache headers passed. All 2,246 installed PHP files passed syntax checks.
- Chromium checked mobile and desktop navigation and layouts. Firefox and Linux WebKitGTK exercised public pages, admin navigation and Shared Content. Automated accessibility scans flagged no violations in 81 representative views at 390 pixels or the seven homepages at 390 and 1440 pixels. The 81 views also passed horizontal overflow checks at 320, 390 and 1440 pixels.
- The final two-minute run sent 840 homepage requests across the seven sites while the crawl, browser and isolated integration tests were active. All succeeded. Median latency was 391 ms, p95 was 908 ms and the maximum was 1,500 ms. These local timings include competing test activity. The web log showed no PHP warnings, fatal errors, database errors or HTTP 5xx responses.
- The isolated database and file copy passed 175 integration checks including 205-record synchronization, 22 Yoast 29.1 schema checks, 21 Crossposts checks, 15 paragraph formatting checks, six article title checks and 16 takeover scheduling checks. Yoast was installed and network-activated only on the copy.
- The isolated network also passed 29 ACF publication checks and 32 standalone Syndication checks. I removed the test database and temporary copy, then checked the original seven-site inventory and queue again.

This audit covers the local installation. It does not establish production readiness, native Safari behavior, physical device coverage or a guarantee against every possible defect.

---

# Shared Content and Screening Room 2.12.1 verification

This local patch is based on the seven-site audit branch at `00a30c9`. The GitHub main branch still pointed to `046002d` during the audit. At the time of this earlier test, the original network ran WordPress 7.1.5. The latest release reported by WordPress.org was 7.2. A separate copy of the seven-site network upgraded all seven database schemas from 61833 to 64486. Its 3,538 core files matched the official checksums.

## Findings and corrections

- WordPress 7.2 normalized rich text during import. Rewriting line breaks and apostrophes left the source fingerprint out of sync with the saved biography, which broke paragraph formatting. Fingerprints now follow sanitized rich text only when the incoming value matches its source. Tests cover manual edits, display without mutation and compatibility with 7.1.5.
- Independent installations on one MariaDB server blocked each other when their table prefixes and network IDs matched. Locks now include the database name. A two-connection test confirmed overlap between independent installations and mutual exclusion within one installation.
- Heavy imports held the worker lock long enough to cause two WP-Cron HTTP 500 responses. Cron and background polls now yield when another worker owns the queue. The repeat HTTP test returned 200 and consumed its scheduled event. An independent callback ran, and polling resumed after release.
- ComingSoon and SuperHeroHype franchise cards now use a single keyboard stop with a clickable poster and visible title. DogTime article links have a visible underline. The repeated browser checks covered clickable targets, including placeholders, and the inline link style.

## Coverage

- On 7.1.5 the expanded crawl visited 1,061 local URLs. It found 1,060 successful responses and one redirect, with no broken destinations. A sample of 81 article, page, catalog and archive views passed the repeated 390-pixel automated accessibility checks. Each was also checked for horizontal overflow at 320, 390 and 1440 pixels.
- On 7.2 all 447 baseline URLs, seven dashboards, Network Admin, seven cache checks and five WordPress.org probes passed. Chromium checked mobile and desktop layouts. Firefox and Linux WebKitGTK checked public pages and admin navigation.
- The disposable test suite covered 175 integration assertions, 205-record synchronization, concurrent edits and cron writes, ACF publication, import fixtures, game policies, archive filters, comics, timelines, recovery and takeover scheduling. Failed cases were rerun individually after correction. The full sequence was not repeated from scratch.
- Chromium exercised ACF field saves and resets, native editing, media selection, publication controls, schema editing and affiliate lists. The presentation test passed after regenerating fixtures with the correct site profiles. The affiliate image test used local fixture DNS and a mocked photo response. Live commerce and media providers were not tested.
- Yoast 29.1 passed 22 schema assertions and its browser workflow. Cloud DNS prevented native remote installation despite working HTTPS connectivity. The test used a downloaded ZIP whose 2,014 files matched WordPress.org SHA-256 checksums. The new CI download helper also rejected an altered checksum. The subsequent WordPress 7.2 audit above addresses the installer failure.
- The packaged plugin, theme and Site Takeovers installed on a disposable copy. Core checksums, background lock contention, paragraph formatting and the movie loop regression passed on the packaged installation.
- The 7.2 copy served all 840 homepage requests during a two-minute load run. Median latency was 122 ms, p95 was 486 ms and the maximum was 1,524 ms. There were no PHP warnings, fatal errors or database errors in the web log during that run. This is a local measurement.

The test copies were removed. There was no production deployment or production data audit. The results do not cover physical devices, native Apple Safari, every possible editing sequence or external service availability.

# Seven-site audit after the WordPress 7.1.5 maintenance update

This run used the existing local network from commit `3e6daa9`. The previous access blocker is resolved for this chat. The production environment and the separate four-site installation were outside the scope of this run.

## Connectivity and core integrity

The restricted Cloud policy now permits `api.wordpress.org` and `downloads.wordpress.org` alongside the existing package manager preset. Version, core checksum, plugin information, theme information and release archive requests all returned HTTPS 200 before and after the update. The 7.1.5 no-content ZIP also downloaded successfully. WordPress reported no pending directory updates for Akismet, Hello Dolly or the three bundled themes. Custom extensions and the pinned ACF dependency have separate release sources.

A staged upgrade exposed a WP-CLI certificate error. The optional proxy configuration now supplies PHP cURL with the managed CA bundle before WordPress loads. The regression check failed before this change and passed afterward. Both web and worker containers verified the installed core with WP-CLI. Its extra-file warning concerned `wp-config-docker.php`, which matched the Docker image byte for byte.

All 3,338 core files outside `wp-content` matched the official checksums for both versions. After checking the update on an isolated copy, the database and 27 changing files were backed up and the existing network was updated to 7.1.5. All seven databases were already at schema revision 61833. The Dockerfile now pins the 7.1.5 PHP 8.3 Apache manifest. Docker build checks passed. The existing web and worker containers use the updated shared volume. The new image was not rebuilt for this run. The separate 7.2 feature upgrade remains available.

## Post-update results

- The seven paths and brand identities in the inventory below passed. All 85 tables, 110 records, 269 mappings, 59 original media files and 157 generated image sizes passed. There were no orphaned post metadata rows or invalid featured image references. The default system navigation entry has author zero, as WordPress permits.
- An overdue main-site `msc_tick` after idle time cleared when WordPress received traffic. Cron spawning worked. No overdue hooks, failed jobs or pending deliveries remained at the final check.
- ACF write/read checks passed on all seven sites. Yoast 29.1 passed 22 checks on the isolated 7.1.5 copy. The copy was removed after testing.
- The crawl returned HTTP 200 for all 447 URLs. Public pages, static assets, seven authenticated dashboards, Network Admin, movie coverage loop tests and cache header checks passed.
- Chromium passed all seven homepages at 390 and 1440 pixels. Automated axe checks found zero violations across the 14 views. Firefox and Linux WebKitGTK passed homepage and admin navigation checks. These tests do not establish physical device, Apple Safari or manual accessibility coverage.
- The two-minute local test scheduled seven requests per second across the seven homepages. All 840 requests passed. Median latency was 93 ms, p95 was 387 ms and the maximum was 862 ms. No PHP warnings, fatal errors or WordPress database errors appeared in the post-update web log.

# Earlier Shared Content 2.12.0 audit on WordPress 7.1.4

This audit used a fresh local network built from main at `046002d` with the changes in this branch. The older four-site 1.0.3 workspace was kept separate. No production database or uploads were supplied. These results describe the local demonstration content, including the optional DogTime fixtures.

## Site inventory

| Site | Path | Published rows | Attachments |
|---|---|---:|---:|
| WordPress with ACF | `/` | 3 | 0 |
| ComingSoon.net | `/site-a/` | 82 | 17 |
| SuperHeroHype | `/site-b/` | 58 | 0 |
| GameRevolution | `/site-c/` | 23 | 2 |
| PlayStation LifeStyle | `/site-d/` | 22 | 0 |
| DogTime | `/site-e/` | 83 | 20 |
| Reality Tea | `/site-f/` | 50 | 20 |

Published rows include navigation entries. WordPress 7.1.4 ran on PHP 8.3.36 and MariaDB 11.4.13. Network plugins included ACF 6.8.10, Shared Content 2.12.0, Site Takeovers 1.3.1, Evolve Syndication 1.1.0 and Evolve Crossposts 1.0.0. Akismet and Hello Dolly were inactive. Twenty Twenty-Five ran on the main site and Screening Room 2.12.0 on the six branded sites. All four installed themes loaded without errors. The demo has one administrator and no persistent cache drop-in.

## Repairs and verification

- Setup now creates DogTime before configuring the profiles. The site check failed as expected with one brand missing and passed with seven active paths and identities. Existing extra sites are preserved.
- The movie coverage template overwrote WordPress loop globals, causing PHP warnings on two movie URLs despite successful HTTP responses. The regression test failed before the change and passed after isolating template variables. After repair, 447 distinct local URLs returned HTTP 200 without PHP warnings. The crawl included homepages, public post and page permalinks, post type archives, original attachments, REST indexes and login pages.
- ACF write/read checks passed on all sites. Cron spawning, all seven dashboards, Network Admin and static rewrites passed. All 85 tables passed quick checks. The worker drained with zero failed jobs. All 110 records, 269 mappings, 116 revisions and 59 original media files passed the applicable consistency checks. No orphan mappings, stale versions, missing eligible copies or incorrect publication states were found.
- Chromium passed all seven homepages at 390 and 1440 pixels. The DogTime menu button now has a 32-pixel minimum target. The local main site's navigation wraps the default page list in a list item. Automated axe checks for WCAG A and AA tags returned zero violations across those 14 views. Manual assistive technology testing remains outside these results.
- Firefox and Linux WebKitGTK loaded the homepages and navigated from each brand dashboard to Posts and into Shared Content on Site A. WebKitGTK completed without a crash with the targeted admin transition workaround. Native Apple Safari and physical phones remain unverified.
- Yoast 29.1 passed 22 structured data and editorial checks on a temporary seven-site database copy. Yoast was removed with that copy. The running demo retains its original network plugin set.
- Conditional requests for static CSS returned 304 and login pages returned no-store on every site.
- A two-minute local run scheduled seven homepage requests per second with up to five concurrent clients. All 840 requests passed. Median latency was 110 ms, p95 was 302 ms and the slowest response took 824 ms. These figures describe the local demo only.

## Earlier WordPress.org access issue (resolved above)

The Cloud access confirmation did not complete. Both the standard and escalated checks returned proxy HTTP 403 during CONNECT on the version, checksum, plugin, theme and package requests. Neither host was in the effective allowlist. The managed CA bundle passed an HTTPS control on a permitted host. Automated checks confirmed the WordPress filter keeps certificate validation enabled and respects explicit certificate paths.

The pinned container image provided a local comparison for 3,783 files. Only the generated Multisite rewrite file differed. ACF also matched its pinned image copy. These checks cannot establish upstream update availability or verify WordPress.org checksums. Allow `api.wordpress.org` and `downloads.wordpress.org` in Cloud Internet access and apply the change to this chat. Run the [quickstart checks](docs/shared-content-quickstart.md) again after approval.

# Shared Content 2.11.4 verification

Chromium checked the single Overview or Biography control in both editors, including a global movie edit and an excerpt-only TV show with a local override and reset. WordPress checks confirmed that previously saved alternative prose and retired fields survive saves, short text comes from the overview, and paragraphs remain intact. The paragraph, open-source import, and OMDb suites passed. The OMDb run used unique fixture IDs and enabled film and TV types for Site C within the test process.

# Shared Content 2.11.3 verification

Chromium checked catalog field labels and selectors in the Shared Content and ACF forms for Movies, TV Shows, Episodes, and Games. Both forms saved imported names and searchable profile links, including a distributor override that reset to the global values. Movie release history showed both sets of rows in one control and kept their original storage and source metadata. WordPress checks confirmed native taxonomy terms and the Sony-only game projection.

# Shared Content 2.11.2 verification

Chromium verified one Streaming Services picker in both editors, preservation of imported names, duplicate-name display, directory search, global saves, and clearing and resetting a local override. WordPress checks confirmed the stored values, TV archive tags, and calendar behavior for local overrides.

# Shared Content 2.11.1 verification

Chromium checked the release, viewing, FAQ and identifier controls. Global and local saves retained nested metadata, source-specific row fields and integers beyond JavaScript’s safe number range. Aggregate scores and optional sections started closed, and Cast and crew appeared last in both editors. The grouped ACF form saved a collapsed score field and an open rating field together.

# Shared Content 2.11.0 verification

Chromium verified visual formatting in Description and Synopsis, genre selection chips, bounded rating and status menus, and a single Person row with multiple roles. Both admin forms saved the unified credits. The ACF form also verified a local-only credit change. The fixture retained its original legacy rating and status on an unrelated save and accepted specific release choices later. All 30 ACF adapter checks passed, including formatted content, global and local credits, and the authenticated save endpoint.

# Shared Content 2.10.5 and Site Takeovers 1.3.1 verification

Chromium verified searchable genre, cast and crew fields, keyboard selection, removal, credit order, and saving both global values and local overrides. It also checked the ACF selectors and the public genre lines for Doomsday and A New Hope. The local Doomsday preview inherited its original Action and Adventure categories after the repair. A New Hope already had its original imported categories.

# Site Takeovers 1.3.0 verification

Chromium verified live title and tag search in the campaign editor, keyboard selection, target removal, URL entry, saved selections, and matching preview links. Tagged WordPress posts and Pages matched either of two tags. Checks covered draft and password-protected search exclusions, tag archives, site isolation, nonce enforcement, and precedence from selected pages through tags to the site-wide campaign.

# Site Takeovers 1.2.1 verification

Chromium verified scrolling side ads on the Doomsday and A New Hope campaigns. Both ads stay in their gutters, stop above the footer, and allow tall creatives to scroll into view on short desktop windows. Checks covered the WordPress admin bar, mobile layout, and the top banner’s normal scrolling.

## Site Takeovers 1.2.0 verification

The scheduling checks passed for site-timezone conversion, exact start and end boundaries, open-ended periods, invalid dates, nonexistent daylight-saving times, and end times at or before the start. Chromium saved the publishing period through the real editor, checked the public page before, during and after a period, confirmed site-wide and page-specific placement, and checked that only authorized previews showed the scheduled ad. The anniversary sample was restored to February 12 through February 21, 2027.

The A New Hope refresh updated the existing Site A entry. Chromium checked the full wallpaper, official logo and creative on desktop and mobile, three distinct trailer covers, the anniversary release-history row, 13 character credits, and all 20 public People pages and their images. Three images are labeled initials cards.

# Shared Content 2.10.4 and Site Takeovers 1.1.0 verification

The local Site A Doomsday example contains 34 character credits and 11 crew credits. Chromium checked 45 public profile links and image responses, the three distinct official trailer thumbnails, and the movie’s formatted genre line. It verified the wallpaper, three official logos on desktop, one on mobile, reserved side space, and page-only targeting. Six bundled images are labeled initials cards. Re-running the installer reused the campaign and added zero images or publications.

All 40 trailer integration checks passed. Chromium verified mixed YouTube and Vimeo carousels at three widths, click-to-play, paging, no-script watch links, and both editor pickers.

# Site Takeovers 1.0.0 verification

Chromium verified the Doomsday banner and both side ads at 1440px, the banner at 390px, and layouts without overlap or horizontal scrolling. Checks also covered site-wide and page-specific campaign priority, site isolation, feed exclusion, the Media Library picker, selected-page URL validation, and turning a campaign off. A repeat demo install reused the existing campaign.

# Shared Content 2.10.3 verification

The Site A Iron Man preview has 21 public People profiles and 17 distinct, credited Wikimedia Commons portraits. A repeat install created zero attachments and published zero additional posts. Chromium loaded all public profile URLs and credited images and verified the newly linked cinematographer, editor and composer filmographies.

## Earlier 2.10.2 verification

WordPress verified the budget source field upgrade, explicit source precedence, fallback to the existing box office URL, and budget-link placement. Chromium verified the Iron Man budget link and spoiler-free Overview on desktop and mobile.

## Earlier 2.10.1 verification

Chromium verified the full Iron Man synopsis, the May 2 U.S. date in the header, five provider icons, and readable selected tabs and editorial review text. Coverage type and sort changes preserve scroll position and keyboard focus, including when results shorten near the footer. Back and Forward, retry after a failed request, Show more, the mobile layout, and ordinary filter links with JavaScript disabled all passed. PHP fixtures verified U.S. release selection and the generic theatrical fallback.

## Earlier 2.10.0 verification

Chromium verified the Iron Man preview on desktop and mobile, including authored copy, spoiler disclosure, cast and crew cards, watch links, sourced score details, sticky navigation, trailer activation, franchise order, coverage filtering and article backlinks. Movie and nested Review JSON-LD parsed correctly. Existing movie and TV templates and the credit and review regression suites were checked in the disposable network.

The preview uses generated workshop artwork and a labeled sample review score. The review card links to Scott Chitwood’s original ComingSoon review. Score and availability figures are dated snapshots.

## Earlier 2.9.4 verification

Chromium verified ten visible credits, keyboard expansion and collapse, retained character names and profile links, and mobile layout on movie, TV and episode fixtures with JavaScript disabled. Long comic credits expand and a ten-person cast renders without a control. All 20 credit visibility regressions passed.

## Earlier 2.9.3 verification

Chromium verified Recent Articles on movies, shows, episodes, people, companies, timelines, comic series, issues, arcs and games across all four sites. Tagged fixtures verified newest-first order, publication filtering, site isolation, four-item pagination and mobile layout. Independent franchise pagination and ordinary links with JavaScript disabled also passed.

## Earlier 2.9.2 verification

Chromium verified the MCU timeline link in the franchise header on Sites A and B at desktop and mobile widths. Each hub loaded 24 titles in release order and 20 distinct articles independently in batches of eight and four without a reload. The links also worked with JavaScript disabled. Running the article seed again created zero posts. PHP, JavaScript, shell syntax and ZIP integrity checks passed.

## Earlier 2.9.1 verification

Chromium verified the movie and TV layouts and the linked franchise in the MCU timeline header on both entertainment sites at desktop and mobile widths. The season browser suite passed in-place switching, paging, browser history and direct links. The review suite passed editorial badge placement, medal colors, aggregate score placement and mobile layout. The trailer suite passed responsive carousel sizing, cast links and YouTube picker behavior in both editors. Plugin and theme PHP syntax checks passed.

## Earlier 2.9.0 verification

WordPress integration checks passed for older timeline data, custom columns and sections, inherited artwork, publication-aware backlinks and MCU franchise seeding. The 71 source-import regression checks passed. Chromium verified the MCU example on both entertainment sites, a custom three-column timeline on desktop and mobile, linked artwork, a backlink to the matching timeline card, a movie character credit, and saving a new timeline with a named column and section.

## Earlier 2.8.0 verification

The 56-entry MCU demo was installed and served on both entertainment sites. Twelve WordPress checks covered validation, relative dates, ordering, site participation, publication, and repeat installation. Twenty-one existing archive checks passed. Chromium verified both site layouts at 1440px and 390px, phase and format filters, and the editor flow from a blank timeline through catalog search, choosing artwork, direct reordering and saving.

## Earlier 2.7.4 verification

Film-specific fixtures cover Avengers: Doomsday-style text with edited/unmarked `<br>` separators, plain newlines, nested editor wrappers and ordinary paragraphs. Chromium measured equal 23.5px gaps between text blocks in all four layouts at 1440px and 390px, with inline emphasis intact and no horizontal overflow. These are local reproductions; the user's Mac page was not directly accessible.

All 13 paragraph checks passed, covering legacy/source-aware formatting, unmarked and edited content, collapsed repeated breaks, preserved code/quotation/list/table breaks, retained emphasis, unchanged stored content/provenance, safe escaping, and newline-preserving OMDb sanitization. No reimport or data rewrite is required for existing overview line breaks.

## Earlier 2.7.3 verification

Chromium measured paragraph gaps on 18 published pages covering all 17 custom post types and all four site identities, at 1440px and 390px widths. Every overview/biography/description and review body retained three paragraphs with at least a one-em gap and no horizontal overflow. Comic and franchise descriptions now share the same spacing rule as other catalog descriptions; review and other prose blocks also receive it.

## Earlier 2.7.2 verification

All six focused paragraph checks passed: Wikipedia newline conversion, Windows/Unix separators, legacy biography repair, unchanged stored content/source hashes, preserved editorial hard breaks, and safe plaintext escaping. Chromium verified three real paragraph elements with 15px gaps at both 1440px and 390px viewport widths, without horizontal overflow.

## Earlier 2.7.1 verification

All 20 focused credit checks passed, covering existing stored apostrophe entities in sidebar/full cast names, numeric and named references, company deduplication, draft/public linking, and escaping of encoded markup. No source reimport or database migration is required.

## Earlier 2.7.0 verification

## Complete training replacement and Franchise pages

The replacement importer was checked in a disposable WordPress multisite network using explicitly synthetic HTTP/cache fixtures. The full 500-title workflow resolved all selected identities and passed 19 bulk-publication/editorial workflow checks, including a 250-Movie global publish. These fixtures test behavior and do not establish that 500 live source records have been enriched.

The focused replacement/Franchise suite passed 24 checks: ownership and change detection, safe legacy retirement, no partial replacement on artwork failure, stable global UUIDs, description/cast/crew/company relationships, real WordPress media attachments, draft copies across sites, repeat imports, unpublished People reuse, source completeness, mixed release chronology, hidden drafts/password-protected titles, reverse links, opt-out preservation, and retained movie/TV aggregate-score metadata. Chromium passed desktop/mobile Franchise layouts, real local image loading, title links and relationship-editor controls, plus the revised training UI and existing bulk-publication workflow.

The managed cloud environment blocks the live OMDb, Wikimedia, TVmaze and artwork hosts. The actual 500-title metadata/artwork rebuild therefore remains a local command to run on the Mac; no live-fetch completion is claimed. New source failures are reported and incomplete entries remain archived rather than being presented as complete. A source poster may be assigned to both image fields when no separate background exists.

The four-site browser suite also passed brand navigation, calendar, site type controls and IGDB/editor regressions. Regression suites passed: 71 source/import checks, 11 unpublished-credit checks, 35 entity/calendar checks and 18 ACF publication checks.

## Earlier 2.6.0 verification (historical)

## Training catalog, bulk publication and reviewed release posts

The actual 500-title import completed in the disposable network: 499 new drafts and one existing title reused. The frozen Wikidata CC0 dataset has 250 distinct Movie QIDs and 250 distinct TV Show QIDs, with sourced metadata and an explicit Wikipedia-coverage methodology. Source facts are bundled; installation does not call external APIs.

All 19 focused checks passed, including 500 imported memberships, duplicate prevention, preserved editorial fields, draft defaults, local/global publication, changed-record rejection, cross-user and role permissions, local removals, migration of generated Pages into pending Posts, scheduled native publication and a complete 250-Movie global publication in ten-record batches. A separate cross-site check verified that first-time imports immediately create draft projections even when the schema's normal default is publish.

Chromium verified the 250-title native filters, global bulk actions for shared titles, local publication for regular Posts, hidden pending guides, publication from the normal Posts list, post-owned titles, and resumable training imports. Published release Posts also appear in the homepage release-guide section. The updated guide browser workflow passed with regular Post templates and heading levels.

Regression checks passed: 71 source/import, 42 Episode, 35 entity/calendar, 18 ACF publication, 34 review and 57 comic checks, plus 38 release-guide checks. PHP/JavaScript syntax, workflow YAML and packaged ZIP integrity were checked. A stylesheet overwrite found by the mobile browser regression was restored before packaging.

## Upcoming release guides and streaming services

All 37 focused WordPress checks passed. Coverage includes idempotent hubs, eight local service logos, published-date filtering, private parent protection, episode inheritance, explicit empty overrides, distinct movie streaming dates, page-generation permissions and bounds, duplicate prevention, preserved editorial introductions, automatic date updates, calendar service badges/filters, past-date controls and pagination beyond sixty results.

Chromium passed the public card/list workflow, provider logos and filters, AJAX month/view/history navigation, resetting initially selected/generated defaults with and without JavaScript, service retention in calendar month/week views, mobile overflow, saved monthly guides, service profile links and the admin generator. The existing 239 movie/import, episode, entity/calendar, review and comic checks also passed. All PHP files passed syntax checks; JavaScript syntax and release ZIP integrity were verified. Screenshots of the implemented desktop/mobile layout were inspected. The reference's own screenshot host was blocked; layout patterns were extracted from its HTML/text and branding metadata.

## Comic series, issue arcs and GCD imports

All 57 WordPress/ACF comic checks passed. Coverage includes SuperHeroHype-only enrollment, an upgrade from the saved 2.4.0 schema, direct book arc assignments, independent issue numbering and arc positions, source identity/parent validation, cover sideloads and provenance, corrupt-image retention, permissions for native authors, selected-scope parent context, draft/private/protected visibility, calendar context, empty-arc filtering and pagination beyond 50 issues. Provider responses use deterministic HTTP fixtures. GCD's live API was separately verified for its direct cover URL on issue 4513.

Chromium verifies the series/arc/issue templates, downloaded artwork/footer credits, AJAX arc filtering including an empty assigned arc and reset, pagination/history, mobile overflow, Site A exclusion, ACF controls and selectable issue-batch progress.

The four-site brand, content-type navigation, IGDB import and dynamic-calendar browser workflow also passed.

Existing regressions passed: 71 source/import checks, 42 Episode administration checks, 35 entity/calendar checks and 34 review/aggregate checks. PHP syntax, JavaScript syntax and package validation also passed. See [the focused audit and suggestions](docs/comic-audit.md).


Episode calendar checks additionally cover parent titles in month/week cards, local parent-title overrides and exclusion of private Show names.

## Wikipedia game aggregates and editorial-only badges

All 33 focused Wikipedia checks, 34 editorial/OMDb checks and the review browser workflow passed. A reduced real Wikipedia reception table verifies per-platform Metacritic scores/citations and OpenCritic percent-recommended data. Focused checks cover alternate tables/prose, missing and ambiguous values, article URL normalization, revision provenance, caches, permissions, Sony filtering, no paid provider calls, source attribution and editorial-only image/card badges. The existing Movie/TV OMDb regressions remain in place. Chromium covers article/platform selection, persisted recommendation percentages, unchanged Movie forms and the absence of aggregate badges on unreviewed posters/archive cards. Provider network replies use deterministic fixtures; extraction is also exercised against the captured Wikipedia table.

## Editorial reviews and aggregate scores

All 42 focused WordPress checks and the review Chromium workflow passed. The checks cover half-point bounds, medal tiers, schema upgrades, UUID/ACF associations, site isolation, editorial precedence, protected/draft reviews, unpublishing, review toggles, explicit empty overrides, legacy OMDb values and provider preview/cache/credential/quota behavior. Chromium covers the four site identities, review layouts and verdicts, score ordering/medals on item images and archive cards, mobile overflow, native ACF fields, both shared score forms and global saving. API replies are deterministic fixtures; live commercial provider access is not claimed without configured accounts. Full CI runs after publication.

The trailer browser workflow additionally checks three compact embeds sharing one desktop row, two on tablets and one on phones, controls hidden when all trailers fit, partial final pages, stable row height and unloading players as they become hidden.

## Trailers and sidebar layout

All 37 focused trailer/sidebar checks, 24 existing image-search checks and 11 draft-credit checks passed. Chromium workflows passed. The focused WordPress checks exercise trailer schema upgrades, ACF Free fields and writes, normalization and unsafe input rejection, limits, provider result filtering, independent image/video caches, paging, permissions and cooldowns. Publication fixtures cover Movies, TV Shows and Video Games, empty sections, first-player loading, inherited/local values and a five-actor sidebar retaining the full cast. Chromium checks carousel navigation/player unloading, stable height, keyboard controls, mobile overflow, details spacing, no-JavaScript watch links, embedded search/preview/add/retry/duplicate prevention in both editors and global ACF saving. Provider responses and YouTube thumbnails are fixtures; live Serper account access and third-party video playback are not asserted. Full CI runs separately after publication.

## Credit names and profile publication

Eleven focused WordPress checks passed for draft Person/company names, duplicate company references, multiple roles, hidden private descriptions, automatic linking after publication and unlinking after unpublishing. Checks also cover inherited People credits on a site without Person pages, empty local overrides and unchanged global relationship data. The full GitHub Actions suite runs separately after publication.

## Multilingual Movie titles

The live Wikidata label response for Avengers: Doomsday (`Q113244839`) has no English-only label but returns its title with multilingual fallback. The focused fixture reproduces the blank first result before the fix. Regression checks cover title rendering, preview of multilingual-only cached data and automatic refresh of an older unnamed cache entry. Missing-title errors are separate from unsupported-type errors; film validation remains enforced.

## Movie search request pacing

The previous implementation reproduces “Please wait a few seconds before requesting more source data” on a cold twelve-result fixture: fifteen requests are needed and the local twelve-request allowance rejects the thirteenth. Version 2.1.2 completes the same search with four requests. Eighteen WordPress checks cover batched subclass levels, negative/full/claims cache handling, permission checks, short automatic waits, bounded nested waits, invalid future-window recovery and preserved upstream Retry-After behavior. Browser checks exercise search, preview, future-window recovery and cached results during provider cooldowns. Provider tests use deterministic fixtures; this does not assert live searches on the user's Mac or remove real upstream quotas.

## Bespoke catalog archives

Version 2.1.1 gives each archive family its own layout and metadata without rendering excerpts. Integration checks cover scoped search, combined filters, stable sorting/undated values, local title/date/category overrides, taxonomy scope, published parent Shows, retained source text and exclusion of protected records from results/facets. Sony checks include a stale native PC projection after a policy change and the correct projected release year. Browser coverage exercises all twelve built-in type archives, custom taxonomy listings, all four identities, mobile layouts, pagination/filter resets, history, failed requests/retry, overlapping requests and no-JavaScript forms/links. Models read records/overrides in batches, keep only card fields and do not claim high-traffic or large-catalog performance certification.

## Linked entities, empty Episodes and weekly calendars

Version 2.1 adds seven entity schemas and ACF Post Object relationships without changing stored legacy field types. Integration tests cover additive upgrades with saved data/custom labels, explicit and matched-name links, deduplication, local empty overrides, private/password-protected destinations, reverse links, Sony console membership, platform launch dates, disabled-type preservation and draft-only Episode sections. Calendar checks cover adjacent-month week data, site start-of-week settings, DST, daily overflow/all entries, malformed input and anonymous REST. Chromium exercises all seven templates, sidebar links, empty/published Episode sections, daily expansion/collapse, view/filter navigation, history, retry, responsive week rendering and no-JavaScript navigation/expansion. Existing season navigation and publication workflows remain in CI.

## Catalog overview and season loading

Version 2.0.1 removes the repeated synopsis beneath catalog detail titles and retains the Overview/Biography section. When description content is empty, that section uses the stored synopsis. Excerpt data and archive cards remain available. TV Show seasons and 50-Episode pagination load through fetch without replacing the document, using the existing published-only server-rendered list. Links continue to work without JavaScript. The browser workflow checks all five detail types, excerpt-only fallback, both TV sites, numeric season selection, pagination resets, Back/Forward, source credits, failed requests/retry, rapid selections and mobile rendering.

Version 2.0.2 shows Google Images thumbnail results inside each image picker through Serper, with pagination and one-click import. The backend protects the provider key, validates result links, caches matching queries and handles provider quotas/errors. Deterministic provider fixtures verify credential handling, cache separation, authorization, result sanitization, paging, quotas and errors. Browser checks cover embedded results without popup/document navigation, thumbnail dimensions, direct result imports in both editors, gallery appends, source-page attribution, failed searches/retries and CSRF. Live Google results and account access require the user's provider key and are not exercised by fixtures.

The season update now clears the loading status on success and leaves focus/selection alone. Browser checks verify there is no completion message, no heading focus and no selected heading text after navigation.

Image downloads continue to verify public URLs and redirects, local ownership, format/size limits, permission checks and temporary-file cleanup. Original source pages can use HTTP or HTTPS; actual image downloads require HTTPS.

ACF offers save-and-publish actions for this site and, for network administrators, all eligible sites. Integration checks cover existing overrides, excluded content types/platforms, missing projections, local removals, editor permissions, stale publication tokens and rollback after an injected destination failure. Browser checks exercise both buttons and verify that field changes retain their selected global/local scope.

This is an installable release candidate for local/staging testing, with actual WordPress, ACF and browser coverage. It is not a certification of every production-readiness requirement in the original project brief.

## Four-site catalogs and calendars

Version 2.0 adds four actual network logos and locally bundled OFL fonts, fictional editorial homepages, a Video Game schema and detail template, private Twitch/IGDB configuration, selective title imports and cover previews, a per-site content matrix, Sony console/handheld filtering and effective-date release calendars. `network-games.php` exercises real WordPress storage with deterministic IGDB OAuth/API/image fixtures. It checks caching, quoted queries, refreshed tokens, throttling/backoff, malformed/transport errors, identity reuse, retained overrides, exact versus partial dates, Sony projection, site toggles, calendar publication/password filters and anonymous REST. `network-browser.py` checks all four brands and menus at desktop/mobile widths, fictional article links, category archives, calendar month/back navigation, content switches, child Episodes, game import, cover previews, structured date editing and calendar updates.

Live IGDB access requires the user's Twitch credentials and has not been verified against their account. Fixture tests verify the integration contract, not an approved commercial partnership. Earlier regression suites use broader disposable-only enrollment; the four-site browser suite then applies the requested production profiles. No production defaults are broadened for testing. The design references and presentation adaptations are documented in [DESIGN.md](DESIGN.md).

## Import review, global delivery and public navigation

Version 1.8 tests duplicate draft review, one Person credited as writer/director, explicit namesakes, source ID reuse, curated biographies, global defaults/Edit links, immediate three-site delivery with the worker stopped, retained overrides, injected site failure/retry, recovery-backed Site A reconciliation and idempotency, published-only seasons, 50-Episode pagination and footer collection. Browser workflows cover real duplicate/409 responses, Select all/partial selection, both editor save paths, per-site status, public season links at desktop/mobile widths and footer-only text/image attribution.

## Episode administration

Version 1.7 adds the default Show-first Episodes menu and season-batch navigation. Real WordPress tests cover parent and season aggregation, drafts, missing seasons versus zero, local overrides, Show search, 25-Show pagination and editorial permissions. Chromium checks the top-level menu, Show counts, season counts, the selected season's native list, return navigation and access to All Episodes.

Version 1.6 adds Show-scoped native and global Episode lists, filters, numeric ordering, contextual row titles and parent-prefilled creation. `tests/shared-content/episode-admin.php` exercises actual WordPress admin main queries, draft visibility, empty/missing parents, season zero, missing numbers, sorting, combined inheritance filters, native/global title preservation, pagination, local parent overrides and role restrictions. `episode-admin-browser.py` exercises the real admin lists, sorting controls, scoped creation, Show row actions, ACF navigation and cross-site overrides. These workflows run in the Shared Content GitHub Actions job.

## Commercial-source and Episode import coverage

Version 1.5 introduces source-identified Movie/Person/TV imports, Wikipedia text with separate provenance, explicit Commons image-licence allowlists, source attribution in the theme, and Show/season-based Episode imports with resumable progress. Provider fixtures run against real WordPress storage, media, transactions and ACF. They check exact Episode parents/numbering/timezones, missing values, specials, idempotency, selective refresh/local overrides, concurrent edits, namesake People, image errors and cleanup, licences, permissions, caching and shared backoff. Chromium exercises the complete sequential Episode workflow and Movie/Person enrichment with licensed media and responsive attribution. The current GitHub Actions run records results. Direct live source requests are restricted in this cloud; live searches must be verified on the Mac. See [the guide](multisite-shared-content/docs/import-content.md).

## OMDb integration coverage

Version 1.4 adds title search, preview and selective global imports with reviewed Person links, IMDb deduplication and optional owner-aware poster downloads. Tests exercise real WordPress storage, HTTP/media APIs and ACF against deterministic provider fixtures. Coverage includes filtering/pagination, cache/key separation, malformed/missing/quota errors, secure configuration, per-user request limits, selective updates, retained local overrides and IDs/metadata, Episode parent resolution, credit ordering, stale previews and nested rollback/poster cleanup. Chromium verifies the actual search/import/ACF workflow and HTTP 409. The cloud blocks outbound OMDb calls; the supplied live key was not verified. See [the OMDb guide](multisite-shared-content/docs/omdb.md).

## Presentation, Person, category and image coverage

Version 1.3 adds the optional MSC Screening Room theme with three visual identities and native Movie/TV Show/Episode/Person templates. **34 additional integration checks passed** for global Person links, per-site ACF ID conversion, local empty-list overrides/reset, native category materialization, custom vocabulary permissions, legacy credit preservation, a safe 1.2 schema upgrade, disabling all types, and owner-aware image previews/clear/reset.

The real Chromium workflow passed for **12 detail pages at desktop and mobile sizes** across all three sites, distinct palettes and admin badges, working taxonomy archives, published Person filmographies, image previews in both editors, the actual media-library selector, and empty local image overrides/reset, with no JavaScript page errors. PHP syntax, shell/JavaScript checks and ZIP integrity checks passed. Plugin and theme ZIP installation are covered in the release workflow. Original demo artwork is generated locally with PHP GD.

## TV/Movie field coverage

Version 1.2 adds separate Movie fields and generated ACF groups, plus a versioned additive upgrade. `tests/shared-content/catalog.php` checks type isolation, custom-schema/native-property preservation, stored records and local overrides, enrollment policy, Movie updates/reset/indexed dates and noindex HTTP output. The browser workflow also checks the distinct TV/Movie controls and saves a Movie director from one site for another to inherit. The Shared Content GitHub Actions workflow records current results.

## Core environment and baseline results

WordPress 7.1.4, PHP 8.3.36, MariaDB 11.4 and ACF Free 6.8.10, using pinned images, a main site and three independent participating subsites.

- **100 core integration checks passed**, including a 205-record batching exercise, global edits from another subsite, falsey overrides, reset, stale edits, native editing, relationships, media, noindex/sitemaps, capabilities, publication, lifecycle, queue failures and retries.
- **Nine HTTP checks passed** through Apache, including published/draft access, nonce authorization, editorial forms and two simultaneous native saves yielding one success and one conflict.
- The non-image attachment URL check passed.
- **27 real ACF adapter assertions passed**: field registration, key/name resolution, raw/formatted dates, local writes, locks, empty overrides, reset, conflicts, permissions, relationship conversion, unrelated ACF behavior, upgrade role policy and authenticated form saves with 403/409 rejection.
- **Chromium/Playwright workflow passed**: sign-in, actual ACF calendar controls, global date save, preservation of Site B's override, resetting that override, newest-value inheritance and no JavaScript page errors during the workflow.
- PHP syntax checks passed for all plugin/example files. The original draft was rerun in its separate environment before integration; its old report was not treated as proof of the new adapter.
- A local background worker processed queued work without errors. Global saves remain distinct from confirmed materialization on participating sites.

## Reproduction

Use a disposable project/port. These tests create records, users and media and deliberately inject failures:

```sh
sh bin/shared-content.sh setup
MSC_DISPOSABLE_TESTS=1 sh bin/shared-content.sh test
sh bin/shared-content.sh demo
python3 tools/package-msc.py
```

Optional browser testing uses Python Playwright 1.62.0 and Chromium, or `MSC_BROWSER_EXECUTABLE=/path/to/chromium`. After creating a fresh demo, run `MSC_DISPOSABLE_TESTS=1 python3 tests/shared-content/browser.py`. It changes the demo date and resets Site B's override. Also run `MSC_DISPOSABLE_TESTS=1 python3 tests/shared-content/presentation-browser.py` for the three identities, responsive detail templates and media controls. CI provisions a fresh network and runs both browser workflows, packaging, and the WordPress plugin/theme ZIP installers.

## Limits and remaining work

ACF support covers generated, schema-owned scalar/category controls, single/multiple Post Object relationships and owner-aware media previews through a custom ACF field. It does not import arbitrary ACF schemas, turn a native Gutenberg save into a global edit, support ACF Pro repeaters/flexible content, or promise `get_fields()` enumeration. Unsupported data remains in the full MSC editor where its type is supported. See [the adapter guide](multisite-shared-content/docs/acf.md).

The network schema editor is an advanced JSON form. Capabilities are generic rather than per-CPT configurations. Queries use calendar dates, without a UTC/DST airing-time index. Embedded local attachment/block IDs in arbitrary rich content are preserved, not rewritten. Global revisions lack retention controls; admin lists are bounded; no destructive global-purge UI exists.

The dedicated ACF browser workflow is covered. A full accessibility review, broad Gutenberg browser testing, ACF Pro/third-party fields, actual Yoast/Rank Math combinations, persistent/external caches, sharded databases, multiple-network administration and other PHP/WordPress versions remain unverified. The 205-record exercise demonstrates batching, not tens-of-thousands/high-traffic capacity. This run used Linux containers/Chromium rather than physical Mac hardware.

Use staging review, backups, production queue supervision and workload-specific testing before rollout. See [the roadmap](multisite-shared-content/docs/changelog.md) and [Mac quickstart](docs/shared-content-quickstart.md).
