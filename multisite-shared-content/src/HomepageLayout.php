<?php
namespace MSC;

/** Store each site's homepage board and protect it against conflicting editor saves. */
final class HomepageLayout {
	public const OPTION = 'msc_homepage_layout';
	public const MAX_COLUMNS = 4;
	private const MAX_ROWS = 24;
	private const MIN_WIDTH = 15;
	public const PAGE = 'msc-homepage-layout';

	public static function defaults( string $identity ): array {
		if ( Publications::has( $identity ) ) { return array( 'trending', 'featured', 'latest' ); }
		return 'f' === $identity ? array( 'trending', 'weekly', 'featured', 'tea', 'latest' )
			: array( 'trending', 'releases', 'featured', 'weekly', 'network', 'latest' );
	}

	private static function column_widths( $widths, int $columns ): ?array {
		if ( $columns < 2 || $columns > self::MAX_COLUMNS || ! is_array( $widths ) || ! array_is_list( $widths ) || count( $widths ) !== $columns ) {
			return null;
		}
		foreach ( $widths as $width ) {
			if ( ! is_int( $width ) || $width < self::MIN_WIDTH || $width > 100 ) {
				return null;
			}
		}
		return 100 === array_sum( $widths ) ? $widths : null;
	}

	/**
	 * Keep editable slots and their optional desktop widths in parallel arrays.
	 *
	 * An empty string is a real empty slot. A null width entry means equal columns.
	 * Legacy flat layouts become one full-width row per visible section.
	 *
	 * @return array{rows: list<list<string>>, widths: list<list<int>|null>}
	 */
	public static function settings( string $identity, ?array $stored = null ): array {
		$defaults = self::defaults( $identity );
		$available = array_merge( $defaults, array_keys( HomepageModules::available( $identity ) ) );
		$stored ??= (array) get_option( self::OPTION, array() );
		if ( TopicSpotlight::supports_site( $identity ) ) {
			$available = array_merge( $available, array_keys( TopicSpotlight::profiles( $stored ) ) );
		}
		if ( array_key_exists( 'rows', $stored ) ) {
			$groups = (array) $stored['rows'];
		} else {
			$order = array_filter( (array) ( $stored['order'] ?? array() ), 'is_string' );
			$hidden = array_filter( (array) ( $stored['hidden'] ?? array() ), 'is_string' );
			$visible = array_diff( array_merge( $order, $defaults ), $hidden );
			$groups = array_map( static fn( string $key ): array => array( $key ), $visible );
		}
		$rows = array();
		$widths = array();
		$stored_widths = (array) ( $stored['widths'] ?? array() );
		$seen = array();
		$topics = 0;
		foreach ( array_slice( $groups, 0, self::MAX_ROWS, true ) as $index => $group ) {
			$row = array();
			foreach ( array_slice( (array) $group, 0, self::MAX_ROWS ) as $section ) {
				if ( '' === $section ) {
					$row[] = '';
					continue;
				}
				if ( ! is_string( $section ) || isset( $seen[ $section ] ) ) {
					continue;
				}
				if ( ! in_array( $section, $available, true ) ) {
					if ( $topics >= 4 || ! EditorialCoverage::enabled( $identity ) ||
						! preg_match( '/^coverage:([1-9]\d*)$/D', $section, $match ) ||
						EditorialCoverage::TYPE !== get_post_type( (int) $match[1] ) ) {
						continue;
					}
					++$topics;
				}
				$row[] = $section;
				$seen[ $section ] = true;
			}
			// Drop saved widths if a row was repaired, since the old positions no longer line up.
			$preserve_widths = count( $row ) === count( (array) $group );
			foreach ( array_chunk( $row, self::MAX_COLUMNS ) as $chunk ) {
				$rows[] = $chunk;
				$widths[] = $preserve_widths ? self::column_widths( $stored_widths[ $index ] ?? null, count( $chunk ) ) : null;
			}
		}
		// Older Reality Tea layouts put the spotlight inside Get the Tea. Preserve its position as a separate row.
		$spotlight = $stored['spotlight'] ?? '';
		if ( 'f' === $identity && isset( $seen['tea'] ) && count( $rows ) < self::MAX_ROWS && $topics < 4 &&
			is_scalar( $spotlight ) && ctype_digit( (string) $spotlight ) && (int) $spotlight > 0 ) {
			$key = 'coverage:' . (int) $spotlight;
			if ( ! isset( $seen[ $key ] ) && EditorialCoverage::TYPE === get_post_type( (int) $spotlight ) ) {
				foreach ( $rows as $index => $row ) {
					if ( in_array( 'tea', $row, true ) ) {
						array_splice( $rows, $index, 0, array( array( $key ) ) );
						array_splice( $widths, $index, 0, array( null ) );
						break;
					}
				}
			}
		}
		return array(
			'rows' => array_slice( $rows, 0, self::MAX_ROWS ),
			'widths' => array_slice( $widths, 0, self::MAX_ROWS ),
		);
	}

