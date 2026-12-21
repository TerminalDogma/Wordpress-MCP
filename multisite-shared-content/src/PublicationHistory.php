<?php
namespace MSC;

/** Site-local editorial events. Keep them independent of revision pruning and front-end post caches. */
final class PublicationHistory {
	private const TYPES = array( 'post', 'msc_review', AffiliateLists::TYPE, AutoListicals::TYPE, EditorialCoverage::TYPE );
	private const BATCH = 10;
	private static array $last_save = array();

	public static function boot(): void {
		// Run before core creates the revision for this save at priority 9.
		add_action( 'wp_after_insert_post', array( self::class, 'saved' ), 8, 4 );
		add_action( 'wp_restore_post_revision', array( self::class, 'restored' ), 10, 1 );
		add_action( 'deleted_post', array( self::class, 'deleted' ), 10, 2 );
		add_action( 'wp_uninitialize_site', array( self::class, 'remove_site' ) );
		PublicationHistoryPanel::boot();
	}

	public static function supported( \WP_Post $post ): bool {
		return in_array( $post->post_type, self::TYPES, true );
	}

	public static function saved( int $id, \WP_Post $post, bool $update, ?\WP_Post $before ): void {
		if ( ! self::supported( $post ) || 'auto-draft' === $post->post_status || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) { return; }
		$old = $before->post_status ?? '';
		if ( 'auto-draft' === $old ) { $old = ''; }
		// Gutenberg submits legacy meta boxes separately after the REST save.
		if ( $old === $post->post_status && is_admin() && isset( $_GET['meta-box-loader'] ) ) { return; }
		$action = 'save';
		if ( 'future' === $old && 'future' === $post->post_status && $before->post_date_gmt !== $post->post_date_gmt ) {
			$action = 'reschedule';
		} elseif ( 'future' === $old && 'publish' === $post->post_status && ( doing_action( 'publish_future_post' ) || wp_doing_cron() || ! get_current_user_id() ) ) {
			$action = 'scheduled_publish';
		}
		self::$last_save[ get_current_blog_id() ][ $id ] = self::record( $post, $old, $action );
	}

	/** Core has already called wp_update_post for this restore. Relabel only that request's own event. */
	public static function restored( int $id ): void {
		global $wpdb;
		$site = get_current_blog_id();
		$event = self::$last_save[ $site ][ $id ] ?? 0;
		if ( ! $event ) { return; }
		unset( self::$last_save[ $site ][ $id ] );
		$wpdb->update( Database::table( 'publication_history' ), array( 'action' => 'restore_revision' ),
			array( 'id' => $event, 'site_id' => $site, 'post_id' => $id, 'action' => 'save' ) );
	}

	/** A confirmed ranking refresh changes only revisioned post meta. */
	public static function ranking_refreshed( int $id ): void {
		$post = get_post( $id );
		if ( $post && AutoListicals::TYPE === $post->post_type ) {
			self::record( $post, $post->post_status, 'refresh' );
		}
	}

	public static function deleted( int $id, \WP_Post $post ): void {
		global $wpdb;
		if ( self::supported( $post ) ) {
			$wpdb->delete( Database::table( 'publication_history' ), array( 'site_id' => get_current_blog_id(), 'post_id' => $id ) );
		}
	}

	public static function remove_site( \WP_Site $site ): void {
		global $wpdb;
		if ( (int) $site->network_id === get_current_network_id() ) {
			$wpdb->delete( Database::table( 'publication_history' ), array( 'site_id' => (int) $site->blog_id ) );
		}
	}

