<?php
namespace MSC;

/** Explicit publication actions preserve each site's effective fields and exclusions. */
final class Publication {
    private static ?array $native_write = null;

    /** Keep public reads in step with editorial decisions while WordPress posts catch up. */
    public static function boot(): void {
        add_filter( 'rest_dispatch_request', array( self::class, 'rest_save' ), 10, 4 );
        add_action( 'admin_action_editpost', array( self::class, 'handle_classic_save' ), PHP_INT_MAX );
        NativeSave::boot();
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
            if ( ! $public_query( $query ) ) { return $posts; }
            $restricted = 'all' !== GamePolicy::mode() ? array( 'msc_game', 'msc_console' ) : array();
            if ( NetworkSites::reality_filter( 'msc_show' ) ) { array_push( $restricted, 'msc_show', 'msc_episode' ); }
            if ( ! $restricted ) { return $posts; }
            return array_values( array_filter( $posts, static fn( \WP_Post $post ): bool => ! in_array( $post->post_type, $restricted, true ) || self::allows_native( $post ) ) );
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
        $restricted = $sony || NetworkSites::reality_filter( $post->post_type );
        // WordPress authorizes native drafts and private posts separately from the public listing.
        if ( 'publish' !== $post->post_status && ! $restricted ) { return true; }
        $store = Plugin::store();
        $linked = $store->by_post( (int) $post->ID );
        if ( ! $linked ) { return ! $restricted; }
        $record = $store->resolved( (int) $linked['id'] );
        return $record && 'active' === $record['state'] && ( 'publish' !== $post->post_status || 'publish' === ( $record['mapping']['status'] ?? '' ) )
            && empty( $record['mapping']['suppressed'] ) && NetworkSites::accepts( $record );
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
        wp_cache_delete( $post_id, 'posts' );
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
        return NativeSave::saving( $type, $post ) || ( self::$native_write && self::$native_write['site'] === get_current_blog_id()
            && self::$native_write['type'] === $type && self::$native_write['post'] === $post );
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

        $response = null;
        try {
            [ $response, $saved_id ] = self::save_editor( static function () use ( $callback, $request, &$response ) {
                $response = $callback( $request );
                if ( is_wp_error( $response ) || ( $response instanceof \WP_REST_Response && $response->get_status() >= 400 ) ) {
                    throw new \RuntimeException( 'WordPress rejected the edit.' );
                }
                return $response;
            }, $type, $post, $scheduling );
            $saved = $saved_id ? get_post( $saved_id ) : null;
            if ( $saved && $response instanceof \WP_REST_Response ) {
                // Core prepared its first response before the commit callbacks ran.
                try {
                    $fresh = $callback[0]->prepare_item_for_response( $saved, $request );
                    if ( $fresh instanceof \WP_REST_Response ) { $response->set_data( $fresh->get_data() ); }
                } catch ( \Throwable $error ) { error_log( 'Shared Content could not refresh the REST response after saving post ' . $saved_id ); }
            }
            return $response;
        } catch ( \Throwable $error ) {
            if ( is_wp_error( $response ) || ( $response instanceof \WP_REST_Response && $response->get_status() >= 400 ) ) { return $response; }
            return $scheduling
                ? new \WP_Error( 'msc_schedule_failed', 'WordPress could not save this schedule. Reload the post and try again.', array( 'status' => 503 ) )
                : new \WP_Error( 'msc_save_failed', 'WordPress could not save this edit. You can try saving again.', array( 'status' => 503 ) );
        }
    }

    /** Run the core editor from before its first database write. */
    private static function save_editor( callable $write, string $type, int $post, bool $scheduling = false, ?int $expected = null ): array {
        $site = get_current_blog_id();
        $record = $post ? Plugin::store()->by_post( $post ) : null;
        $previous = self::$native_write;
        self::$native_write = array( 'type' => $type, 'post' => $post, 'site' => $site, 'captured' => false );
        $events = array();
        $save = static function () use ( $write, $type, $post, $site, $record, $scheduling, $expected, &$events ) {
            if ( $expected !== null && $record && ! Plugin::claim_native( $post, $expected ) ) {
                throw new \RuntimeException( 'Conflict: local post changed. Reload before saving.' );
            }
            $suspended = wp_suspend_cache_addition();
            wp_suspend_cache_addition( true );
            try {
                if ( $post ) {
                    Materializer::invalidate_after_transaction( $site, $post, $type );
                    if ( ! self::lock_native( $post ) ) { throw new \RuntimeException( 'This post is no longer available.' ); }
                }
                $result = self::defer_native_hooks( $write, $type, $post, '', true, $scheduling, $events );
                if ( ! self::$native_write['captured'] ) { throw new \RuntimeException( 'WordPress rejected the edit.' ); }
                return $result;
            } finally { wp_suspend_cache_addition( $suspended ); }
        };
        try {
            $result = $record ? Database::record( (int) $record['id'], $save ) : Database::transaction( $save );
            $saved = self::$native_write['post'];
        } finally {
            unset( Materializer::$native_versions[ self::$native_write['post'] ] );
            self::$native_write = $previous;
        }
        self::dispatch_editor_events( $site, $type, $saved, $events );
        return array( $result, $saved );
    }

