<?php
/** Add local editorial examples without changing existing articles or menu settings. */
use MSC\{ArticleTypes, Database, TestSitePermalinks};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { return; }
$site = TestSitePermalinks::site();
if ( 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' )
	|| ! in_array( $site, array( 'a', 'b', 'c', 'd', 'f' ), true ) || $site !== get_option( 'msc_site_identity' ) ) {
	WP_CLI::error( 'Run the category examples on the local editorial sites as a network administrator.' );
}

Database::lock( 'category-demo-' . get_current_blog_id(), static function () use ( $site ): void {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$assets = get_template_directory() . '/assets/';
	$examples = require __DIR__ . '/category-stories.php';
	$check = static function ( $value ) {
		if ( is_wp_error( $value ) ) { throw new RuntimeException( $value->get_error_message() ); }
		return $value;
	};
	$images = array();
	$picture = static function ( string $name ) use ( &$images, $assets, $check ): int {
		if ( isset( $images[ $name ] ) ) { return $images[ $name ]; }
		$ids = get_posts( array(
			'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'numberposts' => 1,
			'meta_key' => '_msc_section_art', 'meta_value' => $name,
		) );
		if ( $ids && is_readable( (string) get_attached_file( $ids[0] ) ) ) { return $images[ $name ] = $ids[0]; }
		$path = str_starts_with( $name, 'movie-spotlight-art/' ) ? __DIR__ . '/' : $assets;
		$file = $path . $name . '.webp';
		if ( ! is_readable( $file ) ) { throw new RuntimeException( 'Missing section image ' . $name ); }
		$temp = wp_tempnam( $file );
		try {
			if ( ! $temp || ! copy( $file, $temp ) ) { throw new RuntimeException( 'Could not stage ' . $name ); }
			$id = $check( media_handle_sideload( array( 'name' => basename( $file ), 'tmp_name' => $temp ), 0, null,
				array( 'meta_input' => array( '_msc_section_art' => $name ) ) ) );
			return $images[ $name ] = $id;
		} finally {
			if ( $temp && is_file( $temp ) ) { wp_delete_file( $temp ); }
		}
	};
	// These destinations were previously created by the original rotating menu demo.
	$menu_terms = array( 'a' => array( 'streaming' => 'Streaming', 'trailers' => 'Trailers' ),
		'c' => array( 'guides' => 'Guides', 'videos' => 'Videos', 'best-products' => 'Best Products' ) );
	$installed = get_option( 'msc_section_samples', array() );
	$now = current_datetime();
	// On a new checkout, fit the samples between the original starter posts and now.
	$starter = get_posts( array( 'numberposts' => 1, 'meta_key' => '_msc_network_demo_slug' ) );
	$spacing = 2 * HOUR_IN_SECONDS;
	if ( $starter ) {
		$gap = $now->getTimestamp() - get_post_timestamp( $starter[0] );
		$spacing = max( 1, min( $spacing, intdiv( $gap, count( $examples[ $site ] ) ) ) );
	}
	$created = 0;
	foreach ( $examples[ $site ] as $index => list( $sections, $art, $headline, $intro, $detail ) ) {
		$key = sanitize_title( $headline );
		if ( isset( $installed[ $key ] ) ) { continue; }
		$slugs = explode( ' ', $sections );
		$type = 'a' === $site ? array_pop( $slugs ) : '';
		if ( 'trailers' === $type ) { $slugs[] = 'trailers'; }
		$terms = array();
		foreach ( $slugs as $slug ) {
			$term = get_term_by( 'slug', $slug, 'category' );
			if ( ! $term && isset( $menu_terms[ $site ][ $slug ] ) ) {
				$check( wp_insert_term( $menu_terms[ $site ][ $slug ], 'category', array( 'slug' => $slug ) ) );
				$term = get_term_by( 'slug', $slug, 'category' );
			}
			if ( ! $term ) { throw new RuntimeException( 'Missing section ' . $slug ); }
			$terms[] = $term->term_id;
		}
		$tax = array();
		if ( $type ) {
			$format = get_term_by( 'slug', $type, ArticleTypes::TAXONOMY );
			if ( ! $format ) { throw new RuntimeException( 'Missing article type ' . $type ); }
			$tax[ ArticleTypes::TAXONOMY ] = array( $format->term_id );
		}
		$image = $picture( $art );
		$date = $now->modify( '-' . ( $spacing * $index ) . ' seconds' );
		$post = $check( wp_insert_post( wp_slash( array(
			'post_title' => $headline, 'post_excerpt' => $intro, 'post_category' => $terms, 'tax_input' => $tax,
			'post_content' => '<p>' . esc_html( $intro ) . '</p><p>' . esc_html( $detail ) . '</p>',
			'post_status' => 'publish', 'post_date' => $date->format( 'Y-m-d H:i:s' ),
			'meta_input' => array( '_thumbnail_id' => $image, '_msc_section_sample' => $key ),
		) ), true ) );
		$installed[ $key ] = $post;
		update_option( 'msc_section_samples', $installed, false );
		++$created;
	}
	WP_CLI::success( sprintf( '%s added %d section stories. %d already installed.', get_bloginfo( 'name' ), $created, count( $examples[ $site ] ) - $created ) );
} );
