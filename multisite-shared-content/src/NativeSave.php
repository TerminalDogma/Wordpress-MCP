<?php
namespace MSC;

/** Accept direct Core saves before delivering their post and metadata notifications. */
final class NativeSave {
	private static array $pending = array();
	private static ?array $saving = null;
	private static ?\WeakMap $outcomes = null;
	private static ?\WP_Post $replaying = null;
	private static array $rejected_updates = array();

	public static function boot(): void {
		add_filter( 'wp_insert_post_data', array( self::class, 'remember' ), PHP_INT_MAX, 2 );
		foreach ( array( 'add', 'update', 'delete' ) as $operation ) {
			add_filter( $operation . '_post_metadata', static fn( ...$args ) => self::stage_metadata( $operation, ...$args ), PHP_INT_MAX, 5 );
		}
		add_action( 'all', array( self::class, 'guard_action' ), 0, 4 );
	}

	public static function saving( string $type, int $post ): bool {
		return self::$saving === array( get_current_blog_id(), $type, $post );
	}

	public static function captured( \WP_Post $post ): bool {
		return isset( self::$outcomes[ $post ] );
	}

	public static function remember_committed( \WP_Post $post ): void {
		self::$outcomes ??= new \WeakMap();
		self::$outcomes[ $post ] = array( 'accepted' => true, 'future' => false, 'transitions' => array() );
	}

	public static function remember( array $data, array $input ): array {
		$post = (int) ( $input['ID'] ?? 0 );
		$type = $data['post_type'];
		if ( Materializer::$writing || Publication::managed_native_write( $type, $post ) || ! Schema::enabled( $type )
			|| in_array( $data['post_status'], array( 'auto-draft', 'inherit', 'trash' ), true ) ) { return $data; }
		$site = get_current_blog_id();
		$before = $post ? get_post( $post ) : null;
		$record = $post ? Plugin::store()->by_post( $post ) : null;
		$version = $record ? (int) ( $_POST['msc_expected_version'] ?? Plugin::store()->mapping( (int) $record['id'] )['local_version'] ) : null;
		self::$pending[ $site ][ $post ] = array( 'fields' => wp_unslash( $data ), 'before' => $before, 'version' => $version,
			'metadata' => array(), 'meta_input' => array_keys( (array) ( $input['meta_input'] ?? array() ) ) );
		return $data;
	}

	private static function matches( \WP_Post $post, array $fields ): bool {
		foreach ( $fields as $key => $value ) {
			if ( 'guid' === $key || ( 'post_name' === $key && '' === $value ) ) { continue; }
			if ( (string) $value !== (string) $post->$key ) { return false; }
		}
		return true;
	}

	private static function stage_metadata( string $operation, $result, int $post, string $key, $value, $extra ) {
		if ( null !== $result || Materializer::$writing || ( 'delete' === $operation && $extra ) ) { return $result; }
		$site = get_current_blog_id();
		$entry = isset( self::$pending[ $site ][ $post ] ) ? $post : 0;
		$pending = self::$pending[ $site ][ $entry ] ?? null;
		if ( ! $pending || ! in_array( $key, $pending['meta_input'], true ) ) { return $result; }
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID=%d", $post ) );
		if ( ! $row || ! self::matches( new \WP_Post( $row ), $pending['fields'] ) ) { return $result; }
		self::$pending[ $site ][ $entry ]['metadata'][] = array( $operation, $key, wp_slash( $value ), $extra );
		return true;
	}

	public static function guard_action( string $hook, $first = null, $second = null, $third = null ): void {
		if ( Materializer::$writing ) { return; }
		if ( 'transition_post_status' === $hook && $third instanceof \WP_Post ) {
			$post = $third;
			$site = get_current_blog_id();
			$key = 'new' === $second ? 0 : $post->ID;
			$pending = self::$pending[ $site ][ $key ] ?? null;
			if ( self::$replaying === $post || ! $pending || $pending['fields']['post_type'] !== $post->post_type
				|| ( ! $key && ! self::matches( $post, $pending['fields'] ) ) ) { return; }
			unset( self::$pending[ $site ][ $key ] );

			self::$outcomes ??= new \WeakMap();
			$events = array();
			$accepted = self::accept( $post, $pending, $events );
			self::$outcomes[ $post ] = array( 'accepted' => $accepted, 'future' => 'future' === $first,
				'transitions' => array( "{$second}_to_{$first}", "{$first}_{$post->post_type}" ) );
			if ( ! $accepted && $key ) { self::$rejected_updates[ "$site:$key" ] = true; }
			PublicationHooks::intercept( $hook, $accepted ? static function ( $action, $args ) use ( $post, $first, $site, $events ): void {
				Publication::dispatch_editor_events( $site, $post->post_type, $post->ID, $events );
				self::replay( $action, $args, $post, 'future' === $first );
			} : null );
			return;
		}

		if ( null === self::$outcomes ) { return; }
		if ( 'post_updated' === $hook && isset( self::$rejected_updates[ get_current_blog_id() . ':' . $first ] ) ) {
			unset( self::$rejected_updates[ get_current_blog_id() . ':' . $first ] );
			PublicationHooks::intercept( $hook );
			return;
		}
		$post = $first instanceof \WP_Post ? $first : $second;
		if ( ! $post instanceof \WP_Post || self::$replaying === $post || ! isset( self::$outcomes[ $post ] ) ) { return; }
		$outcome = self::$outcomes[ $post ];
		$is_transition = in_array( $hook, $outcome['transitions'], true );
		$is_save = in_array( $hook, array( 'edit_post', 'post_updated', 'save_post', "edit_post_{$post->post_type}", "save_post_{$post->post_type}", 'wp_insert_post', 'wp_after_insert_post' ), true );
		if ( ! $outcome['accepted'] && ( $is_transition || $is_save ) ) {
			PublicationHooks::intercept( $hook );
		} elseif ( $outcome['accepted'] && $outcome['future'] && $is_transition ) {
			PublicationHooks::intercept( $hook, static fn( $action, $args ) => self::replay( $action, $args, $post, true ) );
		}
	}

