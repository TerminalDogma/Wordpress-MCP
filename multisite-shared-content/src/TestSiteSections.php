<?php
namespace MSC;

/** Live editorial sections on the local network. Preserve the IDs used in menus and existing stories. */
final class TestSiteSections {
	private const VERSION = 2;
	private const OPTION = 'msc_editorial_sections';
	private const ALIASES = array(
		'd' => array( 'features-2' => 'features', 'ps5-playstation-5' => 'ps5', 'ps4-playstation-4' => 'ps4', 'review' => 'reviews' ),
		'e' => array( 'news' => 'dog-news', 'dog-health' => 'health-guides', 'products' => 'dog-essentials' ),
		'f' => array( 'feature' => 'features' ),
	);
	private const HUBS = array(
		'movie-news' => array( 'movies', 'news' ), 'movie-features' => array( 'movies', 'features' ),
		'movie-reviews' => array( 'movies', 'reviews' ), 'movie-guides' => array( 'movies', 'guides' ),
		'tv-news' => array( 'tv', 'news' ), 'tv-features' => array( 'tv', 'features' ),
		'tv-guides' => array( 'tv', 'guides' ), 'video-game-news' => array( 'games', 'news' ),
		'video-game-features' => array( 'games', 'features' ), 'video-game-reviews' => array( 'games', 'reviews' ),
		'video-game-guides' => array( 'games', 'guides' ),
	);
	private const EXTRA_PATHS = array(
		'a' => array(
			'trailers' => 'trailers', 'sci-fi' => 'hub/sci-fi', 'marvel-and-dc-news' => 'hub/marvel-and-dc-news',
			'netflix' => 'hub/netflix', 'apple-tv-plus' => 'hub/apple-tv-plus', 'disney-plus' => 'hub/disney-plus',
			'hulu' => 'hub/hulu', 'hbo-max' => 'hub/hbo-max', 'amazon-prime-video' => 'hub/amazon-prime-video',
			'paramount' => 'hub/paramount', 'peacock' => 'hub/peacock',
		),
		'c' => array( 'videos' => 'videos', 'features' => 'originals', 'originals' => 'originals' ),
		'e' => array( 'dog-parties' => 'dog-parties', 'flea-control' => 'flea-control', 'dog-blog' => 'dog-blog',
			'dog-rescue' => 'advocacy/dog-rescue', 'dog-names-by-breed' => 'dog-names/dog-names-by-breed' ),
	);

	/** Parent paths precede their children in the snapshot. */
	public static function definitions( string $site ): array {
		static $live, $definitions = array();
		if ( isset( $definitions[ $site ] ) ) { return $definitions[ $site ]; }
		$live ??= require dirname( MSC_FILE ) . '/data/editorial-categories.php';
		$aliases = self::ALIASES[ $site ] ?? array();
		$terms = array();
		foreach ( $live[ $site ] ?? array() as $path => $name ) {
			$slug = $aliases[ basename( $path ) ] ?? basename( $path );
			$parent = str_contains( $path, '/' ) ? basename( dirname( $path ) ) : '';
			// Preserve public CPT archives and GameRevolution's menu links.
			if ( 'f' === $site || ( 'c' === $site && in_array( $slug, array( 'games', 'film', 'tv', 'tech' ), true ) ) ) {
				$path = 'category/' . $path;
			} elseif ( 'd' === $site && 'reviews' === $slug ) {
				$path = 'category/reviews';
			}
			$terms[ $slug ] = array( $name, $path, $aliases[ $parent ] ?? $parent );
		}
		// Guides is a network-wide addition to the curated live categories.
		if ( isset( $live[ $site ] ) || 'main' === $site ) {
			$terms['guides'] ??= array( 'Guides', 'f' === $site ? 'category/guides' : 'guides', '' );
		}
		if ( 'a' === $site ) {
			foreach ( self::HUBS as $slug => $pair ) {
				$name = str_replace( 'Tv ', 'TV ', ucwords( str_replace( '-', ' ', $slug ) ) );
				$terms[ $slug ] = array( $name, 'hub/' . $slug, '' );
			}
		}
		$definitions[ $site ] = $terms;
		return $terms;
	}

