<?php
namespace MSC;

/** Keep a site's native WordPress post and search index in sync with the effective record. */
final class Materializer {
	// The normal WordPress save hooks also see these writes. Avoid capturing them as editor changes.
	public static bool $writing = false;
	public static array $native_versions = array();

	public static function after_commit( int $site, callable $action ): void {
		Database::after_commit( static function () use ( $site, $action ): void {
			$switch = get_current_blog_id() !== $site;
			if ( $switch ) { switch_to_blog( $site ); }
			try { $action(); }
			finally { if ( $switch ) { restore_current_blog(); } }
		} );
	}

	public static function invalidate_after_transaction( int $site, int $post, string $type ): void {
		$invalidate = static function () use ( $site, $post, $type ): void {
			$switch = get_current_blog_id() !== $site;
			if ( $switch ) { switch_to_blog( $site ); }
			try {
				wp_cache_delete( $post, 'posts' );
				wp_cache_delete( $post, 'post_meta' );
				clean_object_term_cache( $post, $type );
				wp_cache_set_posts_last_changed();
			} finally {
				if ( $switch ) { restore_current_blog(); }
			}
		};
		Database::after_commit( $invalidate );
		Database::after_rollback( $invalidate );
	}

	public static function has_future_date( ?\WP_Post $post ): bool {
		return $post && strtotime( $post->post_date_gmt . ' UTC' ) >= time() + MINUTE_IN_SECONDS;
	}

	private static function ensure_publish_event( int $post ): int {
		$timestamp = strtotime( get_post_field( 'post_date_gmt', $post, 'raw' ) . ' UTC' );
		return Cron::with_lock( static function () use ( $post, $timestamp ): int {
			$args = array( $post );
			$hook = 'publish_future_post';
			$existing = wp_next_scheduled( $hook, $args );
			$now = time();
			if ( $timestamp > 0 && ( $timestamp === $existing || ( $timestamp <= $now && $existing >= $now && $existing <= $now + MINUTE_IN_SECONDS ) ) ) { return $existing; }
			$cleared = $existing ? wp_clear_scheduled_hook( $hook, $args, true ) : 0;
			if ( $timestamp <= 0 || false === $cleared || is_wp_error( $cleared )
				|| true !== wp_schedule_single_event( $timestamp, $hook, $args, true )
				|| $timestamp !== wp_next_scheduled( $hook, $args ) ) {
				throw new \RuntimeException( 'WordPress could not schedule this post for publication.' );
			}
			return $timestamp;
		} );
	}

	private static function cancel_publication( int $post, int $site ): void {
		Cron::with_lock( static function () use ( $post ): void {
			$args = array( $post );
			if ( ! wp_next_scheduled( 'publish_future_post', $args ) ) { return; }
			$result = wp_clear_scheduled_hook( 'publish_future_post', $args, true );
			if ( false === $result || is_wp_error( $result ) || wp_next_scheduled( 'publish_future_post', $args ) ) {
				throw new DatabaseFailure( 'WordPress could not clear the scheduled publication.' );
			}
		} );
		Queue::cancel_schedule( $post, $site );
	}

	/** Publish the shared mapping and its native post together when WordPress runs the due event. */
	public static function publish_scheduled( int $post_id, bool $worker = false ): void {
		global $wpdb;
		$site = get_current_blog_id();
		try {
			$post = get_post( $post_id );
			if ( $post && ! isset( Schema::all()[ $post->post_type ] ) ) {
				if ( 'future' === $post->post_status ) { check_and_publish_future_post( $post_id ); }
				return;
			}
			$store = Plugin::store();
			$shared = $store->by_post( $post_id );
			if ( ! $shared ) { return; }
			$id = (int) $shared['id'];
			Database::record( $id, static function () use ( $store, $id, $site, $post_id ): void {
				global $wpdb;
				$record = $store->resolved( $id, $site );
				$mapping = $record['mapping'] ?? array();
				if ( 'future' !== ( $mapping['status'] ?? '' ) || (int) $mapping['post_id'] !== $post_id ) { return; }
				if ( 'active' !== $record['state'] || ! empty( $mapping['suppressed'] )
					|| ! Schema::enabled( $record['type'] ) || ! NetworkSites::accepts( $record ) ) {
					Queue::sync( $id, $site );
					return;
				}
				$post = Publication::lock_native( $post_id );
				if ( ! $post || 'future' !== $post->post_status || $record['type'] !== $post->post_type ) { return; }
				if ( strtotime( $post->post_date_gmt . ' UTC' ) > time() ) {
					Queue::schedule( $post_id, $site, self::ensure_publish_event( $post_id ) );
					return;
				}
				$updated = $wpdb->update( Database::table( 'maps' ),
					array( 'status' => 'publish', 'local_version' => (int) $mapping['local_version'] + 1 ),
					array( 'record_id' => $id, 'site_id' => $site, 'status' => 'future', 'local_version' => $mapping['local_version'], 'suppressed' => 0 )
				);
				if ( 1 !== $updated ) { throw new \RuntimeException( 'The shared publication status could not be committed.' ); }
				Plugin::materializer()->sync( $id, $site, true );
			} );
		} catch ( \Throwable $error ) {
			if ( $worker ) { throw $error; }
			error_log( 'Shared Content: scheduled publication failed for post ' . $post_id . '.' );
			self::retry_scheduled( $site, $post_id );
		}
	}

