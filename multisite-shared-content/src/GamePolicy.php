<?php
namespace MSC;

/** Site-level catalog rules are enforced on projection and public reads. */
final class GamePolicy {
    public const SONY_HOME = array( 7 => 'PlayStation', 8 => 'PlayStation 2', 9 => 'PlayStation 3', 48 => 'PlayStation 4', 167 => 'PlayStation 5', 165 => 'PlayStation VR', 390 => 'PlayStation VR2' );
    public const SONY_PORTABLE = array( 38 => 'PlayStation Portable', 46 => 'PlayStation Vita' );
    public static function mode( ?int $site = null ): string { return (string) get_blog_option( $site ?? get_current_blog_id(), 'msc_game_platform_policy', 'all' ); }
    public static function sony( ?int $site = null ): array { return self::SONY_HOME + ( 'sony_home' === self::mode( $site ) ? array() : self::SONY_PORTABLE ); }
    public static function platform_allowed( $id, string $label = '', ?int $site = null ): bool {
        if ( 'all' === self::mode( $site ) ) { return true; } $sony = self::sony( $site );
        if ( is_numeric( $id ) && isset( $sony[ (int) $id ] ) ) { return true; }
        $label = strtolower( trim( $label ) );
        $aliases = array( 'ps1' => 7, 'ps2' => 8, 'ps3' => 9, 'ps4' => 48, 'ps5' => 167,
            'psp' => 38, 'ps vita' => 46, 'psvr' => 165, 'psvr2' => 390, 'playstation vr 2' => 390 );
        return isset( $sony[ $aliases[ $label ] ?? 0 ] ) || in_array( $label, array_map( 'strtolower', $sony ), true );
    }
    public static function accepts( array $record, ?int $site = null ): bool {
        if ( 'msc_console' === $record['type'] ) { return self::platform_allowed( $record['data']['platform_id'] ?? 0, $record['data']['title'] ?? '', $site ); }
        if ( 'msc_game' !== $record['type'] || 'all' === self::mode( $site ) ) { return true; }
        foreach ( (array) ( $record['data']['platform_ids'] ?? array() ) as $id ) { if ( self::platform_allowed( $id, '', $site ) ) { return true; } }
        foreach ( (array) ( $record['data']['platforms'] ?? array() ) as $name ) { if ( is_string( $name ) && self::platform_allowed( 0, $name, $site ) ) { return true; } }
        foreach ( (array) ( $record['data']['console_records'] ?? array() ) as $uuid ) { $console = Plugin::store()->get( $uuid ); if ( $console && 'msc_console' === $console['type'] && 'active' === $console['state'] && self::accepts( $console, $site ) ) { return true; } }
        foreach ( (array) ( $record['data']['release_dates'] ?? array() ) as $row ) { if ( is_array( $row ) && self::platform_allowed( $row['platform_id'] ?? 0, $row['platform'] ?? '', $site ) ) { return true; } } return false;
    }
    public static function project( array $record, ?int $site = null ): array {
        if ( 'msc_game' !== $record['type'] || 'all' === self::mode( $site ) ) { return $record; } $d = &$record['data'];
        $d['platform_ids'] = array_values( array_filter( (array) ( $d['platform_ids'] ?? array() ), static fn( $id ) => self::platform_allowed( $id, '', $site ) ) );
        $d['platforms'] = array_values( array_filter( (array) ( $d['platforms'] ?? array() ), static fn( $label ) => is_string( $label ) && self::platform_allowed( 0, $label, $site ) ) );
        if ( isset( $d['console_records'] ) ) { $d['console_records'] = array_values( array_filter( (array) $d['console_records'], static function ( $uuid ) use ( $site ) { $console = Plugin::store()->get( $uuid ); return $console && 'msc_console' === $console['type'] && 'active' === $console['state'] && self::accepts( $console, $site ); } ) ); }
        $d['release_dates'] = array_values( array_filter( (array) ( $d['release_dates'] ?? array() ), static fn( $r ) => is_array( $r ) && self::platform_allowed( $r['platform_id'] ?? 0, $r['platform'] ?? '', $site ) ) );
        $dates = array(); foreach ( $d['release_dates'] as $r ) { if ( 'day' === ( $r['precision'] ?? 'day' ) && ReleaseCalendar::date( $r['date'] ?? '' ) ) { $dates[] = $r['date']; } } sort( $dates );
        if ( ! array_key_exists( 'release_date', $record['overrides'] ?? array() ) && $dates ) { $d['release_date'] = $dates[0]; }
        elseif ( ! array_key_exists( 'release_date', $record['overrides'] ?? array() ) && ! $dates && ! empty( $record['global']['release_dates'] ?? $record['data']['release_dates'] ) ) { $d['release_date'] = ''; }
        return $record;
    }
    /** Check live membership while projections are being synchronized after a policy change. */
    private static function accepts_native_post( \WP_Post $post ): bool {
        if ( ! in_array( $post->post_type, array( 'msc_game', 'msc_console' ), true ) ) { return true; }
        $linked = Plugin::store()->by_post( (int) $post->ID );
        $record = $linked ? Plugin::store()->resolved( (int) $linked['id'] ) : null;
        return $record && 'active' === $record['state'] && self::accepts( $record );
    }
    private static function guard_native_rest(): void {
        add_filter( 'rest_request_before_callbacks', static function ( $response, array $handler, \WP_REST_Request $request ) {
            if ( is_wp_error( $response ) || 'edit' === $request['context'] || ! in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) ||
                ! preg_match( '~^/wp/v2/(msc_game|msc_console)/[0-9]+/?$~iD', $request->get_route(), $match ) || 'all' === self::mode() ) {
                return $response;
            }
            $id = (int) $request['id'];
            $post = $id > 0 ? get_post( $id ) : null;
            return $post && strtolower( $match[1] ) === $post->post_type && ! self::accepts_native_post( $post )
                ? new \WP_Error( 'rest_post_invalid_id', 'Invalid post ID.', array( 'status' => 404 ) )
                : $response;
        }, 10, 3 );
        $mark_query = static function ( array $args, \WP_REST_Request $request ): array {
            if ( ( '/wp/v2/search' === strtolower( rtrim( $request->get_route(), '/' ) ) || 'edit' !== $request['context'] ) && 'all' !== self::mode() ) {
                $args['msc_public_rest_platform_policy'] = true;
            }
            return $args;
        };
        foreach ( array( 'rest_msc_game_query', 'rest_msc_console_query', 'rest_post_search_query' ) as $hook ) {
            add_filter( $hook, $mark_query, 10, 2 );
        }
        add_filter( 'posts_results', static function ( array $posts, \WP_Query $query ): array {
            // Keep the core pagination counts during sync, but do not include stale titles in the response.
            return $query->get( 'msc_public_rest_platform_policy' ) ? array_values( array_filter( $posts, array( self::class, 'accepts_native_post' ) ) ) : $posts;
        }, 10, 2 );
    }
    public static function boot(): void {
        self::guard_native_rest();
        add_action( 'template_redirect', static function () {
            if ( ! is_singular() ) { return; } $type = get_post_type(); if ( ! isset( Schema::all()[ $type ] ) ) { return; }
            $r = Plugin::store()->by_post( get_queried_object_id() );
            if ( ! Schema::enabled( $type ) || $r && ! self::accepts( Plugin::store()->resolved( $r['uuid'] ) ) ) { global $wp_query; $wp_query->set_404(); status_header( 404 ); nocache_headers(); }
        }, 0 );
        add_action( 'pre_get_posts', static function ( $q ) {
            if ( ! $q->is_main_query() ) { return; } $type = $q->get( 'post_type' );
            if ( is_admin() && in_array( $type, array( 'msc_game', 'msc_console' ), true ) && 'all' !== self::mode() ) { $filters = array( 'relation' => 'OR', array( 'key' => '_msc_game_eligible', 'value' => '1' ), array( 'key' => '_msc_game_eligible', 'compare' => 'NOT EXISTS' ) ); $old = $q->get( 'meta_query' ); $q->set( 'meta_query', $old ? array( 'relation' => 'AND', $old, $filters ) : $filters ); }
            if ( ! is_admin() && is_string( $type ) && isset( Schema::all()[ $type ] ) && ! Schema::enabled( $type ) ) { $q->set( 'post__in', array( 0 ) ); }
            if ( ! is_admin() && ( 'any' === $type || $q->is_search() && ! $type ) ) { $q->set( 'post_type', array_merge( array_merge( array( 'post', 'page' ), Reviews::enabled() ? array( 'msc_review' ) : array() ), array_values( array_filter( array_keys( Schema::all() ), static fn( $t ) => Schema::enabled( $t ) ) ) ) ); }
        }, 30 );
    }
}
