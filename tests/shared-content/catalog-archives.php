<?php
use MSC\{CatalogArchive,CatalogIndex,Database,GamePolicy,NetworkSites,Plugin,Queue,Schema};
if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Disposable local network required.' ); }
$GLOBALS['ar_checks'] = 0;
function ar_check( $ok, string $message ): void { if ( ! $ok ) { throw new RuntimeException( 'FAIL: ' . $message ); } ++$GLOBALS['ar_checks']; WP_CLI::log( 'PASS: ' . $message ); }
function ar_drain(): void {
    for ( $i = 0; $i < 100 && Queue::status()['pending']; ++$i ) {
        $result = Queue::run( 1000 );
        if ( $result['errors'] || ! $result['processed'] ) { throw new RuntimeException( 'Catalog queue did not complete.' ); }
    }
    if ( array_sum( Queue::status() ) ) { throw new RuntimeException( 'Catalog queue did not drain.' ); }
}
$saved = array(); foreach ( get_sites( array( 'number' => 0 ) ) as $site ) { $saved[ $site->blog_id ] = array( 'types' => get_blog_option( $site->blog_id, 'msc_types', array() ), 'policy' => GamePolicy::mode( (int) $site->blog_id ), 'children' => get_blog_option( $site->blog_id, 'msc_episodes_as_children', false ) ); }
define( 'MSC_ARCHIVE_FIXTURE_INCLUDE', true ); require __DIR__ . '/archive-fixtures.php';
try {
    ar_at( $sites['a'], static function () use ( $fixture ) {
        extract( $fixture );
        $editorial = array( 'release_history' => array( array( 'date' => '2091-06-15', 'label' => 'Theatrical release', 'region' => 'US' ) ) );
        ar_check( '2091-06-15' === CatalogArchive::release_date( 'msc_movie', $editorial, 'release_date' ), 'Movie catalog dates use the editorial U.S. theatrical date when the flat field is empty' );
        $model = CatalogArchive::build( array( 'msc_movie' ), array( 'catalog_q' => $prefix, 'catalog_sort' => 'title_asc' ) );
        ar_check( 21 === count( $model['records'] ) && $movies[0]['uuid'] === $model['records'][0]['uuid'], 'Title search and stable A–Z sorting return only the 21 public matching Movies' );
        $first = CatalogArchive::build( array( 'msc_movie' ), array( 'catalog_q' => $prefix, 'catalog_sort' => 'title_asc' ), null, 1 );
        $second = CatalogArchive::build( array( 'msc_movie' ), array( 'catalog_q' => $prefix, 'catalog_sort' => 'title_asc' ), null, 2 );
        ar_check( 21 === $first['matched'] && 20 === count( $first['records'] ) && array( $movies[20]['uuid'] ) === array_column( $second['records'], 'uuid' ), 'Public archive counts and hydrates only the requested results page' );
        ar_check( ! isset( $model['facets'][ 'PRIVATE_GENRE_' . $tag ] ) && ! array_intersect( array_column( $hidden, 'uuid' ), array_column( $model['records'], 'uuid' ) ), 'Draft, private, password-protected and archived records cannot leak titles or facets' );
        ar_check( ! array_key_exists( 'excerpt', $model['records'][0]['data'] ) && ! array_key_exists( 'content', $model['records'][0]['data'] ) && $excerpt === Plugin::store()->get( $movies[0]['uuid'] )['data']['excerpt'], 'Listing models omit excerpts and bodies while stored content remains unchanged' );
        $filtered = CatalogArchive::build( array( 'msc_movie' ), array( 'catalog_q' => $prefix, 'catalog_facet' => 'Drama', 'catalog_year' => '2091' ) ); ar_check( 10 === count( $filtered['records'] ), 'Genre and year filters combine using effective fields' );
        $dated = CatalogArchive::build( array( 'msc_movie' ), array( 'catalog_q' => $prefix, 'catalog_sort' => 'date_old' ) ); ar_check( $movies[0]['uuid'] === $dated['records'][0]['uuid'] && $movies[20]['uuid'] === $dated['records'][20]['uuid'], 'Release-date sorting keeps undated titles last' );
        $none = CatalogArchive::build( array( 'msc_movie' ), array( 'catalog_q' => 'No matching title ' . $tag ) ); ar_check( ! $none['records'], 'An unmatched search produces a real empty result set' );
        $zero = CatalogArchive::build( array( 'msc_movie' ), array( 'catalog_q' => '0' ) );
        $mismatches = array_filter( $zero['records'], static fn( array $record ): bool => ! str_contains( $record['data']['title'], '0' ) );
        ar_check( $zero['records'] && ! $mismatches, 'A literal zero is applied as a title filter' );
        $bad = CatalogArchive::build( array( 'msc_movie' ), array( 'catalog_q' => array( 'bad' ), 'catalog_sort' => 'bad' ) ); ar_check( '' === $bad['filters']['catalog_q'] && 'updated' === $bad['filters']['catalog_sort'], 'Malformed query values and unsupported sorts fall back safely' );
        $term = get_term_by( 'name', 'Science Fiction', 'msc_genre' ); $tax = CatalogArchive::build( array( 'msc_movie', 'msc_show' ), array( 'catalog_q' => $prefix ), $term ); ar_check( in_array( $movies[0]['uuid'], array_column( $tax['records'], 'uuid' ), true ) && ! in_array( $movies[1]['uuid'], array_column( $tax['records'], 'uuid' ), true ), 'Taxonomy archives keep their category scope alongside title search' );
        $episode_model = CatalogArchive::build( array( 'msc_episode' ), array( 'catalog_q' => $prefix, 'catalog_facet' => $show['uuid'] ) ); ar_check( 1 === count( $episode_model['records'] ) && isset( $episode_model['facets'][ $show['uuid'] ] ), 'Episode catalogs provide a published parent-Show filter' );
        $person_model = CatalogArchive::build( array( 'msc_person' ), array( 'catalog_q' => $prefix, 'catalog_facet' => 'Director' ) ); ar_check( 'people' === $person_model['spec']['layout'] && count( $person_model['records'] ) === 1, 'People use profession filtering and the portrait directory model' );
        ob_start(); msc_archive_card( $model['records'][0] ); $html = ob_get_clean(); ar_check( ! str_contains( $html, $excerpt ) && ! str_contains( $html, $description ) && str_contains( $html, 'PG-13' ) && str_contains( $html, '91 min' ), 'Movie cards show useful metadata without rendering excerpts or descriptions' );
        $block = array( 'blockName' => 'msc/record', 'attrs' => array( 'uuid' => $hidden[2]['uuid'] ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() );
        add_filter( 'post_password_required', '__return_false' );
        try { ar_check( '' === render_block( $block ), 'A protected record never renders in a public embed, even for a viewer who unlocked it' ); }
        finally { remove_filter( 'post_password_required', '__return_false' ); }
    } );
    ar_at( $sites['b'], static function () use ( $prefix ) { $model = CatalogArchive::build( array( 'msc_movie' ), array( 'catalog_q' => $prefix . ' Local', 'catalog_year' => '2095', 'catalog_facet' => 'Mystery' ) ); ar_check( 1 === count( $model['records'] ) && '2095-03-04' === $model['records'][0]['catalog_date'], 'Archive search, dates and facets respect local overrides on Site B' ); } );
    ar_at( $sites['d'], static function () use ( $prefix, $game, $pc, $tag ) { $model = CatalogArchive::build( array( 'msc_game' ), array( 'catalog_q' => $prefix, 'catalog_year' => '2094' ) ); ar_check( array( $game['uuid'] ) === array_column( $model['records'], 'uuid' ) && array( 'PlayStation 5' ) === $model['records'][0]['data']['platforms'], 'Sony archives use the projected Sony release year and platform labels' ); ar_check( ! isset( $model['facets'][ 'PC_ONLY_' . $tag ] ) && ! isset( $model['platforms']['PC (Microsoft Windows)'] ), 'Stale native PC projections cannot leak titles or options after a policy change' ); } );
    ar_at( $sites['d'], static function () use ( $game, $pc ) {
        Plugin::register_posts();
        $id = msc_local_post_id( $pc['uuid'] );
        $allowed = msc_local_post_id( $game['uuid'] );
        $request = static function ( string $route, array $params = array() ): WP_REST_Response {
            $query = new WP_REST_Request( 'GET', $route );
            $query->set_query_params( $params );
            return rest_do_request( $query );
        };
        $user = get_current_user_id();
        wp_set_current_user( 0 );
        try {
            ar_check( '' === render_block( array( 'blockName' => 'msc/record', 'attrs' => array( 'uuid' => $pc['uuid'] ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) ), 'A stale PC-only projection cannot appear in a Sony-site embed' );
            ar_check( 404 === $request( '/wp/v2/msc_game/' . $id )->get_status() && 200 === $request( '/wp/v2/msc_game/' . $allowed )->get_status(), 'Native REST single-item reads honor the current Sony policy' );
            ar_check( 404 === $request( '/wp/v2/msc_game/00' . $id )->get_status() && 404 === $request( '/wp/v2/msc_game/' . $allowed, array( 'id' => $id ) )->get_status(), 'Native REST checks the same normalized post identity as WordPress core' );
            $collection = $request( '/wp/v2/msc_game', array( 'include' => array( $id, $allowed ) ) );
            $search = $request( '/wp/v2/search', array( 'subtype' => array( 'msc_game' ), 'include' => array( $id, $allowed ) ) );
            ar_check( array( $allowed ) === array_column( $collection->get_data(), 'id' ) && array( $allowed ) === array_column( $search->get_data(), 'id' ), 'Native REST collections and search omit stale PC-only projections' );
        } finally { wp_set_current_user( $user ); }
        ar_check( 200 === $request( '/wp/v2/msc_game/' . $id, array( 'context' => 'edit' ) )->get_status(), 'Authorized native REST edit context still reads the projection' );
    } );
    foreach ( $entities as $type => $entity ) { ar_at( in_array( $type, array( 'msc_developer', 'msc_publisher', 'msc_console' ), true ) ? $sites['c'] : $sites['a'], static function () use ( $type, $prefix ) { $model = CatalogArchive::build( array( $type ), array( 'catalog_q' => $prefix ) ); ar_check( 1 === count( $model['records'] ) && in_array( $model['spec']['layout'], array( 'directory', 'hardware' ), true ), 'Entity catalogs have an appropriate directory or hardware model' ); } ); }

    ar_at( $sites['a'], static function () use ( $sites, $prefix ) {
        global $wpdb;
        $genre = $prefix . ' Editorial Date';
        $date = '2098-06-15';
        $movie = ar_create( $sites['a'], 'msc_movie', array(
            'title' => $genre, 'genres' => array( $genre ), 'release_date' => '2097-12-01',
            'release_history' => array(
                array( 'date' => '2097-11-01', 'label' => 'Festival premiere', 'region' => 'US' ),
                array( 'date' => '2097-12-01', 'label' => 'Theatrical release', 'region' => 'UK' ),
                array( 'date' => $date, 'label' => 'Theatrical release', 'region' => 'US' ),
            ),
        ) );
        $term = get_term_by( 'name', $genre, 'msc_genre' );
        $types = array( 'msc_movie' );
        $input = array( 'catalog_year' => '2098' );
        $where = array( 'record_id' => $movie['id'], 'site_id' => $sites['a'] );
        $wpdb->update( Database::table( 'lookup' ), array( 'text_value' => 'all:a' ), $where + array( 'field' => 'catalog:scope' ) );
        $wpdb->update( Database::table( 'lookup' ), array( 'text_value' => '2097-12-01' ), $where + array( 'field' => 'catalog:date' ) );
        update_option( 'msc_catalog_index_version', 1 );
        $legacy = CatalogArchive::build( $types, $input, $term );
        ar_check( null === CatalogIndex::page( $types, $legacy['spec'], $legacy['filters'], $term, 1 ), 'The old index falls back to the current editorial date during the upgrade' );
        CatalogIndex::upgrade();
        ar_drain();
        $indexed = CatalogIndex::page( $types, $legacy['spec'], $legacy['filters'], $term, 1 );
        foreach ( array( 'legacy' => $legacy, 'rebuilt index' => $indexed ) as $source => $model ) {
            ar_check( $model && array( $movie['uuid'] ) === array_column( $model['records'], 'uuid' )
                && $date === $model['records'][0]['catalog_date'] && $date === $model['next']['catalog_date']
                && $movie['uuid'] === $model['next']['uuid'], "The $source uses the U.S. theatrical date for year filtering, cards, and the spotlight" );
        }
    } );

    $old_name = $prefix . ' Sony Console';
    $new_name = $prefix . ' Renamed Sony Console';
    $console = ar_create( $sites['c'], 'msc_console', array( 'title' => $old_name, 'platform_id' => 167 ) );
    ar_publish( $console['uuid'], $sites['d'] );
    $linked_game = ar_create( $sites['c'], 'msc_game', array( 'title' => $prefix . ' Linked Game', 'console_records' => array( $console['uuid'] ) ) );
    ar_publish( $linked_game['uuid'], $sites['d'] );
    ar_drain();
    $game_matches = static function ( int $site, string $platform ) use ( $linked_game ): array {
        return ar_at( $site, static function () use ( $platform, $linked_game ) {
            $types = array( 'msc_game' );
            $model = CatalogArchive::build( $types, array( 'catalog_q' => $linked_game['data']['title'], 'catalog_platform' => $platform ) );
            $indexed = CatalogIndex::page( $types, $model['spec'], $model['filters'], null, 1 );
            if ( null === $indexed ) { throw new RuntimeException( 'Game lookup should use rebuilt index rows.' ); }
            return array_column( $indexed['records'], 'uuid' );
        } );
    };
    foreach ( array( $sites['c'], $sites['d'] ) as $site ) {
        ar_check( array( $linked_game['uuid'] ) === $game_matches( $site, $old_name ), 'The existing game is indexed by its linked console name' );
    }
    $updated = ar_at( $sites['c'], static fn() => Plugin::store()->update( $console['id'], array( 'title' => $new_name ), (int) $console['version'] ) );
    ar_drain();
    foreach ( array( $sites['c'], $sites['d'] ) as $site ) {
        ar_check( array( $linked_game['uuid'] ) === $game_matches( $site, $new_name ) && ! $game_matches( $site, $old_name ), 'Renaming a console refreshes its linked game lookup on each participating site' );
    }
    ar_at( $sites['d'], static function () use ( $console ) {
        $store = Plugin::store();
        $store->local( $console['id'], array( 'platform_id' => 6 ), array(), (int) $store->mapping( $console['id'] )['local_version'] );
    } );
    ar_drain();
    $native_game_status = static fn() => get_post_status( msc_local_post_id( $linked_game['uuid'] ) );
    ar_check( array( $linked_game['uuid'] ) === $game_matches( $sites['c'], $new_name ) && ! $game_matches( $sites['d'], $new_name )
        && 'draft' === ar_at( $sites['d'], $native_game_status ), 'A Site D console override withdraws linked games from its native catalog and Sony-only lookup.' );
    ar_at( $sites['d'], static function () use ( $console ) {
        $store = Plugin::store();
        $store->local( $console['id'], array(), array( 'platform_id' ), (int) $store->mapping( $console['id'] )['local_version'] );
    } );
    ar_drain();
    ar_check( array( $linked_game['uuid'] ) === $game_matches( $sites['d'], $new_name )
        && 'publish' === ar_at( $sites['d'], $native_game_status ), 'Resetting the console override restores Sony game eligibility and publication.' );
    ar_at( $sites['c'], static fn() => Plugin::store()->update( $console['id'], array( 'platform_id' => 6 ), (int) $updated['version'] ) );
    ar_drain();
    ar_check( array( $linked_game['uuid'] ) === $game_matches( $sites['c'], $new_name ) && ! $game_matches( $sites['d'], $new_name ), 'Changing the linked console to a PC platform removes the game from the Sony-only lookup' );
} finally { wp_set_current_user( 1 ); NetworkSites::apply( $saved ); }
WP_CLI::success( $GLOBALS['ar_checks'] . ' archive filtering, privacy, projection and excerpt-preservation checks passed.' );