    public static function save_classic( \WP_Post $post, array $input ): int {
        if ( (int) ( $input['post_ID'] ?? 0 ) !== $post->ID || ! current_user_can( 'edit_post', $post->ID ) ) {
            throw new AccessDenied( 'You do not have permission to edit this post.' );
        }
        $expected = isset( $input['msc_expected_version'] ) ? (int) $input['msc_expected_version'] : null;
        [ , $saved ] = self::save_editor( static fn() => edit_post( $input ), $post->post_type, $post->ID, 'future' === ( $input['post_status'] ?? '' ), $expected );
        return $saved;
    }

    public static function handle_classic_save(): void {
        global $pagenow;
        $id = (int) ( $_POST['post_ID'] ?? 0 );
        if ( 'post.php' !== $pagenow || ! $id || isset( $_POST['deletepost'] ) || 'dopreview' === ( $_POST['wp-preview'] ?? '' )
            || ( isset( $_GET['post'] ) && $id !== (int) $_GET['post'] ) ) { return; }
        $post = get_post( $id );
        if ( ! $post || ! Schema::enabled( $post->post_type ) || ( $_POST['post_type'] ?? $post->post_type ) !== $post->post_type ) { return; }
        check_admin_referer( 'update-post_' . $id );
        if ( ! current_user_can( 'edit_post', $id ) ) { return; }
        try { $id = self::save_classic( $post, $_POST ); }
        catch ( \Throwable $error ) {
            Admin::notice( 'WordPress could not save this edit. Reload the post and try again.', 'error' );
            wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
            exit;
        }
        if ( ( $_COOKIE['wp-saving-post'] ?? '' ) === $id . '-check' ) {
            setcookie( 'wp-saving-post', $id . '-saved', time() + DAY_IN_SECONDS, ADMIN_COOKIE_PATH, COOKIE_DOMAIN, is_ssl() );
        }
        redirect_post( $id );
        exit;
    }

    private static function defer_native_hooks( callable $write, string $type, int $post_id, string $uuid = '', bool $native_request = false, bool $scheduling = false, ?array &$native_events = null ) {
        $site = get_current_blog_id();
        $already_captured = ! $native_request && self::managed_native_write( $type, $post_id );
        $hooks = array_fill_keys( array( "edit_post_$type", 'edit_post', 'post_updated', "save_post_$type", 'save_post',
            'wp_insert_post', 'wp_after_insert_post' ), true );
        if ( $native_request ) { $hooks["rest_insert_$type"] = $hooks["rest_after_insert_$type"] = true; }
        $deletions = array();
        $matches = static function ( array $args ) use ( $type, $site, $uuid, $native_request, $scheduling, &$post_id, &$hooks, &$deletions ): bool {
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
            if ( ! $post_id ) { return false; }
            if ( PublicationHooks::post_data_action( $args, $post_id, $deletions ) ) { return true; }
            if ( ! isset( $hooks[ $hook ] ) ) { return false; }
            $subject = $args[1] ?? null;
            if ( $post_id !== ( $subject instanceof \WP_Post ? $subject->ID : $subject ) ) { return false; }
            if ( 'wp_after_insert_post' === $hook ) {
                if ( $native_request ) {
                    Materializer::capture( ...array_slice( $args, 1 ) );
                    self::$native_write['captured'] = true;
                }
                NativeSave::remember_committed( $args[2] );
            }
            return true;
        };
        $events = array();
        $result = PublicationHooks::capture( $write, $matches, $events );
        if ( ! $already_captured && ! is_wp_error( $result ) && $result ) {
            if ( $native_request ) { $native_events = $events; }
            else { self::dispatch_editor_events( $site, $type, $post_id, $events ); }
        }
        return $result;
    }

    /** Run editor observers after releasing the save's locks. Observer writes are separate edits. */
    public static function dispatch_editor_events( int $site, string $type, int $post, array $events ): void {
        if ( ! $events ) { return; }
        Database::after_commit( static function () use ( $site, $type, $post, $events ): void {
            $previous = self::$native_write;
            $switch = $site !== get_current_blog_id();
            if ( $switch ) { switch_to_blog( $site ); }
            self::$native_write = null;
            try {
                foreach ( $events as list( $hook, $args ) ) {
                    try {
                        $transition = ( 'transition_post_status' === $hook || "future_$type" === $hook ) && isset( Schema::all()[ $type ] );
                        if ( $transition ) { self::notify_transition( $hook, $args, $post ); }
                        else { do_action( $hook, ...$args ); }
                    } catch ( \Throwable $error ) { error_log( 'Shared Content: a callback failed after saving post ' . $post ); }
                }
            } finally {
                self::$native_write = $previous;
                if ( $switch ) { restore_current_blog(); }
            }
        } );
    }

