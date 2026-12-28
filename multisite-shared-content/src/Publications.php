<?php
namespace MSC;

/** Editorial publications on the local network. Keys are also the public site paths. */
final class Publications {
	public const ORIGINAL = array(
		'a' => 'comingsoon', 'b' => 'superherohype', 'c' => 'gamerevolution',
		'd' => 'playstationlifestyle', 'e' => 'dogtime', 'f' => 'realitytea',
	);

	// Name, host, accent, masthead, headline face, description, timezone, article structure, navigation.
	private const SITES = array(
		'cafemom' => array(
			'CafeMom', 'cafemom.com', '#007a82', '#ffffff', 'Montserrat', 'Parenting, entertainment and lifestyle', 'America/New_York',
			'/%category%/%postname%', array( 'Parenting' => 'parenting', 'Entertainment' => 'entertainment', 'Celebrities' => 'entertainment-celebrities' ),
		),
		'cattime' => array(
			'CatTime', 'cattime.com', '#00746a', '#ffffff', 'Baloo', 'Cat news, breeds and care', 'America/Denver',
			'/%category%/%post_id%-%postname%', array( 'News' => 'news', 'Orange Cats' => 'tag/orange-cat', 'Domestic Shorthair' => 'tag/domestic-shorthair', 'Kittens' => 'tag/kitten' ),
		),
		'littlethings' => array(
			'LittleThings', 'littlethings.com', '#323d5c', '#ffffff', 'Nunito', 'Family, entertainment and everyday life', 'America/New_York',
			'/%category%/%postname%', array( 'Entertainment' => 'entertainment', 'Celebrities' => 'entertainment-celebrity', 'Pop Culture' => 'tag/pop-culture' ),
		),
		'liveoutdoors' => array(
			'LiveOutdoors', 'www.liveoutdoors.com', '#ad4905', '#202420', 'Oswald', 'Hunting, fishing and outdoor recreation', 'America/New_York',
			'/%category%/%post_id%-%postname%/', array( 'News' => 'news', 'Hunting' => 'hunting', 'Fishing' => 'fishing', 'Recreation' => 'recreation', 'Motorsports' => 'motorsports', 'Travel' => 'travel' ),
		),
		'mamaslatinas' => array(
			'MamásLatinas', 'mamaslatinas.com', '#883d6b', '#ffffff', 'Montserrat', 'Noticias, entretenimiento, crianza y embarazo', 'America/New_York',
			'/%category%/%postname%', array( 'Noticias y Entretenimiento' => 'news-entertainment', 'Crianza y Embarazo' => 'parenting-pregnancy', 'Famosos' => 'tag/celebrity' ),
		),
		'mandatory' => array(
			'Mandatory', 'www.mandatory.com', '#151515', '#101010', 'Lato', 'Entertainment, celebrities and culture', 'America/Los_Angeles',
			'/%category%/%post_id%-%postname%', array( 'News' => 'news', 'Celebrities' => 'celebrities', 'Movies' => 'movies', 'TV' => 'tv' ),
		),
		'momtastic' => array(
			'Momtastic', 'www.momtastic.com', '#115358', '#ffffff', 'Josefin Sans', 'Parenting and entertainment', 'America/New_York',
			'/%category%/%post_id%-%postname%/', array( 'Celebrities' => 'celebrities', 'Parenting' => 'tag/pets-and-parenting', 'Celebrity News' => 'tag/celebrity' ),
		),
		'musicfeeds' => array(
			'Music Feeds', 'musicfeeds.com.au', '#b73916', '#141414', 'Heebo', 'Australian music news, tours and reviews', 'Australia/Sydney',
			'/%category%/%postname%/', array( 'News' => 'news', 'Tours' => 'tag/tour', 'Features' => 'features', 'Gig Reviews' => 'gig', 'New Music' => 'tag/new-music' ),
		),
		'thefashionspot' => array(
			'theFashionSpot', 'www.thefashionspot.com', '#2b2b2b', '#ffffff', 'Playfair Display', 'Fashion, beauty and celebrity style', 'America/Los_Angeles',
			'/%category%/%post_id%-%postname%', array( 'Fashion News' => 'fashion-news', 'Forum Buzz' => 'forum-buzz', 'Lifestyle' => 'tag/lifestyle' ),
		),
		'wrestlezone' => array(
			'WrestleZone', 'www.wrestlezone.com', '#bd1421', '#151515', 'Noto Sans', 'Professional wrestling news and results', 'America/New_York',
			'/%category%/%post_id%-%postname%', array( 'News' => 'news', 'WWE' => 'tag/wwe', 'AEW' => 'tag/aew', 'TNA' => 'tag/tna' ),
		),
	);