	private static function record( \WP_Post $post, string $old, string $action ): int {
		global $wpdb;
		$table = Database::table( 'publication_history' );
		$site = get_current_blog_id();
		$prior = 0;
		if ( $old && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE site_id=%d AND post_id=%d LIMIT 1", $site, $post->ID ) ) ) {
			// This boundary lets pre-installation revisions remain visible without duplicating tracked saves.
			$prior = (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT MAX(ID) FROM $wpdb->posts WHERE post_parent=%d AND post_type='revision' AND post_name NOT LIKE %s",
				$post->ID, $post->ID . '-autosave%'
			) );
		}
		$actor = 'scheduled_publish' === $action || wp_doing_cron() ? 0 : get_current_user_id();
		$ok = $wpdb->insert( $table, array(
			'site_id' => $site, 'post_id' => $post->ID, 'actor' => $actor,
			'actor_name' => $actor ? wp_get_current_user()->display_name : 'WordPress',
			'occurred_gmt' => current_time( 'mysql', true ), 'action' => $action,
			'previous_status' => $old, 'status' => $post->post_status, 'prior_revision' => $prior,
		) );
		if ( ! $ok ) {
			// The article has already been saved. Never turn a logging failure into a failed editor save.
			error_log( "Publication history could not be saved for site $site, post {$post->ID}." );
			return 0;
		}
		return (int) $wpdb->insert_id;
	}

	private static function status( string $status ): string {
		return get_post_status_object( $status )->label ?? ucfirst( $status );
	}

	private static function label( array $row ): string {
		$old = $row['previous_status'];
		$new = $row['status'];
		switch ( $row['action'] ) {
			case 'refresh': return 'Ranking refreshed';
			case 'restore_revision': return 'Revision restored';
			case 'scheduled_publish': return 'Published on schedule';
			case 'reschedule': return 'Rescheduled';
		}
		if ( 'trash' === $old ) { return 'Restored from trash'; }
		if ( $old === $new ) { return 'draft' === $new ? 'Draft updated' : 'Updated'; }
		return match ( $new ) {
			'draft'   => $old ? 'Returned to draft' : 'Draft created',
			'pending' => 'Submitted for review',
			'future'  => 'Scheduled',
			'publish' => 'Published',
			'private' => 'Made private',
			'trash'   => 'Moved to trash',
			default   => 'Changed to ' . self::status( $new ),
		};
	}

	private static function entry( string $label, string $name, string $date, string $status = '' ): array {
		$time = strtotime( $date . ' UTC' );
		return array(
			'action' => $label, 'actor' => $name, 'status' => $status,
			'datetime' => gmdate( 'c', $time ), 'time' => wp_date( 'M j, Y · g:i:s a T', $time ),
		);
	}

	/** Event IDs are stable even if a new entry arrives between pages. */
	public static function page( int $id, string $cursor ): array {
		global $wpdb;
		$table = Database::table( 'publication_history' );
		$site = get_current_blog_id();
		$before = $cursor ? (int) substr( $cursor, 1 ) : PHP_INT_MAX;
		$entries = array();
		$next = '';
		if ( ! str_starts_with( $cursor, 'r' ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT id,actor_name,occurred_gmt,action,previous_status,status,prior_revision FROM $table
				WHERE site_id=%d AND post_id=%d AND id < %d ORDER BY id DESC LIMIT %d",
				$site, $id, $before, self::BATCH + 1
			), ARRAY_A );
			Database::check( '' === $wpdb->last_error );
			foreach ( array_slice( $rows, 0, self::BATCH ) as $row ) {
				$entries[] = self::entry( self::label( $row ), $row['actor_name'], $row['occurred_gmt'], self::status( $row['status'] ) );
			}
			if ( $entries ) {
				$last = $rows[ count( $entries ) - 1 ];
				if ( count( $rows ) > self::BATCH ) { $next = 'e' . $last['id']; }
				elseif ( $last['prior_revision'] ) { $next = 'r' . ( (int) $last['prior_revision'] + 1 ); }
				return array( 'entries' => $entries, 'next' => $next );
			}
		}

		// WordPress revisions contain an editor and a time, but no trustworthy publication status.
		$boundary = $wpdb->get_var( $wpdb->prepare(
			"SELECT prior_revision FROM $table WHERE site_id=%d AND post_id=%d ORDER BY id LIMIT 1", $site, $id
		) );
		Database::check( '' === $wpdb->last_error );
		if ( null !== $boundary ) { $before = min( $before, (int) $boundary + 1 ); }
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT ID,post_author,post_date_gmt FROM $wpdb->posts WHERE post_parent=%d AND post_type='revision'
			AND post_name NOT LIKE %s AND ID < %d AND post_date_gmt > '0000-00-00 00:00:00' ORDER BY ID DESC LIMIT %d",
			$id, $id . '-autosave%', $before, self::BATCH + 1
		), ARRAY_A );
		Database::check( '' === $wpdb->last_error );
		foreach ( array_slice( $rows, 0, self::BATCH ) as $row ) {
			$author = get_userdata( (int) $row['post_author'] );
			$entries[] = self::entry( 'Revision saved', $author ? $author->display_name : 'Unknown editor', $row['post_date_gmt'] );
		}
		if ( count( $rows ) > self::BATCH ) { $next = 'r' . $rows[ self::BATCH - 1 ]['ID']; }
		return array( 'entries' => $entries, 'next' => $next );
	}
}
