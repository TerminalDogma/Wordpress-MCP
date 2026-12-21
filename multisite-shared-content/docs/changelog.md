# Changelog and release boundaries

## Unreleased

- Publication History shows each article’s editor, action and local time in the editor sidebar. Network database version 6 adds a site-specific event log.
- Auto-Listicals can select the best or worst entries with optional lower and upper score limits and independent countdown order.
- Shared Content supports CSV templates, previews, draft creation and in-place updates with restorable revisions. Editors can download a CSV prefilled with an older entry’s shared record ID.

## 2.12.1

- Separate database installations on a shared server now use independent worker locks. Cron and background polling yield to an active worker.
- Rich text normalized by WordPress 7.2 keeps a matching import fingerprint. Editing a biography still removes the match.
- The companion theme uses one link per franchise card and underlines DogTime article links.

## 2.10.3

The Iron Man preview can install bundled, credited portraits and publish its linked People drafts on Site A. Cinematographer, editor and composer credits link back to the movie from People filmographies.

## 2.10.2

Movie budgets link to their production budget source. Existing box office URLs can serve as a fallback. The public Overview shows the spoiler-free synopsis and quick answers.

## 2.10.1

Movie headers show the theatrical release date. The full plot is visible in Overview, and watch links use service logos when available. Selected tabs and editorial review cards have explicit high-contrast colors. Coverage filters and sort changes update in place and support browser history.

## 2.10.0

Movies have a film-specific layout with a cinematic hero, watch links, sticky navigation and fact rail. Editors can write original loglines and synopses, hide spoilers, add questions and answers, fill additional crew relationships, and record box office, release events and score context. Film pages show franchise neighbors in release and story order, site coverage by type and date, and Movie and Review structured data. Tagged WordPress articles link back to the relevant films.

## 2.9.4

Movie and TV pages show ten cast cards and ten crew credits initially. Readers can expand either list to see the rest, then collapse it again. Episode credit groups and comic credits also expand beyond ten entries.

## 2.9.3

Recent Articles is available on all catalog detail pages. It lists published posts tagged to the current entry on that site, shows four at a time, and hides when there is no matching coverage. Movie and TV pages link to the section from their page navigation. Reviews show coverage for the title being reviewed.

## 2.9.2

Franchise headers display published story timelines. Franchise catalogs load eight titles at a time in release order, and Recent Articles loads four published, locally tagged WordPress posts at a time. The MCU demo adds 20 editable sample articles to each entertainment site.

## 2.9.1

Movies and TV shows now use a compact poster header, section navigation and a details sidebar with franchise and story timeline links. Cast cards display character names alongside a compact crew list. Timeline headers link directly to their published franchise. The YouTube picker is scoped to the Trailers field in the Shared Content editor.

## 2.9.0

Timelines support one to six named columns and separately managed section headings. Entries select both from dropdowns and can link to any shared catalog type. Cards inherit the linked entry’s artwork and support a local Media Library selection. Published linked entries display a Story timelines section. The MCU example now includes a populated franchise and links to available catalog records, with six starter titles available when missing.

Movie cast cards display characters beneath actor names. The shared Cast characters field supports local overrides. Wikidata imports fill it when the source supplies character names or identifiers.

## 2.8.2

Restored the original compact artwork slot on timeline cards and kept the full image visible within it. Widened the era color stripe for easier scanning.

## 2.8.1

Timeline cards use proportional artwork and adapt to portrait, landscape and square images.

## 2.8.0

Added shared Timelines with Movies and TV Shows columns, a story-date spine, editable sections and era colors. The Shared Content builder supports title search, artwork, exact or approximate dates, relative dates and manual ordering. Timelines can be linked from a franchise page. The bundled MCU example is installed once on the participating sites.

## 2.7.4

Film and other catalog overviews now give visible spacing to legacy/editor line breaks even when import metadata is absent or no longer matches. Consecutive breaks are grouped, inline formatting is retained, and code/quotes/lists/tables keep their explicit breaks. Paragraphs nested in editor wrappers also receive spacing. OMDb plot sanitization retains newlines for future imports. Stored text and provenance are unchanged.

## 2.7.3

Paragraph spacing now uses a sitewide prose/description rule rather than a biography/story-only selector. Movies, shows, episodes, people, games, companies, platforms, services, comics, issues, arcs, franchises and review text receive paragraph gaps. Comic and franchise descriptions now use the shared description wrapper; their separate spacing overrides are removed.

