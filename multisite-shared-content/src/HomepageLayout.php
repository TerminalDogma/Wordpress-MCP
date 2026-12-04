<?php
namespace MSC;

/** Editorial control for the shared theme's site-local homepages. */
final class HomepageLayout {
	public const OPTION = 'msc_homepage_layout';
	private const PAGE = 'msc-homepage-layout';

	public static function defaults( string $identity ): array {
		return 'f' === $identity ? array( 'trending', 'weekly', 'featured', 'tea', 'latest' )
			: array( 'trending', 'releases', 'featured', 'weekly', 'network', 'latest' );
	}

	/** Normalize the saved settings against the sections and stories available to this site. */
	public static function settings( string $identity, ?array $stored = null ): array {
		$defaults = self::defaults( $identity );
		$stored ??= (array) get_option( self::OPTION, array() );
		$order = array();
		$topics = 0;
		foreach ( array_slice( (array) ( $stored['order'] ?? array() ), 0, 16 ) as $section ) {
			if ( ! is_string( $section ) || in_array( $section, $order, true ) ) { continue; }
			if ( in_array( $section, $defaults, true ) ) { $order[] = $section; continue; }
			if ( $topics >= 4 || ! EditorialCoverage::enabled( $identity ) || ! preg_match( '/^coverage:([1-9]\d*)$/D', $section, $match ) ) { continue; }
			if ( EditorialCoverage::TYPE !== get_post_type( (int) $match[1] ) ) { continue; }
			$order[] = $section;
			++$topics;
		}
		$spotlight = $stored['spotlight'] ?? 0;
		$spotlight = 'f' === $identity && is_scalar( $spotlight ) && ctype_digit( (string) $spotlight ) ? (int) $spotlight : 0;
		return array(
			'order' => array_values( array_unique( array_merge( $order, $defaults ) ) ),
			'hidden' => array_values( array_filter( $defaults, static fn( string $name ): bool => in_array( $name, (array) ( $stored['hidden'] ?? array() ), true ) ) ),
			'spotlight' => $spotlight && EditorialCoverage::TYPE === get_post_type( $spotlight ) ? $spotlight : 0,
		);
	}

	public static function rows( string $identity, bool $preview = false ): array {
		if ( $preview ) { return self::defaults( $identity ); }
		$settings = self::settings( $identity );
		return array_values( array_diff( $settings['order'], $settings['hidden'] ) );
	}

	public static function supported( string $identity ): bool {
		return 'msc-screening-room' === get_template() && in_array( $identity, array( 'a', 'b', 'c', 'd', 'f' ), true );
	}

	public static function admin_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function boot(): void {
		add_action( 'admin_menu', static function (): void {
			$identity = get_option( 'msc_site_identity', '' );
			if ( ! self::supported( $identity ) ) { return; }
			$screen = add_menu_page( 'Homepage Layout', 'Homepage Layout', 'edit_others_posts', self::PAGE, array( self::class, 'screen' ), 'dashicons-layout', 7 );
			add_action( 'admin_enqueue_scripts', static function ( string $hook ) use ( $screen ): void {
				if ( $screen === $hook ) { EditorialCoverage::admin_assets(); }
			} );
		} );
		add_action( 'admin_post_msc_save_homepage_layout', array( self::class, 'save' ) );
	}

	private static function permitted(): string {
		$identity = get_option( 'msc_site_identity', '' );
		if ( ! self::supported( $identity ) || ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( 'You do not have permission to edit this homepage.', '', array( 'response' => 403 ) );
		}
		return $identity;
	}

	private static function token(): string {
		return hash( 'sha256', wp_json_encode( get_option( self::OPTION, array() ) ) );
	}

