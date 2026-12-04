# WordPress prototype repeat audit

The repeat audit started from `f29a4b7` on `main`. The public checks used the populated ComingSoon, SuperHeroHype, GameRevolution, PlayStation LifeStyle, DogTime, and Reality Tea prototype. WordPress integration and publication fixtures used a fresh network with separate database and upload storage.

## Corrections

| Area | Finding and correction |
| --- | --- |
| Catalog archives | The populated movie archive passed all 735 matching post IDs to WordPress for a single page. The query now uses the 20 IDs for that page. WordPress receives the total already calculated by the archive, so it can keep native pagination without another count query. Records are read in batches, and selective searches no longer keep a second array of all records. A search for the literal string `0` now applies as a filter. |
| Archive keyboard navigation | Asynchronous filtering and pagination discarded focus when the controls were replaced. Keyboard activation now focuses the refreshed result count. Pointer navigation keeps its existing behavior. |
| Shared-content API | The request schema validates record types and pagination inputs. Unexpected errors in the single-record permission and response callbacks use the same generic 500 response as the listing API. |
| Concurrent editing and indexing | Simultaneous imports and editor operations exposed a database deadlock when index cleanup locked a range that included unrelated records. New global rows skip unnecessary cleanup. Existing index entries are removed by their complete primary keys before a rebuild. |
| Bulk publication and training imports | Each progress response used to send the entire history, and the browser rebuilt the whole list. The editor now requests only the results it has yet to display. Requests without an offset still receive the full history. |
| Article previews | Titles in the Media Mentioned cards could render nearly black on a dark background. The cards now use light title text. The design menu links to a published sample article when a standalone article preview is in Trash. |
| Release packages | WordPress could install the theme ZIP, but the installed theme reported an older version than the suite release. The theme header now matches the package version. The install check also covers the Site Takeovers ZIP. |
| Image fixtures | Several suites reused a PNG with a corrupt data checksum. The fixtures now supply valid image data. The complete comic integration suite passes with mocked provider responses. |

## Verification

- Chromium loaded 59 routes at 320, 390, 768, 1024, and 1440 CSS pixels. This includes all six homepages, catalog archives and detail pages, editorial previews, and monthly and weekly calendars. The final run reported no horizontal overflow or uncaught JavaScript errors. Axe-core reported no violations under its enabled desktop and mobile rules.
- The iPhone 13 and Pixel 7 touch emulations verified navigation through the six homepages, partner logos and links, five distinct ComingSoon weekly posters, and the mobile menu and calendar controls.
- The populated movie archive retained 735 matches across 37 pages. The first page showed items 1–20, the second showed 21–40, and page 38 returned 404. The SQL for the native post query fell from 7,576 bytes to 428 bytes. Archive facets still require scanning matching catalog data. The measurements apply to this local dataset.
- The core integration run reported 777 passing assertions across multisite propagation, edit conflicts, permissions, ACF, imports, entity relationships, archives, timelines, comics, and release guides. A separate 12-check HTTP run verified eight simultaneous creations with indexed dates and a 12-post publication job. The job returned ten and then two rows to the incremental client. A request using the original format still received all 12.
- The training and franchise fixtures rebuilt complete records with artwork, preserved edited entries and identities, and made the resulting titles available in a published franchise. The repeat bulk test verified all 500 catalog entries and published a selection of 250 movies. The training fixture uses test-only hostname mappings and mocked responses. It rejects unmocked outbound HTTP requests.
- Browser workflows also verified ACF publication, grouped episode editing, archive pagination and keyboard focus, calendar filtering, game imports, trailers, editorial scores, franchise links, comic issues, and upcoming release guides.
- The four ZIP checksums matched, and clean ZIP installs verified the shared-content plugin, Screening Room theme, and Site Takeovers plugin. Installed WordPress and ACF files matched their pinned image copies. PHP, JavaScript, Python, and shell syntax checks passed.

## Verification limits

Live Jetpack rankings and credentialed providers require connected accounts and provider access. The browser checks used Chromium and device emulation. Production load, real-device Safari behavior, and manual assistive technology testing remain outside the verified results. Some older fictional release records still use shared placeholder artwork.