	private static function retry_scheduled( int $site, int $post_id ): void {
		// WP-Cron removes the due event before calling us. Retry without changing the post's date.
		$retry_at = time() + MINUTE_IN_SECONDS;
		try { Queue::schedule( $post_id, $site, $retry_at ); }
		catch ( \Throwable $error ) { error_log( 'Shared Content: could not queue a publication retry for post ' . $post_id . '.' ); }
		try {
			Cron::with_lock( static function () use ( $post_id, $retry_at ): void {
				$args = array( $post_id );
				if ( ! wp_next_scheduled( 'publish_future_post', $args ) && true !== wp_schedule_single_event( $retry_at, 'publish_future_post', $args, true ) ) {
					throw new \RuntimeException( 'WordPress could not reschedule the event.' );
				}
			} );
		}
		catch ( \Throwable $error ) { error_log( 'Shared Content: could not restore the cron event for post ' . $post_id . '.' ); }
	}

	public function sync( int $id, int $site, bool $due = false ): void {
		Database::record( $id, function () use ( $id, $site, $due ) {
			global $wpdb; $store = Plugin::store(); $r = $store->get( $id ); $blog = get_site( $site );
			if ( ! $r || ! $blog || (int) $blog->network_id !== get_current_network_id() || $blog->deleted || $blog->spam || $blog->archived ) { return; }
			switch_to_blog( $site );
			$writing = self::$writing; self::$writing = true;
			$suspended = wp_suspend_cache_addition(); wp_suspend_cache_addition( true );
			try {
				$schema = Schema::get( $r['type'] );
				if ( ! post_type_exists( $r['type'] ) ) { Plugin::register_posts(); }
				$m = $store->mapping( $id, $site );
				$participates = Schema::enabled( $r['type'], $site );
				if ( 'msc_console' === $r['type'] && Schema::enabled( 'msc_game', $site )
					&& ( ! $m || (int) $m['version'] !== (int) $r['version'] ) ) {
					Queue::seed( $site, 'msc_game' );
				}
				if ( ! $m && ! $participates ) {
					return;
				}
				// Reuse the same override snapshot for eligibility, post fields and the override count.
				$overrides = $store->overrides( $id, $site );
				$values = array_replace( $r['data'], $overrides );
				$enabled = $participates && NetworkSites::accepts( array_replace( $r, array( 'data' => $values ) ), $site );
				$filtered = NetworkSites::reality_filter( $r['type'], $site );
				if ( $filtered && 'msc_show' === $r['type'] && $m ) {
					$native = $m['post_id'] ? get_post( (int) $m['post_id'] ) : null;
					$was_eligible = $native && 'msc_excluded' !== $native->post_status;
					if ( $was_eligible !== ( $enabled && 'active' === $r['state'] && ! $m['suppressed'] ) || (int) $m['version'] !== (int) $r['version'] ) {
						Queue::seed( $site, 'msc_episode' );
					}
				}
				if ( $filtered && 'msc_show' === $r['type'] && ! $m && $enabled ) { Queue::seed( $site, 'msc_episode' ); }
				if ( ! $m && ! $enabled ) { return; }
				if ( ! $m ) {
					Database::check( $wpdb->insert( Database::table( 'maps' ), array( 'record_id' => $id, 'site_id' => $site, 'status' => $schema['default_status'] ?? 'draft' ) ) );
					$m = $store->mapping( $id, $site );
				}
				if ( $m['suppressed'] ) {
					if ( $m['post_id'] && get_post( (int) $m['post_id'] ) ) {
						self::invalidate_after_transaction( $site, (int) $m['post_id'], $r['type'] );
						if ( ! wp_delete_post( (int) $m['post_id'], true ) ) { throw new \RuntimeException( 'Local deletion was prevented by a WordPress hook.' ); }
					}
					Database::check( $wpdb->update( Database::table( 'maps' ), array( 'post_id' => null, 'version' => $r['version'] ), array( 'record_id' => $id, 'site_id' => $site ) ) );
					$store->clear_index( $id, $site );
					return;
				}
				if ( $filtered && ! $enabled ) {
					// Withdraw the old projection without deleting its post, overrides or publication preference.
					$native = $m['post_id'] ? Publication::lock_native( (int) $m['post_id'] ) : null;
					if ( $native && 'msc_excluded' !== $native->post_status ) {
						self::invalidate_after_transaction( $site, $native->ID, $r['type'] );
						$result = Publication::write_native( array( 'ID' => $native->ID, 'post_status' => 'msc_excluded', 'post_type' => $r['type'], 'edit_date' => true ), $native );
						if ( is_wp_error( $result ) || 'msc_excluded' !== get_post_status( $native->ID ) ) { throw new \RuntimeException( 'Could not withdraw the ineligible TV record.' ); }
						if ( 'future' === $native->post_status ) { self::cancel_publication( $native->ID, $site ); }
					}
					Database::check( $wpdb->update( Database::table( 'maps' ), array( 'version' => $r['version'] ), array( 'record_id' => $id, 'site_id' => $site ) ) );
					$store->clear_index( $id, $site );
					return;
				}
				$post = array( 'post_type' => $r['type'], 'post_status' => ! $enabled || 'active' !== $r['state'] || 'unpublished' === $m['status'] ? 'draft' : $m['status'] );
				foreach ( $schema['fields'] as $key => $field ) {
					if ( isset( $field['property'] ) ) { $post[ $field['property'] ] = $values[ $key ] ?? ''; }
				}
				if ( $m['post_id'] && get_post( (int) $m['post_id'] ) ) { $post['ID'] = (int) $m['post_id']; }
				// Recover a post written before a crashed mapping update; reserved meta never editable through REST.
				if ( empty( $post['ID'] ) ) {
					$existing = get_posts( array( 'post_type' => $r['type'], 'post_status' => 'any', 'meta_key' => '_msc_uuid', 'meta_value' => $r['uuid'], 'numberposts' => 1, 'fields' => 'ids' ) );
					if ( $existing ) { $post['ID'] = $existing[0]; }
				}
				$native = ! empty( $post['ID'] ) ? Publication::lock_native( (int) $post['ID'] ) : null;
				if ( $native ) { self::invalidate_after_transaction( $site, $native->ID, $r['type'] ); }
				$baseline = $native ? get_post_meta( $native->ID, '_msc_baseline', true ) : null;
				$projection = array( 'version' => $r['version'] );
				$existing_schedule = $native && 'future' === $native->post_status && 'future' === $post['post_status'];
				if ( 'future' === $post['post_status'] && ! $existing_schedule && ! self::has_future_date( $native ) ) {
					// A schedule that expired while its projection was withdrawn needs an editorial decision.
					$post['post_status'] = $projection['status'] = 'draft';
				}
				if ( ! $due && $native && 'publish' === $post['post_status'] && ( 'future' === $native->post_status || self::has_future_date( $native ) ) ) {
					$post['post_date_gmt'] = current_time( 'mysql', true );
					$post['post_date'] = get_date_from_gmt( $post['post_date_gmt'] );
				}
				if ( $native && isset( $post['post_name'] ) ) {
					if ( '' === $post['post_name'] ) {
						foreach ( $schema['fields'] as $key => $field ) {
							if ( 'post_name' === ( $field['property'] ?? '' ) && '' === ( $baseline[ $key ] ?? '' ) ) {
								$post['post_name'] = $native->post_name;
								break;
							}
						}
					} else {
						$post['post_name'] = wp_unique_post_slug( $post['post_name'], $native->ID, $post['post_status'], $native->post_type, $native->post_parent );
					}
				}
				if ( $native && 'msc_console' === $r['type'] && Schema::enabled( 'msc_game', $site )
					&& ( ( $baseline['title'] ?? null ) !== ( $values['title'] ?? null )
						|| ( $baseline['platform_id'] ?? null ) !== ( $values['platform_id'] ?? null ) ) ) {
					Queue::seed( $site, 'msc_game' );
				}

				$changed = ! $native || $values !== $baseline || $r['uuid'] !== get_post_meta( $native->ID, '_msc_uuid', true );
				if ( ! $changed ) {
					foreach ( $post as $field => $value ) {
						if ( (string) $value !== (string) ( $native->{$field} ?? '' ) ) {
							$changed = true;
							break;
						}
					}
				}
				$post['meta_input'] = array( '_msc_uuid' => $r['uuid'] );
				if ( ! $changed ) {
					$post_id = $native->ID;
				} elseif ( ! $native ) {
					$post['post_author'] = (int) $r['author'];
					$post_id = Publication::write_native( $post, null );
				} else {
					// Merge with the native post to preserve author, dates, discussion and local protection.
					$post['edit_date'] = true;
					// Leave the stored template untouched even when the active theme cannot validate it.
					$post['page_template'] = '';
					if ( $existing_schedule && ! self::has_future_date( $native ) ) {
						// Leave due publication to the guarded cron callback, even during unrelated edits.
						$keep_schedule = static function ( array $data, array $input ) use ( $native ): array {
							if ( $native->ID === (int) ( $input['ID'] ?? 0 ) ) { $data['post_status'] = 'future'; }
							return $data;
						};
						add_filter( 'wp_insert_post_data', $keep_schedule, 10, 2 );
						try { $post_id = Publication::write_native( $post, $native ); }
						finally { remove_filter( 'wp_insert_post_data', $keep_schedule, 10 ); }
					} else {
						$post_id = Publication::write_native( $post, $native );
					}
				}
				if ( is_wp_error( $post_id ) ) { throw new \RuntimeException( $post_id->get_error_message() ); }
				if ( ! $native && $post_id ) { self::invalidate_after_transaction( $site, $post_id, $r['type'] ); }
				$status = $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID=%d", $post_id ) );
				Database::check( '' === $wpdb->last_error );
				if ( $status !== $post['post_status'] ) { throw new \RuntimeException( 'WordPress did not apply the requested publication status.' ); }
				if ( 'future' === $post['post_status'] ) { Queue::schedule( $post_id, $site, self::ensure_publish_event( $post_id ) ); }
				elseif ( $native && 'future' === $native->post_status ) { self::cancel_publication( $post_id, $site ); }
				$events = array();
				$deletions = array();
				PublicationHooks::capture( static function () use ( $post_id, $site, $r, $schema, $values, $overrides, $enabled ): void {
					self::project_metadata( $post_id, $site, $r, $schema, $values, count( $overrides ), $enabled );
					Taxonomies::sync( $post_id, $schema, $values );
				}, static function ( array $args ) use ( $post_id, &$deletions ): bool {
					return PublicationHooks::post_data_action( $args, $post_id, $deletions );
				}, $events );
				$projection['post_id'] = $post_id;
				Database::check( $wpdb->update( Database::table( 'maps' ), $projection, array( 'record_id' => $id, 'site_id' => $site ) ) );
				$store->index( $r, $site, $values, true, $overrides ); clean_post_cache( $post_id );
				Publication::dispatch_editor_events( $site, $r['type'], $post_id, $events );
				self::after_commit( $site, static fn() => do_action( 'msc_materialized', $r['uuid'], $site, $post_id, (int) $r['version'] ) );
			} finally {
				wp_suspend_cache_addition( $suspended );
				self::$writing = $writing;
				restore_current_blog();
			}
		} );
	}
	private static function project_metadata( int $post, int $site, array $record, array $schema, array $values, int $overrides, bool $enabled ): void {
		global $wpdb;
		$expected = array( '_msc_uuid' => $record['uuid'], '_msc_override_count' => $overrides, '_msc_baseline' => $values );
		foreach ( $schema['fields'] as $key => $field ) {
			if ( ! isset( $field['property'] ) ) { $expected[ 'msc_' . $key ] = $values[ $key ] ?? ''; }
		}
		if ( in_array( $record['type'], array( 'msc_game', 'msc_console' ), true ) ) { $expected['_msc_game_eligible'] = $enabled ? '1' : '0'; }
		foreach ( $expected as $key => $value ) {
			if ( '_msc_uuid' !== $key ) { update_post_meta( $post, $key, wp_slash( $value ) ); }
		}
		$media = $values['featured_image'] ?? array();
		$thumbnail = ! empty( $media['attachment_id'] ) && (int) $media['site_id'] === $site && wp_get_attachment_image( (int) $media['attachment_id'], 'thumbnail' )
			? (int) $media['attachment_id'] : null;
		if ( $thumbnail ) { set_post_thumbnail( $post, $thumbnail ); }
		else { delete_post_meta( $post, '_thumbnail_id' ); }
		$expected['_thumbnail_id'] = $thumbnail;
		$stored = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id=%d", $post ) ) as $row ) {
			$stored[ $row->meta_key ][] = $row->meta_value;
		}
		Database::check( '' === $wpdb->last_error );
		foreach ( $expected as $key => $value ) {
			$actual = array_unique( $stored[ $key ] ?? array() );
			Database::check( ( null === $value ? array() : array( (string) maybe_serialize( $value ) ) ) === $actual );
		}
	}
	public static function capture( int $post_id, \WP_Post $post, bool $update = false, ?\WP_Post $before = null ): void {
		if ( self::$writing || NativeSave::captured( $post ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || in_array( $post->post_status, array( 'auto-draft', 'inherit', 'trash' ), true ) || ! isset( Schema::all()[ $post->post_type ] ) || ! Schema::enabled( $post->post_type ) ) { return; }
		$store = Plugin::store(); $r = $store->by_post( $post_id ); $schema = Schema::get( $post->post_type ); $values = array();
		foreach ( $schema['fields'] as $key => $field ) { if ( isset( $field['property'] ) ) { $values[ $key ] = $post->{$field['property']}; } }
		try {
			if ( $before && 'future' === $before->post_status && 'future' !== $post->post_status ) {
				self::cancel_publication( $post_id, get_current_blog_id() );
			}
			if ( ! $r ) {
				$r = $store->create( $post->post_type, $values, $post );
				Plugin::materializer()->sync( (int) $r['id'], get_current_blog_id() );
			} else {
				$baseline = get_post_meta( $post_id, '_msc_baseline', true ) ?: array(); $changed = array();
				foreach ( $values as $key => $value ) {
					$previous = (string) ( $baseline[ $key ] ?? '' );
					if ( $previous === (string) $value ) { continue; }
					if ( 'post_name' === $schema['fields'][ $key ]['property'] && $before ) {
						if ( $value === $before->post_name ) { continue; }
						if ( '' === $previous && '' === $before->post_name ) {
							$automatic = wp_unique_post_slug( sanitize_title( $post->post_title ), $post_id, $post->post_status, $post->post_type, $post->post_parent );
							if ( $value === $automatic ) { continue; }
						}
					}
					$changed[ $key ] = $value;
				}
				$m = $store->mapping( (int) $r['id'] );
				$status = $post->post_status !== ( 'unpublished' === $m['status'] ? 'draft' : $m['status'] ) ? $post->post_status : null;
				if ( $changed || $status ) { $store->local( $r['id'], $changed, array(), self::$native_versions[ $post_id ] ?? (int) $m['local_version'], $status ); }
				elseif ( 'future' === $post->post_status ) { Plugin::materializer()->sync( (int) $r['id'], get_current_blog_id() ); }
			}
		} catch ( \Throwable $e ) {
			if ( Publication::managed_native_write( $post->post_type, $post_id ) ) { throw $e; }
			Admin::notice( $e->getMessage(), 'error' );
			if ( $r ) {
				$id = (int) $r['id'];
				$site = get_current_blog_id();
				Queue::sync( $id, $site );
				if ( 'future' === $post->post_status && 'future' !== ( $store->mapping( $id, $site )['status'] ?? '' ) ) {
					// The native editor wrote first. Restore the last accepted status promptly.
					try { Plugin::materializer()->sync( $id, $site ); }
					catch ( \Throwable ) { /* The queued job will retry. */ }
				}
			}
		} finally { unset( self::$native_versions[ $post_id ] ); }
	}
	public static function deleted( int $post_id ): void {
		if ( self::$writing ) { return; }
		$r = Plugin::store()->by_post( $post_id );
		if ( $r ) {
			global $wpdb;
			$wpdb->update( Database::table( 'maps' ), array( 'post_id' => null, 'suppressed' => 1, 'status' => 'removed', 'local_version' => (int) Plugin::store()->mapping( (int) $r['id'] )['local_version'] + 1 ), array( 'record_id' => $r['id'], 'site_id' => get_current_blog_id() ) );
			$wpdb->delete( Database::table( 'lookup' ), array( 'record_id' => $r['id'], 'site_id' => get_current_blog_id() ) );
		}
	}
	public static function trashed( int $post_id ): void {
		if ( self::$writing ) { return; } $r = Plugin::store()->by_post( $post_id );
		if ( $r ) { global $wpdb; $wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::table( 'maps' ) . ' SET status=%s,local_version=local_version+1 WHERE record_id=%d AND site_id=%d', 'unpublished', $r['id'], get_current_blog_id() ) ); }
	}
}