	public static function has( string $key ): bool { return isset( self::SITES[ $key ] ); }

	public static function profiles(): array {
		static $profiles = array();
		if ( $profiles ) { return $profiles; }
		foreach ( self::SITES as $key => $data ) {
			list( $name, $host, $color, $header, $font, $tagline, $timezone, $structure, $links ) = $data;
			$profiles[ $key ] = compact( 'name', 'color', 'header', 'font', 'tagline', 'timezone', 'structure', 'links' ) + array(
				'label' => $name, 'source' => 'https://' . $host . '/', 'ink' => '#ffffff', 'highlight' => $color,
				'body_font' => 'Open Sans', 'types' => in_array( $key, BabyNames::SITES, true ) ? array( BabyNames::TYPE ) : array(), 'policy' => 'all', 'nav' => array_keys( $links ),
				'sections' => 'mamaslatinas' === $key ? array( 'Lo más destacado', 'Selección editorial', 'Lo último' ) : array( 'Top Stories', 'Featured', 'Latest Stories' ),
			);
		}
		return $profiles;
	}

	/** Select the same section for local posts and imported multi-category articles. */
	public static function path( string $key, \WP_Post $post, string $slug ): string {
		$term = TestSiteSections::primary( $post ) ?: get_term( (int) get_option( 'default_category' ), 'category' );
		if ( ! $term || is_wp_error( $term ) ) { return ''; }
		// Some publications use the parent section in the article URL. The category
		// archive base itself (e.g. /category/parenting) never belongs in that URL.
		$section = TestSiteSections::categories( $key )[ $term->slug ] ?? $term->slug;
		if ( str_starts_with( $section, 'category/' ) ) { $section = $term->slug; }
		return strtr( self::profiles()[ $key ]['structure'], array(
			'%category%' => $section, '%post_id%' => (string) $post->ID, '%postname%' => $slug,
		) );
	}

	public static function byline( \WP_Post $post ): string {
		return metadata_exists( 'post', $post->ID, '_msc_original_byline' )
			? get_post_meta( $post->ID, '_msc_original_byline', true ) : get_the_author_meta( 'display_name', $post->post_author );
	}

	public static function redirect_old_path(): void {
		if ( 'local' !== wp_get_environment_type() || ! is_main_site() || wp_doing_cron()
			|| ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true )
			|| ! preg_match( '~^/site-([a-f])(?=/|[?]|$)(.*)$~D', wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), $matches ) ) { return; }
		$path = '/' . self::ORIGINAL[ $matches[1] ];
		$site = get_site_by_path( get_network()->domain, $path . '/' );
		if ( $site && $site->path === $path . '/' && get_blog_option( $site->blog_id, 'msc_site_identity' ) === $matches[1] ) {
			wp_safe_redirect( network_home_url( $path . ( $matches[2] ?: '/' ) ), 301 );
			exit;
		}
	}

	public static function boot(): void {
		add_action( 'init', array( self::class, 'redirect_old_path' ), 1 );
		// Preserve attribution without making a network account for each outside author.
		add_filter( 'the_author', static function ( $name ) {
			$post = get_post();
			return $post && self::has( TestSitePermalinks::site() ) && metadata_exists( 'post', $post->ID, '_msc_original_byline' )
				? get_post_meta( $post->ID, '_msc_original_byline', true ) : $name;
		} );
		add_filter( 'manage_post_posts_columns', static function ( $columns ) {
			if ( self::has( TestSitePermalinks::site() ) ) { $columns['msc_original_byline'] = 'Original byline'; }
			return $columns;
		} );
		add_action( 'manage_post_posts_custom_column', static function ( $column, $id ) {
			if ( 'msc_original_byline' === $column ) { echo esc_html( get_post_meta( $id, '_msc_original_byline', true ) ); }
		}, 10, 2 );
		add_action( 'add_meta_boxes_post', static function ( $post ) {
			if ( ! self::has( TestSitePermalinks::site() ) || ! get_post_meta( $post->ID, '_msc_original_url', true ) ) { return; }
			add_meta_box( 'msc-original-publication', 'Original publication', static function ( $entry ) {
				echo '<p>' . esc_html( self::byline( $entry ) ) . '</p><a href="' . esc_url( get_post_meta( $entry->ID, '_msc_original_url', true ) ) . '">Original article</a>';
			}, 'post', 'side' );
		} );
	}
}
