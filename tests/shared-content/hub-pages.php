<?php
if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1' ), true ) ) {
	throw new RuntimeException( 'Use a disposable local network.' );
}

$slug = 'hub-' . substr( wp_generate_uuid4(), 0, 8 );
$fixtures = array();
foreach ( get_sites() as $site ) {
	switch_to_blog( $site->blog_id );
	try {
		$term = wp_insert_term( 'Festival ' . $slug, 'post_tag', array( 'slug' => $slug ) );
		if ( is_wp_error( $term ) ) { throw new RuntimeException( $term->get_error_message() ); }
		$tag = $term['term_id'];
		// Only the ComingSoon case needs a second page. Leave site settings unchanged.
		$published = '/site-a/' === $site->path ? (int) get_option( 'posts_per_page' ) + 1 : 2;
		for ( $n = 0; $n <= $published; $n++ ) {
			$id = wp_insert_post( array(
				'post_status' => $n ? 'publish' : 'draft',
				'post_title' => $n ? "Festival day $n" : 'Unreleased story',
				'post_date' => gmdate( 'Y-m-d H:i:s', strtotime( '2021-01-01 UTC' ) + $n * DAY_IN_SECONDS ),
				'post_content' => '<p>Festival coverage.</p>',
			), true );
			if ( is_wp_error( $id ) || is_wp_error( wp_set_post_terms( $id, array( $tag ), 'post_tag' ) ) ) {
				throw new RuntimeException( 'Failed to set up tagged articles.' );
			}
		}
		$fixtures[ $site->path ] = array(
			'slug' => $slug,
			'feed' => get_tag_feed_link( $tag ), 'published' => $published,
		);
	} finally {
		restore_current_blog();
	}
}
echo wp_json_encode( $fixtures ) . PHP_EOL;
