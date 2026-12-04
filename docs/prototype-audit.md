# WordPress prototype audit

The audit covered the custom Multisite Shared Content and Site Takeovers plugins, the shared theme, the six branded sites, and the local Docker setup. Browser checks used the populated prototype. Integration fixtures ran in a separate WordPress network with its own database and volumes.

## Changes made

| Area | Finding | Correction |
| --- | --- | --- |
| Public REST responses | Unexpected errors could return internal exception details. Catalog listings resolved each record more than once before returning it. | Unexpected failures return a generic response. Permission and publication checks use the same resolved record as the response. Invalid inputs, permission denials, and edit conflicts keep their respective status codes. |
| Release calendar | A single request read the release index separately for the response data and the rendered HTML. | Both representations use one calendar result. Calendar and upcoming-release errors use public messages. |
| Catalog archives | The archive loop rebuilt the same type specifications for every record. | Release-date fields are resolved once per active type before the loop. |
| Network settings | Saving an unchanged site profile queued another catalog synchronization. | Only participation changes or changes to the game platform policy trigger the relevant synchronization jobs. |
| Small-screen navigation | The shared site switcher overflowed on some SuperHeroHype, GameRevolution, and PlayStation LifeStyle pages at 320px. | Site labels and links can wrap inside the header. The current site and demo labels have stronger contrast. |
| Screen reader and keyboard navigation | Some page sections had redundant landmarks or headings. Adjacent cast photos repeated the name. Asynchronous calendar and season changes replaced the focused control. | Page landmarks and headings reflect the content hierarchy. Decorative cast photos use empty alternative text. Keyboard focus returns to the corresponding control after navigation. |
| Review and release labels | Several text colors fell below the contrast threshold. DogTime’s footer link relied on color alone. | The affected text colors have stronger contrast and the footer link is underlined. Calendar requests also preserve the query parameters WordPress uses for plain-permalink REST routes. |
| Integration fixtures | The game suite assumed Reality Tea was absent. Earlier tests could leave temporary site types enabled for later tests. | The game suite checks the four relevant profiles. The core suite restores standard site types before the timeline and release checks. |
| Release packages | Packaging followed file links in the source tree. | Packaging rejects linked files and verifies that each file resolves within the project. |

## Verification scope

- Chromium loaded 44 public routes, including all six homepages, title details, catalogs, editorial previews, and month and week calendar views. The layout was checked at 320, 390, 768, 1024, and 1440 CSS pixels. Axe-core ran on desktop and mobile.
- The tested routes fit their viewports, and the final scans reported no violations for the enabled Axe rules. These automated checks cover the tested pages and states.
- Calendar and season navigation were exercised with the keyboard at 320, 390, and 1440 pixels. Tests also exercised pagination, browser history, retry after a failed request, and ordinary navigation with JavaScript disabled. The calendar response was checked for a single release-index lookup.
- WordPress fixtures exercised multisite permissions, concurrent edits, global publication, media ownership, content imports, catalog relationships, reviews, timelines, and takeover schedules. Browser checks exercised archive search and filtering, ACF publication, upcoming releases, and the four shared entertainment homepage and calendar workflows.
- PHP, JavaScript, and shell syntax checks covered the custom code. All four ZIPs were built and verified in a temporary directory.
- The installed WordPress core files matched the pinned Docker image. The official checksum service was unavailable through the environment’s network proxy.

## Remaining verification

WordPress could not resolve the Grand Comics Database and TVmaze artwork hosts in the audit environment. The repeat audit later traced the mocked comic-cover failure to a corrupt PNG and verified the corrected fixture. Live artwork downloads and Jetpack rankings still require provider access. [Repeat prototype audit](prototype-audit-repeat.md)

Catalog archives still build facets across all eligible records. Response time and memory should be measured with the production catalog and traffic before rollout.

Some older fictional release records on the prototype still share a generic poster. The five ComingSoon weekly TV cards each displayed their own poster artwork in the final check.

## Local content cleanup

The running prototype was checked for regular posts filed only under Uncategorized that had no featured image. WordPress moved 88 matches to Trash, including 61 on ComingSoon and 23 on SuperHeroHype. A second pass found zero matches across the network.

Run `sh bin/shared-content.sh trash-uncategorized` to list matches in a separate local installation. Run `sh bin/shared-content.sh trash-uncategorized apply` to move the matches to Trash.
