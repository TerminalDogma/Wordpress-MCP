<?php
namespace MSC;

/** Per-brand public routes for the local presentation network. */
final class TestSitePermalinks {
	private const ROUTES_VERSION = 1;
	private const ID_SECTIONS = array(
		'a' => '(?:movies|tv|games|guides)/(?:news|features|reviews|trailers)',
		'b' => 'movies|tv|comics|video-games|features|news',
		'c' => 'news|guides|features|review',
		'e' => 'news|products|dog-health(?:/general|/dog-food-dog-nutrition)?|reference/dog-training',
	);
	private const ID_QUERY = 'post_type[]=post&post_type[]=msc_review&p=$matches[1]';

	private static function site(): string {
		if ( ! is_multisite() || ! in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true ) ) { return ''; }
		return NetworkSites::key( get_site()->path ?? '' );
	}

	public static function boot(): void {
		add_action( 'init', array( self::class, 'ensure_pretty_links' ), 7 );
		add_action( 'init', array( self::class, 'register' ), 15 );
		add_action( 'init', array( self::class, 'flush' ), 26 );
		add_filter( 'post_link', array( self::class, 'post_link' ), 20, 3 );
		add_filter( 'post_type_link', array( self::class, 'type_link' ), 20, 4 );
		add_filter( 'post_type_archive_link', array( self::class, 'archive_link' ), 20, 2 );
		add_filter( 'redirect_canonical', array( self::class, 'redirect' ), 20, 2 );
		add_action( 'template_redirect', array( self::class, 'redirect_legacy' ), 11 );
		add_filter( 'wpseo_canonical', array( self::class, 'yoast_url' ), 10, 2 );
		add_filter( 'wpseo_opengraph_url', array( self::class, 'yoast_url' ), 10, 2 );
	}

	public static function ensure_pretty_links(): void {
		if ( self::site() && ! get_option( 'permalink_structure' ) ) {
			$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
		}
	}

	public static function register(): void {
		$site = self::site();
		if ( isset( self::ID_SECTIONS[ $site ] ) ) {
			self::single_routes( '(?:' . self::ID_SECTIONS[ $site ] . ')/([1-9][0-9]*)-[^/]+', self::ID_QUERY );
		}
		if ( in_array( $site, array( 'd', 'f' ), true ) ) {
			self::single_routes( '[0-9]{4}/[0-9]{2}/[0-9]{2}/([^/]+)', 'post_type=post&name=$matches[1]' );
		}
		if ( 'd' === $site ) {
			self::single_routes( 'review/([1-9][0-9]*)-[^/]+', self::ID_QUERY );
		}
		if ( in_array( $site, array( 'c', 'd' ), true ) && Reviews::enabled() ) {
			add_rewrite_rule( 'review/?$', 'index.php?post_type=msc_review', 'top' );
			add_rewrite_rule( 'review/page/([1-9][0-9]*)/?$', 'index.php?post_type=msc_review&paged=$matches[1]', 'top' );
		}
		if ( 'c' === $site && post_type_exists( 'msc_game' ) ) {
			self::single_routes( 'game/([^/]+)', 'msc_game=$matches[1]' );
		}
	}

	private static function single_routes( string $pattern, string $query ): void {
		foreach ( array(
			'/?$' => '',
			'/([0-9]+)/?$' => '&page=$matches[2]',
			'/comment-page-([0-9]+)/?$' => '&cpage=$matches[2]',
			'/embed/?$' => '&embed=true',
			'/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$' => '&feed=$matches[2]',
		) as $suffix => $extra ) {
			add_rewrite_rule( $pattern . $suffix, 'index.php?' . $query . $extra, 'top' );
		}
	}

	public static function flush(): void {
		if ( ! self::site() || self::ROUTES_VERSION === (int) get_option( 'msc_test_site_url_version' ) ) { return; }
		flush_rewrite_rules( false );
		update_option( 'msc_test_site_url_version', self::ROUTES_VERSION, false );
	}

	private static function category_slugs( \WP_Post $post ): array {
		$categories = get_the_category( $post->ID );
		$primary = (int) get_post_meta( $post->ID, '_yoast_wpseo_primary_category', true );
		foreach ( $categories as $category ) {
			if ( $primary === (int) $category->term_id ) {
				$categories = array( $category );
				break;
			}
		}
		$slugs = wp_list_pluck( $categories, 'slug' );
		foreach ( $categories as $category ) {
			foreach ( get_ancestors( $category->term_id, 'category', 'taxonomy' ) as $id ) {
				$parent = get_term( $id, 'category' );
				if ( $parent instanceof \WP_Term ) { $slugs[] = $parent->slug; }
			}
		}
		return array_unique( $slugs );
	}

	private static function section( string $site, \WP_Post $post ): string {
		$categories = self::category_slugs( $post );
		$slugs = implode( ' ', $categories );
		$matches = static fn( string $terms ): bool => 1 === preg_match( '/(?:^|[- ])(?:' . $terms . ')(?:[- ]|$)/', $slugs );
		if ( 'a' === $site ) {
			$topic = match ( true ) {
				$matches( 'guides?' ) => 'guides',
				$matches( 'games?|gaming' ) => 'games',
				$matches( 'tv|television|streaming' ) => 'tv',
				default => 'movies',
			};
			$format = match ( true ) {
				$matches( 'trailers?|teasers?' ) => 'trailers',
				$matches( 'reviews?' ) => 'reviews',
				$matches( 'features?|interviews?|first-look|recaps?' ) => 'features',
				default => 'news',
			};
			return $topic . '/' . $format;
		}
		if ( 'b' === $site ) {
			return match ( true ) {
				$matches( 'comics?' ) => 'comics',
				$matches( 'games?|gaming' ) => 'video-games',
				$matches( 'tv|television|streaming' ) => 'tv',
				$matches( 'movies?|films?|trailers?' ) => 'movies',
				$matches( 'features?|interviews?' ) => 'features',
				default => 'news',
			};
		}
		if ( 'e' === $site ) {
			return match ( true ) {
				in_array( 'dog-food-dog-nutrition', $categories, true ) => 'dog-health/dog-food-dog-nutrition',
				in_array( 'dog-health', $categories, true ) && in_array( 'general', $categories, true ) => 'dog-health/general',
				$matches( 'health|wellness' ) => 'dog-health',
				$matches( 'training' ) => 'reference/dog-training',
				$matches( 'products?|gear|essentials' ) => 'products',
				default => 'news',
			};
		}
		return match ( true ) {
			$matches( 'guides?|walkthroughs?' ) => 'guides',
			$matches( 'reviews?' ) => 'review',
			$matches( 'features?|originals?' ) => 'features',
			default => 'news',
		};
	}

	/** Build URLs from the current blog so switch_to_blog() uses the destination site's format. */
	private static function path( string $site, \WP_Post $post, string $slug ): string {
		switch ( $post->post_type ) {
			case 'post':
				if ( isset( self::ID_SECTIONS[ $site ] ) ) {
					return '/' . self::section( $site, $post ) . '/' . $post->ID . '-' . $slug;
				}
				if ( in_array( $site, array( 'd', 'f' ), true ) ) {
					$day = get_post_datetime( $post );
					return $day ? '/' . $day->format( 'Y/m/d' ) . '/' . $slug . ( 'f' === $site ? '/' : '' ) : '';
				}
				break;
			case 'msc_review':
				if ( in_array( $site, array( 'c', 'd' ), true ) ) { return '/review/' . $post->ID . '-' . $slug; }
				if ( 'a' === $site ) {
					$subject = Reviews::item( $post->ID );
					$topic = match ( $subject['type'] ?? '' ) {
						'msc_show', 'msc_episode' => 'tv',
						'msc_game', 'msc_console' => 'games',
						default => 'movies',
					};
					return '/' . $topic . '/reviews/' . $post->ID . '-' . $slug;
				}
				break;
			case 'msc_game':
				if ( 'c' === $site ) { return '/game/' . $slug; }
				break;
			case DogBreeds::TYPE:
				if ( 'e' === $site ) { return '/dog-breeds/' . $slug; }
				break;
		}
		return '';
	}

	public static function post_link( string $url, \WP_Post $post, bool $leavename ): string {
		return self::type_link( $url, $post, $leavename, false );
	}

	public static function type_link( string $url, \WP_Post $post, bool $leavename, bool $sample ): string {
		if ( wp_force_plain_post_permalink( $post, $sample ) ) { return $url; }
		$slug = $leavename ? ( 'post' === $post->post_type ? '%postname%' : '%' . $post->post_type . '%' ) : $post->post_name;
		$site = self::site();
		$path = $site && $slug ? self::path( $site, $post, $slug ) : '';
		return $path ? home_url( $path ) : $url;
	}

	public static function archive_link( string $url, string $type ): string {
		$site = self::site();
		if ( 'msc_review' === $type && in_array( $site, array( 'c', 'd' ), true ) ) { return home_url( '/review' ); }
		if ( DogBreeds::TYPE === $type && 'e' === $site ) { return home_url( '/dog-breeds' ); }
		return $url;
	}

	/** Refresh Yoast's default URL when an existing indexable still holds its old permalink. */
	public static function yoast_url( $url, $presentation ) {
		$model = $presentation->model ?? null;
		$site = self::site();
		if ( ! $site || ! $url || 'post' !== ( $model->object_type ?? '' ) ||
			$model->permalink !== $url || ! empty( $model->canonical ) ) { return $url; }
		$post = get_post( (int) $model->object_id );
		if ( ! $post || wp_force_plain_post_permalink( $post ) ) { return $url; }

		$path = self::path( $site, $post, $post->post_name );
		return $path ? home_url( $path ) : $url;
	}

	/** WordPress skips its canonical filter when a legacy permalink already matches its own rules. */
	public static function redirect_legacy(): void {
		if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) || is_404() ) { return; }
		$request = wp_unslash( $_SERVER['REQUEST_URI'] ?? '' );
		$path = wp_parse_url( $request, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) { return; }
		$target = self::redirect( false, $request );
		if ( $target && $path !== wp_parse_url( $target, PHP_URL_PATH ) &&
			wp_safe_redirect( $target, 301, 'MSC Test Site Permalinks' ) ) { exit; }
	}

	public static function redirect( $redirect, string $requested ) {
		$site = self::site();
		if ( ! $site || is_feed() || is_preview() || is_embed() || get_query_var( 'page' ) > 1 || get_query_var( 'cpage' ) ) { return $redirect; }
		$canonical = '';
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post && ! wp_force_plain_post_permalink( $post ) ) {
				$path = self::path( $site, $post, $post->post_name );
				if ( $path ) { $canonical = home_url( $path ); }
			}
		} elseif ( ! is_paged() && is_post_type_archive( array( 'msc_review', DogBreeds::TYPE ) ) ) {
			$type = get_queried_object()->name ?? '';
			$canonical = self::archive_link( '', $type );
		}
		if ( ! $canonical ) { return $redirect; }

		$query = wp_parse_url( $redirect ?: $requested, PHP_URL_QUERY );
		if ( ! is_string( $query ) || '' === $query ) { return $canonical; }
		return remove_query_arg( array( 'p', 'name', 'post_type' ), $canonical . '?' . $query );
	}
}
