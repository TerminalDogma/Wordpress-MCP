<?php
/** Disposable catalog and article for the editorial admin browser test. */
use MSC\Plugin;

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() ) {
	throw new RuntimeException( 'Use a disposable network with a super administrator.' );
}

// A new record has no resolved global data yet. PHP warnings may be hidden in an HTTP 200.
$original_get = $_GET;
set_error_handler( static function ( $severity, $message, $file, $line ) {
	throw new ErrorException( $message, 0, $severity, $file, $line );
}, E_WARNING | E_NOTICE );
try {
	foreach ( array_keys( MSC\Schema::all() ) as $type ) {
		if ( ! MSC\Schema::enabled( $type ) ) { continue; }
		$_GET = array( 'page' => 'msc', 'type' => $type, 'new' => '1' );
		ob_start();
		try {
			MSC\Admin::page();
			if ( ! str_contains( ob_get_contents(), 'Save global record' ) ) {
				throw new RuntimeException( "Missing new record form for $type." );
			}
		} finally {
			ob_end_clean();
		}
		WP_CLI::log( "PASS: New $type form renders without warnings." );
	}
} finally {
	restore_error_handler();
	$_GET = $original_get;
}

$store = Plugin::store();
$site = get_current_blog_id();
$movie_title = 'Editorial Test Movie With a Long Title for a Narrow Document Sidebar';
$show_title = 'Editorial Test Television Series';
$movie = $store->create( 'msc_movie', array( 'title' => $movie_title, 'release_date' => '2008-05-02' ) );
$show = $store->create( 'msc_show', array( 'title' => $show_title, 'premiere_date' => '2013-01-05' ) );
foreach ( array( $movie, $show ) as $record ) {
	Plugin::materializer()->sync( (int) $record['id'], $site );
	$mapping = $store->mapping( (int) $record['id'] );
	if ( 'publish' !== $mapping['status'] ) {
		$store->local( $record['id'], array(), array(), (int) $mapping['local_version'], 'publish' );
	}
}

$post = wp_insert_post( array( 'post_title' => 'Editorial UI fixture', 'post_content' => 'A sample article for the editor.', 'post_status' => 'publish' ), true );
if ( is_wp_error( $post ) ) { throw new RuntimeException( $post->get_error_message() ); }
$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post );
$request->set_param( 'msc_article_titles', array( array( 'id' => $movie['uuid'] ) ) );
$response = rest_do_request( $request );
if ( 200 !== $response->get_status() ) { throw new RuntimeException( 'Could not seed the title choice.' ); }
WP_CLI::log( 'EDITOR_UI=' . wp_json_encode( array( 'article' => $post, 'movie' => $movie['uuid'], 'movie_title' => $movie_title, 'show_title' => $show_title ) ) );