	public static function categories( string $site ): array {
		if ( Publications::has( $site ) ) { return (array) get_option( 'msc_publication_categories', array() ); }
		static $paths = array();
		if ( ! isset( $paths[ $site ] ) ) {
			$paths[ $site ] = self::EXTRA_PATHS[ $site ] ?? array();
			foreach ( self::definitions( $site ) as $slug => $term ) { $paths[ $site ][ $slug ] = $term[1]; }
		}
		return $paths[ $site ];
	}

	public static function upgrade(): void {
		$site = TestSitePermalinks::site();
		if ( TestSitePermalinks::demo_network() && is_main_site() ) { $site = 'main'; }
		if ( ! $site || (int) get_option( self::OPTION ) >= self::VERSION ) { return; }
		Database::lock( 'editorial-sections-' . get_current_blog_id(), static function () use ( $site ) {
			$version = (int) get_option( self::OPTION );
			if ( $version >= self::VERSION ) { return; }
			$ids = array();
			foreach ( self::definitions( $site ) as $slug => list( $name, $path, $parent ) ) {
				// Don't recreate unrelated categories an editor may have removed since setup.
				if ( $version && 'guides' !== $slug && 'guides' !== ( self::hub( $slug )[1] ?? '' ) ) { continue; }
				$term = get_term_by( 'slug', $slug, 'category' );
				$parent_id = $parent ? ( $ids[ $parent ] ?? 0 ) : 0;
				// An explicit new slug can bypass WordPress's duplicate-name check.
				$existing = get_term_by( 'name', $name, 'category' );
				if ( $existing && ! $term && (int) $existing->parent === $parent_id ) {
					$ids[ $slug ] = $existing->term_id;
					continue;
				}
				if ( $term ) {
					$ids[ $slug ] = $term->term_id;
					// Change only known starter labels and the original flat demo hierarchy.
					$starter = array(
						'd' => array( 'ps4' => 'PS4', 'ps5' => 'PS5', 'psvr' => 'PSVR' ),
						'e' => array( 'dog-news' => 'Dog News', 'health-guides' => 'Health Guides', 'dog-training' => 'Dog Training' ),
					);
					if ( ! $term->parent && ! $term->description && ( ! $existing || $existing->term_id === $term->term_id )
						&& ( $starter[ $site ][ $slug ] ?? '' ) === $term->name ) {
						$result = wp_update_term( $term->term_id, 'category', array( 'name' => $name, 'parent' => $parent_id, 'slug' => $slug ) );
						if ( is_wp_error( $result ) ) { error_log( $result->get_error_message() ); }
					}
					continue;
				}
				$result = wp_insert_term( $name, 'category', array( 'slug' => $slug, 'parent' => $parent_id ) );
				if ( is_wp_error( $result ) ) {
					// A name already in use by an editor is not permission to replace that category.
					if ( 'term_exists' === $result->get_error_code() ) { $ids[ $slug ] = (int) $result->get_error_data(); continue; }
					error_log( $result->get_error_message() );
					return;
				}
				$ids[ $slug ] = (int) $result['term_id'];
			}
			if ( ! ArticleTypes::install( $site ) ) { return; }
			update_option( self::OPTION, self::VERSION );
			self::invalidate();
		} );
	}

