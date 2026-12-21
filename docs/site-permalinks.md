# Demo network URLs

The local network keeps its site prefixes. For example, the [ComingSoon Movies section](https://www.comingsoon.net/movies) is at [localhost:8080/site-a/movies](http://localhost:8080/site-a/movies). The corresponding movie directory is at [/site-a/catalog/movie](http://localhost:8080/site-a/catalog/movie). A title such as Avengers Endgame uses [/site-a/catalog/movie/avengers-endgame](http://localhost:8080/site-a/catalog/movie/avengers-endgame) when published.

## Live site comparison

Paths in the table start after the local site prefix. Article IDs, dates, and slugs come from the destination site's WordPress records. Reality Tea uses trailing slashes. The other five brands omit them on their matched editorial routes.

| Site | Editorial examples | Directories and details |
| --- | --- | --- |
| Network root | The main site has no assigned public brand. WordPress keeps its existing /blog/ structure. | Existing links stay in place. |
| ComingSoon · site-a | [Movies](https://www.comingsoon.net/movies), [TV](https://www.comingsoon.net/tv), [movie news hub](https://www.comingsoon.net/hub/movie-news), /movies/news/ID-slug and /tv/features/ID-slug | /catalog/movie, /catalog/show, /catalog/episode and /catalog/person |
| SuperHeroHype · site-b | [Comics](https://www.superherohype.com/comics), [Geek Culture](https://www.superherohype.com/geek-culture), /movies/ID-slug and /comics/ID-slug | /catalog/movie, /catalog/show, /catalog/comic, /catalog/comic-issue and /catalog/comic-arc |
| GameRevolution · site-c | [Games coverage](https://www.gamerevolution.com/category/games), [reviews](https://www.gamerevolution.com/review), [PC](https://www.gamerevolution.com/platform/pc), /news/ID-slug and /originals/ID-slug | [Games](https://www.gamerevolution.com/games) and /game/slug. Existing developer, publisher and console directories stay in place. |
| PlayStation LifeStyle · site-d | [PS5](https://www.playstationlifestyle.net/ps5-playstation-5), [features](https://www.playstationlifestyle.net/features-2), /YYYY/MM/DD/slug and /review/ID-slug | /catalog/game, /catalog/game-developer, /catalog/game-publisher and /catalog/game-platform |
| DogTime · site-e | [Health](https://dogtime.com/dog-health), [training](https://dogtime.com/reference/dog-training), /news/ID-slug and /products/ID-slug | [Breeds](https://dogtime.com/dog-breeds) and /dog-breeds/slug |
| Reality Tea · site-f | [News](https://www.realitytea.com/category/reality-news/), [features](https://www.realitytea.com/category/feature/), /category/recaps/ and /YYYY/MM/DD/slug/ | [Shows](https://www.realitytea.com/shows/), [show profiles](https://www.realitytea.com/show/real-housewives-of-orange-county/), [people](https://www.realitytea.com/person/tamra-judge/) and /catalog/episode |

## Article categories and types

On ComingSoon, choose a topic under **Categories** and a format under **Article Types**. Use **Movies** for both a movie announcement and a film essay. Choose **News** for the announcement and **Features** for the essay. The labels above the headlines read **Movie News** and **Movie Feature**. Both link to Movies and show Home / Movies in the breadcrumb. The stories appear in different places.

| Article type | Local archive | Local movie hub | Public reference |
| --- | --- | --- | --- |
| News | [News](http://localhost:8080/site-a/?taxonomy=article_type&term=news) | [Movie News](http://localhost:8080/site-a/hub/movie-news) | [Movie News](https://www.comingsoon.net/hub/movie-news) |
| Features | [Features](http://localhost:8080/site-a/?taxonomy=article_type&term=features) | [Movie Features](http://localhost:8080/site-a/hub/movie-features) | [Movie Features](https://www.comingsoon.net/hub/movie-features) |

A TV article follows the same pattern with **TV News** or **TV Feature**. Sites that use categories for both topic and format combine them when both are clear. A topic or format on its own keeps its original label.

Reviews and Trailers are also available as formats. News is the default for new articles. The Movies, TV and Games archives link to the relevant hubs. To add a sitewide News or Features link to a custom menu, choose **Layouts → Top Menu → Article Type**. Existing saved menus keep their destinations.

The [category snapshot](../multisite-shared-content/data/editorial-categories.php) includes 67 live categories across six brands. It combines current navigation with recurring recent coverage, including parents needed for nested paths. The eight ComingSoon topic hubs are additional archive destinations. The snapshot omits default, accidental and retired categories. Review new additions against the public menu and recent publishing history. A historical category count alone is insufficient.

Article breadcrumbs contain Home and category links only. Never include the article title. DogTime preserves nested paths such as Reference / Dog Training. Assigned tags appear below the article and link to their archives. DogTime keeps its breed profile links. Reality Tea links the News menu to [Reality News](https://www.realitytea.com/category/reality-news/) and keeps [general News](https://www.realitytea.com/category/news/) separate.

## Integration notes

- Select a category, archive or individual title in **Layouts → Top Menu**. A category named Movies and the Movie post type archive have distinct destinations. A custom URL entered by hand stays literal.
- Use WordPress link functions in templates, including `get_permalink()`, `get_term_link()` and `get_post_type_archive_link()`. The plugin builds links for the current site. A selected Yoast primary category takes priority when choosing an article section.
- Old individual links redirect to their new locations. The bare /movies and /comics paths belong to editorial sections. Bookmarks with catalog filters still open the directory with their page and filters preserved.
- The first request to each branded site creates missing categories and maps their public routes. Navigation labels without a corresponding public archive, such as ComingSoon's Streaming and Genres groups, keep the local category fallback. Creating, changing or deleting a category refreshes routes on the next request.
- The demo mappings apply to the six named subsite paths in local, development and staging environments. They preserve existing category IDs, editor-created labels and post slugs. They update known starter labels, nest Dog Training under Reference and correct the category assignments of marked, unedited sample stories. Production and the network root skip setup. Review the destination site's registered routes before enabling a new catalog there.

The mappings live in [TestSitePermalinks.php](../multisite-shared-content/src/TestSitePermalinks.php) and [TestSiteSections.php](../multisite-shared-content/src/TestSiteSections.php). Increment the route version when changing rewrite patterns. The first request on each subsite rebuilds its WordPress rules without editing server configuration.