	private static function accept( \WP_Post $post, array $pending, array &$events ): bool {
		global $wpdb;
		$site = get_current_blog_id();
		$id = $post->ID;
		$before = $pending['before'];
		$previous = self::$saving;
		self::$saving = array( $site, $post->post_type, $id );
		$accepted = false;
		try {
			$store = Plugin::store();
			$record = $store->by_post( $id );
			$save = static function () use ( $store, $record, $post, $id, $pending, $before, $site, $wpdb, &$events ): bool {
				return Database::transaction( static function () use ( $store, $record, $post, $id, $pending, $before, $site, $wpdb, &$events ): bool {
					$mapping = $record ? $store->mapping( (int) $record['id'], $site, true ) : null;
					$current = Publication::lock_native( $id );
					Materializer::invalidate_after_transaction( $site, $id, $post->post_type );
					// A different writer already replaced Core's row. Its saved values take precedence.
					if ( ! $current || ! self::matches( $current, $pending['fields'] ) ) { return false; }
					if ( $mapping && isset( $pending['version'] ) && (int) $mapping['local_version'] !== $pending['version'] ) {
						Plugin::materializer()->sync( (int) $record['id'], $site );
						return false;
					}
					try {
						Database::transaction( static function () use ( $mapping, $pending, $post, $id, $before, $wpdb, &$events ): void {
							if ( $mapping && ! Plugin::claim_native( $id, (int) $mapping['local_version'] ) ) {
								throw new DatabaseFailure( 'The post changed while it was being saved.' );
							}
							$deletions = array();
							PublicationHooks::capture( static function () use ( $pending, $post, $id, $before, $wpdb ): void {
								foreach ( $pending['metadata'] as list( $operation, $key, $value, $extra ) ) {
									$write = $operation . '_metadata';
									$write( 'post', $id, $key, $value, $extra );
									Database::check( '' === $wpdb->last_error );
								}
								Materializer::capture( $id, $post, null !== $before, $before );
							}, static function ( array $args ) use ( $id, &$deletions ): bool {
								return PublicationHooks::post_metadata_action( $args, $id, $deletions );
							}, $events );
						} );
						return true;
					} catch ( \Throwable $error ) {
						// The row lock spans the rollback and restoration, so a newer save cannot be overwritten.
						$restore = $before ? array_intersect_key( get_object_vars( $before ), $pending['fields'] ) : array( 'post_status' => 'draft' );
						Database::check( $wpdb->update( $wpdb->posts, $restore, array( 'ID' => $id ) ) );
						return false;
					}
				} );
			};
			$accepted = $record ? Database::lock( "record:{$record['id']}:$site", $save ) : $save();
		} catch ( \Throwable $error ) {
			// If a writer is holding the record, let synchronization reconcile from the accepted record.
			if ( ! empty( $record ) ) { Queue::sync( (int) $record['id'], $site ); }
		} finally {
			unset( Materializer::$native_versions[ $id ] );
			self::$saving = $previous;
		}
		if ( ! $accepted ) {
			if ( $current = get_post( $id ) ) {
				foreach ( get_object_vars( $current ) as $field => $value ) { $post->$field = $value; }
			}
			add_filter( 'redirect_post_location', static fn( string $url, int $subject = 0 ): string => $subject === $id ? remove_query_arg( 'message', $url ) : $url, 10, 2 );
			Admin::notice( 'WordPress could not save this edit. Reload the post and try again.', 'error' );
		}
		return $accepted;
	}

	public static function replay( string $hook, array $args, \WP_Post $post, bool $future = false ): void {
		Database::after_commit( static function () use ( $hook, $args, $post, $future ): void {
			$previous = self::$replaying;
			self::$replaying = $post;
			try {
				if ( $future ) { Publication::notify_future( $hook, $args, $post->ID ); }
				else { do_action( $hook, ...$args ); }
			} finally { self::$replaying = $previous; }
		} );
	}
}
