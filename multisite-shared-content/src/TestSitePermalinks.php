<?php
namespace MSC;

/** Per-brand public routes for the local presentation network. */
final class TestSitePermalinks {
	private const ROUTES_VERSION = 5;
	private const CATALOGS = array(
		'msc_movie' => 'movie', 'msc_show' => 'show', 'msc_episode' => 'episode', 'msc_person' => 'person',
		'msc_franchise' => 'franchise', 'msc_timeline' => 'timeline', 'msc_studio' => 'production-company',
		'msc_distributor' => 'distributor', 'msc_streaming' => 'streaming-service', 'msc_tv_network' => 'tv-network',
		'msc_comic' => 'comic', 'msc_comic_issue' => 'comic-issue', 'msc_comic_arc' => 'comic-arc',
		'msc_game' => 'game', 'msc_developer' => 'game-developer', 'msc_publisher' => 'game-publisher',
		'msc_console' => 'game-platform',
	);
	private const ID_SECTIONS = array(
		'a' => 'guides|(?:movies|tv|games|guides|anime|toys|horror|books|comics|family|documentaries|music|sports|wrestling)/(?:news|features|reviews|guides|trailers)',
		'b' => 'movies|tv|comics|video-games|features|news|geek-culture|cosplay|guides',
		'c' => 'news|guides|features|originals|review|games|film|tv|tech|videos',
		'e' => 'dog-health/general',
	);
	private const ID_QUERY = 'post_type[]=post&post_type[]=msc_review&p=$matches[1]';

