<?php

/** Rank other network sites' public stories by seven-day Jetpack views. */
function msc_cs_d_network_stories( string $identity ): array {
	$brands = array( 'a', 'b', 'c', 'd' );
	if ( ! is_multisite() || ! in_array( $identity, $brands, true ) ) { return array(); }

	$limit = 4;
	$sites = get_sites( array(
		'network_id' => get_current_network_id(), 'site__not_in' => array( get_current_blog_id() ),
		'fields' => 'ids', 'number' => 0, 'archived' => 0, 'spam' => 0, 'deleted' => 0,
	) );
	$sources = $ranked = $used = array();
	foreach ( $sites as $site_id ) {
		$source = get_blog_option( (int) $site_id, 'msc_site_identity', '' );
		if ( ! in_array( $source, $brands, true ) ) { continue; }
		$sources[ $site_id ] = $source;
		switch_to_blog( (int) $site_id );
		try {
			$views = array_filter( msc_cs_d_stats_posts() );
			$samples = (array) get_option( 'msc_cs_d_sample_posts', array() );
			$ids = array_diff( array_keys( $views ), $samples );
			foreach ( msc_cs_d_posts( $ids, array( 'post' ), $limit ) as $post ) {
				$ranked[] = array( 'site_id' => $site_id, 'source' => $source, 'post' => $post, 'views' => $views[ $post->ID ] );
				$used[ $site_id ][] = $post->ID;
			}
		} finally {
			restore_current_blog();
		}
	}

	usort( $ranked, static fn( array $a, array $b ): int =>
		array( $b['views'], $b['post']->post_date_gmt, $b['site_id'], $b['post']->ID ) <=>
		array( $a['views'], $a['post']->post_date_gmt, $a['site_id'], $a['post']->ID )
	);
	$remaining = $limit - count( $ranked );
	if ( $remaining <= 0 ) { return array_slice( $ranked, 0, $limit ); }

	return array_merge( $ranked, msc_cs_d_network_fallback( $sources, $used, $remaining ) );
}

/** Fill open slots from Featured Posts, then recent news if selections run short. */
function msc_cs_d_network_fallback( array $sources, array $used, int $limit ): array {
	$candidates = array();
	foreach ( $sources as $site_id => $source ) {
		switch_to_blog( (int) $site_id );
		try {
			$excluded = $used[ $site_id ] ?? array();
			$featured = msc_cs_d_posts( array_diff( msc_cs_d_featured_ids(), $excluded ), array( 'post' ), $limit );
			$recent = count( $featured ) < $limit ? get_posts( array(
				'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
				'numberposts' => $limit - count( $featured ), 'ignore_sticky_posts' => true,
				'post__not_in' => array_merge( $excluded, wp_list_pluck( $featured, 'ID' ) ),
			) ) : array();
			foreach ( array_merge( $featured, $recent ) as $position => $post ) {
				$candidates[] = array(
					'site_id' => $site_id, 'source' => $source, 'post' => $post,
					'recent' => $position >= count( $featured ), 'position' => $position,
				);
			}
		} finally {
			restore_current_blog();
		}
	}
	usort( $candidates, static fn( array $a, array $b ): int =>
		array( $a['recent'], $a['position'], $a['site_id'] ) <=> array( $b['recent'], $b['position'], $b['site_id'] )
	);
	return array_slice( $candidates, 0, $limit );
}
