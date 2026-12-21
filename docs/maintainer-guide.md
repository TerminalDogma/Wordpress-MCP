# Maintainer guide

This repository runs six WordPress Multisite brands. A shared plugin manages the catalog, the Screening Room theme renders each site, and a separate plugin manages advertising takeovers. Catalog records can be shared across sites. Editorial posts, reviews, homepage layouts, and editorial coverage timelines belong to an individual site.

## Local installation and updates

Start Docker Desktop and open Terminal in the checkout. The first command below updates the code. The second lists the sites and verifies that WP-CLI can reach the local network.

```sh
git pull --ff-only origin main
sh bin/shared-content.sh wp site list
```

The shared-content Compose file mounts the plugin and theme from this checkout. WordPress loads an ordinary PHP, JavaScript, or CSS update from that mount. The database and uploads use named Docker volumes. `sh bin/shared-content.sh stop` shuts down the containers while preserving those volumes. Use the Mac guide for a fresh install or to configure Docker Desktop in your shell. [Compose configuration](../compose.shared-content.yaml) · [Mac quickstart](shared-content-quickstart.md)

## Where to start in the code

| Task | Entry point |
| --- | --- |
| Follow plugin startup, route registration, and post hooks | [Plugin.php](../multisite-shared-content/src/Plugin.php) |
| Trace article saves, scheduled publication and the editor history panel | [PublicationHistory.php](../multisite-shared-content/src/PublicationHistory.php), [PublicationHistoryPanel.php](../multisite-shared-content/src/PublicationHistoryPanel.php), [publication-history.js](../multisite-shared-content/assets/publication-history.js) |
| Add or change a supported field | [Schema.php](../multisite-shared-content/src/Schema.php), [EditorLayout.php](../multisite-shared-content/src/EditorLayout.php), [Acf.php](../multisite-shared-content/src/Acf.php), and [content field reference](../multisite-shared-content/docs/content-fields.md) |
| Trace a shared record to a public page | [Store.php](../multisite-shared-content/src/Store.php), [Queue.php](../multisite-shared-content/src/Queue.php), [Materializer.php](../multisite-shared-content/src/Materializer.php), then the relevant [theme template](../wp-content/themes/msc-screening-room) |
| Change site branding, supported catalogs, or catalog filters | [NetworkSites.php](../multisite-shared-content/src/NetworkSites.php), [GamePolicy.php](../multisite-shared-content/src/GamePolicy.php), and [CatalogArchive.php](../multisite-shared-content/src/CatalogArchive.php) |
| Change homepage arrangement, feeds, or cards | [HomepageLayout.php](../multisite-shared-content/src/HomepageLayout.php), [HomepageModules.php](../multisite-shared-content/src/HomepageModules.php), [network-homepage.php](../wp-content/themes/msc-screening-room/parts/network-homepage.php), and [homepage CSS](../wp-content/themes/msc-screening-room/assets/comingsoon/homepage-d.css) |
| Trace an imported field | [OpenImport.php](../multisite-shared-content/src/OpenImport.php), [OmdbImport.php](../multisite-shared-content/src/OmdbImport.php), [IgdbSource.php](../multisite-shared-content/src/IgdbSource.php), [GameRevolutionImport.php](../multisite-shared-content/src/GameRevolutionImport.php), or [ComicImport.php](../multisite-shared-content/src/ComicImport.php) |
| Edit a release calendar or release guide | [ReleaseCalendar.php](../multisite-shared-content/src/ReleaseCalendar.php), [UpcomingReleases.php](../multisite-shared-content/src/UpcomingReleases.php), and [ReleasePages.php](../multisite-shared-content/src/ReleasePages.php) |
| Change takeover targeting, schedules, or artwork | [site-takeovers](../wp-content/plugins/site-takeovers) |

## How a catalog edit reaches a site

