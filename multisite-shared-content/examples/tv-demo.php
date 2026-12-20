<?php
/** Opt-in, local-only import for the two TV catalog examples. */
use MSC\{Database, NetworkSites, OpenImport, OpenSources, PersonIdentity, Plugin, Presentation, Schema};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! is_multisite() || ! current_user_can( 'manage_network_options' ) ) {
    throw new RuntimeException( 'Run the TV demo on a local test network as a network administrator.' );
}

$sites = array();
foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'archived' => 0, 'deleted' => 0, 'spam' => 0 ) ) as $blog ) {
    $key = NetworkSites::key( $blog->path );
    if ( ! in_array( $key, array( 'a', 'b' ), true ) ) { continue; }
    $id = (int) $blog->blog_id;
    if ( isset( $sites[ $key ] ) || get_blog_option( $id, 'msc_site_identity' ) !== $key ||
        ! Schema::enabled( 'msc_show', $id ) || ! Schema::enabled( 'msc_episode', $id ) ) {
        WP_CLI::error( 'Check the site profiles and enable TV Shows and Episodes on ComingSoon and SuperHeroHype.' );
    }
    $sites[ $key ] = $id;
}
if ( count( $sites ) !== 2 ) { WP_CLI::error( 'The ComingSoon and SuperHeroHype sites are required.' ); }

$fixture = json_decode( file_get_contents( __DIR__ . '/tv-demo.json' ), true, 32, JSON_THROW_ON_ERROR );

// Match the shared identity before creating anything. A collision must not silently replace a different series or episode.
function msc_tv_demo_match( string $type, array $fields ): ?array {
    global $wpdb;
    $table = Database::table( 'records' );
    $title = $fields['title'];
    $match = $wpdb->prepare( "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(data,'$.title'))))=LOWER(%s)", $title );
    if ( 'msc_episode' === $type ) {
        $match = $wpdb->prepare( "JSON_UNQUOTE(JSON_EXTRACT(data,'$.parent_show'))=%s
            AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.season_number'))=%d AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.episode_number'))=%d",
            $fields['parent_show'], $fields['season_number'], $fields['episode_number'] );
    }
    foreach ( array( 'imdb', 'tvmaze' ) as $provider ) {
        if ( isset( $fields['external_ids'][ $provider ] ) ) {
            $match .= $wpdb->prepare( " OR JSON_UNQUOTE(JSON_EXTRACT(data,'$.external_ids.$provider'))=%s", $fields['external_ids'][ $provider ] );
        }
    }
    $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $table WHERE type=%s", $type ) . " AND ($match) LIMIT 2" );
    Database::check( '' === $wpdb->last_error );
    if ( ! $ids ) { return null; }
    $record = Plugin::store()->get( (int) $ids[0] );
    if ( count( $ids ) !== 1 || 'active' !== $record['state'] ) { throw new RuntimeException( "Review duplicate or inactive records for $title." ); }
    $old = $record['data'];
    foreach ( $fields['external_ids'] ?? array() as $provider => $value ) {
        if ( ! empty( $old['external_ids'][ $provider ] ) && (string) $old['external_ids'][ $provider ] !== (string) $value ) {
            throw new RuntimeException( "Conflicting $provider identity for $title." );
        }
    }
    foreach ( array( 'parent_show', 'season_number', 'episode_number', 'premiere_date' ) as $key ) {
        if ( isset( $fields[ $key ] ) && ! empty( $old[ $key ] ) && (string) $fields[ $key ] !== (string) $old[ $key ] ) {
            throw new RuntimeException( "Conflicting $key for $title." );
        }
    }
    if ( 'msc_episode' === $type && empty( $old['external_ids']['tvmaze'] ) && $old['title'] !== $title ) {
        throw new RuntimeException( "Another episode occupies the slot for $title." );
    }
    return $record;
}

/** Fill absent fields only. Preserve editorial values, overrides, and source ownership on repeat runs. */
function msc_tv_demo_save( string $type, array $fields, ?array $existing, string $source ): array {
    $store = Plugin::store();
    $old = $existing['data'] ?? array();
    $patch = array_diff_key( $fields, $old );
    foreach ( array( 'external_ids', 'additional_metadata' ) as $key ) {
        $merged = ( $old[ $key ] ?? array() ) + ( $fields[ $key ] ?? array() );
        if ( $merged !== ( $old[ $key ] ?? array() ) ) { $patch[ $key ] = $merged; }
    }
    if ( ! $patch ) { return $existing; }
    if ( $source ) {
        $meta = $patch['additional_metadata'] ?? $old['additional_metadata'] ?? array();
        $facts = array( 'title', 'birth_date', 'premiere_date', 'finale_date', 'runtime', 'number_of_episodes', 'season_number', 'episode_number', 'release_date' );
        foreach ( array_intersect( $facts, array_keys( $patch ) ) as $key ) {
            $meta['open_import']['fields'][ $key ] = array( 'hash' => OpenImport::hash( $patch[ $key ] ), 'source' => OpenSources::source( 'tvmaze', $source ) );
        }
        if ( $meta ) { $patch['additional_metadata'] = $meta; }
    }
    return $existing ? $store->update( $existing['id'], $patch, (int) $existing['version'] ) : $store->create( $type, $patch );
}

