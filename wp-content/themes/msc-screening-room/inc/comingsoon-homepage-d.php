<?php
use Automattic\Jetpack\Stats\WPCOM_Stats;
use MSC\{EditorialCoverage, EntityCatalog, Presentation, ReleaseCalendar, Reviews, StreamingServices};

function msc_network_homepage_identity(): string {
	$key = get_option( 'msc_site_identity', '' );
	return \MSC\Publications::has( $key ) || in_array( $key, array( 'a', 'b', 'c', 'd', 'f' ), true ) ? $key : '';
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
			'type' => 'msc_show', 'catalog' => 'TV Shows',
			'nav' => array( 'Features', 'Recaps' ), 'desk' => 'Reality TV & celebrity',
		) + $defaults,
		default => $defaults,
	};
}

/** The main menu is independent of the homepage links, even when they share a masthead. */
function msc_network_main_links(): array {
	$nav = array();
	if ( \MSC\Publications::has( msc_network_homepage_identity() ) ) {
		foreach ( msc_screen_identity()['nav'] as $label ) {
			$term = \MSC\TestSiteSections::menu_term( $label );
			if ( $term && $term->count ) { $nav[ $label ] = get_term_link( $term ); }
		}
		return $nav;
	}
	foreach ( msc_screen_identity()['nav'] as $label ) {
		$url = match ( $label ) {
			'Home' => home_url( '/' ),
			'Reviews' => Reviews::enabled() ? get_post_type_archive_link( 'msc_review' ) : false,
			'Shows' => 'f' === msc_network_homepage_identity() ? get_post_type_archive_link( 'msc_show' ) : msc_news_category_url( $label ),
			default => msc_news_category_url( $label ),
		};
		if ( $url ) { $nav[ $label ] = $url; }
	}
	return $nav;
}

function msc_network_masthead_styles(): void {
	$asset = '/assets/comingsoon/masthead.css';
	wp_enqueue_style( 'cs-masthead', get_template_directory_uri() . $asset, array( 'network-presentation' ), (string) filemtime( get_template_directory() . $asset ) );
}

function msc_network_masthead_catalog( string $identity ): array {
	if ( \MSC\Publications::has( $identity ) ) { return array(); }
	$settings = msc_network_homepage_sections( $identity );
	$catalog = array_filter( array( $settings['catalog'] => get_post_type_archive_link( $settings['type'] ) ) );
	if ( 'f' === $identity && ( $people = get_post_type_archive_link( 'msc_person' ) ) ) { $catalog['People'] = $people; }
	return $catalog;
}

function msc_cs_d_featured_admin_url( string $section = 'featured' ): string {
	return admin_url( 'admin.php?page=' . ( 'get-the-tea' === $section ? 'msc-get-the-tea' : 'msc-comingsoon-featured-posts' ) );
}

function msc_cs_d_featured_ids(): array {
	$ids = get_option( 'msc_cs_d_featured_posts' );
	if ( is_array( $ids ) ) { return $ids; }

	// Read existing preview selections until an editor saves in the new screen.
	$page = get_page_by_path( 'homepage-preview-d' );
	if ( ! $page || 'page-comingsoon-homepage-d.php' !== get_page_template_slug( $page ) ) { return array(); }
	return (array) get_post_meta( $page->ID, 'msc_cs_d_featured_posts', true );
}

function msc_cs_d_featured_slots( array $ids, string $type = 'post' ): array {
	$ids = array_slice( $ids, 0, 6 );
	$posts = array_column( msc_cs_d_posts( $ids, array( $type ), 6 ), null, 'ID' );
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
	$coverage = EditorialCoverage::TYPE === $post->post_type;
	$image = get_the_post_thumbnail_url( $post, 'medium' ) ?: msc_cs_preview_art_url( msc_cs_preview_meta( $post, 'art' ) );
	$title = $coverage ? EditorialCoverage::headline( $post ) : wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES );
	return array(
		'id' => $post->ID,
		'title' => $title ?: '(No title)',
		'image' => esc_url_raw( $image ),
	);
}

function msc_cs_d_can_edit_featured( $section = 'featured' ): bool {
	$identity = msc_network_homepage_identity();
	$enabled = 'get-the-tea' === $section ? 'f' === $identity && EditorialCoverage::enabled( $identity ) : 'featured' === $section && '' !== $identity;
	return $enabled && current_user_can( 'edit_others_posts' );
}

