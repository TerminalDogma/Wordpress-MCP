<?php
/** Additive fixtures for public season navigation; requires the disposable test network. */
use MSC\{Plugin,Queue,OpenImport};
if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() ) { throw new RuntimeException( 'Disposable local network required.' ); }
wp_set_current_user( 1 ); $sites = array();
foreach ( get_sites( array( 'number' => 0 ) ) as $site ) { $key = MSC\NetworkSites::key( $site->path ); if ( $key ) { $sites[ $key ] = (int) $site->blog_id; } }
function season_at( int $site, callable $fn ) { switch_to_blog( $site ); try { Plugin::register_posts(); return $fn(); } finally { restore_current_blog(); } }
function season_publish( string $uuid ): void { $r = Plugin::store()->resolved( $uuid ); Plugin::store()->local( $uuid, array(), array(), (int) $r['mapping']['local_version'], 'publish' ); }
$tag = substr( wp_generate_uuid4(), 0, 8 ); $seed = random_int( 100000, 900000 ); $store = Plugin::store();
function season_art( string $format, string $tag ): array {
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $file = get_template_directory() . '/assets/realitytea/the-route-reset-' . $format . '-poster.webp';
    $upload = wp_upload_bits( 'series-' . $format . '-' . $tag . '.webp', null, file_get_contents( $file ) );
    if ( $upload['error'] ) { throw new RuntimeException( $upload['error'] ); }
    $id = wp_insert_attachment( array( 'post_title' => $format . ' ' . $tag, 'post_mime_type' => 'image/webp' ), $upload['file'], 0, true );
    if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
    wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
    return array( 'site_id' => get_current_blog_id(), 'attachment_id' => $id );
}
$wide = season_at( $sites['a'], static fn() => season_art( 'landscape', $tag ) );
$poster = season_at( $sites['a'], static fn() => season_art( 'portrait', $tag ) );
$records = season_at( $sites['a'], static function () use ( $store, $tag, $seed, $wide ) {
    $records = array();
    foreach ( array( 'show' => 'msc_show', 'movie' => 'msc_movie', 'person' => 'msc_person', 'fallback' => 'msc_movie' ) as $key => $type ) {
        $text = 'Catalog overview ' . $key . ' ' . $tag;
        $records[ $key ] = $store->create( $type, array( 'title' => 'Season UI ' . $key . ' ' . $tag, 'content' => 'fallback' === $key ? '' : '<p>' . $text . '</p>', 'excerpt' => $text ) + ( 'show' === $key ? array(
            'poster' => $wide,
            'additional_metadata' => array( 'seasons' => array( array( 'number' => 1, 'overview' => 'The first season opens.' ) ) ),
        ) : array() ) );
        if ( 'fallback' === $key ) {
            MSC\OverviewMigration::run( false, (int) $records[ $key ]['id'] );
            $records[ $key ] = $store->get( $records[ $key ]['id'] );
        }
        $records[ $key ]['expected_text'] = $text;
    }
    $episodes = array();
    foreach ( array( 1 => 51, 7 => 2, 0 => 1, 9 => 1, 'unknown' => 1 ) as $season => $count ) {
        for ( $i = 1; $i <= $count; ++$i ) {
            $title = 'Season ' . $season . ' Episode ' . $i . ' ' . $tag;
            $url = 'https://www.tvmaze.com/episodes/' . ( $seed + $i + ( 'unknown' === $season ? 1000 : 100 * (int) $season ) );
            $source = array( 'provider' => 'tvmaze', 'url' => $url, 'attribution' => 'TVmaze test fixture', 'license' => 'CC BY-SA 4.0', 'license_url' => 'https://creativecommons.org/licenses/by-sa/4.0/', 'changes' => 'Test fixture.' );
            $data = array( 'title' => $title, 'parent_show' => $records['show']['uuid'], 'episode_number' => $i, 'excerpt' => 'Episode overview ' . $tag, 'content' => '<p>Episode overview ' . $tag . '</p>', 'additional_metadata' => array( 'open_import' => array( 'fields' => array( 'title' => array( 'hash' => OpenImport::hash( $title ), 'source' => $source ) ) ) ) );
            if ( 'unknown' !== $season ) { $data['season_number'] = $season; }
            $e = $store->create( 'msc_episode', $data ); $episodes[] = array( 'record' => $e, 'publish' => 9 !== $season );
        }
    }
    $records['episode'] = $episodes[0]['record']; $records['episode']['expected_text'] = 'Episode overview ' . $tag;
    return array( 'records' => $records, 'episodes' => $episodes );
} );
$records['records']['game'] = season_at( $sites['c'], static function () use ( $store, $tag ) { $text = 'Catalog overview game ' . $tag; $r = $store->create( 'msc_game', array( 'title' => 'Season UI game ' . $tag, 'content' => '<p>' . $text . '</p>', 'excerpt' => $text, 'platforms' => array( 'PlayStation 5' ), 'platform_ids' => array( 167 ) ) ); $r['expected_text'] = $text; return $r; } );
$person = $records['records']['person'];
$parity = season_at( $sites['a'], static fn() => $store->create( 'msc_show', array(
    'poster' => $wide, 'promotional_images' => array( $poster ),
    'title' => 'Series features ' . $tag, 'genres' => array( 'Reality TV' ), 'network' => 'Fixture Network',
    'premiere_date' => '2025-01-02', 'finale_date' => '2025-06-12', 'number_of_seasons' => 2, 'number_of_episodes' => 20,
    'runtime' => 42, 'content_rating' => 'TV-14', 'rating_reason' => 'Strong language',
    'actors' => array( $person['uuid'] ), 'cast_roles' => $person['data']['title'] . ' | Host',
    'creators' => array( $person['uuid'] ), 'composers' => array( $person['uuid'] ),
    'watch_options' => array( array( 'service' => 'Fixture Stream', 'url' => 'https://example.org/watch', 'kind' => 'Subscription', 'region' => 'US' ) ),
    'streaming_release_date' => '2025-01-03', 'film_budget' => 250000, 'box_office_currency' => 'USD',
    'release_history' => array( array( 'date' => '2025-01-02', 'label' => 'Series premiere', 'region' => 'US' ) ),
    'editorial_synopsis' => '<p>Original series synopsis</p>', 'content' => 'Unused fallback',
    'movie_faq' => array( array( 'question' => 'Where was it filmed?', 'answer' => 'Chicago' ) ),
) ) );
for ( $i = 0; $i < 100 && Queue::status()['pending']; ++$i ) { $r = Queue::run( 1000 ); if ( $r['errors'] || ! $r['processed'] ) { throw new RuntimeException( 'Season fixture synchronization failed.' ); } }
$result = array( 'tag' => $tag, 'sites' => array(), 'catalog' => array() );
foreach ( array( 'a', 'b' ) as $key ) { $result['sites'][ $key ] = season_at( $sites[ $key ], static function () use ( $records, $store ) { season_publish( $records['records']['show']['uuid'] ); foreach ( $records['episodes'] as $e ) { if ( $e['publish'] ) { season_publish( $e['record']['uuid'] ); } } return get_permalink( msc_local_post_id( $records['records']['show']['uuid'] ) ); } ); }
foreach ( $records['records'] as $key => $r ) { $result['catalog'][ $key ] = season_at( $sites[ 'game' === $key ? 'c' : 'a' ], static function () use ( $r ) { season_publish( $r['uuid'] ); return array( 'url' => get_permalink( msc_local_post_id( $r['uuid'] ) ), 'text' => $r['expected_text'] ); } ); }
foreach ( array( 'a', 'b', 'f' ) as $key ) {
    $result['parity'][ $key ] = season_at( $sites[ $key ], static function () use ( $key, $person, $parity, $store ) {
        if ( 'a' !== $key ) { season_publish( $person['uuid'] ); }
        $record = $store->resolved( $parity['uuid'] );
        $store->local( $parity['uuid'], 'b' === $key ? array( 'runtime' => 48 ) : array(), array(), (int) $record['mapping']['local_version'], 'publish' );
        return get_permalink( msc_local_post_id( $parity['uuid'] ) );
    } );
}
echo wp_json_encode( $result );