	public static function menu_term( string $label ): ?\WP_Term {
		$slug = sanitize_title( $label );
		$site = TestSitePermalinks::site();
		if ( Publications::has( $site ) ) {
			$link = Publications::profiles()[ $site ]['links'][ $label ] ?? $slug;
			return get_term_by( 'slug', basename( $link ), str_starts_with( $link, 'tag/' ) ? 'post_tag' : 'category' ) ?: null;
		}
		if ( 'a' === $site && in_array( $slug, array( 'news', 'features' ), true ) ) {
			return get_term_by( 'slug', $slug, ArticleTypes::TAXONOMY ) ?: null;
		}
		if ( 'f' === $site && 'news' === $slug ) { $slug = 'reality-news'; }
		return get_term_by( 'slug', $slug, 'category' ) ?: null;
	}

	public static function hub( string $slug ): array {
		return self::HUBS[ $slug ] ?? array();
	}

	/** Show the same related destinations on the topic and its individual hubs. */
	public static function related_hubs( \WP_Term $term ): array {
		if ( 'a' !== TestSitePermalinks::site() ) { return array(); }
		$topic = self::hub( $term->slug )[0] ?? $term->slug;
		$links = array();
		foreach ( self::HUBS as $slug => list( $section, $type ) ) {
			if ( $section !== $topic ) { continue; }
			$hub = get_term_by( 'slug', $slug, 'category' );
			if ( $hub ) { $links[ ucfirst( $type ) ] = $hub; }
		}
		if ( ! $links ) { return array(); }
		return array_filter( array( 'All' => get_term_by( 'slug', $topic, 'category' ) ) + $links );
	}

	/** Resolve the editorial section once for breadcrumbs, cards and URL generation. */
	public static function primary( \WP_Post $post ): ?\WP_Term {
		$site = TestSitePermalinks::site();
		$terms = get_the_category( $post->ID );
		$primary = (int) get_post_meta( $post->ID, '_yoast_wpseo_primary_category', true );
		$by_slug = array();
		$selected = null;
		foreach ( $terms as $term ) {
			if ( 'uncategorized' === $term->slug ) { continue; }
			$by_slug[ $term->slug ] = $term;
			if ( $primary === (int) $term->term_id ) { $selected = $term; }
		}
		if ( ! $selected ) {
			// A format shouldn't displace its topic. GameRevolution uses /guides/ for article URLs.
			if ( isset( $by_slug['guides'] ) && count( $by_slug ) > 1 && 'c' !== $site && ( 'a' !== $site || 'guides' === ArticleTypes::assigned( $post->ID ) ) ) {
				unset( $by_slug['guides'] );
			}
			// A selected child should carry its parents in the trail.
			foreach ( $terms as $term ) {
				foreach ( $by_slug as $slug => $candidate ) {
					if ( (int) $candidate->term_id === (int) $term->parent ) { unset( $by_slug[ $slug ] ); }
				}
			}
			$priority = match ( $site ) {
				'a' => array_keys( self::definitions( 'a' ) ),
				'b', 'd', 'f' => array( 'recaps', 'features', 'reality-news', 'news' ),
				'e' => array( 'dog-training', 'dog-essentials' ),
				'c' => array( 'reviews', 'news', 'guides', 'originals', 'features' ),
				default => array(),
			};
			foreach ( $priority as $slug ) {
				if ( isset( $by_slug[ $slug ] ) ) { $selected = $by_slug[ $slug ]; break; }
			}
			$selected ??= reset( $by_slug ) ?: null;
		}
		if ( 'a' === $site ) {
			$topic = self::hub( $selected->slug ?? '' )[0] ?? '';
			if ( $topic ) { $selected = get_term_by( 'slug', $topic, 'category' ) ?: $selected; }
		}
		return $selected;
	}

