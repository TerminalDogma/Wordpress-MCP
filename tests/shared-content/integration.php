<?php
/** Real WordPress Multisite integration suite. Run only in a disposable development network. */
use MSC\{Plugin,Schema,Database,Queue,Media,Seo};
if ( ! is_multisite() || ! defined( 'WP_CLI' ) ) { throw new RuntimeException( 'Requires a disposable Multisite WP-CLI environment.' ); }
$GLOBALS['msc_checks'] = 0;
$batch_size = max( 205, min( 5000, (int) ( $args[0] ?? 205 ) ) );
function check_msc( $condition, string $message ): void { ++$GLOBALS['msc_checks']; if ( ! $condition ) { throw new RuntimeException( 'FAIL: ' . $message ); } WP_CLI::log( 'PASS: ' . $message ); }
function reject_msc( callable $fn, string $message ): void { $caught = false; try { $fn(); } catch ( Throwable $e ) { $caught = true; } check_msc( $caught, $message ); }
function drain_msc(): void { for ( $i = 0; $i < 100; ++$i ) { $s = Queue::status(); if ( ! $s['pending'] ) { check_msc( 0 === $s['failed'], 'Queue drained without failed jobs' ); return; } $r = Queue::run( 1000 ); if ( ! $r['processed'] || $r['errors'] ) { throw new RuntimeException( 'Queue failed: ' . wp_json_encode( $r ) ); } } throw new RuntimeException( 'Queue did not drain.' ); }
function at_msc( int $site, callable $fn ) { switch_to_blog( $site ); try { return $fn(); } finally { restore_current_blog(); } }
function local_msc( int $site, $id, array $values = array(), array $reset = array(), ?string $status = null ): array { return at_msc( $site, static function () use ( $id, $values, $reset, $status ) { $m = msc_get_record( $id )['mapping']; return Plugin::store()->local( $id, $values, $reset, (int) $m['local_version'], $status ); } ); }
function request_msc( string $method, string $path, array $data = array() ) { $q = new WP_REST_Request( $method, $path ); foreach ( $data as $k => $v ) { $q->set_param( $k, $v ); } return rest_do_request( $q ); }
wp_set_current_user( 1 );
$internal = \MSC\Rest::attempt( static function () { throw new RuntimeException( 'Internal fixture detail' ); } );
check_msc( is_wp_error( $internal ) && 500 === $internal->get_error_data()['status'] && ! str_contains( $internal->get_error_message(), 'Internal fixture detail' ), 'Unexpected REST errors return a generic server response' );
$sites = array(); foreach ( get_sites( array( 'number' => 0 ) ) as $site ) { if ( in_array( $site->path, array( '/site-a/', '/site-b/', '/site-c/' ), true ) ) { $sites[] = (int) $site->blog_id; } }
check_msc( count( $sites ) === 3, 'Three independent subsites available' );
[$a,$b,$c] = $sites; $s = Plugin::store();
Database::migrate(); Database::migrate(); check_msc( Database::VERSION === (int) get_network_option( get_current_network_id(), 'msc_db_version' ), 'Repeatable database migrations' );
foreach ( $sites as $site ) { Schema::participate( $site, array_keys( Schema::all() ) ); }
drain_msc();
at_msc( $a, static function () { Plugin::register_posts(); check_msc( post_type_exists( 'msc_show' ) && post_type_exists( 'msc_episode' ), 'Both native CPTs registered' ); } );
$tag = substr( wp_generate_uuid4(), 0, 8 );
$schemas = Schema::all(); $schemas['msc_show']['fields']['test_boolean'] = array( 'type' => 'boolean' ); $schemas['msc_show']['fields']['test_locked'] = array( 'type' => 'text', 'override' => false ); Schema::save( $schemas );
$r = at_msc( $a, static fn() => Plugin::store()->create( 'msc_show', array( 'title' => 'Integration Show ' . $tag, 'premiere_date' => '2027-01-01', 'content' => '<!-- wp:paragraph --><p>Global description</p><!-- /wp:paragraph -->', 'seo_title' => 'Global SEO', 'test_boolean' => true, 'test_locked' => 'Network only' ) ) );
$id = (int) $r['id']; $uuid = $r['uuid'];
check_msc( 36 === strlen( $uuid ), 'Permanent UUID created from Site A' );
check_msc( Queue::status()['pending'] > 0, 'Global save queues asynchronous propagation' );
drain_msc();
foreach ( $sites as $site ) { $m = $s->mapping( $id, $site ); check_msc( $m && $m['post_id'] && 1 === (int) $m['version'], 'Local post and mapping exist on site ' . $site ); }
$r = at_msc( $b, static fn() => Plugin::store()->update( $uuid, array( 'premiere_date' => '2027-02-01' ), 1 ) ); drain_msc();
foreach ( array( $a, $c ) as $site ) { check_msc( '2027-02-01' === msc_get_field( $id, 'premiere_date', $site ), 'Global update from Site B resolves on site ' . $site ); }
local_msc( $c, $id, array( 'premiere_date' => '2027-03-01', 'content' => 'Site C description', 'seo_title' => 'Site C SEO' ) );
$r = at_msc( $a, static fn() => Plugin::store()->update( $id, array( 'premiere_date' => '2027-04-01' ), 2 ) ); drain_msc();
foreach ( array( $a, $b ) as $site ) { check_msc( '2027-04-01' === msc_get_field( $id, 'premiere_date', $site ), 'Inherited date follows newest global value on site ' . $site ); }
check_msc( '2027-03-01' === msc_get_field( $id, 'premiere_date', $c ), 'Site C override survives global update' );
local_msc( $c, $id, array(), array( 'premiere_date' ) ); check_msc( '2027-04-01' === msc_get_field( $id, 'premiere_date', $c ) && ! msc_is_overridden( $id, 'premiere_date', $c ), 'Reset inherits latest global value' );
local_msc( $c, $id, array( 'title' => '', 'number_of_seasons' => 0, 'test_boolean' => false, 'genres' => array() ) );
foreach ( array( 'title' => '', 'number_of_seasons' => 0, 'test_boolean' => false, 'genres' => array() ) as $field => $expected ) { check_msc( $expected === msc_get_field( $id, $field, $c ) && msc_is_overridden( $id, $field, $c ), 'Explicit falsey override preserved: ' . $field ); }
local_msc( $c, $id, array(), array( 'title' ) );
reject_msc( static fn() => at_msc( $a, static fn() => Plugin::store()->update( $id, array( 'title' => 'Stale' ), 1 ) ), 'Stale global edit rejected' );
$m = $s->mapping( $id, $c ); local_msc( $c, $id, array( 'original_title' => 'Changed' ) );
reject_msc( static fn() => at_msc( $c, static fn() => Plugin::store()->local( $id, array( 'title' => 'Stale' ), array(), (int) $m['local_version'] ) ), 'Stale local edit rejected' );
reject_msc( static fn() => local_msc( $c, $id, array( 'test_locked' => 'Override' ) ), 'Network-locked field cannot be overridden' );
check_msc( 'Site C description' === msc_get_field( $id, 'content', $c ) && 'Site C SEO' === msc_get_field( $id, 'seo_title', $c ), 'Description and SEO are independently local' );
check_msc( str_contains( msc_get_field( $id, 'content', $a ), '<!-- wp:paragraph -->' ), 'Gutenberg block markup survives global sanitization' );
// Independent native presentation metadata is never overwritten by projection updates.
foreach ( array( $a => 'templates/card.php', $b => 'templates/schedule.php', $c => 'templates/compact.php' ) as $site => $template ) {
	at_msc( $site, static function () use ( $id, $template ) { update_post_meta( msc_local_post_id( $id ), '_wp_page_template', $template ); } );
	Plugin::materializer()->sync( $id, $site );
	check_msc( $template === at_msc( $site, static fn() => get_post_meta( msc_local_post_id( $id ), '_wp_page_template', true ) ), 'Site-specific native template selection survives synchronization on site ' . $site );
}
at_msc( $a, static function () use ( $id ) {
	$post = msc_local_post_id( $id ); $before = get_post_meta( $post, 'msc_test_locked', true );
	check_msc( false === update_post_meta( $post, 'msc_test_locked', 'Bypass' ) && $before === get_post_meta( $post, 'msc_test_locked', true ), 'Direct materialized metadata writes cannot bypass field policies' );
	check_msc( false === update_post_meta( $post, '_msc_uuid', wp_generate_uuid4() ), 'Reserved mapping metadata cannot be overwritten through generic meta APIs' );
} );
at_msc( $a, static function () use ( $id ) {
	$post_id = msc_local_post_id( $id );
	wp_update_post( array( 'ID' => $post_id, 'post_date' => '2020-03-02 08:30:00', 'post_date_gmt' => '2020-03-02 13:30:00',
		'comment_status' => 'open', 'post_name' => 'local-show-permalink', 'edit_date' => true, 'page_template' => '' ), true );
	global $wpdb;
	$wpdb->update( $wpdb->posts, array( 'post_modified' => '2020-03-03 09:00:00', 'post_modified_gmt' => '2020-03-03 14:00:00' ), array( 'ID' => $post_id ) );
	clean_post_cache( $post_id );
	$before = get_post( $post_id, ARRAY_A );
	$user = get_current_user_id();
	wp_set_current_user( 0 );
	try { Plugin::materializer()->sync( $id, get_current_blog_id() ); }
	finally { wp_set_current_user( $user ); }
	$after = get_post( $post_id, ARRAY_A );
	check_msc( $before['post_modified_gmt'] === $after['post_modified_gmt'], 'A no-op synchronization preserves the native modification date.' );
	$fields = array_fill_keys( array( 'post_date', 'post_date_gmt', 'post_author', 'comment_status', 'post_name' ), true );
	check_msc( array_intersect_key( $before, $fields ) === array_intersect_key( $after, $fields ), 'Synchronization preserves native dates, author, comment settings, and permalink slug' );
	$excerpt = 'Updated projection with a literal backslash: \\';
	local_msc( get_current_blog_id(), $id, array( 'excerpt' => $excerpt ) );
	$changed = get_post( $post_id );
	check_msc( $excerpt === $changed->post_excerpt && $changed->post_modified_gmt > $after['post_modified_gmt'], 'A visible projection change updates the native modification date.' );
	$wpdb->update( $wpdb->posts, array( 'post_modified' => $before['post_modified'], 'post_modified_gmt' => $before['post_modified_gmt'] ), array( 'ID' => $post_id ) );
	clean_post_cache( $post_id );
	Plugin::materializer()->sync( $id, get_current_blog_id() );
	check_msc( $before['post_modified_gmt'] === get_post( $post_id )->post_modified_gmt, 'A replay preserves the date when a projected value contains a backslash.' );
} );
// Native WordPress editor update creates an override, never a global edit.
at_msc( $b, static function () use ( $id ) { $post = msc_local_post_id( $id ); wp_update_post( array( 'ID' => $post, 'post_title' => 'Native local title' ) ); check_msc( 'Native local title' === msc_get_field( $id, 'title' ), 'Native post edit creates local override' ); } );
check_msc( 'Integration Show ' . $tag === msc_get_global( $id, 'title' ), 'Native local editing does not change global title' );
at_msc( $a, static function (): void {
	$store = Plugin::store();
	$source = (int) $store->create( 'msc_show', array( 'title' => 'REST hook source fixture' ) )['id'];
	$related = (int) $store->create( 'msc_show', array( 'title' => 'REST hook related fixture' ) )['id'];
	foreach ( array( $source, $related ) as $record ) { Plugin::materializer()->sync( $record, get_current_blog_id() ); }
	$post = (int) $store->mapping( $source )['post_id'];
	$other = (int) $store->mapping( $related )['post_id'];
	register_rest_field( 'msc_show', 'editorial_fixture_label', array( 'get_callback' => static fn( array $item ) => get_post_meta( (int) $item['id'], 'editorial_fixture_label', true ) ) );
	$observer = static function ( WP_Post $item ) use ( $post, $other ): void {
		if ( $item->ID !== $post ) { return; }
		update_post_meta( $post, 'editorial_fixture_label', 'Committed editor label' );
		wp_update_post( array( 'ID' => $other, 'post_title' => 'Related title from an editor hook' ), true );
	};
	add_action( 'rest_after_insert_msc_show', $observer );
	try {
		$response = request_msc( 'POST', '/wp/v2/msc_show/' . $post, array( 'title' => 'Edited source',
			'msc_expected_version' => (int) $store->mapping( $source )['local_version'] ) );
	} finally { remove_action( 'rest_after_insert_msc_show', $observer ); }
	Plugin::materializer()->sync( $related, get_current_blog_id() );
	check_msc( 200 === $response->get_status() && 'Committed editor label' === $response->get_data()['editorial_fixture_label'], 'The REST response includes the save hook’s updated field.' );
	check_msc( 'Related title from an editor hook' === get_the_title( $other ), 'A post-commit REST observer can make a durable edit to a related post.' );
	$mapping = $store->mapping( $source );
	$observe_projection = static function ( int $subject ) use ( $post, $other ): void {
		if ( $post === $subject ) {
			wp_update_post( array( 'ID' => $other, 'post_title' => 'Related title from a projection hook' ), true );
		}
	};
	$reject_meta = static fn( $check, $subject, $key ) => $post === $subject && 'msc_premiere_date' === $key ? false : $check;
	add_action( 'save_post_msc_show', $observe_projection );
	add_filter( 'update_post_metadata', $reject_meta, 10, 3 );
	try {
		reject_msc( static fn() => local_msc( get_current_blog_id(), $source, array( 'title' => 'Rejected projection', 'premiere_date' => '2099-01-02' ), array(), 'publish' ),
			'A rejected materialized field fails the entire publication.' );
	} finally { remove_filter( 'update_post_metadata', $reject_meta, 10 ); }
	try {
		check_msc( $mapping === $store->mapping( $source ) && 'Edited source' === get_the_title( $post )
			&& 'Related title from an editor hook' === get_the_title( $other ), 'Projection failure rolls back the native post, mapping and save notification.' );
		local_msc( get_current_blog_id(), $source, array( 'title' => 'Accepted projection', 'premiere_date' => '2099-01-02' ), array(), 'publish' );
	} finally { remove_action( 'save_post_msc_show', $observe_projection ); }
	Plugin::materializer()->sync( $related, get_current_blog_id() );
	check_msc( 'publish' === get_post_status( $post ) && '2099-01-02' === get_post_meta( $post, 'msc_premiere_date', true )
		&& 'Related title from a projection hook' === get_the_title( $other ), 'A successful retry commits the full projection and its observer can edit a related post.' );
} );
at_msc( $a, static function () {
	global $wpdb;
	$post = wp_insert_post( array( 'post_type' => 'msc_show', 'post_status' => 'pending', 'post_title' => 'Native pending catalog fixture' ), true );
	if ( is_wp_error( $post ) ) { throw new RuntimeException( $post->get_error_message() ); }
	$record = Plugin::store()->by_post( $post );
	check_msc( $record && 'pending' === Plugin::store()->mapping( (int) $record['id'] )['status'], 'Native catalog records can enter pending review.' );
	$mapping = Plugin::store()->mapping( (int) $record['id'] );
	$overrides = Database::table( 'overrides' );
	$fail_override = static fn( string $sql ): string => str_starts_with( $sql, "REPLACE INTO `$overrides`") ? '' : $sql;
	$edit = array( 'title' => 'Updated catalog fixture', 'msc_expected_version' => (int) $mapping['local_version'] );
	add_filter( 'query', $fail_override );
	try { $failed = request_msc( 'POST', '/wp/v2/msc_show/' . $post, $edit ); }
	finally { remove_filter( 'query', $fail_override ); }
	check_msc( 503 === $failed->get_status() && 'Native pending catalog fixture' === get_the_title( $post )
		&& $mapping === Plugin::store()->mapping( (int) $record['id'] ), 'A rejected REST headline edit rolls back both the native post and the shared version.' );
	add_filter( 'query', $fail_override );
	try { wp_update_post( array( 'ID' => $post, 'post_title' => 'Rejected classic edit' ), true ); }
	finally { remove_filter( 'query', $fail_override ); }
	check_msc( 'Native pending catalog fixture' === get_the_title( $post ) && $mapping === Plugin::store()->mapping( (int) $record['id'] ),
		'A failed classic override restores the title and preserves the version immediately.' );
	$retried = request_msc( 'POST', '/wp/v2/msc_show/' . $post, $edit );
	check_msc( 200 === $retried->get_status() && $edit['title'] === msc_get_field( $record['id'], 'title' ), 'Retrying the same REST save commits the shared headline.' );
	local_msc( get_current_blog_id(), $record['id'], array(), array( 'title' ) );
	$when = gmdate( 'Y-m-d H:i:s', time() + 600 );
	$schedule = array( 'ID' => $post, 'post_status' => 'future', 'post_date_gmt' => $when, 'post_date' => get_date_from_gmt( $when ), 'edit_date' => true );
	$reject_cron = static fn( $result, $event ) => 'publish_future_post' === $event->hook && array( $post ) === $event->args ? false : $result;
	register_post_meta( 'msc_show', 'editorial_fixture_note', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
	register_post_meta( 'msc_show', 'editorial_fixture_new_note', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );
	update_post_meta( $post, 'editorial_fixture_note', 'Accepted editorial note' );
	$before_schedule = Plugin::store()->mapping( (int) $record['id'] );
	$meta_notifications = 0;
	$observe_meta = static function ( int $meta, int $subject, string $key ) use ( $post, &$meta_notifications ): void {
		if ( $post === $subject && 'editorial_fixture_note' === $key ) { ++$meta_notifications; }
	};
	add_action( 'updated_post_meta', $observe_meta, 10, 3 );
	$observe_add = static function ( int $subject, string $key ) use ( $post, &$meta_notifications ): void {
		if ( $post === $subject && 'editorial_fixture_new_note' === $key ) { ++$meta_notifications; }
	};
	add_action( 'add_post_meta', $observe_add, 10, 2 );
	$native_notifications = 0;
	$observe_native = static function ( int $id ) use ( $post, &$native_notifications ): void { if ( $id === $post ) { ++$native_notifications; } };
	add_action( 'future_msc_show', $observe_native );
	add_filter( 'pre_schedule_event', $reject_cron, 10, 2 );
	try { wp_update_post( $schedule + array( 'meta_input' => array( 'editorial_fixture_note' => 'Rejected editorial note' ) ), true ); }
	finally { remove_filter( 'pre_schedule_event', $reject_cron, 10 ); remove_action( 'future_msc_show', $observe_native ); }
	check_msc( 'pending' === get_post_status( $post ) && 'pending' === Plugin::store()->mapping( (int) $record['id'] )['status']
		&& ! $native_notifications && ! wp_next_scheduled( 'publish_future_post', array( $post ) ), 'A failed native schedule restores the previous status without notifying scheduling observers.' );
	check_msc( ! $meta_notifications && 'Accepted editorial note' === get_post_meta( $post, 'editorial_fixture_note', true )
		&& $before_schedule === Plugin::store()->mapping( (int) $record['id'] ), 'A failed classic schedule preserves its metadata and version.' );
	$future_notifications = array();
	$observe_future = static function ( int $id ) use ( $post, $record, &$future_notifications ): void {
		if ( $post === $id ) { $future_notifications[] = array( Database::in_transaction(), Plugin::store()->mapping( (int) $record['id'] )['status'] ); }
	};
	add_action( 'future_msc_show', $observe_future );
	$rest_notifications = 0;
	$observe_rest = static function ( WP_Post $subject ) use ( $post, &$rest_notifications ): void { if ( $subject->ID === $post ) { ++$rest_notifications; } };
	add_action( 'rest_insert_msc_show', $observe_rest );
	add_action( 'rest_after_insert_msc_show', $observe_rest );
	add_filter( 'pre_schedule_event', $reject_cron, 10, 2 );
	try {
		$mapping = Plugin::store()->mapping( (int) $record['id'] );
		$response = request_msc( 'POST', '/wp/v2/msc_show/' . $post, array( 'status' => 'future', 'date_gmt' => str_replace( ' ', 'T', $when ),
			'meta' => array( 'editorial_fixture_note' => 'Rejected editorial note', 'editorial_fixture_new_note' => 'Rejected new note' ),
			'msc_expected_version' => (int) $mapping['local_version'] ) );
		check_msc( 503 === $response->get_status() && ! $future_notifications && ! $rest_notifications && 'pending' === get_post_status( $post )
			&& $mapping === Plugin::store()->mapping( (int) $record['id'] ), 'A rejected REST schedule returns an error and preserves the post, version and notifications.' );
		check_msc( ! $meta_notifications && 'Accepted editorial note' === get_post_meta( $post, 'editorial_fixture_note', true )
			&& ! metadata_exists( 'post', $post, 'editorial_fixture_new_note' ), 'A rolled-back REST schedule emits no metadata notifications.' );
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$local_date = get_date_from_gmt( $when );
		$date_fields = array_combine( array( 'aa', 'mm', 'jj', 'hh', 'mn', 'ss' ), preg_split( '/[- :]/', $local_date ) );
		$meta_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s", $post, 'editorial_fixture_note' ) );
		$form = $date_fields + array( 'post_ID' => $post, 'post_title' => 'Uncommitted classic title', 'post_status' => 'future', 'edit_date' => '1',
			'meta' => array( $meta_id => array( 'key' => 'editorial_fixture_note', 'value' => 'Uncommitted classic note' ) ),
			'msc_expected_version' => (int) $mapping['local_version'] );
		$reader = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$public_states = array();
		$observe_schedule = static function ( $result, $event ) use ( $reader, $wpdb, $post, &$public_states ) {
			if ( 'publish_future_post' === $event->hook && array( $post ) === $event->args ) {
				$public_states[] = array(
					$reader->get_var( $reader->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID=%d", $post ) ),
					$reader->get_var( $reader->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s", $post, 'editorial_fixture_note' ) ),
				);
			}
			return $result;
		};
		add_filter( 'pre_schedule_event', $observe_schedule, 9, 2 );
		try { reject_msc( static fn() => \MSC\Publication::save_classic( get_post( $post ), $form ), 'The classic form reports a rejected schedule.' ); }
		finally { remove_filter( 'pre_schedule_event', $observe_schedule, 9 ); }
		check_msc( array( array( 'pending', 'Accepted editorial note' ) ) === $public_states && ! $meta_notifications
			&& 'Accepted editorial note' === get_post_meta( $post, 'editorial_fixture_note', true )
			&& $mapping === Plugin::store()->mapping( (int) $record['id'] ), 'A rejected classic form keeps its draft and early metadata writes private and rolls them back.' );
		wp_update_post( array( 'post_status' => 'pending' ) + $schedule, true );
		reject_msc( static fn() => local_msc( get_current_blog_id(), $record['id'], array(), array(), 'future' ), 'A rejected shared schedule reports an error.' );
	}
	finally {
		remove_filter( 'pre_schedule_event', $reject_cron, 10 );
		remove_action( 'rest_insert_msc_show', $observe_rest );
		remove_action( 'rest_after_insert_msc_show', $observe_rest );
		remove_action( 'updated_post_meta', $observe_meta, 10 );
		remove_action( 'add_post_meta', $observe_add, 10 );
	}
	check_msc( ! $future_notifications && 'pending' === get_post_status( $post ), 'A rejected shared schedule does not notify future status observers.' );
	try { local_msc( get_current_blog_id(), $record['id'], array(), array(), 'future' ); }
	finally { remove_action( 'future_msc_show', $observe_future ); }
	check_msc( array( array( false, 'future' ) ) === $future_notifications && strtotime( $when . ' UTC' ) === wp_next_scheduled( 'publish_future_post', array( $post ) ), 'Future observers see the committed mapping and cron event.' );
	local_msc( get_current_blog_id(), $record['id'], array(), array(), 'pending' );
	$updated = wp_update_post( $schedule, true );
	check_msc( ! is_wp_error( $updated ) && 'future' === get_post_status( $post ) && 'future' === Plugin::store()->mapping( (int) $record['id'] )['status']
		&& strtotime( $when . ' UTC' ) === wp_next_scheduled( 'publish_future_post', array( $post ) ),
		'Native scheduling retains the post date and publication state.' );
	wp_clear_scheduled_hook( 'publish_future_post', array( $post ) );
	Plugin::materializer()->sync( (int) $record['id'], get_current_blog_id() );
	check_msc( strtotime( $when . ' UTC' ) === wp_next_scheduled( 'publish_future_post', array( $post ) ), 'Synchronization repairs a missing schedule for an existing future post.' );
	$deny_clear = static fn( $result, $hook, $args ) => 'publish_future_post' === $hook && array( $post ) === $args ? false : $result;
	add_filter( 'pre_clear_scheduled_hook', $deny_clear, 10, 3 );
	try { reject_msc( static fn() => local_msc( get_current_blog_id(), $record['id'], array(), array(), 'pending' ), 'A failed cron cancellation rejects the change of status.' ); }
	finally { remove_filter( 'pre_clear_scheduled_hook', $deny_clear, 10 ); }
	check_msc( 'future' === get_post_status( $post ) && 'future' === Plugin::store()->mapping( (int) $record['id'] )['status']
		&& strtotime( $when . ' UTC' ) === wp_next_scheduled( 'publish_future_post', array( $post ) ), 'A rejected cancellation preserves the post, shared status, and cron event.' );
	$later = gmdate( 'Y-m-d H:i:s', time() + 1200 );
	$reschedule = static function ( string $next, string $previous, WP_Post $subject ) use ( $post, $schedule, $later ): void {
		if ( $subject->ID === $post && 'pending' === $next && 'future' === $previous ) {
			wp_update_post( array( 'post_date_gmt' => $later, 'post_date' => get_date_from_gmt( $later ) ) + $schedule, true );
		}
	};
	add_action( 'transition_post_status', $reschedule, 1, 3 );
	try { local_msc( get_current_blog_id(), $record['id'], array(), array(), 'pending' ); }
	finally { remove_action( 'transition_post_status', $reschedule, 1 ); }
	check_msc( 'future' === get_post_status( $post ) && 'future' === Plugin::store()->mapping( (int) $record['id'] )['status']
		&& strtotime( $later . ' UTC' ) === wp_next_scheduled( 'publish_future_post', array( $post ) ), 'An earlier post-commit transition cannot erase a newer accepted cron event.' );
	$publish_now = Plugin::store()->create( 'msc_show', array( 'title' => 'Publish now ' . wp_generate_uuid4() ) );
	Plugin::materializer()->sync( (int) $publish_now['id'], get_current_blog_id() );
	$target = (int) Plugin::store()->mapping( (int) $publish_now['id'] )['post_id'];
	reject_msc( static fn() => local_msc( get_current_blog_id(), $publish_now['id'], array(), array(), 'future' ), 'Scheduling without a future date is rejected.' );
	check_msc( 'draft' === get_post_status( $target ) && 'draft' === Plugin::store()->mapping( (int) $publish_now['id'] )['status'], 'An invalid scheduling request keeps the native and mapped drafts.' );
	wp_update_post( array( 'ID' => $target, 'post_status' => 'future', 'post_date_gmt' => $when, 'post_date' => get_date_from_gmt( $when ), 'edit_date' => true ), true );
	$mapping = Plugin::store()->mapping( (int) $publish_now['id'] );
	\MSC\Publication::publish( (int) $publish_now['id'], 'site', (int) $mapping['local_version'] );
	check_msc( 'publish' === get_post_status( $target ) && 'publish' === Plugin::store()->mapping( (int) $publish_now['id'] )['status']
		&& ! wp_next_scheduled( 'publish_future_post', array( $target ) ), 'Publish now takes a scheduled article live and clears its native cron event.' );
	$automatic = Plugin::store()->create( 'msc_show', array( 'title' => 'Generated permalink ' . wp_generate_uuid4() ) );
	Plugin::materializer()->sync( (int) $automatic['id'], get_current_blog_id() );
	local_msc( get_current_blog_id(), $automatic['id'], array(), array(), 'publish' );
	$target = (int) Plugin::store()->mapping( (int) $automatic['id'] )['post_id'];
	$generated_slug = get_post_field( 'post_name', $target );
	$wpdb->update( $wpdb->posts, array( 'post_modified' => '2020-03-03 09:00:00', 'post_modified_gmt' => '2020-03-03 09:00:00' ), array( 'ID' => $target ) );
	clean_post_cache( $target );
	Plugin::materializer()->sync( (int) $automatic['id'], get_current_blog_id() );
	check_msc( empty( get_post_meta( $target, '_msc_baseline', true )['slug'] )
		&& '' !== $generated_slug && $generated_slug === get_post_field( 'post_name', $target )
		&& '2020-03-03 09:00:00' === get_post_field( 'post_modified_gmt', $target ), 'Replaying a generated permalink retains the modification timestamp.' );
	wp_update_post( array( 'ID' => $target, 'post_excerpt' => 'Site A editorial excerpt.' ), true );
	check_msc( ! msc_is_overridden( $automatic['id'], 'slug' ) && msc_is_overridden( $automatic['id'], 'excerpt' ), 'An unrelated native edit leaves a generated permalink inheriting.' );
	$slug = 'network-' . $generated_slug;
	Plugin::store()->update( $automatic['id'], array( 'slug' => $slug ), (int) $automatic['version'] );
	Plugin::materializer()->sync( (int) $automatic['id'], get_current_blog_id() );
	check_msc( $slug === get_post_field( 'post_name', $target ), 'The native post adopts the next network slug.' );
	$when = gmdate( 'Y-m-d H:i:s', time() - 60 );
	$wpdb->update( $wpdb->posts, array( 'post_date_gmt' => $when, 'post_date' => get_date_from_gmt( $when ) ), array( 'ID' => $post ) );
	clean_post_cache( $post );
	local_msc( get_current_blog_id(), $record['id'], array( 'excerpt' => 'Updated before scheduled publication.' ) );
	check_msc( 'future' === get_post_status( $post ) && 'future' === Plugin::store()->mapping( (int) $record['id'] )['status'], 'Editing a due scheduled post leaves publication to the cron callback.' );
	Plugin::store()->update( $record['id'], array( 'title' => 'Current headline at publication' ), (int) Plugin::store()->get( $record['id'] )['version'] );
	$mapping = Plugin::store()->mapping( (int) $record['id'] );
	$publish_notifications = array();
	$observe_publish = static function ( int $id, WP_Post $native ) use ( $post, $record, &$publish_notifications ): void {
		if ( $post === $id ) { $publish_notifications[] = array( Database::in_transaction(), Plugin::store()->mapping( (int) $record['id'] )['status'], $native->post_title ); }
	};
	$maps = Database::table( 'maps' );
	$reject_mapping = static fn( string $sql ): string => str_starts_with( $sql, "UPDATE `$maps` SET `status` = 'publish'" ) ? '' : $sql;
	$admin = get_current_user_id();
	wp_set_current_user( 0 );
	add_action( 'publish_msc_show', $observe_publish, 10, 2 );
	try {
		wp_clear_scheduled_hook( 'publish_future_post', array( $post ) );
		$stale = get_post( $post, OBJECT, 'raw' );
		$stale->post_status = 'pending';
		wp_cache_set( $post, $stale, 'posts' );
		add_filter( 'query', $reject_mapping );
		try { do_action( 'publish_future_post', $post ); }
		finally { remove_filter( 'query', $reject_mapping ); }
		$retry = wp_next_scheduled( 'publish_future_post', array( $post ) );
		check_msc( ! $publish_notifications && 'future' === get_post_status( $post ) && $mapping === Plugin::store()->mapping( (int) $record['id'] )
			&& $when === get_post_field( 'post_date_gmt', $post ) && $retry > time(), 'Due publication bypasses a stale cached status and retries a failed write without notifying observers.' );
		Plugin::materializer()->sync( (int) $record['id'], get_current_blog_id() );
		check_msc( $retry === wp_next_scheduled( 'publish_future_post', array( $post ) ), 'Synchronization preserves the retry for a due post.' );
		wp_unschedule_event( $retry, 'publish_future_post', array( $post ) );
		$lookup = $wpdb->prepare( "SELECT record_id FROM $maps WHERE site_id=%d AND post_id=%d", get_current_blog_id(), $post );
		$fail_lookup = static fn( string $sql ): string => $lookup === $sql ? 'SELECT id FROM msc_missing_audit_table' : $sql;
		$suppress = $wpdb->suppress_errors();
		add_filter( 'query', $fail_lookup );
		try { do_action( 'publish_future_post', $post ); }
		finally { remove_filter( 'query', $fail_lookup ); $wpdb->suppress_errors( $suppress ); }
		$retry = wp_next_scheduled( 'publish_future_post', array( $post ) );
		$jobs = Database::table( 'jobs' );
		$key = 'publish:' . $post . ':' . get_current_blog_id();
		check_msc( $retry > time() && (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $jobs WHERE job_key=%s", $key ) ), 'An initial lookup failure creates both a cron retry and a durable publication job.' );
		wp_unschedule_event( $retry, 'publish_future_post', array( $post ) );
		$wpdb->update( $jobs, array( 'available_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'job_key' => $key ) );
		drain_msc();
	} finally {
		remove_action( 'publish_msc_show', $observe_publish );
		wp_set_current_user( $admin );
	}
	check_msc( 'publish' === get_post_status( $post ) && 'publish' === Plugin::store()->mapping( (int) $record['id'] )['status'],
		'The durable publication job publishes even if the cron event disappears.' );
	check_msc( array( array( false, 'publish', 'Current headline at publication' ) ) === $publish_notifications && $when === get_post_field( 'post_date_gmt', $post ), 'A successful retry preserves the date and sends the current headline exactly once, after commit.' );
} );
foreach ( array( 'ordinary', 'archived', 'disabled' ) as $scenario ) {
	at_msc( $a, static function () use ( $scenario ) {
		global $wpdb;
		$ordinary = 'ordinary' === $scenario;
		$scheduled = gmdate( 'Y-m-d H:i:s', time() + 600 );
		$post = wp_insert_post( array( 'post_type' => $ordinary ? 'post' : 'msc_show', 'post_status' => 'future',
			'post_title' => ucfirst( $scenario ) . ' scheduled post fixture', 'post_date_gmt' => $scheduled,
			'post_date' => get_date_from_gmt( $scheduled ) ), true );
		if ( is_wp_error( $post ) ) { throw new RuntimeException( $post->get_error_message() ); }
		check_msc( 'future' === get_post_status( $post ) && wp_next_scheduled( 'publish_future_post', array( $post ) ), "The $scenario fixture has a native publication schedule." );
		if ( 'archived' === $scenario ) {
			$record = Plugin::store()->by_post( $post );
			Plugin::store()->update( (int) $record['id'], array(), (int) $record['version'], 'archived' );
		}
		$types = get_option( 'msc_types' );
		if ( 'disabled' === $scenario ) { Schema::participate( get_current_blog_id(), array_diff( $types, array( 'msc_show' ) ) ); }
		$due = gmdate( 'Y-m-d H:i:s', time() - 60 );
		$wpdb->update( $wpdb->posts, array( 'post_date_gmt' => $due, 'post_date' => get_date_from_gmt( $due ) ), array( 'ID' => $post ) );
		clean_post_cache( $post );
		$published = false;
		$watch = static function ( string $new_status, string $old_status, WP_Post $changed ) use ( $post, &$published ): void {
			if ( 'publish' === $new_status && $post === $changed->ID ) { $published = true; }
		};
		add_action( 'transition_post_status', $watch, 10, 3 );
		try { do_action( 'publish_future_post', $post ); }
		finally {
			remove_action( 'transition_post_status', $watch, 10 );
			if ( 'disabled' === $scenario ) { Schema::participate( get_current_blog_id(), $types ); }
		}
		check_msc( $ordinary === $published && $ordinary === ( 'publish' === get_post_status( $post ) ), "The $scenario fixture follows its expected native publication behavior." );
	} );
}
$global_bulk = at_msc( $a, static fn() => Plugin::store()->create( 'msc_show', array( 'title' => 'Global bulk destination withdrawal ' . $tag ) ) );
Plugin::materializer()->sync( (int) $global_bulk['id'], $a );
Plugin::materializer()->sync( (int) $global_bulk['id'], $b );
local_msc( $b, $global_bulk['id'], array(), array(), 'publish' );
$publication_job = at_msc( $a, static fn() => \MSC\BulkPublication::start( array( (int) Plugin::store()->mapping( (int) $global_bulk['id'] )['post_id'] ), 'global', 'msc_show' ) );
local_msc( $b, $global_bulk['id'], array(), array(), 'unpublished' );
$publication_report = at_msc( $a, static fn() => \MSC\BulkPublication::step( $publication_job ) );
check_msc( 'Published' === $publication_report['results'][0]['status'] && 'publish' === $s->mapping( (int) $global_bulk['id'], $a )['status']
	&& 'unpublished' === $s->mapping( (int) $global_bulk['id'], $b )['status']
	&& str_contains( $publication_report['results'][0]['detail'], get_blog_details( $b )->blogname ), 'Global bulk publication preserves and reports a destination withdrawal made after selection.' );
local_msc( $b, $global_bulk['id'], array(), array(), 'publish' );
$privacy_job = at_msc( $a, static fn() => \MSC\BulkPublication::start( array( (int) Plugin::store()->mapping( (int) $global_bulk['id'] )['post_id'] ), 'global', 'msc_show' ) );
local_msc( $b, $global_bulk['id'], array(), array(), 'private' );
$privacy_report = at_msc( $a, static fn() => \MSC\BulkPublication::step( $privacy_job ) );
check_msc( 'private' === $s->mapping( (int) $global_bulk['id'], $b )['status']
	&& 'private' === at_msc( $b, static fn() => get_post_status( msc_local_post_id( $global_bulk['id'] ) ) )
	&& str_contains( $privacy_report['results'][0]['detail'], get_blog_details( $b )->blogname ), 'A newly private destination stays private and appears in the bulk report.' );
at_msc( $a, static function () use ( $tag ): void {
	global $wpdb;
	$store = Plugin::store();
	$record = $store->create( 'msc_show', array( 'title' => 'Retry bulk publication ' . $tag ) );
	$id = (int) $record['id'];
	Plugin::materializer()->sync( $id, get_current_blog_id() );
	$post = (int) $store->mapping( $id )['post_id'];
	$token = \MSC\BulkPublication::start( array( $post ), 'global', 'msc_show' );
	$table = Database::table( 'records' );
	$fail_version = static fn( string $sql ): string => "SELECT version FROM $table WHERE id=$id FOR UPDATE" === $sql ? "SELECT missing_column FROM $table" : $sql;
	$suppressed = $wpdb->suppress_errors( true );
	add_filter( 'query', $fail_version );
	try { $failed = request_msc( 'POST', '/msc/v1/bulk-publication/' . $token ); }
	finally { remove_filter( 'query', $fail_version ); $wpdb->suppress_errors( $suppressed ); }
	check_msc( 503 === $failed->get_status() && 0 === \MSC\BulkPublication::job( $token )['index'], 'A failed global version read leaves the bulk item available for retry.' );
	$site_lookup = "SELECT blog_id FROM {$wpdb->blogs} WHERE site_id=" . get_current_network_id() . ' AND deleted=0 AND spam=0 AND archived=0 ORDER BY blog_id';
	$fail_sites = static fn( string $sql ): string => $site_lookup === $sql ? 'SELECT blog_id FROM msc_missing_sites_fixture' : $sql;
	$suppressed = $wpdb->suppress_errors( true );
	add_filter( 'query', $fail_sites );
	try { $failed = request_msc( 'POST', '/msc/v1/bulk-publication/' . $token ); }
	finally { remove_filter( 'query', $fail_sites ); $wpdb->suppress_errors( $suppressed ); }
	check_msc( 503 === $failed->get_status() && 0 === \MSC\BulkPublication::job( $token )['index'], 'A failed destination lookup leaves the bulk item available for retry.' );
	$retried = \MSC\BulkPublication::step( $token );
	check_msc( 'Published' === $retried['results'][0]['status'] && 'publish' === get_post_status( $post ), 'A bulk retry publishes the item after the database recovers.' );
} );
at_msc( $a, static function () use ( $tag ): void {
	global $wpdb;
	$store = Plugin::store();
	$scheduled = gmdate( 'Y-m-d H:i:s', time() + 600 );
	$post = wp_insert_post( array( 'post_type' => 'msc_show', 'post_status' => 'future', 'post_title' => 'Legacy scheduled show ' . $tag,
		'post_date_gmt' => $scheduled, 'post_date' => get_date_from_gmt( $scheduled ) ), true );
	check_msc( ! is_wp_error( $post ) && 'future' === get_post_status( $post ), 'A scheduled post is available for the version 4 upgrade fixture.' );
	$record = $store->by_post( $post );
	drain_msc();
	wp_clear_scheduled_hook( 'publish_future_post', array( $post ) );
	Queue::cancel_schedule( $post, get_current_blog_id() );
	$due = gmdate( 'Y-m-d H:i:s', time() - 60 );
	$wpdb->update( $wpdb->posts, array( 'post_date_gmt' => $due, 'post_date' => get_date_from_gmt( $due ) ), array( 'ID' => $post ) );
	clean_post_cache( $post );
	$jobs = Database::table( 'jobs' );
	$key = 'publish:' . $post . ':' . get_current_blog_id();
	check_msc( ! wp_next_scheduled( 'publish_future_post', array( $post ) )
		&& null === $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $jobs WHERE job_key=%s", $key ) ), 'The legacy fixture starts with neither a cron event nor a queued publication.' );
	update_network_option( get_current_network_id(), 'msc_db_version', 4 );
	Database::upgrade();
	drain_msc();
	check_msc( Database::VERSION === (int) get_network_option( get_current_network_id(), 'msc_db_version' )
		&& 'publish' === get_post_status( $post ) && 'publish' === $store->mapping( (int) $record['id'] )['status']
		&& $due === get_post_field( 'post_date_gmt', $post ), 'The version 4 upgrade recovers a missed schedule and preserves the publication date.' );
} );
// Indexed relationship and release-date access.
$episode = at_msc( $a, static fn() => Plugin::store()->create( 'msc_episode', array( 'title' => 'Pilot ' . $tag, 'parent_show' => $uuid, 'season_number' => 1, 'episode_number' => 1, 'release_date' => '2099-01-01', 'air_time' => '20:00', 'time_zone' => 'America/New_York' ) ) ); drain_msc();
foreach ( $sites as $site ) { local_msc( $site, $id, array(), array(), 'publish' ); local_msc( $site, $episode['id'], array(), array(), 'publish' ); }
drain_msc();
$prefix = $tag . str_repeat( 'é', 200 );
$index_fixture = at_msc( $a, static fn() => Plugin::store()->create( 'msc_show', array( 'title' => 'Index fixture ' . $tag, 'original_title' => $prefix . ' global' ) ) );
$index_id = (int) $index_fixture['id'];
Plugin::materializer()->sync( $index_id, $a );
local_msc( $a, $index_id, array( 'original_title' => $prefix . ' local' ), array(), 'publish' );
$next_index = at_msc( $a, static fn() => Plugin::store()->create( 'msc_show', array( 'title' => 'Short index fixture ' . $tag, 'original_title' => 'Short ' . $tag ) ) );
$integers = array();
foreach ( array( PHP_INT_MAX - 1, PHP_INT_MAX ) as $value ) {
	$record = at_msc( $a, static fn() => Plugin::store()->create( 'msc_show', array( 'title' => 'Integer index ' . $tag, 'number_of_episodes' => $value ) ) );
	$integers[ $value ] = (int) $record['id'];
}
$decimals = array();
foreach ( array( 0.1234561, 0.1234562 ) as $value ) {
	$record = at_msc( $a, static fn() => Plugin::store()->create( 'msc_movie', array( 'title' => 'Decimal index ' . $tag, 'runtime' => $value ) ) );
	$decimals[ (string) $value ] = (int) $record['id'];
}
$previous_schema = Schema::all();
$schemas = $previous_schema;
$schemas['msc_show']['fields']['original_title']['indexed'] = true;
$schemas['msc_show']['fields']['number_of_episodes']['indexed'] = true;
$schemas['msc_movie']['fields']['runtime']['indexed'] = true;
Schema::save( $schemas );
drain_msc();
check_msc( array( $index_id ) === $s->query( 'msc_show', array( 'original_title' => $prefix . ' global' ) )
	&& array( $index_id ) === $s->query( 'msc_show', array( 'original_title' => $prefix . ' local' ), $a )
	&& array() === $s->query( 'msc_show', array( 'original_title' => $prefix . ' global' ), $a ), 'A backfill indexes complete long values and distinguishes equal prefixes.' );
check_msc( array( (int) $next_index['id'] ) === $s->query( 'msc_show', array( 'original_title' => 'Short ' . $tag ) ), 'The backfill continues beyond long values.' );
check_msc( array( $integers[ PHP_INT_MAX ] ) === $s->query( 'msc_show', array( 'number_of_episodes' => (string) PHP_INT_MAX ) )
	&& array( $integers[ PHP_INT_MAX ] ) === $s->query( 'msc_show', array( 'number_of_episodes' => array( 'operator' => '>', 'value' => PHP_INT_MAX - 1 ) ) ),
	'Integer backfill preserves adjacent large values and exact range boundaries.' );
$integer_field = $schemas['msc_show']['fields']['number_of_episodes'];
check_msc( 42 === Schema::sanitize( $integer_field, "\f42\f" )
	&& array( $integers[ PHP_INT_MAX ] ) === $s->query( 'msc_show', array( 'number_of_episodes' => "\f" . PHP_INT_MAX . "\f" ) ),
	'Integer saves and lookups accept form-feed whitespace without changing the value.' );
reject_msc( static fn() => Schema::sanitize( $integer_field, PHP_INT_MAX . '0' ), 'An out-of-range integer is rejected instead of saturating.' );
reject_msc( static fn() => Schema::sanitize( $integer_field, '9007199254740992.1' ), 'An exact decimal string with a fractional part is not accepted as an integer.' );
check_msc( array() === $s->query( 'msc_show', array( 'number_of_episodes' => '0.999999999999999999999999999999999999' ) )
	&& array( $integers[ PHP_INT_MAX ] ) === $s->query( 'msc_show', array( 'number_of_episodes' => array( 'operator' => '>', 'value' => ( PHP_INT_MAX - 1 ) . '.999999999999999999999999999999999999' ) ) ),
	'Integer equality and ranges compare decimal strings without rounding.' );
check_msc( array( $decimals['0.1234561'] ) === $s->query( 'msc_movie', array( 'runtime' => 0.1234561 ) )
	&& array( $decimals['0.1234562'] ) === $s->query( 'msc_movie', array( 'runtime' => array( 'operator' => '>', 'value' => 0.1234561 ) ), 0, 50, $decimals['0.1234561'] - 1 ),
	'Decimal backfill distinguishes values beyond six decimal places.' );
Schema::save( $previous_schema );
drain_msc();
at_msc( $a, static function () use ( $uuid, $episode ) {
	check_msc( in_array( (int) $episode['id'], msc_episodes( $uuid ), true ), 'Episode relationship resolves through network UUID' );
	check_msc( msc_next_episode( $uuid )['uuid'] === $episode['uuid'], 'Next upcoming episode uses release-date index' );
	check_msc( isset( msc_seasons( $uuid )[1] ), 'Episodes grouped by season' );
	check_msc( msc_related( $episode['id'], 'parent_show' )['uuid'] === $uuid, 'Episode navigates to its parent show' );
} );
reject_msc( static fn() => at_msc( $a, static fn() => Plugin::store()->update( $episode['id'], array( 'parent_show' => $episode['uuid'] ), 1 ) ), 'Wrong relationship target type rejected' );
reject_msc( static fn() => Schema::sanitize( array( 'type' => 'date' ), '2027-02-30' ), 'Impossible calendar date rejected' );
reject_msc( static fn() => Schema::sanitize( array( 'type' => 'number' ), 'nonnumeric' ), 'Invalid numeric input rejected' );
check_msc( ! str_contains( Schema::sanitize( array( 'type' => 'richtext' ), '<script>alert(1)</script><p>Safe</p>' ), '<script' ), 'Unsafe rich HTML removed' );
// Owner-scoped media reference; same numeric ID on another site cannot be confused.
$attachment = at_msc( $a, static function () {
	$bits = wp_upload_bits( 'msc-test.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j9j8AAAAASUVORK5CYII=' ) );
	if ( $bits['error'] ) { throw new RuntimeException( $bits['error'] ); }
	return wp_insert_attachment( array( 'post_title' => 'MSC test image', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $bits['file'] );
} );
$r = at_msc( $a, static fn() => Plugin::store()->update( $id, array( 'featured_image' => array( 'site_id' => $a, 'attachment_id' => $attachment ) ), (int) Plugin::store()->get( $id )['version'] ) ); drain_msc();
check_msc( str_contains( msc_media_url( (array) msc_get_field( $id, 'featured_image', $b ) ), 'msc-test' ), 'Shared image URL resolves at owning site' );
local_msc( $c, $id, array( 'featured_image' => array() ) ); check_msc( array() === msc_get_field( $id, 'featured_image', $c ), 'Local blank image override stays blank' );
check_msc( '' === Media::url( array( 'site_id' => $a, 'attachment_id' => 999999999 ) ), 'Unavailable media has safe empty fallback' );
$c_attachment = at_msc( $c, static function () {
	$bits = wp_upload_bits( 'msc-local-test.png', null, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j9j8AAAAASUVORK5CYII=' ) );
	return wp_insert_attachment( array( 'post_title' => 'Local MSC image', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $bits['file'] );
} );
local_msc( $c, $id, array( 'featured_image' => array( 'site_id' => $c, 'attachment_id' => $c_attachment ) ) );
check_msc( msc_get_field( $id, 'featured_image', $c )['site_id'] === $c && msc_media_url( msc_get_field( $id, 'featured_image', $c ) ) !== msc_media_url( msc_get_field( $id, 'featured_image', $a ) ), 'Different local featured image resolves with explicit ownership' );

// Real REST permission checks.
$server = rest_get_server(); do_action( 'rest_api_init', $server );
at_msc( $a, static function () use ( $uuid, $id ) {
	$response = request_msc( 'GET', '/msc/v1/records/' . $uuid ); check_msc( 200 === $response->get_status(), 'Authorized REST read succeeds' );
	$response = request_msc( 'PATCH', '/msc/v1/records/' . $uuid, array( 'version' => 1, 'data' => array( 'title' => 'Stale' ) ) ); check_msc( 409 === $response->get_status(), 'REST returns conflict for stale global version' );
	$m = Plugin::store()->mapping( $id );
	$response = request_msc( 'POST', '/wp/v2/msc_show/' . $m['post_id'], array( 'title' => 'REST native local', 'msc_expected_version' => (int) $m['local_version'] ) ); check_msc( 200 === $response->get_status(), 'Native Gutenberg REST save with version succeeds' );
	$response = request_msc( 'POST', '/wp/v2/msc_show/' . $m['post_id'], array( 'title' => 'Stale native', 'msc_expected_version' => (int) $m['local_version'] ) ); check_msc( 409 === $response->get_status(), 'Native Gutenberg stale REST save rejected' );
} );
$user = wp_insert_user( array( 'user_login' => 'msc-readonly-' . $tag, 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
add_user_to_blog( $a, $user, 'subscriber' ); wp_set_current_user( $user );
at_msc( $a, static function () use ( $uuid, $id ) {
	reject_msc( static fn() => Plugin::store()->update( $id, array( 'title' => 'Unauthorized' ), 3 ), 'Subscriber cannot change global information' );
	$response = request_msc( 'PATCH', '/msc/v1/records/' . $uuid . '/local', array( 'local_version' => 1, 'values' => array( 'title' => 'Unauthorized' ) ) ); check_msc( 403 === $response->get_status(), 'Subscriber REST local write denied' );
	$response = request_msc( 'GET', '/msc/v1/queue' ); check_msc( 403 === $response->get_status(), 'Subscriber cannot read network queue' );
} );
$editor = wp_insert_user( array( 'user_login' => 'msc-editor-' . $tag, 'user_pass' => wp_generate_password() ) );
add_user_to_blog( $a, $editor, 'editor' ); wp_set_current_user( $editor );
at_msc( $a, static function () use ( $id ) {
	reject_msc( static fn() => Plugin::store()->update( $id, array( 'title' => 'Unauthorized global' ), 1 ), 'Local editor has no implicit global editing authority' );
	$m = Plugin::store()->mapping( $id ); Plugin::store()->local( $id, array( 'original_title' => 'Authorized editor override' ), array(), (int) $m['local_version'] );
	check_msc( 'Authorized editor override' === msc_get_field( $id, 'original_title' ), 'Site A editor may override locally' );
} );
at_msc( $b, static function () use ( $id ) { reject_msc( static fn() => Plugin::store()->local( $id, array( 'title' => 'Cross-site attack' ), array(), 1 ), 'Site A editor has no automatic override authority on Site B' ); } );
$publisher = wp_insert_user( array( 'user_login' => 'msc-publisher-' . $tag, 'user_pass' => wp_generate_password() ) );
add_user_to_blog( $a, $publisher, 'subscriber' ); $publisher_user = new WP_User( $publisher, '', $a ); $publisher_user->add_cap( 'msc_publish_local' ); wp_set_current_user( $publisher );
at_msc( $a, static function () { check_msc( ! current_user_can( 'msc_publish_local' ), 'Delegated publication still requires editor capability' ); } );
$publisher_user->add_cap( 'edit_others_posts' ); wp_set_current_user( 0 ); wp_set_current_user( $publisher );
at_msc( $a, static function () use ( $id ) {
	$m = Plugin::store()->mapping( $id ); Plugin::store()->local( $id, array(), array(), (int) $m['local_version'], 'draft' );
	check_msc( 'draft' === get_post_status( msc_local_post_id( $id ) ), 'Publish-only user changes publication without field-edit capability' );
	reject_msc( static fn() => Plugin::store()->local( $id, array( 'title' => 'Unauthorized' ), array(), (int) Plugin::store()->mapping( $id )['local_version'] ), 'Publish-only user cannot change field overrides' );
} );
wp_set_current_user( 1 ); local_msc( $a, $id, array(), array(), 'publish' );
wp_set_current_user( 0 );
at_msc( $a, static function () use ( $uuid ) { $response = request_msc( 'GET', '/msc/v1/records/' . $uuid ); check_msc( 200 === $response->get_status() && ! isset( $response->get_data()['global'] ), 'Public read reveals only published effective data' ); } );
wp_set_current_user( 1 );
// Real query flags, robots, sitemap exclusions, block rendering, and native WP_Query.
at_msc( $a, static function () use ( $id, $uuid ) {
	global $wp_query; $old = $wp_query; $wp_query = new WP_Query( array( 'post_type' => 'msc_show', 'p' => msc_local_post_id( $id ) ) );
	check_msc( $wp_query->have_posts(), 'Standard WP_Query retrieves materialized post' );
	check_msc( ! empty( apply_filters( 'wp_robots', array( 'index' => true ) )['noindex'] ), 'Singular noindex directive enforced' );
	check_msc( ! isset( apply_filters( 'wp_sitemaps_post_types', get_post_types( array( 'public' => true ), 'objects' ) )['msc_show'] ), 'Core XML sitemap excludes shared type' );
	check_msc( str_contains( render_block( array( 'blockName' => 'msc/record', 'attrs' => array( 'uuid' => $uuid ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) ), 'msc-record' ), 'Dynamic Gutenberg block renders a published shared record' );
	$wp_query = new WP_Query( array( 'post_type' => 'msc_show' ) ); check_msc( Seo::enforced(), 'CPT archive is noindex' ); $wp_query = $old;
} );
at_msc( $a, static function () {
	register_taxonomy( 'msc_test_genre', 'msc_show', array( 'public' => true ) );
	check_msc( ! isset( apply_filters( 'wp_sitemaps_taxonomies', get_taxonomies( array( 'public' => true ), 'objects' ) )['msc_test_genre'] ), 'Core taxonomy sitemap excludes taxonomy attached to noindex type' );
} );
$invalid = Schema::all(); unset( $invalid['msc_show']['fields']['title'] ); reject_msc( static fn() => Schema::save( $invalid ), 'Removing required title schema is rejected' );
$invalid = Schema::all(); $invalid['msc_show']['fields']['premiere_date']['type'] = 'text'; reject_msc( static fn() => Schema::save( $invalid ), 'Populated field conversion requires explicit migration' );
// Local removal, global lifecycle, and restoration preserve ownership boundaries.
local_msc( $c, $id, array(), array(), 'removed' ); drain_msc();
check_msc( null === msc_local_post_id( $id, $c ) && null !== $s->get( $id ), 'Local removal preserves global record' );
local_msc( $c, $id, array(), array(), 'publish' ); drain_msc(); check_msc( null !== msc_local_post_id( $id, $c ) && 'Site C description' === msc_get_field( $id, 'content', $c ), 'Recreated local post retains overrides' );
$r = at_msc( $a, static fn() => Plugin::store()->update( $id, array(), (int) Plugin::store()->get( $id )['version'], 'trash' ) ); drain_msc();
foreach ( $sites as $site ) { check_msc( 'draft' === at_msc( $site, static fn() => get_post_status( msc_local_post_id( $id ) ) ), 'Global trash unpublishes site ' . $site ); }
at_msc( $a, static fn() => Plugin::store()->update( $id, array(), (int) $r['version'], 'active' ) ); drain_msc();
check_msc( 'publish' === at_msc( $b, static fn() => get_post_status( msc_local_post_id( $id ) ) ), 'Global restoration restores local publication preference' );
check_msc( count( at_msc( $a, static fn() => Plugin::store()->revisions( $id ) ) ) >= 5, 'Global revisions retained with audit information' );
at_msc( $a, static fn() => Plugin::store()->restore( $id, 1, (int) Plugin::store()->get( $id )['version'] ) ); drain_msc();
check_msc( '2027-01-01' === msc_get_global( $id, 'premiere_date' ) && 'Site C description' === msc_get_field( $id, 'content', $c ), 'Revision recovery changes globals while preserving local overrides' );
Schema::participate( $c, array( 'msc_episode' ) ); drain_msc(); check_msc( 'draft' === at_msc( $c, static fn() => get_post_status( msc_local_post_id( $id ) ) ), 'Disabling participation unpublishes local posts' );
Schema::participate( $c, array_keys( Schema::all() ) ); drain_msc();
global $wpdb;
$jobs = Database::table( 'jobs' );
$fanout = at_msc( $a, static fn() => Plugin::store()->create( 'msc_show', array( 'title' => 'Retry fan-out ' . $tag ) ) );
$fail_read = static function ( string $sql ) use ( $wpdb ): string {
	return str_starts_with( $sql, "SELECT blog_id FROM {$wpdb->blogs} WHERE" ) && str_ends_with( $sql, 'ORDER BY blog_id LIMIT 100' )
		? 'SELECT msc_unavailable_fixture_column' : $sql;
};
add_filter( 'query', $fail_read );
$suppress = $wpdb->suppress_errors( true );
try { $result = Queue::run( 1 ); }
finally { $wpdb->suppress_errors( $suppress ); remove_filter( 'query', $fail_read ); }
$fanout_key = 'fanout:' . $fanout['id'];
check_msc( 1 === $result['errors'] && 0 === $result['processed']
	&& 'pending' === $wpdb->get_var( $wpdb->prepare( "SELECT state FROM $jobs WHERE job_key=%s", $fanout_key ) ),
	'A failed site lookup keeps the fan-out retryable.' );
$wpdb->query( "UPDATE $jobs SET available_at=UTC_TIMESTAMP() WHERE state='pending'" );
drain_msc();
check_msc( msc_local_post_id( $fanout['id'], $a ) > 0, 'Retrying fan-out creates the missing projection.' );
$fail_checkpoint = static fn( string $sql ): string => str_starts_with( $sql, "UPDATE $jobs SET attempts=" ) ? '' : $fail_read( $sql );
Queue::fanout( (int) $fanout['id'] );
Queue::sync( $id, $a );
add_filter( 'query', $fail_checkpoint );
$suppress = $wpdb->suppress_errors( true );
try { $result = Queue::run( 3 ); }
finally { $wpdb->suppress_errors( $suppress ); remove_filter( 'query', $fail_checkpoint ); }
check_msc( 1 === $result['errors'] && 1 === $result['processed'] && 1 === $result['status']['pending'],
	'A failed retry checkpoint leaves the older job available without starving independent work.' );
drain_msc();
// Fail the write before commit so the worker must retry the projection.
$crash = static function ( string $sql ): string {
	if ( str_starts_with( $sql, 'UPDATE `' . Database::table( 'maps' ) . '` SET' ) ) { throw new RuntimeException( 'Injected integration failure' ); }
	return $sql;
};
add_filter( 'query', $crash ); Queue::sync( $id, $a );
$result = Queue::run( 100 ); check_msc( $result['errors'] > 0, 'Synchronization failure recorded' );
remove_filter( 'query', $crash );
$wpdb->query( "UPDATE $jobs SET available_at=UTC_TIMESTAMP() WHERE state='pending'" );
$before = msc_local_post_id( $id, $a ); drain_msc(); check_msc( $before === msc_local_post_id( $id, $a ), 'Retry recovers without duplicate local post' );
add_filter( 'query', $crash ); Queue::sync( $id, $a );
for ( $attempt = 0; $attempt < 5; ++$attempt ) { $wpdb->query( 'UPDATE ' . Database::table( 'jobs' ) . " SET available_at=UTC_TIMESTAMP() WHERE state='pending'" ); Queue::run( 100 ); }
check_msc( Queue::status()['failed'] === 1, 'Five failed attempts move job to failed state' );
remove_filter( 'query', $crash );
$fail_retry = static fn( string $sql ): string => str_starts_with( $sql, "UPDATE $jobs SET state='pending'" ) ? '' : $sql;
add_filter( 'query', $fail_retry );
try { reject_msc( static fn() => Queue::retry(), 'Network retry reports a database write failure.' ); }
finally { remove_filter( 'query', $fail_retry ); }
check_msc( 1 === Queue::status()['failed'], 'A failed retry leaves the job available for a later retry.' );
Queue::retry(); drain_msc();
check_msc( Queue::status()['failed'] === 0, 'Network retry recovers exhausted job' );
// Cross the 100-row seed boundary with actual native post materialization.
$bulk = array();
at_msc( $a, static function () use ( &$bulk, $tag, $batch_size ) { for ( $n = 0; $n < $batch_size; ++$n ) { $r = Plugin::store()->create( 'msc_show', array( 'title' => 'Batch ' . $tag . ' ' . $n ) ); $bulk[] = (int) $r['id']; } } );
Schema::participate( $c, array( 'msc_episode' ) ); drain_msc(); Schema::participate( $c, array_keys( Schema::all() ) ); drain_msc();
foreach ( array( $bulk[0], $bulk[100], $bulk[ $batch_size - 1 ] ) as $record ) { check_msc( null !== msc_local_post_id( $record, $c ), 'Batched catch-up materializes record ' . $record ); }
check_msc( $batch_size === count( array_filter( $bulk, static fn( $record ) => null !== msc_local_post_id( $record, $c ) ) ), $batch_size . ' records survive participation catch-up across page boundaries' );
// Idempotent materialization and cache invalidation.
$before = msc_local_post_id( $id, $a ); Plugin::materializer()->sync( $id, $a ); Plugin::materializer()->sync( $id, $a ); check_msc( $before === msc_local_post_id( $id, $a ), 'Repeated synchronization reuses native post mapping' );
check_msc( at_msc( $a, static fn() => get_post( msc_local_post_id( $id ) )->post_title ) === msc_get_field( $id, 'title', $a ), 'Native post cache matches effective data after synchronization' );
WP_CLI::success( $GLOBALS['msc_checks'] . ' checks passed; WordPress ' . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION . '; three subsites; ' . $batch_size . '-record batching exercise.' );