    /** Core's replayed transition must leave the schedule owned by the committed save. */
    public static function notify_transition( string $hook, array $args, int $post ): void {
        Database::after_commit( static function () use ( $hook, $args, $post ): void {
            $called_by = static function ( string $function, array $callers ): bool {
                $stack = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 10 );
                foreach ( $stack as $index => $frame ) {
                    if ( $function === $frame['function'] ) {
                        return in_array( $stack[ $index + 1 ]['function'] ?? '', $callers, true );
                    }
                }
                return false;
            };
            $clear = static fn( $result, string $name, array $arguments ) => 'publish_future_post' === $name && array( $post ) === $arguments
                && $called_by( 'wp_clear_scheduled_hook', array( '_transition_post_status', '_future_post_hook' ) ) ? 0 : $result;
            $schedule = static fn( $result, $event ) => 'publish_future_post' === $event->hook && array( $post ) === $event->args
                && $called_by( 'wp_schedule_single_event', array( '_future_post_hook' ) ) ? true : $result;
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
        return Database::record( $id, static function () use ( $id, $scope, $local_version, $global_version ) {
            $store = Plugin::store();
            $r = $store->get( $id );
            if ( ! $r ) { throw new \InvalidArgumentException( 'Record not found.' ); }
            self::require( $scope, $r );
            if ( null !== $global_version ) {
                global $wpdb;
                $actual = $wpdb->get_var( $wpdb->prepare( 'SELECT version FROM ' . Database::table( 'records' ) . ' WHERE id=%d FOR UPDATE', $id ) );
                Database::check( '' === $wpdb->last_error );
                if ( (int) $actual !== $global_version ) { throw new \RuntimeException( 'The global record changed after selection; review and select it again.' ); }
            }
            $current = get_current_blog_id(); $m = $store->mapping( $id, $current );
            if ( ! $m || (int) $m['local_version'] !== $local_version ) { throw new \RuntimeException( 'Conflict: local publication changed. Reload before publishing.' ); }
            global $wpdb;
            $sites = array( $current );
            if ( 'global' === $scope ) {
                // WP_Site_Query can cache an empty result even when its SQL query fails.
                $sites = $wpdb->get_col( $wpdb->prepare( "SELECT blog_id FROM {$wpdb->blogs} WHERE site_id=%d AND deleted=0 AND spam=0 AND archived=0 ORDER BY blog_id", get_current_network_id() ) );
                Database::check( '' === $wpdb->last_error );
            }
            $bulk_global = 'global' === $scope && null !== $global_version;
            $targets = $skipped = array();
            foreach ( $sites as $site ) {
                $site_id = (int) $site; $resolved = $store->resolved( $id, $site_id );
                if ( ! Schema::enabled( $r['type'], $site_id ) || ! NetworkSites::accepts( $resolved, $site_id ) ) { continue; }
                if ( ! empty( $resolved['mapping']['suppressed'] ) ) { $skipped[] = $site_id; continue; }
                switch_to_blog( $site_id ); try { Permissions::require( 'msc_publish_local', $r['type'] ); } finally { restore_current_blog(); } $targets[] = $site_id;
            }
            if ( ! $targets ) { throw new \InvalidArgumentException( 'No participating sites can publish this record. Check content types, platform rules and local removals.' ); }
            $published = array();
            foreach ( $targets as $site_id ) {
                $m = $store->mapping( $id, $site_id, true );
                if ( ! empty( $m['suppressed'] ) || ( $bulk_global && in_array( $m['status'] ?? '', array( 'private', 'unpublished' ), true ) ) ) {
                    $skipped[] = $site_id;
                    continue;
                }
                switch_to_blog( $site_id );
                try {
                    // A direct Core write can save privacy before its shared mapping has caught up.
                    if ( $bulk_global && ! empty( $m['post_id'] ) && 'private' === ( self::lock_native( (int) $m['post_id'] )->post_status ?? '' ) ) {
                        $skipped[] = $site_id;
                        continue;
                    }
                    if ( ! $m || empty( $m['post_id'] ) ) {
                        Plugin::materializer()->sync( $id, $site_id );
                        $m = $store->mapping( $id, $site_id, true );
                    }
                    $store->local( $id, array(), array(), (int) $m['local_version'], 'publish' );
                    $published[] = $site_id;
                } finally { restore_current_blog(); }
            }
            if ( ! $published ) { throw new \InvalidArgumentException( 'No eligible sites accepted publication.' ); }
            return array( 'scope' => $scope, 'sites' => $published, 'skipped_sites' => $skipped );
        } );
    }
}
