<?php
use MSC\{Presentation, ReleaseCalendar, Reviews};

function msc_network_homepage_identity(): string {
	$key = get_option( 'msc_site_identity', '' );
	return in_array( $key, array( 'a', 'b', 'c', 'd', 'f' ), true ) ? $key : '';
}

function msc_network_homepage_sections( string $identity ): array {
	$defaults = array(
		'type' => 'msc_movie', 'catalog' => 'Entertainment Database', 'kicker' => 'Movie database',
		'releases' => 'Latest & Upcoming Movies', 'release_link' => 'Movie releases this week',
		'week' => 'What’s On This Week', 'nav' => array( 'Reviews', 'Features' ), 'desk' => 'Movies & TV',
	);
	$gaming = array(
		'type' => 'msc_game', 'catalog' => 'Game Database', 'kicker' => 'Game database',
		'releases' => 'Latest & Upcoming Games', 'release_link' => 'Game releases this week',
		'week' => 'Games Out This Week', 'nav' => array( 'Reviews', 'Guides' ), 'desk' => 'Video games',
	);
	return match ( $identity ) {
		'b' => array( 'desk' => 'Movies, TV & comics' ) + $defaults,
		'c' => $gaming,
		'd' => array(
			'catalog' => 'PlayStation Games', 'kicker' => 'PlayStation game database',
			'releases' => 'Latest & Upcoming PlayStation Games', 'release_link' => 'PlayStation releases this week',
			'week' => 'Out This Week on PlayStation', 'nav' => array( 'Reviews', 'PS5' ), 'desk' => 'PlayStation',
		) + $gaming,
		'f' => array(
			'type' => 'msc_show', 'catalog' => 'TV Shows', 'kicker' => 'Reality TV database',
			'releases' => 'Latest & Upcoming Reality TV', 'release_link' => 'TV premieres this week',
			'nav' => array( 'Features', 'Recaps' ), 'desk' => 'Reality TV & celebrity',
		) + $defaults,
		default => $defaults,
	};
}

function msc_cs_d_featured_admin_url(): string {
	return admin_url( 'admin.php?page=msc-comingsoon-featured-posts' );
}

function msc_cs_d_featured_ids(): array {
	$ids = get_option( 'msc_cs_d_featured_posts' );
	if ( is_array( $ids ) ) { return $ids; }

	// Read existing preview selections until an editor saves in the new screen.
	$page = get_page_by_path( 'homepage-preview-d' );
	if ( ! $page || 'page-comingsoon-homepage-d.php' !== get_page_template_slug( $page ) ) { return array(); }
	return (array) get_post_meta( $page->ID, 'msc_cs_d_featured_posts', true );
}

function msc_cs_d_featured_slots( array $ids ): array {
	$ids = array_slice( $ids, 0, 6 );
	$posts = array_column( msc_cs_d_posts( $ids, array( 'post' ), 6 ), null, 'ID' );
	$slots = array();
	foreach ( array_pad( $ids, 6, 0 ) as $id ) {
		$post = is_numeric( $id ) ? ( $posts[ (int) $id ] ?? null ) : null;
		$slots[] = $post;
		if ( $post ) { unset( $posts[ $post->ID ] ); }
	}
	return $slots;
}

function msc_cs_d_featured_story( WP_Post $post ): array {
	require_once __DIR__ . '/comingsoon-preview.php';
	return array(
		'id' => $post->ID,
		'title' => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ) ?: '(No title)',
		'image' => esc_url_raw( get_the_post_thumbnail_url( $post, 'medium' ) ?: msc_cs_preview_art_url( msc_cs_preview_meta( $post, 'art' ) ) ),
	);
}

function msc_cs_d_can_edit_featured(): bool {
	return '' !== msc_network_homepage_identity() && current_user_can( 'edit_others_posts' );
}