function msc_tv_demo_publish( array $records, int $site ): void {
    $store = Plugin::store();
    switch_to_blog( $site );
    try {
        Plugin::register_posts();
        foreach ( $records as $record ) {
            $id = (int) $record['id'];
            $map = $store->mapping( $id, $site, true );
            if ( $map && ( $map['suppressed'] || ! in_array( $map['status'], array( 'draft', 'publish' ), true ) ) ) {
                throw new RuntimeException( 'Review the local publication settings for ' . $record['data']['title'] . ' on ' . home_url() );
            }
            if ( ! empty( $map['post_id'] ) ) {
                $post = get_post( $map['post_id'] );
                if ( ! $post || $post->post_password || ! in_array( $post->post_status, array( 'draft', 'publish' ), true ) ) {
                    throw new RuntimeException( 'Review the existing WordPress post for ' . $record['data']['title'] . ' on ' . home_url() );
                }
            }
            if ( empty( $map['post_id'] ) || (int) $map['version'] !== (int) $record['version'] ) {
                Plugin::materializer()->sync( $id, $site );
                $map = $store->mapping( $id, $site );
            }
            if ( ! $map ) { throw new RuntimeException( 'Missing site mapping for ' . $record['data']['title'] ); }
            if ( 'draft' === $map['status'] ) { $store->local( $id, array(), array(), (int) $map['local_version'], 'publish' ); }
            if ( ! Presentation::record( $id ) ) { throw new RuntimeException( 'Could not publish ' . $record['data']['title'] ); }
        }
    } finally { restore_current_blog(); }
}

function msc_tv_demo_import( array $fixture, array $sites ): void {
    $store = Plugin::store();
    $service = msc_tv_demo_match( 'msc_streaming', array( 'title' => 'Disney+' ) );
    $franchise = msc_tv_demo_match( 'msc_franchise', array( 'title' => 'Marvel Cinematic Universe' ) );
    $members = $franchise['data']['shows'] ?? array();
    $people = array();
    foreach ( $fixture['people'] as $person ) {
        $source = $person['source'] ?? '';
        unset( $person['source'] );
        $match = PersonIdentity::assess( $person['title'], $person['external_ids'] ?? array(), $person['birth_date'] ?? '' );
        $matches = $match['strong'] ?: $match['possible'];
        $existing = reset( $matches );
        if ( count( $matches ) > 1 || ( $existing && 'active' !== $existing['state'] ) ) {
            throw new RuntimeException( 'Review duplicate or inactive People for ' . $person['title'] );
        }
        $record = $existing ?: PersonIdentity::remember( msc_tv_demo_save( 'msc_person', $person, null, $source ) );
        $people[ $person['title'] ] = $record['uuid'];
    }
    $credits = static function ( array $roles ) use ( $people ): array {
        foreach ( $roles as $key => $names ) {
            $roles[ $key ] = array_map( static fn( $name ) => $people[ $name ] ?? throw new RuntimeException( "Missing credit for $name." ), $names );
        }
        return $roles;
    };
    $records = array();
    foreach ( $fixture['shows'] as $series ) {
        $fields = $series['fields'] + $credits( $series['credits'] );
        // Keep the source in metadata when the local DNS resolver cannot validate the public website field.
        if ( ! wp_http_validate_url( $fields['official_website'] ) ) { unset( $fields['official_website'] ); }
        if ( $service ) { $fields['streaming_service_records'] = array( $service['uuid'] ); }
        $show = msc_tv_demo_save( 'msc_show', $fields, msc_tv_demo_match( 'msc_show', $fields ), $fields['additional_metadata']['sources'][0] );
        $records[] = $show;
        $members[] = $show['uuid'];
        $shared = array_intersect_key( $fields, array_flip( array( 'network', 'streaming_service', 'air_time', 'time_zone', 'producers', 'streaming_service_records' ) ) );
        foreach ( $series['episodes'] as $episode ) {
            $data = $episode['fields'] + $credits( $episode['credits'] ) + $shared;
            $data['parent_show'] = $show['uuid'];
            $data['content'] = '<p>' . esc_html( $data['excerpt'] ) . '</p>';
            $data['seo_title'] = sprintf( '%s S%02dE%02d – %s', $fields['title'], $data['season_number'], $data['episode_number'], $data['title'] );
            $data['seo_description'] = wp_html_excerpt( $data['excerpt'], 155, '…' );
            $data['slug'] = sanitize_title( $fields['title'] . '-s' . $data['season_number'] . '-e' . $data['episode_number'] . '-' . $data['title'] );
            $records[] = msc_tv_demo_save( 'msc_episode', $data, msc_tv_demo_match( 'msc_episode', $data ), $data['additional_metadata']['sources'][0] );
        }
    }
    $members = array_values( array_unique( $members ) );
    if ( $franchise && $members !== ( $franchise['data']['shows'] ?? array() ) ) {
        $store->update( $franchise['id'], array( 'shows' => $members ), (int) $franchise['version'] );
    }
    foreach ( $sites as $site ) { msc_tv_demo_publish( $records, $site ); }
}

try {
    switch_to_blog( $sites['a'] );
    try {
        PersonIdentity::locked( static fn() => Database::transaction( static fn() => msc_tv_demo_import( $fixture, $sites ) ) );
    } finally { restore_current_blog(); }
} catch ( Throwable $error ) {
    WP_CLI::error( 'TV demo import stopped. ' . $error->getMessage() );
}
// The CLI booted on the network root, whose rewrite prefix can differ from the subsites.
foreach ( $sites as $site ) {
    $path = get_blog_option( $site, 'permalink_structure' ) ? '/' . Schema::get( 'msc_show' )['slug'] . '/' : '/?post_type=msc_show';
    switch_to_blog( $site );
    try {
        WP_CLI::log( get_option( 'blogname' ) . ' — ' . \MSC\TestSitePermalinks::archive_link( home_url( $path ), 'msc_show' ) );
    } finally { restore_current_blog(); }
}
WP_CLI::success( 'Published WandaVision, Daredevil: Born Again and 26 episodes on both sites.' );