## 2.7.2

Wikipedia single-newline paragraph boundaries now import as separate paragraphs. Existing unedited Wikipedia biographies and overviews receive the same display correction without changing stored content or provenance. Paragraphs have a one-em gap; editorial hard breaks retain their formatting. The stylesheet version is updated to refresh browser caches.

## 2.7.1

Cast/crew and company credits decode HTML5 character references before HTML escaping. Existing names such as `Lillian O&apos;Malley` display correctly without reimporting or rewriting shared data. The sidebar, full cast sections and company-name deduplication use the same decoded text while keeping markup escaped.

## 2.7.0

Training imports now require live description, genres, linked cast and crew, and downloaded poster/featured artwork. Untouched version-one seeds are archived and rebuilt with stable global identities; manual and edited records are retained. Failed source/image imports cannot produce partial replacements. Browser requests handle one title, source pauses retry the current title, CLI jobs support resume tokens and return failure when entries remain incomplete. Existing unpublished People and companies are reused. Source posters can fill both image fields when no separate background is supplied.

Franchises are a shared custom post type enabled once on movie/TV sites, with movie and TV relationship collections, poster, hero artwork and optional accent color. Public pages combine available members in release order, exclude drafts/private/password-protected content, inherit each site's visual identity, and link back from title pages. Administrators retain per-site type control. Franchise cards have no excerpts.

## 2.6.0

A bundled Wikidata CC0 training catalog provides 250 distinct Movies and 250 distinct TV Shows, ranked by Wikipedia-language coverage within a documented candidate sample. The repeatable import creates drafts on enabled sites, reuses source identities and matching title/year records, preserves editorial fields and local overrides, and reports conflicts. Both a resumable admin importer and `wp msc training` / `sh bin/shared-content.sh training` are included. Native title lists have a Training catalog filter.

Native Posts, Pages, Reviews and shared-type lists offer Publish selected on this site. Shared types also offer Publish selected globally for authorized network administrators. Batches process ten records per request, can pause/resume, validate ownership and permissions, skip changed selections, preserve field overrides/local removals, and retain the originating list filters. Global versions are checked under a record lock during publication.

Monthly release guides are now regular Posts created as Pending Review. Existing generated Pages move to Posts, retaining their IDs and text; published/scheduled guides are held for review. Private, draft and trashed states are retained. The rolling Upcoming Releases hub remains a Page. The normal Posts list includes a Release guides filter, and article titles/authors use the regular post template.

## 2.5.0

Each demo site has a live Upcoming Releases hub. A TV Insider calendar reference informed its date-grouped cards, month navigation and provider badges; existing site branding is retained. Search, type/service filters, compact lists, AJAX navigation/history, busy-month pagination and mobile layouts are included.

Shared Content → Release Pages generates 1–12 ordinary monthly WordPress pages, optionally scoped to a content type and streaming service. Repeated generation reuses pages, preserving editorial copy and publication states. Listings follow effective published catalog fields without a regeneration job.

Eight streaming-service entries receive locally bundled logos and profile links through one-time network setup. Existing service records and publication choices are retained. Episode cards inherit services from an accessible parent unless explicitly overridden. Movie service badges apply to streaming release dates. The existing month/week calendar also supports service filters and logo badges.

## 2.4.1

GCD import previews now offer available issue covers and an early-issue cover for a series. Issue batches have an optional cover-download control. Images are stored in WordPress with separate artwork credits in the footer; unavailable or failed images leave existing covers intact.

Comic Books can have multiple assigned Story Arcs through a searchable ACF relationship field. Issues retain their independent arc membership and reading-order positions. The additive schema upgrade preserves existing content and custom schemas.

The audit fixes unauthorized access to grouped draft/private issue data, prefixed numeric issue ordering, incorrect parent context in the global editor, grouped-browser registration when Comic Books are disabled, missing comic-poster footer credits and a cover-artists-only layout omission. The four-site browser test now includes the existing Reviews and new comic navigation.

## 2.4.0

SuperHeroHype receives Comic Books, Comic Issues and Story Arcs through an additive, one-time enrollment. Series and arc pages provide published issue lists, independent issue/arc numbering, cross-series reading order, AJAX arc filters and paginated issues. Backend grouping, scoped bulk editing, ACF relationships and existing publishing controls are available.