1. `Schema` defines field types, defaults, and override rules. The shared editor and ACF use that schema when saving. Importers map source values into the same fields before saving.
2. `Store` manages each network record and its stable UUID. A site mapping points to the local WordPress post and tracks local overrides and publication state. Read the resolved record to see how the shared data and local overrides combine for the current site.
3. A global change queues work for participating sites. `Queue` handles synchronization and `Materializer` writes native posts and their indexed fields. The Compose `shared-worker` services the queue while the site runs. Use the current site’s WordPress post ID when calling WordPress APIs and the UUID when linking shared catalog records.
4. Publishing and catalog visibility are separate checks. A shared record can exist before a site publishes its copy. Use the existing `Presentation` and `NetworkSites` checks when adding a public link. PlayStation LifeStyle applies its Sony platform policy, and Reality Tea limits its TV directory to reality series.

Use `sh bin/shared-content.sh wp msc status` to check for pending or failed synchronizations. When a shared edit is missing on another site, check the queue, type participation, local publication status, and field overrides on the destination. [Architecture and conflict handling](../DESIGN.md) · [ACF publishing](../multisite-shared-content/docs/acf.md)

## Homepage layout and sections

**Layouts → Top Menu** stores two ordered trees and the homepage matching preference in the site-local `msc_top_menu` option. A null tree uses the theme’s navigation. The main site uses its block header and the six publication sites use their theme headers. Searches and saves require `edit_others_posts`. Test on a disposable network after importing the TV demos with `MSC_DISPOSABLE_TESTS=1 python3 tests/shared-content/top-menu.py`.

**Layouts → Hub Pages** pairs an existing local tag with a revisioned `msc_tag_hub` document through `_msc_hub_layout` term metadata and `_msc_hub_tag` post metadata. Both references must agree. Only published, unprotected layouts take over the tag’s first page. The Tagged Articles block uses the original archive query so the next page continues the same feed. Restoring the standard archive returns the layout to draft. WordPress retains the same term, links and article assignments. The editor and layout REST endpoints require `edit_others_posts`. The workflow runs `tests/shared-content/hub-pages.php` and `hub-pages.py` on a disposable network.

**Layouts → Article Sidebar** stores the ordered module definitions in the current site’s `msc_article_sidebar` option. An absent option uses the defaults and an empty list hides the sidebar. Only users with `edit_others_posts` can save. The editor checks for competing saves under a site-specific lock. **Layouts → Ads** uses the original site-local `msc_comingsoon_ads` option on every site. Only super admins with unfiltered HTML access can edit scripts. The main site integrates through the block theme’s main group. DogTime and the network templates use the screening room hooks.

**Layouts → Homepage Layout** stores the board in the current site's `msc_homepage_layout` option. It is available on ComingSoon, SuperHeroHype, GameRevolution, PlayStation LifeStyle, and Reality Tea. DogTime’s `front-page.php` branch uses its own template. The standard board sections come from `HomepageLayout::defaults()`. Featured Posts and Get the Tea story selections have separate controls because their settings curate content within a section.

The option has `rows` and `widths` keys. Each `rows` entry contains one to four section slots. The same index in `widths` contains `null` for equal tracks or an array of integer percentages that add to 100. Each percentage must be at least 15. A slot can be empty so editors can return and fill it later. For example, the following shows a full-width Trending section followed by a 75/25 row.

```json
{
  "rows": [["trending"], ["weekly", "interviews"], ["featured", ""]],
  "widths": [null, [75, 25], null]
}
```

`HomepageLayout::settings()` is the common normalization step for the admin board and the public template. Legacy order and visibility settings become full-width rows. The JavaScript board submits the current rows and widths. Dragging or using **Move** changes what occupies the slots, and moving a row carries its widths with it. Changing the number of slots starts that row with equal widths. Saves validate the input and compare a version token inside a site-scoped database lock. If two editors have the screen open, the second save prompts its editor to reload and review the current layout. [Board JavaScript](../multisite-shared-content/assets/homepage-layout.js)

