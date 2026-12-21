<?php
use MSC\{AffiliateLists, AutoListicals, Database, EditorialCoverage, NetworkSites, PublicationHistory};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() || 'a' !== NetworkSites::key( get_site()->path ) ) {
	throw new RuntimeException( 'Use the disposable ComingSoon test site.' );
}
function history_check( $ok, string $message ): void {
	if ( ! $ok ) { throw new RuntimeException( "FAIL $message" ); }
	WP_CLI::log( "PASS $message" );
}
function history_response( int $id, string $cursor = '' ): WP_REST_Response {
	$request = new WP_REST_Request( 'GET', '/msc/v1/publication-history/' . $id );
	$request->set_param( 'cursor', $cursor );
	return rest_do_request( $request );
}
function history_items( int $id ): array {
	return history_response( $id )->get_data()['entries'];
}
function history_actions( int $id ): array {
	return array_column( history_items( $id ), 'action' );
}
function history_post( array $fields = array() ): int {
	$id = wp_insert_post( $fields + array( 'post_title' => 'Publication history test', 'post_status' => 'draft' ), true );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	return $id;
}

global $wpdb;
$admin = get_current_user_id();
$admin_name = wp_get_current_user()->display_name;
$tag = wp_generate_password( 10, false );
$author = wp_insert_user( array( 'user_login' => 'history-' . $tag, 'display_name' => 'Hana Reed', 'role' => 'author', 'user_pass' => wp_generate_password() ) );
$sites = array();
foreach ( get_sites() as $site ) {
	switch_to_blog( $site->blog_id );
	try {
		$article = history_post();
		$sites[ $site->path ] = $article;
		history_check( array( 'Draft created' ) === history_actions( $article ), "Draft recorded on {$site->path}" );
	} finally { restore_current_blog(); }
}
history_check( 7 === count( $sites ), 'All seven sites participate' );
foreach ( array( 'msc_review', AffiliateLists::TYPE, AutoListicals::TYPE, EditorialCoverage::TYPE ) as $type ) {
	$article = history_post( array( 'post_type' => $type ) );
	history_check( array( 'Draft created' ) === history_actions( $article ), "Editorial type $type" );
}
$page = history_post( array( 'post_type' => 'page' ) );
history_check( 403 === history_response( $page )->get_status(), 'Ordinary pages are outside article history' );
wp_set_current_user( $author );
$id = history_post( array( 'post_status' => 'auto-draft' ) );
history_check( ! history_items( $id ), 'Opening a new editor is not a save' );
wp_update_post( array( 'ID' => $id, 'post_status' => 'draft', 'post_title' => "Article $tag" ) );
wp_update_post( array( 'ID' => $id, 'post_content' => 'Written by the author.' ) );
wp_update_post( array( 'ID' => $id, 'post_status' => 'pending' ) );
history_check( array( 'Submitted for review', 'Draft updated', 'Draft created' ) === history_actions( $id ), 'Manual draft saves and submission recorded once apiece' );
history_check( 403 === history_response( $sites['/site-a/'] )->get_status(), 'Author cannot read another author’s history' );
wp_set_current_user( $admin );
wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
wp_update_post( array( 'ID' => $id, 'post_content' => 'Updated by editor.' ) );
$items = history_items( $id );
$latest = $items[0];
history_check( 'Updated' === $latest['action'] && 'Published' === $items[1]['action'] && $admin_name === $latest['actor']
	&& 'Hana Reed' === $items[2]['actor'] && 'Published' === $latest['status']
	&& (int) get_post_field( 'post_author', $id ) === $author, 'Actual editor and byline author remain distinct' );
