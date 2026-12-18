<?php
use MSC\{Database, Plugin};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_multisite() || ! is_super_admin() ) {
	throw new RuntimeException( 'Use the disposable multisite with a super administrator.' );
}

function wait_for_cron_fixture( string $path, float $seconds ): bool {
	$deadline = microtime( true ) + $seconds;
	do {
		clearstatcache( true, $path );
		if ( is_file( $path ) ) { return true; }
		usleep( 50000 );
	} while ( microtime( true ) < $deadline );
	return false;
}

$directory = '/msc-cron-test';
$mode = $args[0];
$store = Plugin::store();
$site = get_current_blog_id();
global $wpdb;
if ( 'seed' === $mode ) {
	$record = $store->create( 'msc_show', array( 'title' => 'Concurrent schedule fixture' ) );
	$id = (int) $record['id'];
	Plugin::materializer()->sync( $id, $site );
	$post = (int) $store->mapping( $id )['post_id'];
	$time = time() + 1200;
	$date = gmdate( 'Y-m-d H:i:s', $time );
	Database::check( $wpdb->update( $wpdb->posts, array( 'post_date_gmt' => $date, 'post_date' => get_date_from_gmt( $date ) ), array( 'ID' => $post ) ) );
	file_put_contents( "$directory/post.json", wp_json_encode( array( $id, $post, $time ) ) );
	return;
}
[$id, $post, $time] = json_decode( file_get_contents( "$directory/post.json" ), true, 16, JSON_THROW_ON_ERROR );
$accepted_title = 'Edit accepted while another schedule was rejected';
if ( 'reject-save' === $mode ) {
	$title = $store->get( $id )['data']['title'];
	$restore_paused = false;
	$pause_restore = static function ( string $sql ) use ( $wpdb, $post, $title, $directory, &$restore_paused ): string {
		if ( ! $restore_paused && str_starts_with( $sql, "UPDATE `{$wpdb->posts}`")
			&& str_contains( $sql, "`post_title` = '$title'") && str_contains( $sql, "WHERE `ID` = $post" ) ) {
			$restore_paused = true;
			touch( "$directory/save-restoring" );
			if ( ! wait_for_cron_fixture( "$directory/edit-started", 30 ) ) { throw new RuntimeException( 'The competing editor did not start.' ); }
			// Without a lock, the competing writer can finish before this restoration replaces its edit.
			wait_for_cron_fixture( "$directory/edit-finished", 2 );
		}
		return $sql;
	};
	$deny_cron = static fn( $result, $event ) => 'publish_future_post' === $event->hook && array( $post ) === $event->args ? false : $result;
	add_filter( 'query', $pause_restore );
	add_filter( 'pre_schedule_event', $deny_cron, 10, 2 );
	try {
		$date = gmdate( 'Y-m-d H:i:s', $time );
		wp_update_post( array( 'ID' => $post, 'post_title' => 'Rejected schedule', 'post_status' => 'future', 'edit_date' => true,
			'post_date' => get_date_from_gmt( $date ), 'post_date_gmt' => $date ), true );
	} finally { remove_filter( 'query', $pause_restore ); remove_filter( 'pre_schedule_event', $deny_cron, 10 ); }
	if ( ! $restore_paused ) { throw new RuntimeException( 'The fixture never reached the rejected save restoration.' ); }
	return;
}
if ( 'accept-edit' === $mode ) {
	if ( ! wait_for_cron_fixture( "$directory/save-restoring", 30 ) ) { throw new RuntimeException( 'The rejected save did not start restoring.' ); }
	$request = new WP_REST_Request( 'POST', '/wp/v2/msc_show/' . $post );
	$request->set_body_params( array( 'title' => $accepted_title, 'status' => 'draft', 'msc_expected_version' => (int) $store->mapping( $id )['local_version'] ) );
	touch( "$directory/edit-started" );
	try {
		if ( 200 !== rest_do_request( $request )->get_status() ) { throw new RuntimeException( 'The competing save was rejected.' ); }
	} finally { touch( "$directory/edit-finished" ); }
	return;
}
if ( 'inspect-recovery' === $mode ) {
	if ( $accepted_title !== get_the_title( $post ) || $accepted_title !== $store->resolved( $id )['data']['title'] ) {
		throw new RuntimeException( 'The rejected schedule erased an accepted edit.' );
	}
	WP_CLI::log( 'PASS: Restoring a rejected schedule preserves a concurrent accepted edit.' );
	return;
}
$hook = 'msc_test_concurrent_wordpress_cron';
if ( 'wordpress' === $mode ) {
	add_filter( 'pre_update_option_cron', static function ( array $events ) use ( $time, $hook, $directory ): array {
		if ( isset( $events[ $time ][ $hook ] ) ) {
			touch( "$directory/wordpress-snapshot" );
			if ( ! wait_for_cron_fixture( "$directory/shared-started", 30 ) ) { throw new RuntimeException( 'The shared writer did not start.' ); }
			// An unlocked shared writer can commit here and be overwritten by the older WordPress snapshot.
			wait_for_cron_fixture( "$directory/shared-finished", 3 );
		}
		return $events;
	} );
	if ( true !== wp_schedule_single_event( $time, $hook, array( $post ), true ) ) { throw new RuntimeException( 'WordPress cron write failed.' ); }
	return;
}
if ( 'shared' === $mode ) {
	if ( ! wait_for_cron_fixture( "$directory/wordpress-snapshot", 30 ) ) { throw new RuntimeException( 'The WordPress writer did not start.' ); }
	touch( "$directory/shared-started" );
	$store->local( $id, array(), array(), (int) $store->mapping( $id )['local_version'], 'future' );
	touch( "$directory/shared-finished" );
	return;
}
if ( $time !== wp_next_scheduled( $hook, array( $post ) ) || $time !== wp_next_scheduled( 'publish_future_post', array( $post ) ) ) {
	throw new RuntimeException( 'Concurrent edits did not preserve both cron events.' );
}
wp_clear_scheduled_hook( $hook, array( $post ) );
WP_CLI::log( 'PASS: A regular WordPress cron write and a simultaneous shared schedule both persist.' );
$interval_hook = 'msc_test_filtered_wordpress_recurrence';
$interval_filter = static function ( $result, object $event ) use ( $interval_hook ) {
	if ( $interval_hook === $event->hook ) { $event->interval = 2 * HOUR_IN_SECONDS; }
	return $result;
};
add_filter( 'pre_schedule_event', $interval_filter, 10, 2 );
try { $scheduled = wp_schedule_event( $time, 'hourly', $interval_hook, array( $post ), true ); }
finally { remove_filter( 'pre_schedule_event', $interval_filter, 10 ); }
if ( true !== $scheduled || 2 * HOUR_IN_SECONDS !== wp_get_scheduled_event( $interval_hook, array( $post ) )->interval ) {
	throw new RuntimeException( 'Cron discarded the interval from a pre-schedule filter.' );
}
wp_clear_scheduled_hook( $interval_hook, array( $post ) );
WP_CLI::log( 'PASS: Cron preserves a recurrence interval set by a pre-schedule filter.' );