	public static function demo_network(): bool {
		return is_multisite() && in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true );
	}

	public static function site(): string {
		if ( ! self::demo_network() ) { return ''; }
		return NetworkSites::key( get_site()->path ?? '' );
	}

	/** Keep the existing live directories on GameRevolution, DogTime and Reality Tea. */
	private static function catalogs( string $site ): array {
		return match ( $site ) {
			'a', 'b', 'd' => self::CATALOGS,
			'f' => array( 'msc_episode' => 'episode' ),
			default => array(),
		};
	}

	public static function boot(): void {
		Publications::boot();
		add_action( 'init', array( ArticleTypes::class, 'register' ), 12 );
		add_action( 'wp_loaded', array( TestSiteSections::class, 'upgrade' ), 21 );
		add_action( 'added_post_meta', array( DemoSections::class, 'seeded' ), 10, 3 );
		add_action( 'wp_loaded', array( DemoSections::class, 'upgrade' ), 23 );
		add_action( 'init', array( self::class, 'ensure_pretty_links' ), 7 );
		add_action( 'init', array( self::class, 'register' ), 15 );
		add_action( 'wp_loaded', array( self::class, 'flush' ), 26 );
		add_filter( 'rewrite_rules_array', array( TestSiteSections::class, 'rules' ) );
		foreach ( array( 'created_category', 'edited_category', 'delete_category' ) as $hook ) {
			add_action( $hook, array( TestSiteSections::class, 'invalidate' ) );
		}
		add_filter( 'term_link', array( TestSiteSections::class, 'term_link' ), 20, 2 );
		add_filter( 'author_link', array( TestSiteSections::class, 'archive_style' ), 20 );
		add_filter( 'get_pagenum_link', array( self::class, 'pagination' ), 20 );
		add_filter( 'paginate_links', array( self::class, 'pagination' ), 20 );
		add_filter( 'post_link', array( self::class, 'post_link' ), 20, 3 );
		add_filter( 'post_type_link', array( self::class, 'type_link' ), 20, 4 );
		add_filter( 'post_type_archive_link', array( self::class, 'archive_link' ), 20, 2 );
		add_filter( 'request', array( self::class, 'legacy_catalog' ) );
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
			$sections = self::ID_SECTIONS[ $site ];
			if ( 'e' === $site ) { $sections .= '|' . implode( '|', TestSiteSections::categories( $site ) ); }
			self::single_routes( '(?:' . $sections . ')/([1-9][0-9]*)-[^/]+', self::ID_QUERY );
		}
		if ( in_array( $site, array( 'd', 'f' ), true ) ) {
			self::single_routes( '[0-9]{4}/[0-9]{2}/[0-9]{2}/([^/]+)', 'post_type=post&name=$matches[1]' );
		}
		if ( 'd' === $site ) {
			self::single_routes( 'review/([1-9][0-9]*)-[^/]+', self::ID_QUERY );
		}
		if ( 'c' === $site && post_type_exists( 'msc_game' ) ) {
			self::single_routes( 'game/([^/]+)', 'msc_game=$matches[1]' );
			self::archive_routes( 'platform/pc', 'msc_game_platform=pc-microsoft-windows' );
			self::archive_routes( 'platform/([^/]+)', 'msc_game_platform=$matches[1]', 2 );
		}
		if ( 'f' === $site ) {
			foreach ( array( 'msc_show' => 'show', 'msc_person' => 'person' ) as $type => $path ) {
				if ( post_type_exists( $type ) ) { self::single_routes( $path . '/([^/]+)', $type . '=$matches[1]' ); }
			}
		}
		if ( in_array( $site, array( 'c', 'd' ), true ) && Reviews::enabled() ) {
			self::archive_routes( 'review', 'post_type=msc_review' );
		}
		foreach ( self::catalogs( $site ) as $type => $slug ) {
			if ( ! post_type_exists( $type ) ) { continue; }
			$path = 'catalog/' . $slug;
			self::archive_routes( $path, 'post_type=' . $type );
			self::single_routes( $path . '/([^/]+)', $type . '=$matches[1]' );
		}
	}

	private static function archive_routes( string $pattern, string $query, int $capture = 1 ): void {
		$value = '$matches[' . $capture . ']';
		add_rewrite_rule( $pattern . '/?$', 'index.php?' . $query, 'top' );
		add_rewrite_rule( $pattern . '/page/([1-9][0-9]*)/?$', 'index.php?' . $query . '&paged=' . $value, 'top' );
		add_rewrite_rule( $pattern . '/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$', 'index.php?' . $query . '&feed=' . $value, 'top' );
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
		// Read the version from the same snapshot as WordPress's autoloaded rewrite rules.
		// A parallel request may already have upgraded the database after this one booted.
		if ( ! self::site() || self::ROUTES_VERSION === (int) ( wp_load_alloptions()['msc_test_site_url_version'] ?? 0 ) ) { return; }
		flush_rewrite_rules( false );
		update_option( 'msc_test_site_url_version', self::ROUTES_VERSION, true );
		// If another request won the identical write, update_option() did not refresh our cache.
		if ( get_option( 'rewrite_rules' ) !== $GLOBALS['wp_rewrite']->rules ) {
			wp_cache_delete( 'alloptions', 'options' );
		}
	}

	private static function category_slugs( \WP_Post $post ): array {
		$category = TestSiteSections::primary( $post );
		if ( ! $category ) { return array(); }
		$slugs = array( $category->slug );
		foreach ( get_ancestors( $category->term_id, 'category', 'taxonomy' ) as $id ) {
			$parent = get_term( $id, 'category' );
			if ( $parent instanceof \WP_Term ) { $slugs[] = $parent->slug; }
		}
		return array_unique( $slugs );
	}

	private static function section( string $site, \WP_Post $post ): string {
		$categories = self::category_slugs( $post );
		$slugs = implode( ' ', $categories );
		$matches = static fn( string $terms ): bool => 1 === preg_match( '/(?:^|[- ])(?:' . $terms . ')(?:[- ]|$)/', $slugs );
		if ( 'a' === $site ) {
			$topics = array_intersect( $categories, array( 'anime', 'toys', 'horror', 'books', 'comics', 'family', 'documentaries', 'music', 'sports', 'wrestling' ) );
			$topic = match ( true ) {
				$matches( 'guides?' ) => 'guides',
				(bool) $topics => reset( $topics ),
				$matches( 'games?|gaming' ) => 'games',
				$matches( 'tv|television|streaming' ) => 'tv',
				default => 'movies',
			};
			$format = ArticleTypes::assigned( $post->ID ) ?: ArticleTypes::infer_post( $post->ID );
			if ( 'guides' === $topic && 'guides' === $format ) { return 'guides'; }
			return $topic . '/' . $format;
		}
		if ( 'b' === $site ) {
			return match ( true ) {
				$matches( 'guides?' ) => 'guides',
				$matches( 'geek-culture' ) => 'geek-culture',
				$matches( 'cosplay' ) => 'cosplay',
				$matches( 'comics?' ) => 'comics',
				$matches( 'games?|gaming' ) => 'video-games',
				$matches( 'tv|television|streaming' ) => 'tv',
				$matches( 'movies?|films?|trailers?' ) => 'movies',
				$matches( 'features?|interviews?' ) => 'features',
				default => 'news',
			};
		}
		if ( 'e' === $site ) {
			$paths = TestSiteSections::categories( $site );
			if ( in_array( 'general', $categories, true ) && array_intersect( $categories, array( 'dog-health', 'health-guides' ) ) ) {
				return 'dog-health/general';
			}
			foreach ( $categories as $slug ) {
				if ( isset( $paths[ $slug ] ) ) { return $paths[ $slug ]; }
			}
			return match ( true ) {
				$matches( 'health|wellness' ) => 'dog-health',
				$matches( 'training' ) => 'reference/dog-training',
				$matches( 'products?|gear|essentials' ) => 'products',
				default => 'news',
			};
		}
		return match ( true ) {
			$matches( 'guides?|walkthroughs?' ) => 'guides',
			$matches( 'reviews?' ) => 'review',
			$matches( 'features?|originals?' ) => 'originals',
			$matches( 'games?|gaming' ) => 'games',
			$matches( 'film' ) => 'film',
			$matches( 'tv' ) => 'tv',
			$matches( 'tech' ) => 'tech',
			$matches( 'videos?' ) => 'videos',
			default => 'news',
		};
	}

	/** Build URLs from the current blog so switch_to_blog() uses the destination site's format. */
	private static function path( string $site, \WP_Post $post, string $slug ): string {
		$catalog = self::catalogs( $site )[ $post->post_type ] ?? '';
		if ( $catalog ) { return '/catalog/' . $catalog . '/' . $slug; }
		switch ( $post->post_type ) {
			case 'post':
				if ( Publications::has( $site ) ) { return Publications::path( $site, $post, $slug ); }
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
			case 'msc_person':
			case 'msc_show':
				if ( 'f' === $site ) { return ( 'msc_show' === $post->post_type ? '/show/' : '/person/' ) . $slug . '/'; }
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
		$catalog = self::catalogs( $site )[ $type ] ?? '';
		if ( $catalog ) { return home_url( '/catalog/' . $catalog ); }
		if ( 'msc_game' === $type && 'c' === $site ) { return home_url( '/games' ); }
		if ( 'msc_review' === $type && in_array( $site, array( 'c', 'd' ), true ) ) { return home_url( '/review' ); }
		if ( DogBreeds::TYPE === $type && 'e' === $site ) { return home_url( '/dog-breeds' ); }
		return $url;
	}

	/** Resolve filtered bookmarks before a short editorial archive can 404 on page two. */
	public static function legacy_catalog( array $query ): array {
		$filters = array( 'catalog_q', 'catalog_facet', 'catalog_year', 'catalog_sort', 'catalog_platform' );
		if ( ! isset( $query['cat'] ) || ! array_intersect( array_keys( $_GET ), $filters ) ) { return $query; }
		$request = $GLOBALS['wp']->request ?? '';
		if ( ! preg_match( '~^(movies|comics)(?:/page/[1-9][0-9]*)?$~D', $request, $match ) ) { return $query; }
		$type = 'movies' === $match[1] ? 'msc_movie' : 'msc_comic';
		if ( ! isset( self::catalogs( self::site() )[ $type ] ) || ! post_type_exists( $type ) ) { return $query; }
		unset( $query['cat'] );
		$query['post_type'] = $type;
		return $query;
	}

	private static function current_archive(): string {
		if ( is_category() || is_tag() || ( 'c' === self::site() && is_tax( 'msc_game_platform' ) ) ) {
			$term = get_queried_object();
			$url = $term instanceof \WP_Term ? get_term_link( $term ) : '';
			return is_string( $url ) ? $url : '';
		}
		if ( is_author() ) { return get_author_posts_url( get_queried_object_id() ); }
		if ( is_post_type_archive() ) { return self::archive_link( '', get_queried_object()->name ?? '' ); }
		return '';
	}

	public static function pagination( string $url ): string {
		if ( ! self::site() || ! is_archive() || is_admin() ) { return $url; }
		$archive = self::current_archive();
		if ( ! $archive ) { return $url; }
		$parts = explode( '?', $url, 2 );
		$path = str_ends_with( $archive, '/' ) ? trailingslashit( $parts[0] ) : untrailingslashit( $parts[0] );
		return $path . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
	}

	private static function paged_archive(): string {
		$archive = self::current_archive();
		$page = (int) get_query_var( 'paged' );
		if ( ! $archive || $page < 2 ) { return $archive; }
		return trailingslashit( $archive ) . 'page/' . $page . ( str_ends_with( $archive, '/' ) ? '/' : '' );
	}

	/** Refresh Yoast's default URL when an existing indexable still holds its old permalink. */
	public static function yoast_url( $url, $presentation ) {
		$model = $presentation->model ?? null;
		$site = self::site();
		if ( ! $site || ! $url || ! empty( $model->canonical ) ) { return $url; }
		if ( is_archive() && in_array( $model->object_type ?? '', array( 'term', 'user', 'post-type-archive' ), true ) ) {
			return self::paged_archive() ?: $url;
		}
		if ( 'post' !== ( $model->object_type ?? '' ) || $model->permalink !== $url ) { return $url; }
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
		} elseif ( is_archive() && ! is_search() ) {
			$canonical = self::paged_archive();
		}
		if ( ! $canonical ) { return $redirect; }

		$query = wp_parse_url( $redirect ?: $requested, PHP_URL_QUERY );
		if ( ! is_string( $query ) || '' === $query ) { return $canonical; }
		return remove_query_arg( array( 'p', 'name', 'post_type', 'cat', 'category_name', 'tag', 'author', 'author_name', 'paged', 'msc_game_platform' ), $canonical . '?' . $query );
	}
}
