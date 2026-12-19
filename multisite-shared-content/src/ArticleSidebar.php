<?php
namespace MSC;

/** A site-local, ordered list of modules. Script fields belong exclusively to Ads. */
final class ArticleSidebar {
	public const PAGE = 'msc-article-sidebar';
	private const OPTION = 'msc_article_sidebar';
	private const LIMIT = 12;

	public static function boot(): void {
		add_action( 'admin_post_msc_save_article_sidebar', array( self::class, 'save' ) );
	}

	public static function menu( string $parent ): void {
		$hook = add_submenu_page( $parent, 'Article Sidebar', 'Article Sidebar', 'edit_others_posts', self::PAGE, array( self::class, 'screen' ) );
		add_action( 'admin_enqueue_scripts', static function ( string $current ) use ( $hook ): void {
			if ( $hook !== $current ) { return; }
			$file = 'assets/article-sidebar';
			wp_enqueue_script( self::PAGE, plugins_url( $file . '.js', MSC_FILE ), array( 'jquery-ui-sortable' ), filemtime( dirname( MSC_FILE ) . '/' . $file . '.js' ), true );
			wp_enqueue_style( self::PAGE, plugins_url( $file . '.css', MSC_FILE ), array(), filemtime( dirname( MSC_FILE ) . '/' . $file . '.css' ) );
		} );
	}

	private static function choices(): array {
		$identity = get_option( 'msc_site_identity', '' );
		$choices = array( 'latest' => 'Latest News', 'related' => 'Related Stories', 'category' => 'Category Feed' );
		if ( 'a' === $identity ) { $choices['movies'] = 'Movie News'; }
		if ( HomepageLayout::supported( $identity ) ) {
			$choices['featured'] = 'Featured Posts';
			foreach ( HomepageModules::available( $identity ) as $key => $module ) {
				if ( ! TopicSpotlight::is_key( $key ) ) { $choices[ $key ] = $module['title']; }
			}
		}
		return $choices + array( 'rail_a' => 'Right rail A', 'rail_b' => 'Right rail B' );
	}

	private static function defaults(): array {
		return array(
			array( 'type' => 'rail_a' ),
			array( 'type' => 'a' === get_option( 'msc_site_identity' ) ? 'movies' : 'latest', 'heading' => '', 'limit' => 6, 'style' => 'cards' ),
			array( 'type' => 'rail_b' ),
		);
	}

	public static function modules(): array {
		return get_option( self::OPTION, self::defaults() );
	}

	private static function token(): string {
		return hash( 'sha256', wp_json_encode( self::modules() ) );
	}

	private static function validate( $input ): ?array {
		if ( ! is_array( $input ) || ! array_is_list( $input ) || count( $input ) > self::LIMIT ) { return null; }
		$choices = self::choices();
		$modules = array();
		foreach ( $input as $row ) {
			$type = $row['type'] ?? null;
			if ( ! is_string( $type ) || ! isset( $choices[ $type ] ) ) { return null; }
			$module = array( 'type' => $type );
			if ( str_starts_with( $type, 'rail_' ) ) {
				if ( in_array( $type, array_column( $modules, 'type' ), true ) ) { return null; }
			} else {
				if ( ! is_string( $row['heading'] ?? null ) || ! in_array( $row['style'] ?? '', array( 'cards', 'headlines' ), true )
					|| ! in_array( $row['limit'] ?? null, range( 1, 6 ), true ) ) { return null; }
				$module['heading'] = sanitize_text_field( $row['heading'] );
				$module['style'] = $row['style'];
				$module['limit'] = $row['limit'];
				if ( 'category' === $type ) {
					if ( ! is_int( $row['category'] ?? null ) || $row['category'] < 1 || ! term_exists( $row['category'], 'category' ) ) { return null; }
					$module['category'] = $row['category'];
				}
			}
			$modules[] = $module;
		}
		return $modules;
	}

	public static function save(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) { wp_die( 'Access denied.', 403 ); }
		check_admin_referer( self::OPTION );
		$json = wp_unslash( $_POST['modules'] ?? '' );
		$modules = is_string( $json ) && str_starts_with( ltrim( $json ), '[' ) ? self::validate( json_decode( $json, true ) ) : null;
		if ( null === $modules ) { wp_die( 'Check your sidebar modules and categories.', 400, array( 'back_link' => true ) ); }
		$status = Database::lock( self::OPTION . get_current_blog_id(), static function () use ( $modules ): string {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			if ( self::token() !== ( $_POST['version'] ?? '' ) ) { return 'changed'; }
			if ( ! update_option( self::OPTION, $modules, false ) && get_option( self::OPTION ) !== $modules ) { return 'error'; }
			return 'saved';
		} );
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'sidebar' => $status ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function screen(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) { wp_die( 'Access denied.', 403 ); }
		require dirname( MSC_FILE ) . '/views/article-sidebar.php';
	}

	public static function sections(): array {
		return SidebarContent::sections( self::modules(), self::choices() );
	}

	public static function render(): void {
		echo '<aside class="cs-news-rail msc-article-sidebar" aria-label="Article sidebar">';
		foreach ( self::sections() as $section ) {
			if ( isset( $section['ad'] ) ) { AdPlacements::render( $section['ad'] ); }
			else { SidebarContent::render( $section ); }
		}
		echo '</aside>';
	}
}