The keyless Grand Comics Database API supplies searchable series and issue metadata, source identities and resumable issue batches. CC BY-SA attribution follows imported fields to the footer. Cover rights remain separate, and the importer keeps cover months distinct from exact on-sale dates. Arc assignments and positions are editorial. Published issue releases include parent Comic Book names on calendars.

Synchronization now preserves each existing local post password, including crash-recovered projections. Shared updates cannot silently remove this local publication protection.

## 2.3.1

Episode calendar cards now include the published parent Show name above the Episode title in month/week views, respecting local parent titles and public visibility.

Game aggregates now use Wikipedia instead of RAWG/RapidAPI, with article search/selection, cited revision links, explicit Metacritic platform choices and correctly distinguished OpenCritic critic averages versus recommendation percentages. No paid game API credentials are needed. Movie/TV OMDb imports are unchanged. Legacy lookup fields are hidden without deleting saved values.

Image/poster/catalog badges now show only the site’s own published editorial review. Aggregates remain in the item-page score section. Wikipedia attribution and license details are collected in the footer.

## 2.3.0

Adds site-specific native Reviews with ACF Free item links, half-point 1–10 scores, verdicts, positives/negatives, platform context and dedicated review/archive designs. Reviews can be disabled per site without deleting posts. Published unprotected editorial reviews take precedence on item images, catalog cards and score sections. Recommendations are Gold at 9.5/10, Silver at 9 and Copper at 8.5. Native review associations use shared item UUIDs, while editorial scores remain independent per site.

Movie/TV/Episode scores support Rotten Tomatoes and Metacritic, including previously saved OMDb metadata. Game scores support Metacritic via RAWG and OpenCritic’s top-critic average via its official RapidAPI service. Authenticated previews populate selected form fields before the existing global/local save. Keys stay private; caches, quotas, identity previews, provider links and footer data-source credits are retained. Missing/unrated values are omitted. Game source keys/subscriptions are configured separately.

## 2.2.2

Adds a small 0.65em gap between adjacent Overview/Biography paragraphs. Line spacing is unchanged.

## 2.2.1

Trailer carousels use compact 16:9 embeds in one row: three across on desktop, two on tablets and one on phones. Controls page through additional trailers and disappear when all trailers fit. Hidden players unload on navigation and responsive changes.

## 2.2.0

Adds multiline trailer fields to Movies, TV Shows and Video Games, supported by ACF Free and the full shared editor. YouTube selection uses the existing private Serper key for Google video searches restricted to YouTube, with thumbnails, channel/duration, inline preview and one-click selection. URLs also accept public Vimeo videos, normalize/deduplicate and retain order, with a twelve-trailer limit. Public pages show one player in a fixed-height carousel, unload previous players and provide ordinary watch links without JavaScript. Additive schema upgrades preserve existing fields, records and overrides.

Details lists have separation and wrap within the sidebar on desktop/mobile. Actor sidebars show the first five saved credits with a full-cast link; all actors remain stored and visible in the main Cast section. Redundant legacy Cast notes are omitted from the sidebar when structured actors exist. Saved credit order does not imply a provider-verified prominence ranking.

## 2.1.4

Credited People and companies now display their names while their profile pages are drafts or otherwise unavailable on the current site. Publishing a profile automatically links existing credits without reimporting or resaving the title. Unpublishing restores plain names; private profile content remains hidden. The same rule covers other linked company/service/platform entities and preserves local credit overrides and Sony platform policies.

## 2.1.3

Fixes blank search titles and false “not a supported film” previews for multilingual Wikidata labels, including Avengers: Doomsday. Entity requests include multilingual/English fallback; older unnamed cached entities refresh automatically. Missing titles no longer masquerade as failed film classification. Adds focused title, preview and cache-recovery regressions.

## 2.1.2

Fixes Movie searches exhausting the plugin's own source-request allowance while validating each result separately. Film subclass checks now traverse candidates together in claims-only batches, with separate full-entity caches. Search actions wait briefly for local rate slots; Wikidata previews share a bounded wait budget across their lookups. Network request caps and real provider cooldowns remain enforced. Malformed/future local rate windows recover automatically. Regression fixtures reproduce the previous cold-search failure and verify request counts, subclass/cycle handling, cache separation, pacing, permissions and the WordPress admin flow.