$time = strtotime( $latest['datetime'] );
history_check( abs( time() - $time ) < 20 && wp_date( 'M j, Y · g:i:s a T', $time ) === $latest['time'], 'Timestamp uses the local site timezone and the actual save time' );
$revisions = wp_get_post_revisions( $id );
$revision = end( $revisions );
wp_restore_post_revision( $revision->ID );
history_check( 6 === count( history_items( $id ) ) && 'Revision restored' === history_actions( $id )[0], 'A revision restore creates one specific event' );
wp_update_post( array( 'ID' => $id, 'post_status' => 'private' ) );
wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
wp_trash_post( $id );
wp_untrash_post( $id );
history_check( array( 'Restored from trash', 'Moved to trash', 'Returned to draft', 'Made private' ) === array_slice( history_actions( $id ), 0, 4 ), 'Visibility, withdrawal, trash and recovery preserve history' );
foreach ( array( 1, 2 ) as $days ) {
	$when = time() + $days * DAY_IN_SECONDS;
	wp_update_post( array( 'ID' => $id, 'post_status' => 'future', 'edit_date' => true,
		'post_date' => wp_date( 'Y-m-d H:i:s', $when ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $when ) ) );
}
$wpdb->update( $wpdb->posts, array( 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 60 ) ), array( 'ID' => $id ) );
clean_post_cache( $id );
do_action( 'publish_future_post', $id );
$items = history_items( $id );
history_check( array( 'Published on schedule', 'Rescheduled', 'Scheduled' ) === array_slice( history_actions( $id ), 0, 3 )
	&& 'WordPress' === $items[0]['actor'] && $admin_name === $items[1]['actor'], 'Scheduler and editor have separate entries' );
$old_page = history_response( $id )->get_data()['next'];
wp_update_post( array( 'ID' => $id, 'post_title' => "Updated $tag" ) );
$earlier = history_response( $id, $old_page )->get_data();
history_check( '' === $earlier['next'] && array( 'Submitted for review', 'Draft updated', 'Draft created' ) === array_column( $earlier['entries'], 'action' ), 'Older pages remain stable across new saves' );
history_check( 400 === history_response( $id, 'invalid' )->get_status(), 'Invalid page requests are rejected' );
wp_set_current_user( 0 );
$public = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $id ) );
history_check( 401 === history_response( $id )->get_status() && 200 === $public->get_status() && ! str_contains( wp_json_encode( $public->get_data() ), 'Published on schedule' ), 'History is private even for published posts' );
wp_set_current_user( $admin );
$hook = array( PublicationHistory::class, 'saved' );
remove_action( 'wp_after_insert_post', $hook, 8 );
$older = history_post();
wp_update_post( array( 'ID' => $older, 'post_content' => 'Before history' ) );
_wp_put_post_revision( $older, true );
add_action( 'wp_after_insert_post', $hook, 8, 4 );
history_check( array( 'Revision saved' ) === history_actions( $older ), 'Old revisions show no invented statuses or autosaves' );
wp_update_post( array( 'ID' => $older, 'post_content' => 'After history', 'post_status' => 'publish' ) );
$first = history_response( $older )->get_data();
$past = history_response( $older, $first['next'] )->get_data();
history_check( array( 'Published' ) === history_actions( $older ) && array( 'Revision saved' ) === array_column( $past['entries'], 'action' ), 'Old revisions remain available without duplicating new events' );
$table = Database::table( 'publication_history' );
$blog = get_current_blog_id();
wp_delete_post( $older, true );
history_check( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE site_id=%d AND post_id=%d", $blog, $older ) ), 'Permanent deletion removes only that article’s log' );
$browser = history_post( array( 'post_title' => "Editor workflow $tag" ) );
WP_CLI::log( 'HISTORY=' . wp_json_encode( array( 'article' => $browser, 'archive' => $id, 'actor' => $admin_name, 'sites' => $sites ) ) );
if ( ! defined( 'DOING_AUTOSAVE' ) ) { define( 'DOING_AUTOSAVE', true ); }
wp_update_post( array( 'ID' => $browser, 'post_content' => 'Automatic changes' ) );
history_check( array( 'Draft created' ) === history_actions( $browser ), 'Background autosave of a draft adds no event' );
