<?php
namespace MSC;

/** Selected native list rows become resumable, permission-checked publication jobs. */
final class BulkPublication {
    private static function digest( \WP_Post $p, bool $legacy = false ): string {
        $values = array( $p->post_author, $p->post_date_gmt, $p->post_status, $p->post_title, $p->post_content, $p->post_excerpt, $p->post_password );
        if ( ! $legacy ) {
            $terms = wp_get_object_terms( $p->ID, get_object_taxonomies( $p->post_type ), array( 'fields' => 'tt_ids' ) );
            if ( is_wp_error( $terms ) ) { throw new \RuntimeException( 'Could not read the post terms for publication.' ); }
            sort( $terms, SORT_NUMERIC );
            $values = array_merge( $values, array( $p->post_name, $p->post_parent, $p->post_modified_gmt, get_post_thumbnail_id( $p ), $terms ) );
        }
        return hash( 'sha256', wp_json_encode( $values ) );
    }

    private static function checkpoint( string $token, array $job ): void {
        global $wpdb;
        $table = Database::table( 'bulk_publications' );
        Database::check( $wpdb->query( $wpdb->prepare(
            "INSERT INTO $table (token,payload,expires_at) VALUES (%s,%s,%s)
             ON DUPLICATE KEY UPDATE payload=VALUES(payload),expires_at=VALUES(expires_at)",
            $token, wp_json_encode( $job, JSON_THROW_ON_ERROR ), gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS )
        ) ) );
    }
    private static function authorize( \WP_Post $post, string $scope ): ?array {
        $object = get_post_type_object( $post->post_type );
        if ( ! $object || ! Permissions::edit_post( $post->ID ) || ! current_user_can( $object->cap->publish_posts ) || in_array( $post->post_status, array( 'trash', 'auto-draft', 'inherit' ), true ) ) { throw new \RuntimeException( 'This post cannot be published by this user.' ); }
        $r = Plugin::store()->by_post( $post->ID );
        if ( isset( Schema::all()[ $post->post_type ] ) ) {
            if ( ! $r ) { throw new \RuntimeException( 'This shared post is not connected to a network record.' ); }
            Publication::require( $scope, $r ); $m = Plugin::store()->mapping( (int) $r['id'] );
            if ( ! $m || $m['suppressed'] || in_array( $m['status'], array( 'removed', 'unpublished' ), true ) ) { throw new \RuntimeException( 'Restore this locally removed or unpublished record before bulk publishing.' ); }
        } elseif ( 'global' === $scope ) { throw new \RuntimeException( 'Global publication is available only for shared custom post types.' ); }
        return $r;
    }
    public static function start( array $ids, string $scope, string $type, string $return_url = '' ): string {
        if ( ! in_array( $scope, array( 'site', 'global' ), true ) || ! post_type_exists( $type ) || ! $ids || count( $ids ) > 5000 ) { throw new \InvalidArgumentException( 'Select between 1 and 5,000 posts and a valid publication scope.' ); }
        $ids = array_values( array_unique( array_map( 'absint', $ids ) ) ); $items = array();
        foreach ( $ids as $id ) {
            $p = get_post( $id ); if ( ! $p || $type !== $p->post_type ) { throw new \InvalidArgumentException( 'The selection contains a different or missing post type.' ); }
            $r = self::authorize( $p, $scope ); $m = $r ? Plugin::store()->mapping( (int) $r['id'] ) : null;
            $items[] = array( 'id' => $id, 'digest' => self::digest( $p ), 'record' => $r['id'] ?? 0, 'version' => (int) ( $r['version'] ?? 0 ), 'local_version' => (int) ( $m['local_version'] ?? 0 ) );
        }
        global $wpdb;
        $table = Database::table( 'bulk_publications' );
        Database::check( $wpdb->query( "DELETE FROM $table WHERE expires_at<=UTC_TIMESTAMP() ORDER BY expires_at LIMIT 100" ) );
        $token = wp_generate_uuid4(); $job = array( 'owner' => array( get_current_network_id(), get_current_blog_id(), get_current_user_id() ), 'type' => $type, 'scope' => $scope, 'return_url' => wp_validate_redirect( $return_url, add_query_arg( 'post_type', $type, admin_url( 'edit.php' ) ) ), 'items' => $items, 'index' => 0, 'results' => array(), 'digest_version' => 2 );
        self::checkpoint( $token, $job );
        return $token;
    }
    public static function job( string $token ): array {
        if ( ! current_user_can( Permissions::EDITOR ) ) { throw new \RuntimeException( 'Editor permission is required.' ); }
        if ( ! wp_is_uuid( $token ) ) { throw new \InvalidArgumentException( 'Invalid publication job.' ); }
        global $wpdb;
        $table = Database::table( 'bulk_publications' );
        $payload = $wpdb->get_var( $wpdb->prepare( "SELECT payload FROM $table WHERE token=%s AND expires_at>UTC_TIMESTAMP()", $token ) );
        Database::check( '' === $wpdb->last_error );
        // Resume selections already stored as transients before the first durable checkpoint.
        $job = null === $payload ? get_site_transient( 'msc_bulk_publish_' . $token ) : json_decode( $payload, true, 64, JSON_THROW_ON_ERROR );
        if ( ! is_array( $job ) || $job['owner'] !== array( get_current_network_id(), get_current_blog_id(), get_current_user_id() ) ) { throw new \RuntimeException( 'This publication job expired or belongs to another user or site.' ); }
        return $job;
    }
    public static function step( string $token ): array {
        return Database::lock( 'bulk-publish:' . $token, static fn() => Database::transaction( static function () use ( $token ) {
            global $wpdb;
            $job = self::job( $token ); $end = min( count( $job['items'] ), $job['index'] + 10 );
            $shared_type = isset( Schema::all()[ $job['type'] ] );
            while ( $job['index'] < $end ) {
                $item = $job['items'][ $job['index'] ]; $title = 'Post ' . $item['id']; $detail = '';
                Database::check( $wpdb->query( 'SAVEPOINT msc_bulk_item' ) );
                try {
                    // Shared publication takes its own record locks. Native posts need a row lock before the selection check.
                    $p = $shared_type ? get_post( $item['id'] ) : Publication::lock_native( (int) $item['id'] );
                    if ( ! $p || $p->post_type !== $job['type'] ) { throw new \RuntimeException( 'The post was deleted or its type changed.' ); }
                    $r = self::authorize( $p, $job['scope'] ); $title = $p->post_title;
                    if ( self::digest( $p, empty( $job['digest_version'] ) ) !== $item['digest'] || $r && ( (int) $r['id'] !== (int) $item['record'] || (int) $r['version'] !== $item['version'] ) ) { throw new \RuntimeException( 'Changed after selection; review and select it again.' ); }
                    if ( $r ) {
                        $publication = Publication::publish( (int) $r['id'], $job['scope'], $item['local_version'], $item['version'] );
                        if ( $publication['skipped_sites'] ) {
                            $names = array_map( static fn( int $site ): string => (string) ( get_blog_details( $site )->blogname ?? "Site $site" ), $publication['skipped_sites'] );
                            $detail = 'Skipped ' . implode( ', ', $names ) . ' because the local copies are private, withdrawn, or removed.';
                        }
                    }
                    else {
                        Database::transaction( static function () use ( $p ): void {
                            global $wpdb;
                            Materializer::invalidate_after_transaction( get_current_blog_id(), $p->ID, $p->post_type );
                            $changes = array( 'ID' => $p->ID, 'post_type' => $p->post_type, 'post_status' => 'publish' );
                            if ( 'future' === $p->post_status ) { $changes['post_date'] = current_time( 'mysql' ); $changes['post_date_gmt'] = current_time( 'mysql', true ); }
                            $result = Publication::write_native( $changes, $p );
                            if ( is_wp_error( $result ) ) { throw new \RuntimeException( $result->get_error_message() ); }
                            $status = $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID=%d", $p->ID ) );
                            if ( ! $result || 'publish' !== $status ) { throw new \RuntimeException( 'WordPress did not publish this post.' ); }
                        } );
                    }
                    $status = 'Published';
                } catch ( DatabaseFailure $e ) { throw $e; }
                catch ( \Throwable $e ) { $status = 'Skipped: ' . $e->getMessage(); }
                // A deadlock can roll back the entire batch and discard this savepoint.
                Database::check( $wpdb->query( 'RELEASE SAVEPOINT msc_bulk_item' ) );
                $job['results'][] = array( 'id' => $item['id'], 'title' => $title, 'status' => $status, 'detail' => $detail ); ++$job['index'];
            }
            self::checkpoint( $token, $job );
            return $job;
        } ) );
    }
    public static function page(): void {
        try { $token = is_string( $_GET['job'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['job'] ) ) : ''; $job = self::job( $token ); }
        catch ( \Throwable $e ) { wp_die( esc_html( $e->getMessage() ), 'Bulk Publish', array( 'response' => 403 ) ); }
        $total = count( $job['items'] );
        $done = $job['index'] >= $total;
        $published = self::published_count( $job );
        echo '<div class="wrap"><h1>Bulk publication</h1><p>Publication runs in batches of ten. Changed records and local removals are skipped for review. Existing field overrides remain intact.</p>';
        echo '<section id="msc-bulk-publish" data-endpoint="' . esc_url( rest_url( 'msc/v1/bulk-publication/' . $token ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '">';
        echo '<p class="msc-bulk-status" role="status">' . (int) $job['index'] . ' / ' . $total . ' processed · ' . $published . ' published · ' . ( $job['index'] - $published ) . ' skipped</p>';
        echo '<progress max="' . $total . '" value="' . (int) $job['index'] . '" aria-label="Publication progress"></progress>';
        echo '<p><button class="button button-primary" data-bulk-start' . disabled( $done, true, false ) . '>Start / resume publishing</button> <button class="button" data-bulk-pause disabled>Pause</button> <a class="button" href="' . esc_url( $job['return_url'] ?? add_query_arg( 'post_type', $job['type'], admin_url( 'edit.php' ) ) ) . '">Return to post list</a></p><ul class="msc-bulk-results">';
        foreach ( $job['results'] as $result ) {
            $text = $result['title'] . ' — ' . $result['status'];
            if ( ! empty( $result['detail'] ) ) { $text .= '. ' . $result['detail']; }
            echo '<li>' . esc_html( $text ) . '</li>';
        }
        echo '</ul></section></div>';
    }

    private static function published_count( array $job ): int {
        return count( array_filter( $job['results'], static fn( array $result ): bool => 'Published' === $result['status'] ) );
    }
    public static function boot(): void {
        add_action( 'init', static function () {
            foreach ( get_post_types( array( 'show_ui' => true ) ) as $type ) {
                if ( ! in_array( $type, array_merge( array( 'post', 'page', 'msc_review' ), array_keys( Schema::all() ) ), true ) ) { continue; }
                add_filter( 'bulk_actions-edit-' . $type, static function ( $actions ) use ( $type ) {
                    $object = get_post_type_object( $type ); if ( ! current_user_can( Permissions::EDITOR ) || ! current_user_can( $object->cap->publish_posts ) ) { return $actions; }
                    if ( isset( Schema::all()[ $type ] ) ) { if ( ! Schema::enabled( $type ) || ! current_user_can( 'msc_publish_local' ) ) { return $actions; } if ( Publication::global_allowed() ) { $actions['msc_publish_global'] = 'Publish selected globally'; } }
                    $actions['msc_publish_site'] = 'Publish selected on this site'; return $actions;
                } );
                add_filter( 'handle_bulk_actions-edit-' . $type, static function ( $redirect, $action, $ids ) use ( $type ) {
                    if ( ! in_array( $action, array( 'msc_publish_global', 'msc_publish_site' ), true ) ) { return $redirect; }
                    check_admin_referer( 'bulk-posts' );
                    try { $token = self::start( (array) $ids, 'msc_publish_global' === $action ? 'global' : 'site', $type, $redirect ); return add_query_arg( array( 'page' => 'msc-bulk-publish', 'job' => $token ), admin_url( 'admin.php' ) ); }
                    catch ( \Throwable $e ) { wp_die( esc_html( $e->getMessage() ), 'Bulk Publish', array( 'response' => 403, 'back_link' => true ) ); }
                }, 10, 3 );
            }
        }, 30 );
        add_action( 'admin_menu', static function () { add_submenu_page( null, 'Bulk Publish', 'Bulk Publish', Permissions::EDITOR, 'msc-bulk-publish', array( self::class, 'page' ) ); } );
        add_action( 'admin_enqueue_scripts', static function () {
            if ( 'msc-bulk-publish' !== ( $_GET['page'] ?? '' ) ) { return; }
            $asset = 'assets/bulk-publication.js';
            wp_enqueue_script( 'msc-bulk-publish', plugins_url( $asset, MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/' . $asset ), true );
        } );
        add_action( 'rest_api_init', static function () {
            register_rest_route( 'msc/v1', '/bulk-publication/(?P<token>[a-f0-9-]{36})', array(
                'methods' => 'POST',
                'permission_callback' => static fn() => current_user_can( Permissions::EDITOR ),
                'args' => array( 'from' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ) ),
                'callback' => static function ( $request ) {
                    try {
                        $job = self::step( $request['token'] );
                        $published = self::published_count( $job );
                        return array( 'index' => $job['index'], 'total' => count( $job['items'] ), 'published' => $published,
                            'skipped' => $job['index'] - $published, 'results' => array_slice( $job['results'], $request['from'] ) );
                    } catch ( DatabaseFailure $e ) {
                        return new \WP_Error( 'msc_bulk_retry', $e->getMessage(), array( 'status' => 503 ) );
                    } catch ( \Throwable $e ) {
                        return new \WP_Error( 'msc_bulk_publication', $e->getMessage(), array( 'status' => 403 ) );
                    }
                },
            ) );
        } );
    }
}