	public static function save(): void {
		$identity = self::permitted();
		check_admin_referer( 'msc_homepage_layout' );
		$input = wp_unslash( $_POST );
		$token = $input['layout_token'] ?? '';
		$reset = 'reset' === ( $input['layout_action'] ?? '' );
		$status = Database::lock( 'msc-homepage-layout:' . get_current_blog_id(), static function () use ( $identity, $token, $reset, $input ): string {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			if ( ! is_string( $token ) || ! hash_equals( self::token(), $token ) ) { return 'conflict'; }
			if ( $reset ) { delete_option( self::OPTION ); return 'reset'; }
			$visible = (array) ( $input['msc_home_visible'] ?? array() );
			$hidden = array_filter( self::defaults( $identity ), static fn( string $key ): bool => ! in_array( $key, $visible, true ) );
			$order = $input['msc_home_order'] ?? array();
			if ( ! is_array( $order ) || ! count( $order ) ) { return 'invalid'; }
			update_option( self::OPTION, self::settings( $identity, array(
				'order' => $order, 'hidden' => $hidden, 'spotlight' => $input['msc_tea_spotlight'] ?? 0,
			) ), false );
			return 'saved';
		} );
		wp_safe_redirect( add_query_arg( 'layout', $status, self::admin_url() ) );
		exit;
	}

	public static function screen(): void {
		$identity = self::permitted();
		$layout = self::settings( $identity );
		$section_names = array(
			'trending' => 'Trending', 'releases' => 'Latest & Upcoming Releases', 'featured' => 'Featured',
			'weekly' => 'What’s On This Week', 'network' => 'Across the Network', 'latest' => 'Latest', 'tea' => 'Get the Tea',
		);
		$message = array(
			'saved' => 'Homepage layout saved.', 'reset' => 'Original homepage layout restored.',
			'conflict' => 'Someone updated the homepage while this screen was open. Review the current layout and save again.',
			'invalid' => 'The layout could not be saved. Reload the screen and try again.',
		);
		$status = $_GET['layout'] ?? '';
		?>
		<div class="wrap msc-editorial-wrap">
			<h1>Homepage Layout <a class="page-title-action" href="<?php echo esc_url( home_url( '/' ) ); ?>">View homepage</a></h1>
			<?php if ( is_string( $status ) && isset( $message[ $status ] ) ) { ?><div class="notice notice-info is-dismissible"><p><?php echo esc_html( $message[ $status ] ); ?></p></div><?php } ?>
			<p>Drag sections by the handle or use the move buttons. Uncheck Show to hide a section. Changes apply to this site when saved.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'msc_homepage_layout' ); ?>
				<input type="hidden" name="action" value="msc_save_homepage_layout">
				<input type="hidden" name="layout_token" value="<?php echo esc_attr( self::token() ); ?>">
				<?php if ( EditorialCoverage::enabled( $identity ) ) { EditorialCoverage::picker( 'msc-home-sections', 'topic', 'Add a published coverage timeline', 'msc_home_order[]', 4, 'coverage:' ); } ?>
				<ol id="msc-home-sections" class="msc-editorial-rows" data-msc-ordered>
					<?php foreach ( $layout['order'] as $key ) {
						if ( isset( $section_names[ $key ] ) ) {
							EditorialCoverage::row( $key, $section_names[ $key ], 'msc_home_order[]', true, false, ! in_array( $key, $layout['hidden'], true ) );
						} else {
							$topic = get_post( (int) substr( $key, 9 ) );
							if ( $topic ) {
								$label = 'Coverage: ' . $topic->post_title . ( EditorialCoverage::public_post( $topic->ID, 'topic' ) ? '' : ' (unpublished)' );
								EditorialCoverage::row( $key, $label, 'msc_home_order[]' );
							}
						}
					} ?>
				</ol>
				<?php if ( 'f' === $identity ) { ?>
					<section class="msc-editorial-spotlight">
						<h2>Get the Tea spotlight</h2>
						<p>Pick a timeline to show above the existing person profiles.</p>
						<?php EditorialCoverage::picker( 'msc-tea-spotlight', 'topic', 'Search published coverage timelines', 'msc_tea_spotlight', 1 ); ?>
						<input type="hidden" name="msc_tea_spotlight" value="0">
						<ul id="msc-tea-spotlight" class="msc-editorial-rows" data-msc-ordered>
							<?php $topic = $layout['spotlight'] ? get_post( $layout['spotlight'] ) : null;
							if ( $topic ) { EditorialCoverage::row( (string) $topic->ID, $topic->post_title, 'msc_tea_spotlight', false ); } ?>
						</ul>
					</section>
				<?php } ?>
				<p class="msc-editorial-save">
					<button type="submit" class="button button-primary" name="layout_action" value="save">Save homepage layout</button>
					<button type="submit" class="button" name="layout_action" value="reset">Restore original layout</button>
				</p>
			</form>
		</div>
		<?php
	}
}