## 2.1.1

Replaces generic catalog archives with poster, series, cover, portrait, profile, hardware and Episode layouts. Listings omit excerpts and use concise metadata, clear catalog headings, next-release/calendar links and site-specific styling. Adds scoped title/name search, category/year/platform filters, sorting, 20-entry pagination and AJAX/history with ordinary form/link fallbacks. Counts and options follow effective values, current publication state and Sony policies; stored excerpts and detail overviews are retained.

## 2.1.0

Adds seven shared entity types for production companies, distributors, game developers, game publishers, game consoles/platforms, streaming services and TV networks. Additive ACF relationships and matching legacy names produce published, site-aware sidebar links and related-title profiles. Setup enrolls relevant types once and retains later exclusions. Sony policies also apply to console pages and linked games. TV Shows omit Episode sections when no public Episodes exist. Calendars add week navigation, date selection and 3/5/10/all daily display limits with native expandable overflow. Console/platform launches enter release calendars.

## 2.0.2

Image fields show Google Images results inside the editor through a privately configured Serper account. Results include previews, dimensions, source pages, paging and direct imports for posters, headshots and galleries. Searches use server-side credentials, caching and request limits. Successful season changes clear the loading message and no longer move focus to the season heading.

## 1.8.0

Person imports check existing drafts across roles/providers and require review of possible name matches. Confirmed identities reuse one Person and accumulate professions. Duplicate People lists existing possible matches. Import previews include Select all. Editors and standard Edit links default to global mode when permitted. Global saves attempt immediate delivery and show per-site status/retry controls. Setup runs the requested recovery-backed Site A catch-up, resetting conflicting destination overrides. Public TV Show pages paginate by season; source and image credits appear together in the footer. See the source package's `docs/update-1.8.md`.

## 1.7.0

Episodes now opens a Show-first browser by default, with one row per Show and Episode/season counts. Open a Show's season batches, then manage only the chosen season in the native editor list. Show search and pagination support larger libraries; All Episodes remains available. Counts follow site-specific relationships, drafts, missing season values and season zero. No record migration or title changes are required.

## 1.6.0

Adds Show-aware Episode administration: parent/season/episode/air-date columns, numeric default ordering, Show and season filters, contextual row titles, and direct Show-to-Episode navigation. Native lists respect local parent and numbering overrides; the paginated Shared Content catalog uses global relationships and supports Show-title search. Scoped Add Episode links preselect the Show, including the native Add New action in a filtered list. Native, ACF and full-field editors expose parent/sibling navigation. Stored titles and canonical UUID relationships are preserved. Includes real WordPress query/permission tests and a browser workflow. See [the guide](episode-administration.md).

## 1.5.2

TV Show episode lists display episode numbers, linked titles and dates without images or synopses. Episode titles use 18px text on desktop and 16px text on mobile. Source credits apply only to the fields displayed in each row. Episode detail pages and catalog cards retain their images and descriptions.

## 1.5.1

Replaces promotional headings, taglines, decorative content labels and empty-state copy with descriptive catalog labels. The three demo sites are named Site A, Site B and Site C and retain their distinct colors and layouts. Homepages explain shared records and per-site field overrides. Existing record titles, content and overrides are retained.

## 1.5.0

Adds keyless, source-aware imports using TVmaze, Wikidata, Wikipedia and individually licensed Commons images. People are identified by provider IDs and can be enriched with biographies, birth dates and headshots. Replaces Episode title search with verified Show/season lists, individual review and resumable sequential batches. Retains original airing dates, specials, missing values, per-site overrides and concurrent-edit protection. Attribution follows field values and actual media across the bundled theme. Legacy OMDb screens are disabled by default; old data is retained without relicensing. Adds provider-contract and browser coverage. See [the guide](import-content.md).

## 1.4.0

Adds server-side OMDb title/year/type search, paginated results, user/site-bound previews and selective global imports for Movies, TV Shows and Episodes. IMDb IDs prevent duplicate imports; stale previews reject updates. Existing local overrides, unrelated IDs and metadata remain intact. Includes reviewed Person links, safe optional poster downloads, caching/rate limits, credential-safe error handling, and network/server-managed key configuration. Episodes gain an External IDs JSON field through a narrow additive upgrade. Database transactions now use savepoints for atomic nested Person/title writes. Provider-contract and browser tests use disposable fixtures; live OMDb is blocked by the development cloud's network policy. See [the guide](omdb.md).