When rendering, empty or unavailable sections are skipped and the remaining sections keep their relative proportions. One remaining section is shown at full width. Wide screens use the saved desktop proportions. On smaller screens the grid wraps and stacks. Each section also adapts to the width of the panel that contains it.

To add an optional section, start in `HomepageModules::available()` with a stable key, a readable label, and either editorial tags or the relevant catalog types. Use `HomepageModules::read()` to build the cards. Section data is loaded only when that section is on the board. Use published and publicly viewable content, keep the number of cards bounded, and return an empty result when there is no content to show. Check the module at full width, in a 25% column, and on a phone. Preview routes can use default layouts independently of the saved board.

## Editorial coverage and catalog timelines

**Coverage Timelines** are site-local editorial posts on ComingSoon, SuperHeroHype, and Reality Tea. `EditorialCoverage` stores a list of story IDs in editorial order. The full page uses that order. The homepage and article embed show up to six of the newest published stories and skip the story currently being read. Unavailable stories stay selected in the editor when temporarily moved to draft or made private. The public timeline hides them until they are published and viewable again.

Editors insert a block in an article or select a timeline on the homepage board. The standalone homepage timeline can link to its hub or a related catalog profile. Its link uses the hub when the profile is unavailable. On Reality Tea, the Get the Tea editor saves the card order in `msc_rt_get_the_tea_topics` and the public heading in `msc_rt_get_the_tea_heading`. Each card can show a custom headline, featured image, story category, and current status. The hub compares publication dates to surface the latest development across timeline milestones and tagged follow-ups. The full timeline uses editorial order, and the tagged feed excludes its milestones. Public styles load on timeline pages and pages containing a timeline, and the rail script is requested when a compact rail renders. [Editor and renderer](../multisite-shared-content/src/EditorialCoverage.php) · [Hub template](../wp-content/themes/msc-screening-room/single-msc_coverage.php) · [Rail JavaScript](../multisite-shared-content/assets/editorial-rail.js)

**Story Timelines** are shared catalog records. They can organize the fictional chronology of a franchise, with configurable columns, section labels, and linked entries. Follow the story timeline guide when working on the MCU example or adding another franchise. [Story timeline guide](timelines.md) · [Timeline implementation](../multisite-shared-content/src/Timelines.php)

## Release data and homepage feeds

`ReleaseCalendar` reads date fields through the shared lookup index and applies the current site’s publication and catalog rules. Exact windows include the start date and exclude the end date. Consumers can pass the types they need so the query skips unrelated entries. The **Coming to Streaming** section accepts movie streaming dates and TV premieres with a named streaming provider. The weekly homepage feed can include episodes and uses their parent shows for the artwork and destination. Episode entries can inherit date-related provider information from their published parent.

`UpcomingReleases` builds the public guide from these records. `ReleasePages` can also generate a WordPress draft for an editor to review. Review and badge rules live in `Reviews` and `ReviewScores`. News or review relationships use `ArticleMentions` and `CatalogArticles` to connect published stories to the relevant catalog record. [Release guide workflow](upcoming-releases.md) · [Review and badge workflow](reviews.md)

## Verification

Use a throwaway Compose network for tests that generate content. Keep the fixture suite separate from a working editorial database. The main local test command covers shared records, synchronization, ACF editing and release behavior.

```sh
MSC_DISPOSABLE_TESTS=1 sh bin/shared-content.sh test
```

The GitHub workflows also run browser tests. For homepage and timeline work, the coverage browser test exercises section placement, row widths, optional modules, public embeds, mobile stacking, and restoring defaults. Desktop and mobile visual checks are useful when changing a shared component that spans several brands. For importer changes use the source fixtures first, with live requests as a separate check when source credentials are available. [GitHub test workflow](../.github/workflows/shared-content.yml) · [Homepage browser test](../tests/shared-content/editorial-coverage-browser.py) · [Verification notes](../VERIFICATION.md)