	/** Topic hubs include typed stories as well as posts assigned directly to the original hub term. */
	public static function hub_query( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_category() || 'a' !== TestSitePermalinks::site() ) { return; }
		$term = $query->get_queried_object();
		if ( ! $term || ( 'guides' !== $term->slug && ! self::hub( $term->slug ) ) ) { return; }
		$query->set( 'cat', '' );
		$query->set( 'category_name', '' );
		$query->set( 'tax_query', self::hub_filter( $term->slug ) );
	}

	public static function hub_filter( string $slug ): array {
		// Keep the original /guides archive and its direct assignments alongside typed guides.
		if ( 'guides' === $slug ) {
			return array(
				'relation' => 'OR',
				array( 'taxonomy' => 'category', 'field' => 'slug', 'terms' => $slug ),
				array( 'taxonomy' => ArticleTypes::TAXONOMY, 'field' => 'slug', 'terms' => $slug ),
			);
		}
		list( $topic, $type ) = self::HUBS[ $slug ];
		return array(
			// Keep the requested archive as the first term for WordPress and Yoast.
			array(
				'relation' => 'OR',
				array( 'taxonomy' => 'category', 'field' => 'slug', 'terms' => $slug ),
				array( 'taxonomy' => 'category', 'field' => 'slug', 'terms' => $topic ),
			),
			array(
				'relation' => 'OR',
				array( 'taxonomy' => ArticleTypes::TAXONOMY, 'field' => 'slug', 'terms' => $type ),
				array(
					array( 'taxonomy' => 'category', 'field' => 'slug', 'terms' => $slug ),
					array( 'taxonomy' => ArticleTypes::TAXONOMY, 'operator' => 'NOT EXISTS' ),
				),
			),
		);
	}

	/** Prepend only real sections, ahead of generic page and catalog rules. */
	public static function rules( array $rules ): array {
		$site = TestSitePermalinks::site();
		$paths = self::categories( $site );
		if ( ! $paths ) { return $rules; }
		$terms = get_terms( array(
			'taxonomy' => 'category', 'slug' => array_keys( $paths ), 'fields' => 'id=>slug', 'hide_empty' => false,
		) );
		if ( is_wp_error( $terms ) ) { return $rules; }
		$sections = array();
		foreach ( $terms as $id => $slug ) {
			$path = $paths[ $slug ];
			$query = 'index.php?cat=' . (int) $id;
			$sections[ $path . '/?$' ] = $query;
			$sections[ $path . '/page/([1-9][0-9]*)/?$' ] = $query . '&paged=$matches[1]';
			$sections[ $path . '/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$' ] = $query . '&feed=$matches[1]';
		}
		return $sections + $rules;
	}

	public static function invalidate(): void {
		if ( TestSitePermalinks::site() ) { delete_option( 'msc_test_site_url_version' ); }
	}

	public static function term_link( string $url, \WP_Term $term ): string {
		$site = TestSitePermalinks::site();
		if ( ! $site ) { return $url; }
		if ( 'category' === $term->taxonomy ) {
			$path = self::categories( $site )[ $term->slug ] ?? '';
			if ( $path ) { $url = home_url( '/' . $path ); }
		} elseif ( 'musicfeeds' === $site && 'post_tag' === $term->taxonomy && ms_is_switched() ) {
			$url = home_url( '/feeds/' . $term->slug );
		} elseif ( 'c' === $site && 'msc_game_platform' === $term->taxonomy ) {
			$url = home_url( '/platform/' . ( 'pc-microsoft-windows' === $term->slug ? 'pc' : $term->slug ) );
		} elseif ( 'post_tag' !== $term->taxonomy ) {
			return $url;
		}
		return self::archive_style( $url );
	}

	public static function archive_style( string $url ): string {
		$site = TestSitePermalinks::site();
		if ( ! $site || str_contains( $url, '?' ) ) { return $url; }
		// switch_to_blog() changes home_url(), but the network root's rewrite front survives.
		if ( ms_is_switched() ) {
			$prefix = home_url( '/blog/' );
			if ( str_starts_with( $url, $prefix ) ) { $url = home_url( '/' . substr( $url, strlen( $prefix ) ) ); }
		}
		return in_array( $site, array( 'f', 'liveoutdoors', 'musicfeeds', 'momtastic' ), true ) ? trailingslashit( $url ) : untrailingslashit( $url );
	}
}
