<?php
use MSC\{Presentation, ReleaseCalendar};

add_action( 'acf/init', static function (): void {
	if ( ! function_exists( 'acf_add_local_field_group' ) || 'a' !== get_option( 'msc_site_identity' ) ) { return; }
	acf_add_local_field_group( array(
		'key' => 'group_msc_cs_d_homepage',
		'title' => 'Featured Posts',
		'fields' => array( array(
			'key' => 'field_msc_cs_d_featured_posts',
			'name' => 'msc_cs_d_featured_posts',
			'label' => 'Posts',
			'type' => 'relationship',
			'instructions' => 'Select up to six published posts and drag them into order. Each selected post gets a card.',
			'post_type' => array( 'post' ),
			'filters' => array( 'search' ),
			'return_format' => 'id',
			'max' => 6,
		) ),
		'location' => array( array( array( 'param' => 'page_template', 'operator' => '==', 'value' => 'page-comingsoon-homepage-d.php' ) ) ),
	) );
} );

add_filter( 'acf/fields/relationship/query/key=field_msc_cs_d_featured_posts', static function ( array $query ): array {
	$query['post_status'] = 'publish';
	$query['has_password'] = false;
	return $query;
} );

/** Resolve local, public posts in the exact order supplied by the editor or the stats provider. */
function msc_cs_d_posts( array $ids, array $types, int $limit ): array {
	$posts = array();
	foreach ( $ids as $id ) {
		if ( ! is_numeric( $id ) || (int) $id <= 0 || isset( $posts[ (int) $id ] ) ) { continue; }
		$post = get_post( (int) $id );
		if ( ! $post || 'publish' !== $post->post_status || $post->post_password || ! in_array( $post->post_type, $types, true ) ) { continue; }
		$posts[ $post->ID ] = $post;
		if ( count( $posts ) >= $limit ) { break; }
	}
	return array_values( $posts );
}

function msc_cs_d_stats_ids(): array {
	if ( ! class_exists( 'WPCOM_Stats' ) ) { return array(); }
	$key = 'msc_cs_d_top_pages';
	$ids = get_transient( $key );
	if ( is_array( $ids ) ) { return $ids; }
	$ids = array();
	try {
		// Jetpack's Top Posts widget uses this same Stats client and response format.
		$client = new WPCOM_Stats();
		$stats = $client->convert_stats_array_to_object( $client->get_top_posts( array( 'max' => 12, 'summarize' => 1, 'num' => 7 ) ) );
		$rows = $stats->summary->postviews ?? array();
		if ( is_array( $rows ) ) { $ids = wp_list_pluck( $rows, 'id' ); }
	} catch ( Throwable $error ) {
		// A disconnected or unavailable Stats account leaves the sample stories available.
	}
	set_transient( $key, $ids, 15 * MINUTE_IN_SECONDS );
	return $ids;
}

function msc_cs_d_trending( int $preview_id, array $samples ): array {
	$exclude = array( $preview_id, (int) get_option( 'page_on_front' ), ...array_map( 'intval', $samples ) );
	$ranked = array_diff( msc_cs_d_stats_ids(), $exclude );
	$posts = msc_cs_d_posts( $ranked, array( 'post', 'page' ), 3 );
	if ( $posts ) { return array( 'posts' => $posts, 'sample' => false ); }
	$fallback = array_map( static fn( $slug ) => $samples[ $slug ] ?? 0, array( 'last-meridian', 'second-signal-trailer', 'last-light-release' ) );
	return array( 'posts' => msc_cs_d_posts( $fallback, array( 'post' ), 3 ), 'sample' => true );
}

function msc_cs_d_week( array $samples ): array {
	$now = wp_date( 'Y-m-d' );
	$week = ReleaseCalendar::data( substr( $now, 0, 7 ), '', '', '', 'week', $now );
	$items = array();
	foreach ( $week['events'] as $event ) {
		if ( 'msc_movie' === $event['type'] ? 'streaming_release_date' !== $event['field'] : ! in_array( $event['type'], array( 'msc_show', 'msc_episode' ), true ) ) { continue; }
		$record = Presentation::record( $event['uuid'] );
		if ( ! $record ) { continue; }
		$art_record = $record;
		if ( 'msc_episode' === $event['type'] && ! empty( $record['data']['parent_show'] ) ) {
			$art_record = Presentation::record( $record['data']['parent_show'] ) ?? $record;
		}
		$items[] = array(
			'date' => $event['date'],
			'title' => $event['show_title'] ?: $event['title'],
			'kind' => $event['show_title'] ? $event['kind'] . ' · ' . $event['title'] : $event['kind'],
			'url' => $event['url'],
			'record' => $art_record,
			'service' => $event['services'][0] ?? null,
		);
		if ( 5 === count( $items ) ) { break; }
	}
	if ( $items ) { return $week + array( 'items' => $items, 'sample' => false ); }

	// Use the preview's fictional coverage to show the layout when the calendar is empty.
	$start = new DateTimeImmutable( $week['start'], wp_timezone() );
	$examples = array(
		array( 'hollis-house-room-service', 'Hollis House', 'New episode · Room Service', 0 ),
		array( 'harbor-nine-the-mooring-line', 'Harbor Nine', 'New episode · The Mooring Line', 1 ),
		array( 'second-signal-trailer', 'Second Signal', 'Series premiere', 3 ),
		array( 'road-comedy', 'The Long Way Home', 'Streaming debut', 4 ),
		array( 'projectionist-streaming', 'The Projectionist', 'Streaming pick', 6 ),
	);
	foreach ( $examples as list( $slug, $title, $kind, $day ) ) {
		$post = msc_cs_d_posts( array( $samples[ $slug ] ?? 0 ), array( 'post' ), 1 )[0] ?? null;
		if ( $post ) {
			$items[] = array( 'title' => $title, 'kind' => $kind, 'date' => $start->modify( '+' . $day . ' days' )->format( 'Y-m-d' ), 'url' => get_permalink( $post ), 'post' => $post );
		}
	}
	return $week + array( 'items' => $items, 'sample' => true );
}
