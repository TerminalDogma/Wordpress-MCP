#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
export COMPOSE_FILE="$PWD/compose.yaml:$PWD/compose.shared-content.yaml"
if [ -f .env.names-mail ]; then
  export COMPOSE_FILE="$COMPOSE_FILE:$PWD/docker/compose.names-mail.yaml"
fi
if [ -z "${MSC_DEV_CA_BUNDLE:-}" ] && [ -n "${CODEX_PROXY_CERT:-}" ] && [ -r /etc/ssl/certs/ca-certificates.crt ]; then
  export MSC_DEV_CA_BUNDLE=/etc/ssl/certs/ca-certificates.crt
fi
if [ -n "${MSC_DEV_CA_BUNDLE:-}" ]; then
  [ -f "$MSC_DEV_CA_BUNDLE" ] && [ -r "$MSC_DEV_CA_BUNDLE" ] || { echo "Unreadable MSC_DEV_CA_BUNDLE." >&2; exit 1; }
  export COMPOSE_FILE="$COMPOSE_FILE:$PWD/docker/compose.trust.yaml"
fi
wp() { docker compose run --rm -T cli "$@"; }
# Match a brand address or its original address on a network awaiting migration.
publication_url() {
  case "$1" in
    a) brand=comingsoon ;; b) brand=superherohype ;; c) brand=gamerevolution ;;
    d) brand=playstationlifestyle ;; e) brand=dogtime ;; f) brand=realitytea ;;
    *) return 2 ;;
  esac
  grep -E "/($brand|site-$1)/$"
}
ensure_dogtime() {
  paths="$(wp site list --field=path)"
  if ! printf '%s\n' "$paths" | grep -Exq '/(dogtime|site-e)/'; then
    wp site create --slug=site-e --title="DogTime" --private
  fi
}
network_homepages() {
  if ! wp site list --field=path | grep -Exq '/(realitytea|site-f)/'; then
    wp site create --slug=site-f --title="Reality Tea" --private
  fi
  wp --user=1 eval-file /msc-examples/network-homepages.php
}
case "${1:-setup}" in
  privacy-policies)
    docker compose up -d --no-build --no-recreate --wait wordpress
    docker compose exec -T --user 33:33 wordpress sh -ec '
      wp --url="$WORDPRESS_URL" --user=1 eval-file wp-content/plugins/multisite-shared-content/examples/privacy-policies.php
    '
    ;;
  baby-name-mail)
    if [ -f .env.names-mail ]; then
      docker compose up -d --no-build --wait wordpress
    else
      docker compose up -d --no-build --wait wordpress mailpit
    fi
    ;;
  baby-name-details)
    docker compose up -d --wait db wordpress
    docker compose exec -T --user 33:33 wordpress sh -ec '
      wp --url="$WORDPRESS_URL" --user=1 eval-file wp-content/plugins/multisite-shared-content/examples/baby-name-details.php
    '
    docker compose up -d shared-worker
    ;;
  publications)
    [ "$#" -eq 2 ] && [ -r "$2" ] && [ -f "$2" ] || { echo 'Usage: sh bin/shared-content.sh publications path/to/wordpress-publications.zip' >&2; exit 2; }
    docker compose up -d --wait db wordpress
    docker compose exec -T --user 33:33 wordpress sh -ec '
      snapshot=$(mktemp)
      trap "rm -f $snapshot" EXIT
      cat > "$snapshot"
      wp --url="$WORDPRESS_URL" --user=1 eval-file wp-content/plugins/multisite-shared-content/examples/publications.php "$snapshot"
    ' < "$2"
    docker compose up -d shared-worker
    ;;
  setup)
    mkdir -p dist
    sh bin/start.sh multisite
    if ! wp site list --field=path | grep -Exq '/(gamerevolution|site-c)/'; then wp site create --slug=site-c --title="Test Site C" --private; fi
    if ! wp site list --field=path | grep -Exq '/(playstationlifestyle|site-d)/'; then wp site create --slug=site-d --title="Test Site D" --private; fi
    ensure_dogtime
    wp plugin activate multisite-shared-content site-takeovers evolve-syndication evolve-crossposts --network
    wp --user=1 msc sites
    wp eval 'for($i=0;$i<100 && \MSC\Queue::status()["pending"];$i++){$r=\MSC\Queue::run(1000);if($r["errors"]||!$r["processed"]){throw new RuntimeException("Queue needs recovery");}}if(array_sum(\MSC\Queue::status())){throw new RuntimeException("Queue did not drain");}echo "Initial shared content synchronized.\n";'
    wp --user=1 msc reconcile
    wp eval 'for($i=0;$i<100 && \MSC\Queue::status()["pending"];$i++){$r=\MSC\Queue::run(1000);if($r["errors"]||!$r["processed"]){throw new RuntimeException("Site A catch-up queue needs recovery");}}if(array_sum(\MSC\Queue::status())){throw new RuntimeException("Site A catch-up is incomplete");}'
    wp eval-file /msc-examples/network-demo.php
    wp --user=1 msc timeline
    wp --user=1 eval-file /msc-examples/franchise-demo.php
    network_homepages
    wp --user=1 eval-file /msc-examples/comingsoon-weekly-demo.php
    wp eval-file /msc-tests/network-sites.php
    docker compose up -d shared-worker
    ;;
  category-demo|guides-demo)
    docker compose up -d --wait db wordpress
    sites="$(wp site list --field=url)"
    keys="a b c d f"
    if [ "$1" = guides-demo ]; then keys="a b c d e f"; fi
    for key in $keys; do
      url="$(printf '%s\n' "$sites" | publication_url "$key" || true)"
      [ -n "$url" ] || { echo "Run the seven-site setup first. Site $key is missing." >&2; exit 1; }
      wp --url="$url" --user=1 eval-file /msc-examples/category-demo.php "$1"
    done
    ;;
  dogtime-breeds)
    shift
    case " $* " in
      *" -h "*|*" --help "*) exec python3 tools/stage-dogtime-breeds.py --help ;;
      *" --snapshot "*|*" --snapshot="*) python=python3 ;;
      *)
        python3 -m venv work/dogtime-env
        python=work/dogtime-env/bin/python
        "$python" -c 'import bs4' 2>/dev/null || "$python" -m pip install --disable-pip-version-check beautifulsoup4==4.15.0
        ;;
    esac
    # Validate the entire directory before changing WordPress. Snapshot mode needs only Python.
    mode=$("$python" tools/stage-dogtime-breeds.py "$@")
    docker compose up -d --wait db wordpress
    wp plugin activate multisite-shared-content --network
    ensure_dogtime
    site_e_url="$(wp site list --field=url | publication_url e)"
    wp --url="$site_e_url" --user=1 eval-file /msc-examples/dogtime-breeds.php /msc-releases/dogtime "$mode"
    ;;
  dogtime-demo)
    docker compose up -d --wait db wordpress
    wp plugin activate multisite-shared-content --network
    ensure_dogtime
    site_e_url="$(wp site list --field=url | publication_url e)"
    wp --url="$site_e_url" --user=1 eval-file /msc-examples/dogtime-demo.php
    ;;
  takeover-demo|star-wars-demo)
    docker compose up -d --wait db wordpress
    wp plugin activate site-takeovers --network
    site_a_url="$(wp site list --field=url | publication_url a)"
    example=doomsday
    if [ "$1" = star-wars-demo ]; then example=star-wars; fi
    wp --url="$site_a_url" --user=1 eval-file "/var/www/html/wp-content/plugins/site-takeovers/examples/$example.php"
    ;;
  syndication)
    mkdir -p dist
    docker compose up -d --wait db wordpress
    wp plugin activate evolve-syndication --network
    ;;
  crossposts)
    mkdir -p dist
    docker compose up -d --wait db wordpress
    wp plugin activate evolve-crossposts --network
    ;;
  wp) shift; wp "$@" ;;
  trash-uncategorized)
    shift
    wp --user=1 eval-file /msc-examples/trash-uncategorized.php "$@"
    ;;
  gamerevolution-demo)
    site_urls="$(wp site list --field=url)"
    site_c_url="$(printf '%s\n' "$site_urls" | publication_url c || true)"
    if [ -z "$site_c_url" ]; then
      echo "GameRevolution is missing from this WordPress network. Run sh bin/shared-content.sh setup first." >&2
      exit 1
    fi
    wp --url="$site_c_url" --user=1 msc gamerevolution \
      --input=/msc-examples/gamerevolution-resident-evil-2.json --metadata-only
    ;;
  comingsoon-preview|comingsoon-preview-b|comingsoon-preview-c)
    site_a_url="$(wp site list --field=url | publication_url a)"
    case "$1" in
      comingsoon-preview-b) set -- b ;;
      comingsoon-preview-c) set -- c ;;
      *) set -- ;;
    esac
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-preview.php "$@"
    ;;
  comingsoon-abc-previews|comingsoon-detail-previews)
    site_a_url="$(wp site list --field=url | publication_url a)"
    if [ "$1" = comingsoon-abc-previews ]; then
      for variant in a b c; do
        wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-preview.php "$variant"
      done
    fi
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-detail-previews.php
    ;;
  comingsoon-preview-d)
    site_a_url="$(wp site list --field=url | publication_url a)"
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-preview.php
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-homepage-d.php
    ;;
  comingsoon-research-previews)
    site_a_url="$(wp site list --field=url | publication_url a)"
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-preview.php research
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-detail-previews.php research
    ;;
  comingsoon-studio-previews)
    site_a_url="$(wp site list --field=url | publication_url a)"
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-preview.php
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-studio-previews.php
    ;;
  comingsoon-layout-previews)
    site_a_url="$(wp site list --field=url | publication_url a)"
    for layout in runway sheet index; do
      wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-preview.php "$layout"
    done
    ;;
  comingsoon-release-previews)
    site_a_url="$(wp site list --field=url | publication_url a)"
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-preview.php
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/comingsoon-release-previews.php
    ;;
  restore-demo-genres)
    site_a_url="$(wp site list --field=url | publication_url a)"
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/restore-demo-genres.php
    ;;
  queue) wp msc queue --limit=1000 ;;
  training) shift; wp --user=1 msc training "$@" ;;
  timeline) wp --user=1 msc timeline ;;
  movie-preview|movie-portraits)
    example="/msc-examples/iron-man-${1#movie-}.php"
    shift
    site_a_url="$(wp site list --field=url | publication_url a)"
    wp --url="$site_a_url" --user=1 eval-file "$example" "$@"
    ;;
  dark-knight-reviews)
    docker compose exec -T --user 33:33 wordpress sh -ec '
      path=site-a
      if wp --url="$WORDPRESS_URL" site list --field=path | grep -Fxq /comingsoon/; then path=comingsoon; fi
      wp --url="${WORDPRESS_URL%/}/$path/" --user=1 eval-file wp-content/plugins/multisite-shared-content/examples/dark-knight-reviews.php
    '
    ;;
  iron-man-coverage) wp --user=1 eval-file /msc-examples/iron-man-network-coverage.php ;;
  movie-spotlight-posts) wp --user=1 eval-file /msc-examples/movie-spotlight-posts.php ;;
  network-homepages) network_homepages ;;
  coverage-demo) wp --user=1 eval-file /msc-examples/editorial-coverage-demo.php ;;
  comingsoon-weekly-demo) wp --user=1 eval-file /msc-examples/comingsoon-weekly-demo.php ;;
  tv-demo) wp --user=1 eval-file /msc-examples/tv-demo.php ;;
  catalog-from-docs) shift; python3 tools/prepare-editorial-catalog.py "$@" ;;
  catalog-import)
    shift
    if [ "$#" -eq 0 ] || [ ! -f "$1" ]; then
      echo 'Usage: sh bin/shared-content.sh catalog-import path-to-catalog.zip [--match=IMDB:RECORD] [--check] [--offline]' >&2
      exit 2
    fi
    archive=$1
    shift
    mode=apply
    connection=online
    target=all
    for flag do
      case "$flag" in
        --check) mode=check ;;
        --offline) connection=offline ;;
        --match=tt*:*)
          [ "$target" = all ] || { echo 'Specify only one confirmed match.' >&2; exit 2; }
          target=${flag#--match=}
          ;;
        *) echo "Unknown option: $flag" >&2; exit 2 ;;
      esac
    done
    site_a_url="$(wp site list --field=url | publication_url a)"
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/catalog-import.php "$mode" "$connection" "$target" < "$archive"
    ;;
  affiliate-demo)
    site_a_url="$(wp site list --field=url | publication_url a)"
    wp --url="$site_a_url" --user=1 eval-file /msc-examples/affiliate-demo.php
    ;;
  realitytea-catalog)
    network_homepages
    wp --user=1 eval-file /msc-examples/realitytea-catalog.php
    ;;
  realitytea-artwork)
    shift
    if [ "$#" -gt 1 ]; then echo 'Usage: sh bin/shared-content.sh realitytea-artwork [--download|path-to-artwork-zip]' >&2; exit 2; fi
    if [ "$#" -eq 1 ]; then
      python3 tools/stage-realitytea-artwork.py "$1"
      docker compose run --rm -T -v "$PWD/dist/realitytea-artwork:/msc-realitytea-artwork:ro" \
        cli --user=1 eval-file /msc-examples/realitytea-artwork.php offline
    else
      wp --user=1 eval-file /msc-examples/realitytea-artwork.php
    fi
    ;;
  franchise-demo) wp --user=1 eval-file /msc-examples/franchise-demo.php ;;
  demo) wp eval-file /msc-examples/network-demo.php ;;
  legacy-demo) wp eval-file /msc-examples/style-demo.php; wp eval-file /msc-examples/create-demo.php ;;
  style) wp eval-file /msc-examples/style-demo.php ;;
  test)
    [ "${MSC_DISPOSABLE_TESTS:-}" = 1 ] || { echo 'Tests create fixtures. Use MSC_DISPOSABLE_TESTS=1 only in a disposable test network.' >&2; exit 2; }
    python3 tests/shared-content/editorial-catalog.py
    wp eval-file /msc-tests/baby-name-references.php
    docker compose stop shared-worker
    wp eval-file /msc-tests/worker-contention.php
    wp eval-file /msc-tests/legacy-participation.php
    wp eval-file /msc-tests/integration.php "${MSC_TEST_RECORDS:-205}"
    site_a_url="$(wp site list --field=url | publication_url a)"
    sh tests/shared-content/cron-concurrency.sh "$site_a_url"
    wp --url="$site_a_url" eval-file /msc-tests/http.php
    wp eval-file /msc-tests/media.php
    wp eval-file /msc-tests/acf.php
    wp --url="$site_a_url" eval-file /msc-tests/catalog.php
    wp --url="$site_a_url" eval-file /msc-tests/presentation.php
    wp --url="$site_a_url" eval-file /msc-tests/paragraph-spacing.php
    wp --url="$site_a_url" --user=1 eval-file /msc-tests/excerpts.php
    wp --url="$site_a_url" eval-file /msc-tests/article-title-links.php
    wp --url="$site_a_url" eval-file /msc-tests/omdb.php
    wp --url="$site_a_url" eval-file /msc-tests/open-import.php
    wp --url="$site_a_url" eval-file /msc-tests/movie-search.php
    wp --url="$site_a_url" eval-file /msc-tests/episode-admin.php
    wp --url="$site_a_url" eval-file /msc-tests/import-review.php
    wp --url="$site_a_url" eval-file /msc-tests/network-games.php
    wp --url="$site_a_url" eval-file /msc-tests/image-import.php
    wp --url="$site_a_url" eval-file /msc-tests/image-search.php
    wp --url="$site_a_url" eval-file /msc-tests/acf-publication.php
    wp --url="$site_a_url" eval-file /msc-tests/entities-calendar.php
    wp --url="$site_a_url" eval-file /msc-tests/credit-visibility.php
    wp --url="$site_a_url" eval-file /msc-tests/catalog-archives.php
    wp eval-file /msc-tests/network-profiles.php
    wp --url="$site_a_url" eval-file /msc-tests/timelines.php
    if ! docker compose run --rm -T -e MSC_DISPOSABLE_TESTS=1 cli --url="$site_a_url" eval-file /msc-tests/comics.php > /tmp/msc-comics-fixtures.log 2>&1; then cat /tmp/msc-comics-fixtures.log; exit 1; fi
    cat /tmp/msc-comics-fixtures.log
    docker compose run --rm -T -e MSC_DISPOSABLE_TESTS=1 cli --url="$site_a_url" eval-file /msc-tests/upcoming-releases.php
    wp --url="$site_a_url" --user=1 eval-file /msc-tests/training-recovery.php
    wp --url="$site_a_url" --user=1 eval-file /msc-tests/editorial-records.php
    docker compose run --rm -T -e MSC_DISPOSABLE_TESTS=1 cli --url="$site_a_url" --user=1 eval-file /msc-tests/reality-routing.php
    ;;
  stop) docker compose --profile mail down ;;
  *) echo 'Usage: sh bin/shared-content.sh setup|publications|privacy-policies|baby-name-mail|baby-name-details|network-homepages|category-demo|guides-demo|coverage-demo|comingsoon-weekly-demo|tv-demo|catalog-from-docs|catalog-import|affiliate-demo|realitytea-catalog|realitytea-artwork|dogtime-demo|dogtime-breeds|gamerevolution-demo|takeover-demo|star-wars-demo|comingsoon-preview|comingsoon-preview-b|comingsoon-preview-c|comingsoon-preview-d|comingsoon-abc-previews|comingsoon-detail-previews|comingsoon-research-previews|comingsoon-studio-previews|comingsoon-layout-previews|comingsoon-release-previews|restore-demo-genres|training|timeline|movie-preview|movie-portraits|iron-man-coverage|dark-knight-reviews|movie-spotlight-posts|franchise-demo|demo|style|queue|test|stop|syndication|crossposts|trash-uncategorized [apply]|wp [WP-CLI arguments]' >&2; exit 2 ;;
esac
