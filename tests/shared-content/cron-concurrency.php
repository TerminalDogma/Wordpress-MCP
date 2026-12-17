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