add_action( 'admin_menu', static function (): void {
	$screens = array();
	foreach ( array(
		'featured' => array( 'Featured Posts', 'msc-comingsoon-featured-posts', 'dashicons-star-filled' ),
		'get-the-tea' => array( 'Get the Tea', 'msc-get-the-tea', 'dashicons-groups' ),
	) as $section => list( $title, $slug, $icon ) ) {
		if ( ! msc_cs_d_can_edit_featured( $section ) ) { continue; }
		$screens[] = add_menu_page( $title, $title, 'edit_others_posts', $slug, static function () use ( $section, $title ): void {
			require __DIR__ . '/../parts/comingsoon-featured-admin.php';
		}, $icon, 6 );
	}
	add_action( 'admin_enqueue_scripts', static function ( string $screen ) use ( $screens ): void {
		if ( ! in_array( $screen, $screens, true ) ) { return; }
		$base = '/assets/comingsoon/featured-admin';
		wp_enqueue_style( 'msc-cs-featured', get_template_directory_uri() . $base . '.css', array(), (string) filemtime( get_template_directory() . $base . '.css' ) );
		wp_enqueue_script( 'msc-cs-featured', get_template_directory_uri() . $base . '.js', array(), (string) filemtime( get_template_directory() . $base . '.js' ), true );
	} );
} );

add_action( 'admin_post_msc_cs_d_save_featured', static function (): void {
	$section = $_POST['section'] ?? 'featured';
	if ( ! msc_cs_d_can_edit_featured( $section ) ) {
		wp_die( 'You do not have permission to edit this section.', '', array( 'response' => 403 ) );
	}
	$is_tea = 'get-the-tea' === $section;
	check_admin_referer( $is_tea ? 'msc_rt_save_get_the_tea' : 'msc_cs_d_save_featured' );
	$ids = $_POST['featured_posts'] ?? null;
	if ( ! is_array( $ids ) ) {
		wp_die( 'Invalid selection.', '', array( 'response' => 400 ) );
	}
	$slots = msc_cs_d_featured_slots( wp_unslash( $ids ), $is_tea ? EditorialCoverage::TYPE : 'post' );
	update_option( $is_tea ? EditorialCoverage::TEA_OPTION : 'msc_cs_d_featured_posts', array_map( static fn( ?WP_Post $post ): int => $post->ID ?? 0, $slots ), false );
	$heading = $_POST['msc_tea_heading'] ?? null;
	if ( $is_tea && is_string( $heading ) ) {
		update_option( EditorialCoverage::TEA_HEADING, mb_substr( sanitize_text_field( wp_unslash( $heading ) ), 0, 100 ), false );
	}
	wp_safe_redirect( add_query_arg( 'updated', '1', msc_cs_d_featured_admin_url( $section ) ) );
	exit;
} );