add_action( 'admin_menu', static function (): void {
	if ( ! msc_cs_d_can_edit_featured() ) { return; }
	$hook = add_menu_page( 'Featured Posts', 'Featured Posts', 'edit_others_posts', 'msc-comingsoon-featured-posts', static function (): void {
		require __DIR__ . '/../parts/comingsoon-featured-admin.php';
	}, 'dashicons-star-filled', 6 );
	add_action( 'admin_enqueue_scripts', static function ( string $screen ) use ( $hook ): void {
		if ( $screen !== $hook ) { return; }
		$base = '/assets/comingsoon/featured-admin';
		wp_enqueue_style( 'msc-cs-featured', get_template_directory_uri() . $base . '.css', array(), (string) filemtime( get_template_directory() . $base . '.css' ) );
		wp_enqueue_script( 'msc-cs-featured', get_template_directory_uri() . $base . '.js', array(), (string) filemtime( get_template_directory() . $base . '.js' ), true );
	} );
} );

add_action( 'admin_post_msc_cs_d_save_featured', static function (): void {
	if ( ! msc_cs_d_can_edit_featured() ) {
		wp_die( 'You do not have permission to edit featured posts.', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'msc_cs_d_save_featured' );
	$ids = $_POST['featured_posts'] ?? null;
	if ( ! is_array( $ids ) ) {
		wp_die( 'Invalid featured posts selection.', '', array( 'response' => 400 ) );
	}
	$slots = msc_cs_d_featured_slots( wp_unslash( $ids ) );
	update_option( 'msc_cs_d_featured_posts', array_map( static fn( ?WP_Post $post ): int => $post->ID ?? 0, $slots ), false );
	wp_safe_redirect( add_query_arg( 'updated', '1', msc_cs_d_featured_admin_url() ) );
	exit;
} );

add_action( 'wp_ajax_msc_cs_d_search_featured', static function (): void {
	if ( ! msc_cs_d_can_edit_featured() ) { wp_send_json_error( null, 403 ); }
	check_ajax_referer( 'msc_cs_d_search_featured' );
	$term = $_GET['term'] ?? '';
	$term = is_string( $term ) ? sanitize_text_field( wp_unslash( $term ) ) : '';
	$posts = get_posts( array(
		'post_type' => 'post',
		'post_status' => 'publish',
		'has_password' => false,
		'numberposts' => 15,
		's' => $term,
		'search_columns' => array( 'post_title' ),
		'orderby' => '' === $term ? 'date' : 'relevance',
		'msc_cs_d_include_samples' => true,
	) );
	wp_send_json_success( array_map( 'msc_cs_d_featured_story', $posts ) );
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

function msc_cs_d_sample_review( string $uuid ): ?WP_Post {
	$posts = get_posts( array(
		'post_type' => 'msc_review',
		'post_status' => 'draft',
		'has_password' => false,
		'numberposts' => 1,
		'meta_query' => array(
			array( 'key' => '_msc_cs_d_sample_review', 'value' => $uuid ),
			array( 'key' => '_msc_review_item', 'value' => $uuid ),
		),
	) );
	return $posts[0] ?? null;
}

function msc_cs_d_movie_score( array $record ): ?array {
	$review = Reviews::own( $record );
	if ( $review || ! Reviews::enabled() ) { return $review; }
	$sample = msc_cs_d_sample_review( $record['uuid'] );
	$score = $sample ? Reviews::score( get_post_meta( $sample->ID, '_msc_review_score', true ) ) : null;
	return null === $score ? null : array( 'score' => $score, 'award' => Reviews::award( $score ), 'sample' => true );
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
	if ( $posts ) { return array( 'posts' => $posts, 'title' => 'Trending', 'label' => 'Most read' ); }
	$fallback = array_map( static fn( $slug ) => $samples[ $slug ] ?? 0, array( 'last-meridian', 'second-signal-trailer', 'last-light-release' ) );
	$posts = msc_cs_d_posts( $fallback, array( 'post' ), 3 );
	if ( ! $posts && 'local' === wp_get_environment_type() ) {
		$posts = get_posts( array(
			'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 3,
			'meta_key' => '_msc_network_demo_slug', 'orderby' => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
		) );
	}
	if ( $posts ) { return array( 'posts' => $posts, 'title' => 'Trending', 'label' => 'Sample ranking' ); }
	return array(
		'posts' => $preview_id ? array() : get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 3 ) ),
		'title' => 'Recent Stories', 'label' => '',
	);
}

/** Episodes use their published series for the card link and poster. */
function msc_cs_d_release_title( array $event ): ?array {
	$record = Presentation::record( $event['uuid'] );
	if ( 'msc_episode' !== $event['type'] ) { return $record; }
	if ( ! $record || '' === $event['show_title'] ) { return null; }
	$show = Presentation::record( $record['data']['parent_show'] ?? '' );
	return $show && 'msc_show' === $show['type'] ? $show : null;
}

function msc_cs_d_week( string $release_type = 'msc_movie' ): array {
	$now = wp_date( 'Y-m-d' );
	$week = ReleaseCalendar::data( substr( $now, 0, 7 ), '', '', '', 'week', $now );
	$items = array();
	$seen = array();
	foreach ( $week['events'] as $event ) {
		$included = match ( $event['type'] ) {
			'msc_movie' => 'msc_movie' === $release_type && 'streaming_release_date' === $event['field'],
			'msc_show', 'msc_episode' => 'msc_game' !== $release_type,
			'msc_game' => 'msc_game' === $release_type,
			default => false,
		};
		if ( ! $included ) { continue; }
		$record = msc_cs_d_release_title( $event );
		if ( ! $record ) { continue; }
		if ( 'msc_game' === $release_type && isset( $seen[ $record['uuid'] ] ) ) { continue; }
		$seen[ $record['uuid'] ] = true;
		$items[] = array(
			'date' => $event['date'],
			'title' => $record['data']['title'],
			'kind' => 'msc_episode' === $event['type'] ? $event['kind'] . ' · ' . $event['title'] : $event['kind'],
			'url' => Presentation::url( $record ),
			'record' => $record,
			'service' => $event['services'][0] ?? null,
			'platforms' => $event['platforms'],
		);
		if ( 5 === count( $items ) ) { break; }
	}
	$highlights = ! $items && 'msc_movie' === $release_type ? msc_cs_d_catalog_highlights( $now ) : array();
	return $week + array( 'items' => $items ?: $highlights, 'catalog' => (bool) $highlights );
}

function msc_cs_d_catalog_highlights( string $now ): array {
	$previous_month = ( new DateTimeImmutable( $now, wp_timezone() ) )->modify( 'first day of last month' )->format( 'Y-m' );
	$items = array( 'msc_show' => array(), 'msc_movie' => array() );
	foreach ( array( substr( $now, 0, 7 ), $previous_month ) as $month ) {
		foreach ( array_reverse( ReleaseCalendar::data( $month )['events'] ) as $event ) {
			if ( $event['date'] > $now || ! in_array( $event['type'], array( 'msc_show', 'msc_episode', 'msc_movie' ), true ) ) { continue; }
			$record = msc_cs_d_release_title( $event );
			if ( ! $record ) { continue; }
			$type = $record['type'];
			$uuid = $record['uuid'];
			if ( count( $items[ $type ] ) >= 5 || isset( $items[ $type ][ $uuid ] ) || ! Presentation::artwork( $record, 'medium_large' ) ) { continue; }
			$items[ $type ][ $uuid ] = array(
				'title' => $record['data']['title'],
				'kind' => 'msc_show' === $type ? 'TV series' : 'Movie',
				'url' => Presentation::url( $record ),
				'record' => $record,
			);
		}
	}
	$shows = array_values( $items['msc_show'] );
	return array_slice( array_merge( array_slice( $shows, 0, 3 ), array_values( $items['msc_movie'] ), array_slice( $shows, 3 ) ), 0, 5 );
}
