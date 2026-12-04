<?php
/** Install a separate ComingSoon homepage preview and its editorial samples. */
use MSC\Reviews;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { return; }
if ( 'a' !== get_option( 'msc_site_identity' ) || 'msc-screening-room' !== get_template() ) {
	WP_CLI::error( 'Run this on ComingSoon with the Screening Room theme active.' );
}

\MSC\Database::lock( 'comingsoon-homepage-d-' . get_current_blog_id(), static function (): void {
	$slug = 'homepage-preview-d';
	$template = 'page-comingsoon-homepage-d.php';
	$page = get_page_by_path( $slug );
	$occupant = url_to_postid( home_url( '/' . $slug . '/' ) );
	if ( $page ? $template !== get_page_template_slug( $page ) : $occupant ) {
		WP_CLI::error( 'The preview path is already in use.' );
	}

	$stories = array(
		'meridian-effects', 'harbor-nine', 'projectionist-streaming', 'hollis-house-teaser', 'last-light-release', 'road-comedy',
		'projectionist-criticism', 'harbor-nine-the-mooring-line', 'long-way-home-review', 'avery-voss-interview',
		'low-water-first-look', 'hollis-house-review', 'red-mesa-review', 'second-signal-trailer', 'last-meridian', 'hollis-house-room-service',
	);
	$samples = get_option( 'msc_cs_d_sample_posts', array() );
	foreach ( $stories as $index => $name ) {
		if ( ! empty( $samples[ $name ] ) && 'trash' === get_post_status( (int) $samples[ $name ] ) ) { continue; }
		$existing = get_page_by_path( 'preview-d-' . $name, OBJECT, 'post' );
		if ( $existing ) {
			if ( $name !== get_post_meta( $existing->ID, '_msc_cs_d_sample_slug', true ) ) { WP_CLI::error( 'A sample article path is already in use.' ); }
			$samples[ $name ] = $existing->ID;
			continue;
		}
		$article = get_page_by_path( 'homepage-preview/' . $name );
		if ( ! $article || 'story' !== get_post_meta( $article->ID, '_msc_comingsoon_preview', true ) ) {
			WP_CLI::error( 'Install the ComingSoon sample stories first.' );
		}
		$date = current_datetime()->modify( '-' . ( $index + 1 ) . ' minutes' )->format( 'Y-m-d H:i:s' );
		$fields = array( '_msc_cs_d_sample_slug' => $name );
		foreach ( array( 'art', 'byline', 'label' ) as $key ) {
			$key = '_msc_comingsoon_' . $key;
			$fields[ $key ] = get_post_meta( $article->ID, $key, true );
		}
		$id = wp_insert_post( wp_slash( array(
			'post_type' => 'post',
			'post_name' => 'preview-d-' . $name,
			'post_title' => $article->post_title,
			'post_content' => $article->post_content,
			'post_excerpt' => $article->post_excerpt,
			'post_date' => $date,
			'post_status' => 'publish',
			'comment_status' => 'closed',
			'ping_status' => 'closed',
			'meta_input' => $fields,
		) ), true );
		if ( is_wp_error( $id ) ) { WP_CLI::error( $id->get_error_message() ); }
		$samples[ $name ] = $id;
		update_option( 'msc_cs_d_sample_posts', $samples );
	}
	update_option( 'msc_cs_d_sample_posts', $samples );

	if ( ! $page ) {
		$initial = array( 'last-meridian', 'avery-voss-interview', 'low-water-first-look', 'long-way-home-review', 'projectionist-criticism', 'second-signal-trailer' );
		$id = wp_insert_post( wp_slash( array(
			'post_type' => 'page',
			'post_name' => $slug,
			'post_title' => 'ComingSoon Homepage Preview D',
			'post_status' => 'publish',
			'page_template' => $template,
		) ), true );
		if ( is_wp_error( $id ) ) { WP_CLI::error( $id->get_error_message() ); }
		add_option( 'msc_cs_d_featured_posts', array_map( static fn( $key ) => (int) $samples[ $key ], $initial ), '', false );
	} else {
		$id = $page->ID;
	}

	if ( Reviews::enabled() ) {
		$examples = array(
			array( '9.5', 'An exceptional film with confident direction and a finale that earns its scale.' ),
			array( '9', 'A strong ensemble gives the film momentum and makes its quieter scenes count.' ),
			array( '8.5', 'An assured film with memorable performances, even if the middle takes its time.' ),
			array( '7', 'The performances hold it together through an uneven second half.' ),
			array( '8', 'The film finds its footing early and saves its most effective scene for the end.' ),
		);
		$example = 0;
		foreach ( array_slice( msc_cs_releases(), 0, 5 ) as $release ) {
			$record = $release['record'];
			if ( Reviews::own( $record ) ) { continue; }
			list( $score, $verdict ) = $examples[ $example++ ];
			if ( msc_cs_d_sample_review( $record['uuid'] ) ) { continue; }
			$review = wp_insert_post( wp_slash( array(
				'post_type' => 'msc_review',
				'post_status' => 'draft',
				'post_title' => 'Sample review of ' . $release['title'],
				'post_content' => "Fictional review for Homepage Preview D.\n\n" . $verdict,
				'meta_input' => array(
					'_msc_cs_d_sample_review' => $record['uuid'],
					'_msc_review_item' => $record['uuid'],
					'_msc_review_score' => $score,
					'_msc_review_verdict' => $verdict,
				),
			) ), true );
			if ( is_wp_error( $review ) ) { WP_CLI::error( $review->get_error_message() ); }
		}
	}
	WP_CLI::success( 'Homepage preview: ' . get_permalink( $id ) );
	WP_CLI::line( 'Featured Posts editor: ' . msc_cs_d_featured_admin_url() );
} );
