<?php
use Evolve\Crossposts\Copies;
use MSC\NetworkSites;

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() ) {
	throw new RuntimeException( 'Run this fixture only on the disposable test network.' );
}

$sites = array();
foreach ( get_sites( array( 'number' => 0 ) ) as $site ) {
	$sites[ NetworkSites::key( $site->path ) ] = (int) $site->blog_id;
}
NetworkSites::setup_dogtime( $sites['e'] );

function verify_test_site_permalink( int $id, string $path, string $title, string $canonical = '' ): array {
	$url = home_url( $path );
	if ( $url !== get_permalink( $id ) ) {
		throw new RuntimeException( 'Expected ' . $url . ', got ' . get_permalink( $id ) );
	}
	$actual_canonical = wp_get_canonical_url( $id );
	if ( ( $canonical ?: $url ) !== $actual_canonical ) {
		throw new RuntimeException( 'Unexpected canonical for ' . $url . ': ' . $actual_canonical );
	}
	return array(
		'url' => $url, 'canonical' => $canonical ?: $url, 'title' => $title,
		'old_url' => add_query_arg( array( 'p' => $id, 'utm_source' => 'test' ), home_url( '/' ) ),
		'legacy_url' => '/%postname%/' === get_option( 'permalink_structure' )
			? add_query_arg( 'utm_source', 'test', home_url( '/' . get_post_field( 'post_name', $id ) . '/' ) ) : '',
	);
}

$title = 'Editorial Permalink Test Fixture';
$slug = 'editorial-permalink-test-fixture';
$cases = array(
	'a' => array( 'TV News', '/tv/news/%d-' . $slug ),
	'b' => array( 'Comics', '/comics/%d-' . $slug ),
	'c' => array( 'Guides', '/guides/%d-' . $slug ),
	'd' => array( '', '/2020/06/03/' . $slug ),
	'e' => array( 'Health Guides', '/dog-health/%d-' . $slug ),
	'f' => array( '', '/2020/06/03/' . $slug . '/' ),
);
$results = array();
foreach ( $cases as $key => list( $category, $pattern ) ) {
	switch_to_blog( $sites[ $key ] );
	try {
		// Yoast suppresses its canonical tag on noindex sites.
		update_option( 'blog_public', 1 );
		$fields = array(
			'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug,
			'post_content' => '<p>Editorial permalink regression fixture.</p>',
			'post_date' => '2020-06-03 12:00:00',
		);
		if ( $category ) {
			$term = get_term_by( 'slug', sanitize_title( $category ), 'category' );
			$created = $term ? array( 'term_id' => $term->term_id ) : wp_insert_term( $category, 'category' );
			if ( is_wp_error( $created ) ) { throw new RuntimeException( $created->get_error_message() ); }
			$fields['post_category'] = array( (int) $created['term_id'] );
		}
		$id = wp_insert_post( $fields, true );
		if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
		$results[] = verify_test_site_permalink( $id, sprintf( $pattern, $id ), $title );
		if ( 'a' === $key ) { $original = $id; }
	} finally {
		restore_current_blog();
	}
}

$sent = Copies::send( $original, array( $sites['f'] ) );
$copy = $sent[0]['id'] ?? 0;
if ( ! $copy ) { throw new RuntimeException( 'Could not send the crosspost fixture.' ); }
$source = get_permalink( $original );

switch_to_blog( $sites['f'] );
try {
	$copy_slug = 'crosspost-' . $slug;
	$published = wp_update_post( array(
		'ID' => $copy, 'post_status' => 'publish', 'post_name' => $copy_slug, 'edit_date' => true,
		'post_date' => '2020-06-03 12:00:00', 'post_date_gmt' => '2020-06-03 16:00:00',
	), true );
	if ( is_wp_error( $published ) ) { throw new RuntimeException( $published->get_error_message() ); }
	$results[] = verify_test_site_permalink( $copy, '/2020/06/03/' . $copy_slug . '/', $title, $source );
	if ( $source !== get_post_meta( $copy, '_yoast_wpseo_canonical', true ) ) {
		throw new RuntimeException( 'The Advanced Yoast field must hold the original ComingSoon URL.' );
	}
} finally {
	restore_current_blog();
}

echo wp_json_encode( $results ) . PHP_EOL;
