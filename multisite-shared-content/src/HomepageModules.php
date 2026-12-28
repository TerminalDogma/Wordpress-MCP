<?php
namespace MSC;

/** Optional homepage sections built from the current site's editorial and catalog content. */
final class HomepageModules {
	private const LIMIT = 6;
	private const TITLES = array(
		'msc_movie' => 'Movie', 'msc_show' => 'TV show', 'msc_game' => 'Video game',
		'msc_franchise' => 'Franchise', 'msc_comic_issue' => 'Comic issue',
	);

	public static function available( string $identity ): array {
		if ( ! Publications::has( $identity ) && ! in_array( $identity, array( 'a', 'b', 'c', 'd', 'f' ), true ) ) { return array(); }
		$modules = array(
			'latest-reviews' => array( 'title' => 'Latest Reviews', 'description' => 'Recent reviews, with your site’s scores when available.', 'terms' => array( 'reviews', 'review', 'movie-review', 'tv-review', 'game-review' ) ),
			'trailers-first-looks' => array( 'title' => 'Trailers & First Looks', 'description' => 'Articles tagged as trailers, teasers or first looks.', 'terms' => array( 'trailers', 'trailer', 'teasers', 'teaser', 'first-looks', 'first-look' ) ),
			'interviews' => array( 'title' => 'Interviews', 'description' => 'Recent articles filed as interviews.', 'terms' => array( 'interviews', 'interview' ) ),
			'latest-features' => array( 'title' => 'Latest Features', 'description' => 'A feed of your latest features and behind-the-scenes stories.', 'terms' => array( 'features', 'feature', 'behind-the-scenes' ) ),
			'guides' => array( 'title' => 'Guides & How-Tos', 'description' => 'Articles filed as guides, walkthroughs or how-tos.', 'terms' => array( 'guides', 'guide', 'walkthroughs', 'walkthrough', 'how-to' ) ),
		);
		if ( TopicSpotlight::supports_site( $identity ) ) {
			$modules[ TopicSpotlight::KEY ] = array( 'title' => 'Topic Spotlight', 'description' => 'Show recent coverage from a tag or catalog title with its own heading, colors and background.' );
		}
		if ( 'f' === $identity ) {
			$modules['latest-recaps'] = array( 'title' => 'Reality TV Recaps', 'description' => 'Episode and reunion recaps from the Reality Tea newsroom.', 'terms' => array( 'recaps', 'recap', 'tv-recap' ) );
		}
		$catalog_types = array_values( array_filter( array( 'msc_movie', 'msc_show', 'msc_game' ), array( Schema::class, 'enabled' ) ) );
		if ( $catalog_types ) {
			$modules['catalog-updates'] = array( 'title' => 'Recently Updated in the Database', 'description' => 'Recently updated entries from this site’s movie, TV or game catalog.', 'types' => $catalog_types );
		}
		if ( in_array( $identity, array( 'a', 'b', 'f' ), true ) && array_intersect( $catalog_types, array( 'msc_movie', 'msc_show' ) ) ) {
			$modules['streaming-premieres'] = array( 'title' => 'Coming to Streaming', 'description' => 'Movie and TV streaming releases in the next 30 days.' );
		}
		if ( Schema::enabled( 'msc_franchise' ) ) {
			$modules['franchises'] = array( 'title' => 'Franchises to Explore', 'description' => 'Recently updated franchise pages from the database.', 'types' => array( 'msc_franchise' ) );
		}
		if ( 'b' === $identity && Schema::enabled( 'msc_comic_issue' ) ) {
			$modules['comic-issues'] = array( 'title' => 'Comic Issue Spotlight', 'description' => 'Recently updated issue entries with cover art when available.', 'types' => array( 'msc_comic_issue' ) );
		}
		return $modules;
	}

	public static function read( string $key, array $module ): array {
		if ( TopicSpotlight::is_key( $key ) ) { return TopicSpotlight::read( $module['settings'] ?? null ); }
		if ( isset( $module['types'] ) ) { return self::catalog( $module['types'] ); }
		if ( 'streaming-premieres' === $key ) { return self::streaming(); }
		return self::editorial( $module['terms'], 'latest-reviews' === $key );
	}