add_action( 'wp_ajax_msc_cs_d_search_featured', static function (): void {
	$section = $_GET['section'] ?? 'featured';
	if ( ! msc_cs_d_can_edit_featured( $section ) ) { wp_send_json_error( null, 403 ); }
	$is_tea = 'get-the-tea' === $section;
	check_ajax_referer( $is_tea ? 'msc_rt_search_get_the_tea' : 'msc_cs_d_search_featured' );
	$term = $_GET['term'] ?? '';
	$term = is_string( $term ) ? sanitize_text_field( wp_unslash( $term ) ) : '';
	$posts = get_posts( array(
		'post_type' => $is_tea ? EditorialCoverage::TYPE : 'post',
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
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password || ! in_array( $post->post_type, $types, true ) ) { continue; }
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
	if ( $review || 'local' !== wp_get_environment_type() || ! Reviews::enabled() ) { return $review; }
	$sample = msc_cs_d_sample_review( $record['uuid'] );
	$score = $sample ? Reviews::score( get_post_meta( $sample->ID, '_msc_review_score', true ) ) : null;
	return null === $score ? null : array( 'score' => $score, 'award' => Reviews::award( $score ), 'sample' => true );
}

function msc_cs_d_stats_posts(): array {
	$posts = get_transient( 'msc_cs_d_top_posts' );
	return is_array( $posts ) ? $posts : array();
}

function msc_cs_d_stats_client(): ?string {
	if ( class_exists( WPCOM_Stats::class ) ) { return WPCOM_Stats::class; }
	return class_exists( \WPCOM_Stats::class ) ? \WPCOM_Stats::class : null;
}

add_action( 'init', static function (): void {
	if ( msc_network_homepage_identity() && msc_cs_d_stats_client() && ! wp_next_scheduled( 'msc_cs_d_refresh_stats' ) ) {
		wp_schedule_event( time(), 'hourly', 'msc_cs_d_refresh_stats' );
	}
}, 20 );

add_action( 'msc_cs_d_refresh_stats', static function (): void {
	$class = msc_cs_d_stats_client();
	if ( ! $class || ! msc_network_homepage_identity() || ( is_multisite() && ms_is_switched() ) ) { return; }
	try {
		// Run in this site's native context so Jetpack uses its own WordPress.com connection.
		$client = new $class();
		$stats = $client->convert_stats_array_to_object( $client->get_top_posts( array( 'max' => 25, 'summarize' => 1, 'num' => 7 ) ) );
		$rows = $stats->summary->postviews ?? null;
		if ( ! is_array( $rows ) ) { return; }
		$posts = array();
		foreach ( $rows as $row ) {
			$id = (int) ( $row->id ?? 0 );
			if ( $id > 0 ) { $posts[ $id ] = max( 0, (int) ( $row->views ?? 0 ) ); }
		}
		arsort( $posts, SORT_NUMERIC );
		set_transient( 'msc_cs_d_top_posts', $posts, DAY_IN_SECONDS );
	} catch ( Throwable $error ) {
		// Keep the last successful snapshot while Stats is unavailable.
	}
} );

function msc_cs_d_trending( int $preview_id, array $samples ): array {
	$exclude = array( $preview_id, (int) get_option( 'page_on_front' ), ...array_map( 'intval', $samples ) );
	$ranked = array_diff( array_keys( msc_cs_d_stats_posts() ), $exclude );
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
function msc_cs_d_release_title( array $event, ?array $record = null ): ?array {
	$record ??= Presentation::record( $event['uuid'] );
	if ( 'msc_episode' !== $event['type'] ) { return $record; }
	if ( ! $record || '' === $event['show_title'] ) { return null; }
	$show = Presentation::record( $record['data']['parent_show'] ?? '' );
	return $show && 'msc_show' === $show['type'] ? $show : null;
}

function msc_cs_d_airtime( array $source, ?array $parent, string $date ): array {
	$values = array();
	foreach ( array( 'air_time', 'time_zone' ) as $field ) {
		$value = $source['data'][ $field ] ?? '';
		$values[ $field ] = '' !== $value || array_key_exists( $field, $source['overrides'] ?? array() ) ? $value : ( $parent['data'][ $field ] ?? '' );
	}
	if ( ! preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D', $values['air_time'] ) ) { return array(); }
	$zone = in_array( $values['time_zone'], DateTimeZone::listIdentifiers(), true ) ? $values['time_zone'] : '';
	$timezone = new DateTimeZone( $zone ?: 'UTC' );
	$time = new DateTimeImmutable( $date . ' ' . $values['air_time'], $timezone );
	return array(
		'html_time' => $time->format( $zone ? DATE_ATOM : 'Y-m-d\TH:i' ),
		'label' => wp_date( get_option( 'time_format', 'g:i a' ), $time->getTimestamp(), $timezone ) . ( $zone ? ' ' . $time->format( 'T' ) : '' ),
	);
}

function msc_cs_d_week_outlet( array $source, ?array $parent, array $services ): ?array {
	foreach ( array_filter( array( $source, $parent ) ) as $record ) {
		foreach ( array( 'streaming_service' => 'msc_streaming', 'network' => 'msc_tv_network' ) as $field => $type ) {
			$relationship = EntityCatalog::definitions()[ $type ][3];
			if ( $record === $parent && array_intersect_key( $source['overrides'] ?? array(), array( $field => true, $relationship => true ) ) ) { continue; }
			$names = EntityCatalog::linked_names( $record['data'], $type );
			$title = $names[0] ?? trim( $record['data'][ $field ] ?? '' );
			if ( '' === $title ) { continue; }
			foreach ( $services as $service ) {
				if ( StreamingServices::name( $service['title'] ) === StreamingServices::name( $title ) ) { return $service; }
			}
			$logo = '';
			foreach ( StreamingServices::brands() as $key => list( $brand, , $aliases ) ) {
				if ( in_array( StreamingServices::name( $title ), array_map( array( StreamingServices::class, 'name' ), array_merge( array( $brand ), $aliases ) ), true ) ) {
					$logo = plugins_url( 'assets/services/' . $key . '.png', MSC_FILE );
					break;
				}
			}
			return array( 'title' => $title, 'logo' => $logo );
		}
	}
	return $services[0] ?? null;
}

function msc_cs_d_week( string $release_type = 'msc_movie' ): array {
	$today = current_datetime()->setTime( 0, 0 );
	$now = $today->format( 'Y-m-d' );
	$week = ReleaseCalendar::data( substr( $now, 0, 7 ), '', '', '', 'week', $now );
	$items = msc_cs_d_week_cards( $week['events'], $release_type );
	$nearby = array();
	if ( ! $items ) {
		$start = $today->modify( '-28 days' )->format( 'Y-m-d' );
		$end = $today->modify( '+43 days' )->format( 'Y-m-d' );
		$events = array();
		foreach ( ReleaseCalendar::between( $start, $end ) as $event ) {
			if ( $event['date'] < $week['start'] || $event['date'] >= $week['end'] ) { $events[] = $event; }
		}
		$nearby = msc_cs_d_week_cards( $events, $release_type, $now );
	}
	return $week + array( 'items' => $items ?: $nearby, 'nearby' => (bool) $nearby );
}

/** Keep one card per title and air date, preferring the episode over a matching premiere. */
function msc_cs_d_week_cards( array $events, string $release_type, string $nearby_from = '' ): array {
	usort( $events, static function ( array $a, array $b ) use ( $nearby_from ): int {
		$a_past = $nearby_from && $a['date'] < $nearby_from;
		$b_past = $nearby_from && $b['date'] < $nearby_from;
		if ( $a_past !== $b_past ) { return $a_past <=> $b_past; }
		$dates = $a['date'] <=> $b['date'];
		if ( $dates ) { return $a_past ? -$dates : $dates; }
		return ( 'msc_episode' !== $a['type'] ) <=> ( 'msc_episode' !== $b['type'] );
	} );
	$items = array();
	$is_game = 'msc_game' === $release_type;
	$use_portraits = 'f' === msc_network_homepage_identity();
	foreach ( $events as $event ) {
		$included = match ( $event['type'] ) {
			'msc_movie' => 'msc_movie' === $release_type && 'streaming_release_date' === $event['field'],
			'msc_show', 'msc_episode' => ! $is_game,
			'msc_game' => $is_game,
			default => false,
		};
		if ( ! $included ) { continue; }
		$source = Presentation::record( $event['uuid'] );
		$record = $source ? msc_cs_d_release_title( $event, $source ) : null;
		if ( ! $record || ! \MSC\NetworkSites::show_in_catalog( $record ) ) { continue; }
		$key = $record['uuid'];
		if ( ! $is_game && ! $nearby_from ) { $key .= ':' . $event['date']; }
		if ( isset( $items[ $key ] ) ) { continue; }
		$portrait = $use_portraits ? Presentation::portrait( $record ) : array();
		if ( $nearby_from && ! $portrait && ! Presentation::artwork( $record, 'medium_large' ) ) { continue; }
		$parent = 'msc_episode' === $source['type'] ? $record : null;
		$kind = $event['kind'];
		if ( $parent ) {
			$season = $source['data']['season_number'] ?? '';
			$episode = $source['data']['episode_number'] ?? '';
			$kind = '' !== $season && '' !== $episode ? sprintf( 'S%s E%s', $season, $episode ) : 'Episode';
			$kind .= ' · ' . $event['title'];
		}
		$items[ $key ] = array(
			'date' => $event['date'],
			'title' => $record['data']['title'],
			'kind' => $kind,
			'url' => Presentation::url( $record ),
			'record' => $record,
			'portrait' => $portrait,
			'service' => $is_game ? null : msc_cs_d_week_outlet( $source, $parent, $event['services'] ),
			'airtime' => $is_game ? array() : msc_cs_d_airtime( $source, $parent, $event['date'] ),
			'platforms' => $event['platforms'],
		);
		if ( 5 === count( $items ) ) { break; }
	}
	return array_values( $items );
}
