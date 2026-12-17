<?php
namespace MSC;

/** Explicit publication actions preserve each site's effective fields and exclusions. */
final class Publication {
    private static ?array $native_write = null;
    private static array $before_native_schedule = array();
    private static ?\WeakMap $captured_schedules = null;

    /** Keep public reads in step with editorial decisions while WordPress posts catch up. */
    public static function boot(): void {
        add_filter( 'rest_dispatch_request', array( self::class, 'rest_save' ), 10, 4 );
        add_action( 'pre_post_update', static function ( int $post, array $data ): void {
            if ( ! Materializer::$writing && 'future' === $data['post_status'] && Schema::enabled( $data['post_type'] )
                && ! self::managed_native_write( $data['post_type'], $post ) ) {
                self::$before_native_schedule[ get_current_blog_id() . ':' . $post ] = get_post( $post );
            }
        }, 10, 2 );
        add_action( 'all', array( self::class, 'guard_native_transition' ), 0, 4 );
        add_action( 'template_redirect', static function () {
            if ( ! is_singular() ) { return; }
            $post = get_queried_object();
            if ( ! $post instanceof \WP_Post || ( is_preview() && current_user_can( 'edit_post', $post->ID ) ) || self::allows_native( $post ) ) { return; }
            global $wp_query;
            $wp_query->set_404();
            $wp_query->is_feed = false;
            $wp_query->posts = array();
            $wp_query->post_count = 0;
            $wp_query->post = null;
            unset( $wp_query->queried_object, $wp_query->queried_object_id );
            $GLOBALS['post'] = null;
            status_header( 404 );
            nocache_headers();
            add_filter( 'redirect_canonical', '__return_false' );
        }, 0 );

        add_filter( 'rest_request_before_callbacks', static function ( $response, array $handler, \WP_REST_Request $request ) {
            if ( is_wp_error( $response ) || 'edit' === $request['context'] || ! in_array( $request->get_method(), array( 'GET', 'HEAD' ), true )
                || ! preg_match( '~^/wp/v2/(msc_[a-z0-9_]+)/[0-9]+/?$~iD', $request->get_route(), $match ) ) {
                return $response;
            }
            $id = (int) $request['id'];
            $post = $id > 0 ? get_post( $id ) : null;
            return $post && strtolower( $match[1] ) === $post->post_type && ! self::allows_native( $post )
                ? new \WP_Error( 'rest_post_invalid_id', 'Invalid post ID.', array( 'status' => 404 ) ) : $response;
        }, 10, 3 );

        foreach ( array_keys( Schema::all() ) as $type ) {
            add_filter( 'rest_' . $type . '_query', static function ( array $args, \WP_REST_Request $request ): array {
                if ( 'edit' !== $request['context'] ) { $args['msc_public_projection'] = true; }
                return $args;
            }, 10, 2 );
        }
        foreach ( array( 'rest_post_search_query', 'wp_sitemaps_posts_query_args' ) as $hook ) {
            add_filter( $hook, static fn( array $args ): array => array_replace( $args, array( 'msc_public_projection' => true ) ) );
        }
        $public_query = static fn( \WP_Query $query ): bool => $query->get( 'msc_public_projection' )
            || ( $query->is_main_query() && ! is_admin() && ! $query->is_singular() );
        add_action( 'pre_get_posts', static function ( \WP_Query $query ) use ( $public_query ): void {
            if ( ! $public_query( $query ) ) { return; }
            $types = (array) $query->get( 'post_type' );
            // A shared decision may change before native post caches are invalidated.
            if ( $query->is_search() || in_array( 'any', $types, true ) || array_intersect( $types, array_keys( Schema::all() ) ) ) {
                $query->set( 'cache_results', false );
            }
        } );
        add_filter( 'posts_where', static fn( string $where, \WP_Query $query ): string => $public_query( $query ) ? self::native_where( $where ) : $where, 10, 2 );
        add_filter( 'posts_results', static function ( array $posts, \WP_Query $query ) use ( $public_query ): array {
            if ( ! $public_query( $query ) || 'all' === GamePolicy::mode() ) { return $posts; }
            return array_values( array_filter( $posts, static fn( \WP_Post $post ): bool => ! in_array( $post->post_type, array( 'msc_game', 'msc_console' ), true ) || self::allows_native( $post ) ) );
        }, 10, 2 );
        add_filter( 'evolve_syndication_candidates_where', array( self::class, 'native_where' ) );
        add_filter( 'evolve_syndication_post_eligible', static fn( bool $allowed, \WP_Post $post ): bool => $allowed && self::allows_native( $post ), 10, 2 );
        add_filter( 'evolve_syndication_thumbnail_condition', static function ( string $condition ): string {
            global $wpdb;
            $types = array_keys( array_filter( Schema::all(), static fn( $schema ) => 'media' === ( $schema['fields']['featured_image']['type'] ?? '' ) ) );
            if ( ! $types ) { return $condition; }
            $slots = implode( ',', array_fill( 0, count( $types ), '%s' ) );
            return $condition . $wpdb->prepare(
                " OR ({$wpdb->posts}.post_type IN ($slots) AND EXISTS (
                    SELECT 1 FROM {$wpdb->postmeta} shared_photo WHERE shared_photo.post_id={$wpdb->posts}.ID
                    AND shared_photo.meta_key='msc_featured_image' AND shared_photo.meta_value NOT IN ('','0','a:0:{}')
                ))",
                ...$types
            );
        } );
        add_filter( 'evolve_syndication_thumbnail_reference', static function ( array $reference, \WP_Post $post ): array {
            if ( 'media' !== ( Schema::all()[ $post->post_type ]['fields']['featured_image']['type'] ?? '' ) ) { return $reference; }
            $store = Plugin::store();
            $record = $store->by_post( (int) $post->ID );
            return $record ? (array) ( $store->resolved( (int) $record['id'] )['data']['featured_image'] ?? array() ) : $reference;
        }, 10, 2 );
    }

    private static function allows_native( \WP_Post $post ): bool {
        if ( ! isset( Schema::all()[ $post->post_type ] ) ) { return true; }
        if ( ! Schema::enabled( $post->post_type ) ) { return false; }
        $sony = 'all' !== GamePolicy::mode() && in_array( $post->post_type, array( 'msc_game', 'msc_console' ), true );
        // WordPress authorizes native drafts and private posts separately from the public listing.
        if ( 'publish' !== $post->post_status && ! $sony ) { return true; }
        $store = Plugin::store();
        $linked = $store->by_post( (int) $post->ID );
        if ( ! $linked ) { return ! $sony; }
        $record = $store->resolved( (int) $linked['id'] );
        return $record && 'active' === $record['state'] && ( 'publish' !== $post->post_status || 'publish' === ( $record['mapping']['status'] ?? '' ) )
            && empty( $record['mapping']['suppressed'] ) && GamePolicy::accepts( $record );
    }

    public static function native_where( string $where ): string {
        global $wpdb;
        $types = array_keys( Schema::all() );
        if ( ! $types ) { return $where; }
        $slots = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $unmanaged = $wpdb->prepare( "{$wpdb->posts}.post_type NOT IN ($slots)", ...$types );
        $enabled = array_values( array_filter( $types, array( Schema::class, 'enabled' ) ) );
        if ( ! $enabled ) { return $where . " AND ($unmanaged)"; }

        $slots = implode( ',', array_fill( 0, count( $enabled ), '%s' ) );
        $maps = Database::table( 'maps' );
        $records = Database::table( 'records' );
        $allowed = $wpdb->prepare(
            "{$wpdb->posts}.post_type IN ($slots) AND ({$wpdb->posts}.post_status<>'publish' OR NOT EXISTS (
                SELECT 1 FROM $maps m LEFT JOIN $records r ON r.id=m.record_id
                WHERE m.site_id=%d AND m.post_id={$wpdb->posts}.ID
                AND (r.id IS NULL OR r.state<>'active' OR m.suppressed<>0 OR m.status<>'publish')
            ))",
            ...array_merge( $enabled, array( get_current_blog_id() ) )
        );
        return $where . " AND ($unmanaged OR ($allowed))";
    }

    /** Read the current native row and make WordPress use it while the transaction holds the lock. */
    public static function lock_native( int $post_id ): ?\WP_Post {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $post_id ) );
        Database::check( '' === $wpdb->last_error );
        if ( ! $row ) { return null; }
        $row = sanitize_post( $row, 'raw' );
        wp_cache_set( $post_id, $row, 'posts' );
        return new \WP_Post( $row );
    }

    public static function write_native( array $data, ?\WP_Post $before ): int|\WP_Error {
        $write = static fn() => $before ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );
        $result = self::defer_native_hooks( $write, $data['post_type'], $before->ID ?? 0, $data['meta_input']['_msc_uuid'] ?? '' );
        if ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'db_update_error', 'db_insert_error' ), true ) ) {
            throw new DatabaseFailure( 'WordPress could not save the post. Try again shortly.' );
        }
        return $result;
    }

    public static function managed_native_write( string $type, int $post ): bool {
        return self::$native_write && self::$native_write['site'] === get_current_blog_id()
            && self::$native_write['type'] === $type && self::$native_write['post'] === $post;
    }

    public static function captured_native_schedule( \WP_Post $post ): bool {
        return ( self::$captured_schedules[ $post ] ?? null ) === true;
    }

    /** Validate direct WordPress saves before their scheduled-status observers run. */
    public static function guard_native_transition( string $hook, $first = null, $second = null, $third = null ): void {
        if ( 'transition_post_status' !== $hook ) {
            if ( null === self::$captured_schedules ) { return; }
            $post = str_starts_with( $hook, 'future_' ) ? $second : ( str_ends_with( $hook, '_to_future' ) ? $first : null );
            if ( ! $post instanceof \WP_Post || Materializer::$writing ) { return; }
            $captured = self::$captured_schedules[ $post ] ?? null;
            if ( false === $captured ) { PublicationHooks::intercept( $hook ); }
            elseif ( true === $captured ) {
                PublicationHooks::intercept( $hook, static fn( $action, $args ) => self::notify_future( $action, $args, $post->ID ) );
            }
            return;
        }
        if ( 'future' !== $first || ! $third instanceof \WP_Post || Materializer::$writing
            || ! Schema::enabled( $third->post_type ) || self::managed_native_write( $third->post_type, $third->ID ) ) { return; }

        $post = $third;
        $site = get_current_blog_id();
        $key = "$site:{$post->ID}";
        $before = self::$before_native_schedule[ $key ] ?? null;
        unset( self::$before_native_schedule[ $key ] );
        $previous = self::$native_write;
        self::$native_write = array( 'type' => $post->post_type, 'post' => $post->ID, 'site' => $site );
        self::$captured_schedules ??= new \WeakMap();
        try {
            $record = Plugin::store()->by_post( $post->ID );
            $save = static fn() => Database::transaction( static fn() => Materializer::capture( $post->ID, $post, 'new' !== $second, $before ) );
            if ( $record ) { Database::lock( "record:{$record['id']}:$site", $save ); }
            else { $save(); }
            self::$captured_schedules[ $post ] = true;
            PublicationHooks::intercept( $hook, static fn( $action, $args ) => self::notify_future( $action, $args, $post->ID ) );
        } catch ( \Throwable $error ) {
            // Core has written its post row already. Keep the previous native save, or keep a new post as a draft.
            global $wpdb;
            $fields = array_fill_keys( explode( ' ', 'post_author post_date post_date_gmt post_content post_title post_excerpt post_status comment_status ping_status post_password post_name to_ping pinged post_modified post_modified_gmt post_content_filtered post_parent guid menu_order post_type post_mime_type' ), true );
            $restore = $before ? array_intersect_key( get_object_vars( $before ), $fields ) : array( 'post_status' => 'draft' );
            Database::check( $wpdb->update( $wpdb->posts, $restore, array( 'ID' => $post->ID ) ) );
            clean_post_cache( $post->ID );
            foreach ( $restore as $field => $value ) { $post->$field = $value; }
            self::$captured_schedules[ $post ] = false;
            PublicationHooks::intercept( $hook );
            add_filter( 'redirect_post_location', static fn( string $url, int $id = 0 ): string => $id === $post->ID ? remove_query_arg( 'message', $url ) : $url, 10, 2 );
            $message = $before ? 'The previous save is still in effect.' : 'The post was kept as a draft.';
            Admin::notice( 'WordPress could not save this schedule. ' . $message . ' Try again shortly.', 'error' );
        } finally {
            unset( Materializer::$native_versions[ $post->ID ] );
            self::$native_write = $previous;
        }
    }

    /** Commit the native REST edit and shared projection together, including any schedule. */
    public static function rest_save( $result, \WP_REST_Request $request, string $route, array $handler ) {
        $callback = $handler['callback'] ?? null;
        if ( null !== $result || ! is_array( $callback ) || ! ( $callback[0] ?? null ) instanceof \WP_REST_Posts_Controller
            || ! in_array( $callback[1] ?? null, array( 'create_item', 'update_item' ), true )
            || ! preg_match( '~^/wp/v2/([a-z0-9_]+)(?:/([0-9]+))?/?$~D', $request->get_route(), $path )
            || ! Schema::enabled( $path[1] ) ) { return $result; }
        $type = $path[1];
        $post = (int) ( $path[2] ?? 0 );
        $scheduling = 'future' === $request['status'] || ( null === $request['status'] && $post && 'future' === get_post_status( $post ) );

        $site = get_current_blog_id();
        $previous = self::$native_write;
        self::$native_write = array( 'type' => $type, 'post' => $post, 'site' => $site );
        $response = null;
        try {
            $save = static function () use ( $callback, $request, $type, $post, $scheduling, &$response ) {
                return Database::transaction( static function () use ( $callback, $request, $type, $post, $scheduling, &$response ) {
                    if ( $post ) { Materializer::invalidate_after_transaction( get_current_blog_id(), $post, $type ); }
                    $suspended = wp_suspend_cache_addition();
                    wp_suspend_cache_addition( true );
                    try {
                        return self::defer_native_hooks( static function () use ( $callback, $request, &$response ) {
                            $response = $callback( $request );
                            if ( is_wp_error( $response ) || ( $response instanceof \WP_REST_Response && $response->get_status() >= 400 ) ) {
                                throw new \RuntimeException( 'WordPress rejected the edit.' );
                            }
                            return $response;
                        }, $type, $post, '', true, $scheduling );
                    } finally { wp_suspend_cache_addition( $suspended ); }
                } );
            };
            $record = $post ? Plugin::store()->by_post( $post ) : null;
            return $record ? Database::lock( "record:{$record['id']}:$site", $save ) : $save();
        } catch ( \Throwable $error ) {
            if ( is_wp_error( $response ) || ( $response instanceof \WP_REST_Response && $response->get_status() >= 400 ) ) { return $response; }
            return $scheduling
                ? new \WP_Error( 'msc_schedule_failed', 'WordPress could not save this schedule. Reload the post and try again.', array( 'status' => 503 ) )
                : new \WP_Error( 'msc_save_failed', 'WordPress could not save this edit. You can try saving again.', array( 'status' => 503 ) );
        } finally {
            unset( Materializer::$native_versions[ self::$native_write['post'] ] );
            self::$native_write = $previous;
        }
    }

    private static function defer_native_hooks( callable $write, string $type, int $post_id, string $uuid = '', bool $native_request = false, bool $scheduling = false ) {
        $site = get_current_blog_id();
        $already_captured = ! $native_request && self::managed_native_write( $type, $post_id );
        $hooks = array_fill_keys( array( "edit_post_$type", 'edit_post', 'post_updated', "save_post_$type", 'save_post',
            'wp_insert_post', 'wp_after_insert_post' ), true );
        if ( $native_request ) { $hooks["rest_insert_$type"] = $hooks["rest_after_insert_$type"] = true; }
        $matches = static function ( array $args ) use ( $type, $site, $uuid, $native_request, $scheduling, &$post_id, &$hooks ): bool {
            [ $hook ] = $args;
            if ( get_current_blog_id() !== $site ) { return false; }
            if ( 'transition_post_status' === $hook ) {
                $post = $args[3] ?? null;
                if ( ! $post instanceof \WP_Post || $post->post_type !== $type ) { return false; }
                if ( $post_id ? $post_id !== $post->ID : ( ! $native_request && ( '' === $uuid || $uuid !== get_post_meta( $post->ID, '_msc_uuid', true ) ) ) ) { return false; }
                $post_id = $post->ID;
                if ( $native_request ) {
                    if ( ! self::$native_write['post'] ) {
                        self::$native_write['post'] = $post_id;
                        Materializer::invalidate_after_transaction( $site, $post_id, $type );
                    }
                    if ( $scheduling && 'future' !== $args[1] ) { throw new \RuntimeException( 'The post did not enter Scheduled status.' ); }
                }
                $hooks[ "{$args[2]}_to_{$args[1]}" ] = $hooks[ "{$args[1]}_$type" ] = true;
                return true;
            }
            if ( ! $post_id || ! isset( $hooks[ $hook ] ) ) { return false; }
            $subject = $args[1] ?? null;
            if ( $post_id !== ( $subject instanceof \WP_Post ? $subject->ID : $subject ) ) { return false; }
            if ( $native_request && 'wp_after_insert_post' === $hook ) {
                // Update the shared record before core prepares the REST response. Other observers wait for commit.
                Materializer::capture( ...array_slice( $args, 1 ) );
            }
            return true;
        };
        $events = array();
        $result = PublicationHooks::capture( $write, $matches, $events );
        if ( ! $already_captured && ! is_wp_error( $result ) && $result ) {
            foreach ( $events as list( $hook, $args ) ) {
                $future = "future_$type" === $hook || ( 'transition_post_status' === $hook && 'future' === $args[0] );
                Materializer::after_commit( $site, static function () use ( $hook, $args, $future, $post_id ): void {
                    if ( $future ) { self::notify_future( $hook, $args, $post_id ); }
                    else { do_action( $hook, ...$args ); }
                } );
            }
        }
        return $result;
    }

    /** WordPress's transition callbacks can reuse the cron event already verified by the save. */
    private static function notify_future( string $hook, array $args, int $post ): void {
        Materializer::after_commit( get_current_blog_id(), static function () use ( $hook, $args, $post ): void {
            $clear = static fn( $result, string $name, array $arguments ) => 'publish_future_post' === $name && array( $post ) === $arguments ? 0 : $result;
            $schedule = static fn( $result, $event ) => 'publish_future_post' === $event->hook && array( $post ) === $event->args ? true : $result;
            $priority = PHP_INT_MAX - 1;
            add_filter( 'pre_clear_scheduled_hook', $clear, $priority, 3 );
            add_filter( 'pre_schedule_event', $schedule, $priority, 2 );
            try { do_action( $hook, ...$args ); }
            finally {
                remove_filter( 'pre_clear_scheduled_hook', $clear, $priority );
                remove_filter( 'pre_schedule_event', $schedule, $priority );
            }
        } );
    }

    public static function global_allowed(): bool { return current_user_can( 'manage_network_options' ) && current_user_can( 'msc_edit_global' ) && current_user_can( 'msc_publish_local' ); }
    public static function require( string $scope, array $record ): void {
        if ( ! in_array( $scope, array( 'site', 'global' ), true ) ) { throw new \InvalidArgumentException( 'Invalid publication action.' ); }
        Permissions::require( 'msc_publish_local', $record['type'] );
        if ( 'global' === $scope && ! self::global_allowed() ) { throw new \RuntimeException( 'Network administrator permission is required to publish globally.' ); }
        if ( 'active' !== $record['state'] ) { throw new \InvalidArgumentException( 'Restore the shared record before publishing it.' ); }
    }
    public static function publish( int $id, string $scope, int $local_version, ?int $global_version = null ): array {
        $store = Plugin::store(); $r = $store->get( $id ); if ( ! $r ) { throw new \InvalidArgumentException( 'Record not found.' ); } self::require( $scope, $r );
        return Database::transaction( static function () use ( $store, $r, $id, $scope, $local_version, $global_version ) {
            if ( null !== $global_version ) {
                global $wpdb;
                $actual = $wpdb->get_var( $wpdb->prepare( 'SELECT version FROM ' . Database::table( 'records' ) . ' WHERE id=%d FOR UPDATE', $id ) );
                Database::check( '' === $wpdb->last_error );
                if ( (int) $actual !== $global_version ) { throw new \RuntimeException( 'The global record changed after selection; review and select it again.' ); }
            }
            $current = get_current_blog_id(); $m = $store->mapping( $id, $current );
            if ( ! $m || (int) $m['local_version'] !== $local_version ) { throw new \RuntimeException( 'Conflict: local publication changed. Reload before publishing.' ); }
            $sites = 'site' === $scope ? array( get_site( $current ) ) : get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'deleted' => 0, 'spam' => 0, 'archived' => 0, 'orderby' => 'id', 'order' => 'ASC' ) );
            $targets = $skipped = array();
            foreach ( $sites as $site ) {
                $site_id = (int) $site->blog_id; $resolved = $store->resolved( $id, $site_id );
                if ( ! Schema::enabled( $r['type'], $site_id ) || ! GamePolicy::accepts( $resolved, $site_id ) ) { continue; }
                if ( ! empty( $resolved['mapping']['suppressed'] ) ) { $skipped[] = $site_id; continue; }
                switch_to_blog( $site_id ); try { Permissions::require( 'msc_publish_local', $r['type'] ); } finally { restore_current_blog(); } $targets[] = $site_id;
            }
            if ( ! $targets ) { throw new \InvalidArgumentException( 'No participating sites can publish this record. Check content types, platform rules and local removals.' ); }
            $published = array();
            foreach ( $targets as $site_id ) {
                $applied = Database::lock( "record:$id:$site_id", static function () use ( $store, $id, $site_id, $current, $local_version, $global_version ): bool {
                    $m = $store->mapping( $id, $site_id, true );
                    if ( $site_id === $current && (int) ( $m['local_version'] ?? 0 ) !== $local_version ) {
                        throw new \RuntimeException( 'Conflict: local publication changed. Reload before publishing.' );
                    }
                    if ( ! empty( $m['suppressed'] ) || ( null !== $global_version && 'unpublished' === ( $m['status'] ?? '' ) ) ) { return false; }
                    Plugin::materializer()->sync( $id, $site_id );
                    switch_to_blog( $site_id );
                    try { $m = $store->mapping( $id, $site_id, true ); $store->local( $id, array(), array(), (int) $m['local_version'], 'publish' ); }
                    finally { restore_current_blog(); }
                    return true;
                } );
                if ( $applied ) { $published[] = $site_id; }
                else { $skipped[] = $site_id; }
            }
            if ( ! $published ) { throw new \InvalidArgumentException( 'No eligible sites accepted publication.' ); }
            return array( 'scope' => $scope, 'sites' => $published, 'skipped_sites' => $skipped );
        } );
    }
}
