# Demo network URLs

The local network keeps its site prefixes. For example, the [ComingSoon Movies section](https://www.comingsoon.net/movies) is at [localhost:8080/comingsoon/movies](http://localhost:8080/comingsoon/movies). The corresponding movie directory is at [/comingsoon/catalog/movie](http://localhost:8080/comingsoon/catalog/movie). A title such as Avengers Endgame uses [/comingsoon/catalog/movie/avengers-endgame](http://localhost:8080/comingsoon/catalog/movie/avengers-endgame) when published.

## Live site comparison

Paths in the table start after the local site prefix. Article IDs, dates, and slugs come from the destination site's WordPress records. Reality Tea uses trailing slashes. The other five brands omit them on their matched editorial routes.

| Site | Editorial examples | Directories and details |
| --- | --- | --- |
| Network root | The main site has no assigned public brand. WordPress keeps its existing /blog/ structure. | Existing links stay in place. |
| ComingSoon · /comingsoon/ | [Movies](https://www.comingsoon.net/movies), [TV](https://www.comingsoon.net/tv), [movie news hub](https://www.comingsoon.net/hub/movie-news), /movies/news/ID-slug and /tv/features/ID-slug | /catalog/movie, /catalog/show, /catalog/episode and /catalog/person |
| SuperHeroHype · /superherohype/ | [Comics](https://www.superherohype.com/comics), [Geek Culture](https://www.superherohype.com/geek-culture), /movies/ID-slug and /comics/ID-slug | /catalog/movie, /catalog/show, /catalog/comic, /catalog/comic-issue and /catalog/comic-arc |
| GameRevolution · /gamerevolution/ | [Games coverage](https://www.gamerevolution.com/category/games), [reviews](https://www.gamerevolution.com/review), [PC](https://www.gamerevolution.com/platform/pc), /news/ID-slug and /originals/ID-slug | [Games](https://www.gamerevolution.com/games) and /game/slug. Existing developer, publisher and console directories stay in place. |
| PlayStation LifeStyle · /playstationlifestyle/ | [PS5](https://www.playstationlifestyle.net/ps5-playstation-5), [features](https://www.playstationlifestyle.net/features-2), /YYYY/MM/DD/slug and /review/ID-slug | /catalog/game, /catalog/game-developer, /catalog/game-publisher and /catalog/game-platform |
| DogTime · /dogtime/ | [Health](https://dogtime.com/dog-health), [training](https://dogtime.com/reference/dog-training), /news/ID-slug and /products/ID-slug | [Breeds](https://dogtime.com/dog-breeds) and /dog-breeds/slug |
| Reality Tea · /realitytea/ | [News](https://www.realitytea.com/category/reality-news/), [features](https://www.realitytea.com/category/feature/), /category/recaps/ and /YYYY/MM/DD/slug/ | [Shows](https://www.realitytea.com/shows/), [show profiles](https://www.realitytea.com/show/real-housewives-of-orange-county/), [people](https://www.realitytea.com/person/tamra-judge/) and /catalog/episode |

## Publications added by the snapshot

After the import, the original sites use `/comingsoon/`, `/superherohype/`, `/gamerevolution/`, `/playstationlifestyle/`, `/dogtime/` and `/realitytea/`. Requests for the six former addresses redirect to the same page and keep the query string. The root site stays at `/`.

The snapshot contains the 40 most recent public WordPress posts on each of the following sites when collected on December 28, 2026. Each post keeps its numeric ID, slug, source time, byline when available, categories and tags. The local Media Library holds its featured image. Embedded players and social scripts are represented by links or quoted content. Inline article images can still use the publisher’s server. The default menus link to sections and topics represented in the snapshot. Editors can change them under **Layouts → Top Menu**.

| Local publication | Article path after the prefix | Sample archive |
| --- | --- | --- |
| [CafeMom](http://localhost:8080/cafemom/) | `/section/slug` | `/category/parenting` |
| [CatTime](http://localhost:8080/cattime/) | `/section/ID-slug` | `/news` |
| [LittleThings](http://localhost:8080/littlethings/) | `/section/slug` | `/category/entertainment` |
| [LiveOutdoors](http://localhost:8080/liveoutdoors/) | `/section/ID-slug/` | `/fishing/` |
| [MamásLatinas](http://localhost:8080/mamaslatinas/) | `/section/slug` | `/category/news-entertainment` |
| [Mandatory](http://localhost:8080/mandatory/) | `/section/ID-slug` | `/movies` |
| [Momtastic](http://localhost:8080/momtastic/) | `/section/ID-slug/` | `/celebrities/` |
| [Music Feeds](http://localhost:8080/musicfeeds/) | `/section/slug/` | `/feeds/tour/` |
| [theFashionSpot](http://localhost:8080/thefashionspot/) | `/section/ID-slug` | `/fashion-news` |
| [WrestleZone](http://localhost:8080/wrestlezone/) | `/section/ID-slug` | `/tag/wwe` |

## Article categories and types

On ComingSoon, choose a topic under **Categories** and a format under **Article Types**. For example, keep **Movies** selected and choose **News**, **Features**, **Reviews** or **Guides**. The label above the headline reads **Movie News**, **Movie Feature**, **Movie Review** or **Movie Guide**. All four link to Movies and show Home / Movies in the breadcrumb.

| Article type | Local archive | Local movie hub | Public reference |
| --- | --- | --- | --- |
| News | [News](http://localhost:8080/comingsoon/?taxonomy=article_type&term=news) | [Movie News](http://localhost:8080/comingsoon/hub/movie-news) | [Movie News](https://www.comingsoon.net/hub/movie-news) |
| Features | [Features](http://localhost:8080/comingsoon/?taxonomy=article_type&term=features) | [Movie Features](http://localhost:8080/comingsoon/hub/movie-features) | [Movie Features](https://www.comingsoon.net/hub/movie-features) |
| Reviews | [Reviews](http://localhost:8080/comingsoon/?taxonomy=article_type&term=reviews) | [Movie Reviews](http://localhost:8080/comingsoon/hub/movie-reviews) | |
| Guides | [Guides](http://localhost:8080/comingsoon/?taxonomy=article_type&term=guides) | [Movie Guides](http://localhost:8080/comingsoon/hub/movie-guides) | Added for this network |

A movie guide uses the path /movies/guides/ID-slug. The [TV Guides](http://localhost:8080/comingsoon/hub/tv-guides) and [Video Game Guides](http://localhost:8080/comingsoon/hub/video-game-guides) hubs work the same way. The original [Guides archive](http://localhost:8080/comingsoon/guides) lists both older articles filed under the Guides category and posts with the Guides article type.

News is the default for new articles. Trailers remain available. To add a sitewide link to a custom menu, choose **Layouts → Top Menu → Article Type**. Existing saved menus keep their destinations.

On the other six sites, select **Guides** alongside the topic in **Categories**. For example, choosing **PS5** and **Guides** gives you **PS5 Guide** on PlayStation LifeStyle. Each publication keeps its own permalink structure. DogTime’s Dog Health category remains separate.

The [category snapshot](../multisite-shared-content/data/editorial-categories.php) includes 67 live categories across six brands. It combines current navigation with recurring recent coverage, including parents needed for nested paths. The network adds Guides where needed and eleven ComingSoon topic hubs. The snapshot omits default, accidental and retired categories. Review new additions against the public menu and recent publishing history. A historical category count alone is insufficient.

Article breadcrumbs contain Home and category links only. Never include the article title. DogTime preserves nested paths such as Reference / Dog Training. Assigned tags appear below the article and link to their archives. DogTime keeps its breed profile links. Reality Tea links the News menu to [Reality News](https://www.realitytea.com/category/reality-news/) and keeps [general News](https://www.realitytea.com/category/news/) separate.

## Integration notes

- Select a category, archive or individual title in **Layouts → Top Menu**. A category named Movies and the Movie post type archive have distinct destinations. A custom URL entered by hand stays literal.
- Use WordPress link functions in templates, including `get_permalink()`, `get_term_link()` and `get_post_type_archive_link()`. The plugin builds links for the current site. A selected Yoast primary category takes priority when choosing an article section.
- Old individual links redirect to their new locations. The bare /movies and /comics paths belong to editorial sections. Bookmarks with catalog filters still open the directory with their page and filters preserved.
- The first request to each branded site creates missing categories and maps their public routes. Navigation labels without a corresponding public archive, such as ComingSoon's Streaming and Genres groups, keep the local category fallback. Creating, changing or deleting a category refreshes routes on the next request.
- The demo mappings apply to the six named subsite paths in local, development and staging environments. They preserve existing category IDs, editor-created labels and post slugs. They update known starter labels, nest Dog Training under Reference and correct the category assignments of marked, unedited sample stories. Production and the network root skip setup. Review the destination site's registered routes before enabling a new catalog there.

The mappings live in [TestSitePermalinks.php](../multisite-shared-content/src/TestSitePermalinks.php) and [TestSiteSections.php](../multisite-shared-content/src/TestSiteSections.php). Increment the route version when changing rewrite patterns. The first request on each subsite rebuilds its WordPress rules without editing server configuration.
