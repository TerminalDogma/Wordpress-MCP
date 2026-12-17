<?php
namespace MSC;

/** Serialize WordPress's read-modify-write operations on each site's cron option. */
final class Cron {
	private static array $locked = array();

	public static function boot(): void {
		add_filter( 'pre_schedule_event', static function ( $result, object $event, bool $wp_error ) {
			return self::mutate( $result, $wp_error, static function () use ( $event, $wp_error ) {
				// Core rebuilds the event when re-entered. Pass the original, filtered event to its scheduling filters.
				$preserve = static function ( $candidate ) use ( $event, &$preserve ) {
					if ( is_object( $candidate ) && $candidate->hook === $event->hook && $candidate->timestamp === $event->timestamp
						&& $candidate->args === $event->args && $candidate->schedule === $event->schedule ) {
						remove_filter( 'schedule_event', $preserve, PHP_INT_MIN );
						return $event;
					}
					return $candidate;
				};
				add_filter( 'schedule_event', $preserve, PHP_INT_MIN );
				try {
					return $event->schedule ? wp_schedule_event( $event->timestamp, $event->schedule, $event->hook, $event->args, $wp_error )
						: wp_schedule_single_event( $event->timestamp, $event->hook, $event->args, $wp_error );
				} finally { remove_filter( 'schedule_event', $preserve, PHP_INT_MIN ); }
			} );
		}, PHP_INT_MAX, 3 );
		add_filter( 'pre_unschedule_event', static fn( $result, $timestamp, $hook, $args, $wp_error ) =>
			self::mutate( $result, $wp_error, static fn() => wp_unschedule_event( $timestamp, $hook, $args, $wp_error ) ), PHP_INT_MAX, 5 );
		add_filter( 'pre_clear_scheduled_hook', static fn( $result, $hook, $args, $wp_error ) =>
			self::mutate( $result, $wp_error, static fn() => wp_clear_scheduled_hook( $hook, $args, $wp_error ) ), PHP_INT_MAX, 4 );
		add_filter( 'pre_unschedule_hook', static fn( $result, $hook, $wp_error ) =>
			self::mutate( $result, $wp_error, static fn() => wp_unschedule_hook( $hook, $wp_error ) ), PHP_INT_MAX, 3 );
	}

	private static function mutate( $result, bool $wp_error, callable $write ) {
		if ( null !== $result || isset( self::$locked[ get_current_blog_id() ] ) ) { return $result; }

		global $wp_filter;
		$hook = current_filter();
		$listeners = $wp_filter[ $hook ];
		$once = new \WP_Hook();
		$once->add_filter( $hook, static function ( $result ) use ( $hook, $listeners ) {
			// This call already passed the pre-filter. Nested operations still see the normal listeners.
			$GLOBALS['wp_filter'][ $hook ] = $listeners;
			return $result;
		}, 10, 1 );
		try {
			return self::with_lock( static function () use ( $hook, $once, $write, &$wp_filter ) {
				$wp_filter[ $hook ] = $once;
				return $write();
			} );
		} catch ( DatabaseFailure $error ) {
			return $wp_error ? new \WP_Error( 'could_not_set', 'The cron event list could not be saved. Try again shortly.' ) : false;
		} finally {
			if ( $once === $wp_filter[ $hook ] ) { $wp_filter[ $hook ] = $listeners; }
		}
	}

	public static function with_lock( callable $callback ) {
		$site = get_current_blog_id();
		if ( isset( self::$locked[ $site ] ) ) { return $callback(); }
		return Database::transaction( static function () use ( $site, $callback ) {
			global $wpdb;
			$read = static function ( $value ) use ( $wpdb, $site ) {
				if ( get_current_blog_id() !== $site ) { return $value; }
				$row = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name='cron' FOR UPDATE" );
				Database::check( '' === $wpdb->last_error );
				return null === $row ? $value : maybe_unserialize( $row );
			};
			$invalidate = static function () use ( $site ): void {
				$switch = get_current_blog_id() !== $site;
				if ( $switch ) { switch_to_blog( $site ); }
				try { foreach ( array( 'cron', 'alloptions', 'notoptions' ) as $key ) { wp_cache_delete( $key, 'options' ); } }
				finally { if ( $switch ) { restore_current_blog(); } }
			};
			Database::after_commit( $invalidate );
			Database::after_rollback( $invalidate );
			self::$locked[ $site ] = true;
			add_filter( 'pre_option_cron', $read, PHP_INT_MAX );
			try { return $callback(); }
			finally {
				remove_filter( 'pre_option_cron', $read, PHP_INT_MAX );
				unset( self::$locked[ $site ] );
			}
		} );
	}
}
