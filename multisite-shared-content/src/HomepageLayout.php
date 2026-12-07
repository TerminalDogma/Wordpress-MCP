<?php
namespace MSC;

/** Editorial control for the shared theme's site-local homepages. */
final class HomepageLayout {
	public const OPTION = 'msc_homepage_layout';
	public const MAX_COLUMNS = 4;
	private const PAGE = 'msc-homepage-layout';

	public static function defaults( string $identity ): array {
		return 'f' === $identity ? array( 'trending', 'weekly', 'featured', 'tea', 'latest' )
			: array( 'trending', 'releases', 'featured', 'weekly', 'network', 'latest' );
	}

	/** Normalize the saved settings against the sections and stories available to this site. */
	public static function settings( string $identity, ?array $stored = null ): array {
		$defaults = self::defaults( $identity );
		$stored ??= (array) get_option( self::OPTION, array() );
		if ( array_key_exists( 'rows', $stored ) ) {
			$groups = (array) $stored['rows'];
		} else {
			$order = array_merge( (array) ( $stored['order'] ?? array() ), $defaults );
			$groups = array_map( static fn( $key ): array => array( $key ), array_diff( $order, (array) ( $stored['hidden'] ?? array() ) ) );
		}
		$rows = array();
		$seen = array();
		$topics = 0;
		foreach ( array_slice( $groups, 0, 24 ) as $group ) {
			$row = array();
			foreach ( array_slice( (array) $group, 0, 24 ) as $section ) {
				if ( ! is_string( $section ) || isset( $seen[ $section ] ) ) { continue; }
				if ( ! in_array( $section, $defaults, true ) ) {
					if ( $topics >= 4 || ! EditorialCoverage::enabled( $identity ) || ! preg_match( '/^coverage:([1-9]\d*)$/D', $section, $match ) ||
						EditorialCoverage::TYPE !== get_post_type( (int) $match[1] ) ) { continue; }
					++$topics;
				}
				$row[] = $section;
				$seen[ $section ] = true;
			}
			array_push( $rows, ...array_chunk( $row, self::MAX_COLUMNS ) );
		}
		$spotlight = $stored['spotlight'] ?? 0;
		$spotlight = 'f' === $identity && is_scalar( $spotlight ) && ctype_digit( (string) $spotlight ) ? (int) $spotlight : 0;
		return array(
			'rows' => $rows,
			'spotlight' => $spotlight && EditorialCoverage::TYPE === get_post_type( $spotlight ) ? $spotlight : 0,
		);
	}

	public static function rows( string $identity, bool $preview = false ): array {
		return self::settings( $identity, $preview ? array() : null )['rows'];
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
			$order = $input['msc_home_order'] ?? array();
			$joins = $input['msc_home_join'] ?? array();
			if ( '1' !== ( $input['msc_home_board'] ?? '' ) || ! is_array( $order ) || ! is_array( $joins ) ) { return 'invalid'; }
			$rows = array();
			foreach ( array_slice( $order, 0, 24 ) as $key ) {
				if ( ! is_string( $key ) ) { continue; }
				$last = count( $rows ) - 1;
				if ( $last >= 0 && in_array( $key, $joins, true ) && count( $rows[ $last ] ) < self::MAX_COLUMNS ) {
					$rows[ $last ][] = $key;
				} else {
					$rows[] = array( $key );
				}
			}
			update_option( self::OPTION, self::settings( $identity, array(
				'rows' => $rows, 'spotlight' => $input['msc_tea_spotlight'] ?? 0,
			) ), false );
			return 'saved';
		} );
		wp_safe_redirect( add_query_arg( 'layout', $status, self::admin_url() ) );
		exit;
	}

	public static function screen(): void {
		$identity = self::permitted();
		$layout = self::settings( $identity );
		$labels = \msc_network_homepage_sections( $identity );
		$section_names = array_intersect_key( array(
			'trending' => 'Trending', 'releases' => $labels['releases'], 'featured' => 'Featured',
			'weekly' => $labels['week'], 'network' => 'Across the Network', 'latest' => 'Latest', 'tea' => 'Get the Tea',
		), array_flip( self::defaults( $identity ) ) );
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
			<p>Add or remove sections, then drag to reorder them or use the move buttons. Check <strong>Beside previous section</strong> to share a row. Each row fits up to four sections.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'msc_homepage_layout' ); ?>
				<input type="hidden" name="action" value="msc_save_homepage_layout">
				<input type="hidden" name="layout_token" value="<?php echo esc_attr( self::token() ); ?>">
				<input type="hidden" name="msc_home_board" value="1">
				<div class="msc-home-add">
					<label for="msc-home-add-section">Available sections</label>
					<select id="msc-home-add-section">
						<option value="">Choose a section</option>
						<?php foreach ( $section_names as $key => $label ) { ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php } ?>
					</select>
					<button type="button" class="button" data-msc-add-section>Add section</button>
				</div>
				<?php if ( EditorialCoverage::enabled( $identity ) ) { EditorialCoverage::picker( 'msc-home-sections', 'topic', 'Add a published coverage timeline', 'msc_home_order[]', 4, 'coverage:' ); } ?>
				<ol id="msc-home-sections" class="msc-editorial-rows" data-msc-ordered data-msc-max-columns="<?php echo esc_attr( self::MAX_COLUMNS ); ?>">
					<?php foreach ( $layout['rows'] as $row ) {
						foreach ( $row as $column => $key ) {
							$label = $section_names[ $key ] ?? '';
							if ( ! $label ) {
								$topic = get_post( (int) substr( $key, 9 ) );
								if ( ! $topic ) { continue; }
								$label = 'Coverage: ' . $topic->post_title . ( EditorialCoverage::public_post( $topic->ID, 'topic' ) ? '' : ' (unpublished)' );
							}
							EditorialCoverage::row( $key, $label, 'msc_home_order[]', true, $column > 0 );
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