## 1.3.0

Adds Person records and ordered actor/director/writer/producer/creator relationships, category-backed native taxonomies with network-wide choices, and thumbnail media controls in both editors (including ACF Free). The optional Screening Room theme supplies distinct green, cream/red and purple demo sites, responsive Movie/TV Show/Episode/Person templates, archives, search, season guides and published filmographies. The additive upgrade preserves existing text credits, custom schemas and overrides. The demo adds original locally generated artwork and linked fictional People without replacing saved values. Includes a separate theme ZIP and integration/browser coverage. See [the guide](presentation.md).

## 1.2.0

Adds a separate Movies type with movie-specific release dates, runtime, credits, distribution and rating fields. TV Shows retain series dates and season/episode fields; Episodes remain linked to Shows. The additive versioned upgrade preserves custom schemas, native-property aliases, records and local overrides. ACF headings identify each type. The existing demo gains a Movie without replacing TV edits. Integration/browser tests cover field isolation, upgrades and Movie inheritance.

## 1.1.0

Adds real ACF Free controls for supported custom fields, explicit global/local atomic forms, falsey overrides and reset, date and Post Object conversion, local `get_field`/`update_field` integration, and permission/nonce/revision protection. Includes Mac setup/demo, a local queue worker, integrated CI and clean packaging. Upgrades preserve deliberately removed role capabilities.

## 1.0.0

Initial functional implementation: UUID global records, native per-site posts, explicit overrides and reset, revisions and optimistic concurrency, extensible schemas and fields, TV Shows/Episodes, indexed relationships/calendar-date queries, transactional durable queue, bounded participation catch-up, retry monitoring, separate global/local admin screens, PHP/REST APIs, media references, noindex policy, dynamic Gutenberg block, integration suite, template examples, and release packaging.

## Known limitations

- Integration validation is on WordPress 7.1.4/PHP 8.3/MariaDB 11.4. Other supported versions, alternative databases, persistent caches, multisite multi-network administration, and third-party SEO plugins need staging validation.
- The three-site batch exercise is functional coverage, not a production-scale load test. A 20-second worker budget does not bound an individual slow third-party callback.
- Schema editing uses JSON. Media has a native current-site picker and explicit cross-site owner/attachment references. There is no visual field builder.
- There are no per-CPT granular capability names or schema-controlled role assignments. Publish-only users use the native editor or REST API; the field-management screen requires local override authority.
- Native Gutenberg conflict middleware is included; its browser interaction has not received automated browser coverage. Real REST requests are covered.
- ACF support is limited to the documented Free scalar, single/multiple-relationship and owner-aware media types. Repeaters/flexible content, arbitrary third-party field widgets and nested validation are not implemented.
- Dates/times/zones are stored separately. Upcoming queries use calendar dates, not UTC instants or daylight-saving-aware airing schedules.
- Relationship lists are bounded (500 in the grouped panel). There is no drag-and-drop season organizer or infinite scrolling.
- Embedded rich-content local attachment IDs, reusable blocks, shortcodes, and site-specific URLs are preserved, not rewritten or copied. Use site-aware integration blocks for those assets.
- Global revisions are retained indefinitely; only the latest 100 are listed. There is no configurable retention/pruning UI or permanent global purge.
- Field-type conversions, removed populated fields, and changing existing override lock policies require explicit data migrations. Schema versioning currently covers database layout, not automated semantic field conversion.
- WordPress/object caches are handled; external page/CDN caches need site-specific invalidation integrations.
- Hooks for Yoast/Rank Math are included but those plugins and third-party taxonomy sitemaps are not certified by this test run.

## Roadmap (not shipped)

1. Browser-tested field builder, cross-site media-library browsing, and richer episode management.
2. Production load/concurrent-writer benchmarks, queue telemetry, retention controls, and operational dashboards.
3. Per-type capability/role configuration and independent publish-only workflows.
4. Extend the validated ACF adapter to nested structures and advanced fields.
5. UTC airing index with time-zone/DST policy and richer calendar queries.
6. Semantic schema migration tooling and safe opt-in permanent purge with backups.
7. Third-party SEO/cache compatibility matrix, embedded-media adapters, and richer REST query validation.
8. Multiple database-engine/version and persistent-cache CI coverage.