	private static function editorial( array $terms, bool $reviews ): array {
		$query = array(
			'post_status' => 'publish', 'has_password' => false,
			'numberposts' => self::LIMIT, 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ),
			'msc_cs_d_include_samples' => true,
		);
		$tax = array(
			'relation' => 'OR',
			array( 'taxonomy' => 'category', 'field' => 'slug', 'terms' => $terms, 'include_children' => false ),
			array( 'taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => $terms ),
		);
		if ( 'guides' === $terms[0] && 'a' === TestSitePermalinks::site() && taxonomy_exists( ArticleTypes::TAXONOMY ) ) {
			$tax[] = array( 'taxonomy' => ArticleTypes::TAXONOMY, 'field' => 'slug', 'terms' => 'guides' );
		}
		$posts = get_posts( $query + array( 'post_type' => 'post', 'tax_query' => $tax ) );
		$url = '';
		if ( $reviews && Reviews::enabled() ) {
			$native = get_posts( $query + array( 'post_type' => 'msc_review' ) );
			$posts = array_merge( $posts, $native );
			usort( $posts, static fn( \WP_Post $a, \WP_Post $b ): int => array( $b->post_date_gmt, $b->ID ) <=> array( $a->post_date_gmt, $a->ID ) );
			if ( $native ) { $url = (string) get_post_type_archive_link( 'msc_review' ); }
		}
		$items = array();
		foreach ( array_slice( $posts, 0, self::LIMIT ) as $post ) {
			$score = 'msc_review' === $post->post_type ? Reviews::score( get_post_meta( $post->ID, '_msc_review_score', true ) ) : null;
			$items[] = array(
				'title' => $post->post_title, 'url' => get_permalink( $post ),
				'date' => get_the_date( 'Y-m-d', $post ), 'post' => $post,
				'detail' => null === $score ? '' : Reviews::number( $score ) . '/10',
			);
		}
		return array( 'items' => $items, 'url' => $url ?: ( $items ? self::editorial_archive( $terms ) : '' ) );
	}

	private static function editorial_archive( array $slugs ): string {
		if ( 'guides' === $slugs[0] && 'a' === TestSitePermalinks::site() && ( $guides = get_term_by( 'slug', 'guides', 'category' ) ) ) {
			return get_category_link( $guides );
		}
		$terms = get_terms( array( 'taxonomy' => array( 'category', 'post_tag' ), 'slug' => $slugs, 'hide_empty' => true ) );
		if ( is_wp_error( $terms ) ) { return ''; }
		foreach ( array( 'category', 'post_tag' ) as $taxonomy ) {
			$matches = array_column( array_filter( $terms, static fn( \WP_Term $term ): bool => $taxonomy === $term->taxonomy ), null, 'slug' );
			foreach ( $slugs as $slug ) {
				if ( ! isset( $matches[ $slug ] ) ) { continue; }
				$url = get_term_link( $matches[ $slug ] );
				if ( is_string( $url ) ) { return $url; }
			}
		}
		return '';
	}

	private static function catalog( array $types ): array {
		$items = array();
		// Overfetch a bounded batch because a site policy may hide some native posts.
		$posts = get_posts( array(
			'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => self::LIMIT * 3,
			'orderby' => array( 'modified' => 'DESC', 'ID' => 'DESC' ),
		) );
		foreach ( $posts as $post ) {
			$uuid = get_post_meta( $post->ID, '_msc_uuid', true );
			$record = $uuid ? CatalogArchive::related( $uuid ) : null;
			if ( ! $record || (int) $record['mapping']['post_id'] !== $post->ID || ! NetworkSites::show_in_catalog( $record ) ) { continue; }
			$items[] = self::catalog_item( $record, self::TITLES[ $record['type'] ] );
			if ( self::LIMIT === count( $items ) ) { break; }
		}
		return array( 'items' => $items, 'url' => count( $types ) === 1 ? (string) get_post_type_archive_link( $types[0] ) : '' );
	}

	private static function catalog_item( array $record, string $detail ): array {
		return array( 'title' => $record['data']['title'], 'url' => Presentation::url( $record ), 'record' => $record, 'detail' => $detail );
	}

	private static function streaming(): array {
		$today = current_datetime();
		$types = array_values( array_filter( array( 'msc_movie', 'msc_show' ), array( Schema::class, 'enabled' ) ) );
		$events = ReleaseCalendar::between(
			$today->format( 'Y-m-d' ),
			$today->modify( '+30 days' )->format( 'Y-m-d' ),
			$types
		);
		$items = array();
		foreach ( $events as $event ) {
			$streaming = 'streaming_release_date' === $event['field'];
			$premiere = 'msc_show' === $event['type'] && 'premiere_date' === $event['field'];
			if ( ( ! $streaming && ! $premiere ) || isset( $items[ $event['uuid'] ] ) ) { continue; }
			$record = CatalogArchive::related( $event['uuid'] );
			if ( ! $record ) { continue; }
			// A legacy service name still identifies a streaming show before a profile is linked.
			$service = $event['services'][0]['title'] ?? ( $record['data']['streaming_service'] ?? '' );
			// A TV premiere is a fallback only when no streaming date was supplied.
			if ( $premiere ) {
				if ( ! $service || in_array( 'streaming_release_date', array_column( MovieEditorial::releases( $record['data'], 'msc_show' ), 'field' ), true ) ) { continue; }
			}
			$items[ $event['uuid'] ] = self::catalog_item( $record, $service ?: 'Streaming release' ) + array( 'date' => $event['date'] );
			if ( self::LIMIT === count( $items ) ) { break; }
		}
		return array( 'items' => array_values( $items ), 'url' => NetworkSites::calendar_url() );
	}
}