	public static function rows( string $identity, bool $preview = false ): array {
		$rows = self::settings( $identity, $preview ? array() : null )['rows'];
		return array_values( array_filter( array_map( static fn( array $row ): array => array_values( array_filter( $row ) ), $rows ) ) );
	}

	public static function supported( string $identity ): bool {
		return 'msc-screening-room' === get_template() && ( Publications::has( $identity ) || in_array( $identity, array( 'a', 'b', 'c', 'd', 'f' ), true ) );
	}

	public static function admin_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function boot(): void {
		add_action( 'admin_menu', static function (): void {
			$identity = get_option( 'msc_site_identity', '' );
			$home = self::supported( $identity );
			$parent = $home ? self::PAGE : ArticleSidebar::PAGE;
			$first = $home ? 'Homepage Layout' : 'Article Sidebar';
			add_menu_page( $first, 'Layouts', 'edit_others_posts', $parent, '', 'dashicons-layout', 7 );
			// Register the landing page explicitly so its submenu label differs from Layouts.
			if ( $home ) {
				$screen = add_submenu_page( $parent, 'Homepage Layout', 'Homepage Layout', 'edit_others_posts', self::PAGE, array( self::class, 'screen' ) );
			}
			ArticleSidebar::menu( $parent );
			HubPages::menu( $parent );
			TopMenu::menu( $parent );
			AdPlacements::menu( $parent );
			if ( ! $home ) { return; }
			add_action( 'admin_enqueue_scripts', static function ( string $hook ) use ( $screen ): void {
				if ( $screen !== $hook ) { return; }
				EditorialCoverage::admin_assets();
				if ( TopicSpotlight::can_edit() ) { TopicSpotlight::admin_assets(); }
				$file = 'assets/homepage-layout.js';
				wp_enqueue_script( 'msc-homepage-layout', plugins_url( $file, MSC_FILE ), array( 'msc-editorial-admin' ), (string) filemtime( dirname( MSC_FILE ) . '/' . $file ), true );
			} );
		} );
		add_action( 'admin_post_msc_save_homepage_layout', array( self::class, 'save' ) );
		add_action( 'wp_ajax_msc_spotlight_preview', array( TopicSpotlightPreview::class, 'render' ) );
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

	/** Serialize board and spotlight saves before checking the submitted layout token. */
	public static function with_write_lock( callable $write ): string {
		return Database::lock( 'msc-homepage-layout:' . get_current_blog_id(), static function () use ( $write ): string {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			if ( isset( wp_load_alloptions()[ self::OPTION ] ) ) {
				wp_cache_delete( 'alloptions', 'options' );
			}
			return $write();
		} );
	}

	/** Validate the board before holding the save lock or changing stored options. */
	private static function submitted_board( array $input ): ?array {
		$encoded_rows = $input['msc_home_rows'] ?? '';
		$encoded_widths = $input['msc_home_widths'] ?? '[]';
		$rows = is_string( $encoded_rows ) && strlen( $encoded_rows ) <= 8192 ? json_decode( $encoded_rows, true, 4 ) : null;
		$widths = is_string( $encoded_widths ) && strlen( $encoded_widths ) <= 2048 ? json_decode( $encoded_widths, true, 4 ) : null;
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > self::MAX_ROWS ||
			! is_array( $widths ) || ! array_is_list( $widths ) || count( $widths ) > count( $rows ) ) {
			return null;
		}
		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) || ! array_is_list( $row ) || ! $row || count( $row ) > self::MAX_COLUMNS ||
				$row !== array_filter( $row, 'is_string' ) ) {
				return null;
			}
			if ( isset( $widths[ $index ] ) && ! self::column_widths( $widths[ $index ], count( $row ) ) ) {
				return null;
			}
		}
		return array(
			'rows' => $rows,
			'widths' => $widths,
		);
	}

	public static function save(): void {
		$identity = self::permitted();
		check_admin_referer( 'msc_homepage_layout' );
		$input = wp_unslash( $_POST );
		$token = $input['layout_token'] ?? '';
		$reset = 'reset' === ( $input['layout_action'] ?? '' );
		$board = $reset ? null : self::submitted_board( $input );
		$status = self::with_write_lock( static function () use ( $identity, $token, $reset, $board, $input ): string {
			if ( ! is_string( $token ) || ! hash_equals( self::token(), $token ) ) {
				return 'conflict';
			}
			if ( ! $reset && null === $board ) {
				return 'invalid';
			}
			$previous = (array) get_option( self::OPTION, array() );
			$board = $reset ? array() : $board;
			if ( TopicSpotlight::supports_site( $identity ) ) {
				$spotlights = TopicSpotlight::profiles( $previous );
				if ( ! $reset ) {
					$raw = $input['msc_home_spotlights'] ?? '[]';
					$profiles = is_string( $raw ) && strlen( $raw ) <= 262144 ? json_decode( $raw, true, 5 ) : null;
					if ( ! is_array( $profiles ) ) { return 'invalid'; }
					$placed = array_flip( array_merge( array(), ...$board['rows'] ) );
					foreach ( $profiles as $key => $recipe ) {
						if ( ! is_string( $key ) || ! TopicSpotlight::is_key( $key ) || ! is_array( $recipe ) ) { return 'invalid'; }
						if ( ! isset( $placed[ $key ] ) && ! isset( $spotlights[ $key ] ) ) { continue; }
						try {
							$spotlights[ $key ] = TopicSpotlight::sanitize_profile( $recipe, $spotlights[ $key ] ?? array() );
						} catch ( \InvalidArgumentException $error ) {
							return 'spotlight-' . $error->getMessage();
						}
					}
				}
				$board['spotlights'] = $spotlights;
			}
			$settings = self::settings( $identity, $board ) + array_intersect_key( $board, array( 'spotlights' => true ) );
			if ( $settings !== $previous && ! update_option( self::OPTION, $settings, false ) ) { return 'write-error'; }
			return $reset ? 'reset' : 'saved';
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
		$optional = HomepageModules::available( $identity );
		$card_names = $section_names;
		foreach ( $optional as $key => $module ) { $card_names[ $key ] = $module['title']; }
		$spotlight_data = array();
		if ( TopicSpotlight::supports_site( $identity ) ) {
			$spotlight_data = array_map( array( TopicSpotlight::class, 'editor_data' ), TopicSpotlight::profiles( (array) get_option( self::OPTION, array() ) ) );
			foreach ( $spotlight_data as $key => $model ) {
				$recipe = $model['settings'];
				$card_names[ $key ] = $recipe['heading'] ?: ( 'tag' === $recipe['source'] ? $model['tagLabel'] : $model['titleLabel'] ) ?: 'Topic Spotlight';
			}
			if ( in_array( TopicSpotlight::KEY, array_merge( array(), ...$layout['rows'] ), true ) && ! isset( $spotlight_data[ TopicSpotlight::KEY ] ) ) {
				$spotlight_data[ TopicSpotlight::KEY ] = TopicSpotlight::editor_data( TopicSpotlight::defaults() );
			}
		}
		foreach ( array_merge( array(), ...$layout['rows'] ) as $key ) {
			if ( ! str_starts_with( $key, 'coverage:' ) ) {
				continue;
			}
			$topic = get_post( (int) substr( $key, 9 ) );
			if ( $topic ) {
				$public = EditorialCoverage::public_post( $topic->ID, 'topic' );
				$card_names[ $key ] = $public ? $topic->post_title : EditorialCoverage::unavailable_label( $topic->ID, 'Unavailable coverage timeline' );
			}
		}
		$board = array(
			'rows' => $layout['rows'],
			'widths' => $layout['widths'],
			'sections' => array_keys( $section_names ),
			'labels' => array_map( array( Presentation::class, 'text' ), $card_names ),
			'optional' => array_map( static fn( array $module ): string => $module['description'], $optional ),
			'maxColumns' => self::MAX_COLUMNS,
			'maxRows' => self::MAX_ROWS,
			'minWidth' => self::MIN_WIDTH,
		);
		if ( TopicSpotlight::supports_site( $identity ) ) {
			$board['spotlights'] = (object) $spotlight_data;
			$board['spotlightDefaults'] = TopicSpotlight::editor_data( TopicSpotlight::defaults() );
			$board['spotlightPreview'] = array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( TopicSpotlightPreview::ACTION ) );
		}
		$message = array(
			'saved' => 'Homepage layout saved.', 'reset' => 'Original homepage layout restored.',
			'conflict' => 'Someone updated the homepage while this screen was open. Review the current layout and save again.',
			'invalid' => 'The layout could not be saved. Reload the screen and try again.',
			'spotlight-source' => 'Choose an available tag or catalog title for the spotlight.',
			'spotlight-stories' => 'Choose up to four published stories from this site for the spotlight.',
			'spotlight-image' => 'Choose a public spotlight image from this site’s Media Library.',
			'spotlight-contrast' => 'Choose spotlight text and background colors with stronger contrast.',
			'spotlight-invalid' => 'A spotlight has invalid settings. Review its settings and save the homepage layout again.',
			'write-error' => 'The homepage layout could not be written. Please try again.',
		);
		$status = $_GET['layout'] ?? '';
		?>
		<div class="wrap msc-editorial-wrap">
			<h1>Homepage Layout <a class="page-title-action" href="<?php echo esc_url( home_url( '/' ) ); ?>">View homepage</a></h1>
			<?php if ( is_string( $status ) && isset( $message[ $status ] ) ) { ?><div class="notice notice-info is-dismissible"><p><?php echo esc_html( $message[ $status ] ); ?></p></div><?php } ?>
			<p>Choose how many columns each row has and set their desktop widths. Click an empty column to add a section, or drag a section to another column.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'msc_homepage_layout' ); ?>
				<input type="hidden" name="action" value="msc_save_homepage_layout">
				<input type="hidden" name="layout_token" value="<?php echo esc_attr( self::token() ); ?>">
				<input type="hidden" name="msc_home_rows" value="">
				<input type="hidden" name="msc_home_widths" value="">
				<?php if ( TopicSpotlight::supports_site( $identity ) ) { ?><input type="hidden" name="msc_home_spotlights" value="{}"><?php } ?>
				<noscript><p>Enable JavaScript to edit the homepage layout.</p></noscript>
				<div class="msc-home-board" data-msc-home-board="<?php echo esc_attr( wp_json_encode( $board ) ); ?>" hidden>
					<div class="msc-home-move-notice" data-home-move-notice hidden>
						<span data-home-moving></span>
						<button type="button" class="button" data-home-action="cancel-move">Cancel move</button>
					</div>
					<div class="msc-home-canvas" data-home-canvas></div>
					<button type="button" class="button" data-home-add-row>Add row</button>
					<p class="description" data-home-status role="status"></p>
					<dialog class="msc-home-dialog" data-home-dialog aria-labelledby="msc-home-dialog-title">
						<div class="msc-home-dialog-heading">
							<h2 id="msc-home-dialog-title">Add section</h2>
							<button type="button" class="button" data-home-close>Close</button>
						</div>
						<div data-home-library></div>
						<?php if ( EditorialCoverage::enabled( $identity ) ) { EditorialCoverage::picker( 'msc-home-coverage', 'topic', 'Find a published coverage timeline', '', 4, 'coverage:' ); } ?>
					</dialog>
				</div>
				<p class="msc-editorial-save">
					<button type="submit" class="button button-primary" name="layout_action" value="save" disabled>Save homepage layout</button>
					<button type="submit" class="button" name="layout_action" value="reset" formnovalidate>Restore original layout</button>
				</p>
			</form>
			<?php if ( TopicSpotlight::supports_site( $identity ) ) { TopicSpotlight::editor(); } ?>
		</div>
		<?php
	}
}
