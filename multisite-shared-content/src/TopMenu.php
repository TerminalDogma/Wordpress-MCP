<?php
namespace MSC;

/** Only the primary navigation is editable here. Other header links remain independent. */
final class TopMenu {
	private const PAGE = 'msc-top-menu';
	private const OPTION = 'msc_top_menu';
	private const MAX_ITEMS = 60;
	private const MAX_DEPTH = 4;

	public static function boot(): void {
		add_action( 'wp_ajax_msc_menu_search', array( MenuLinks::class, 'search' ) );
		add_action( 'admin_post_msc_save_top_menu', array( self::class, 'save' ) );
		add_action( 'wp_enqueue_scripts', static function (): void {
			if ( self::custom() ) { self::assets( 'top-menu' ); }
		}, 120 );
		add_filter( 'render_block_core/template-part', array( self::class, 'block_header' ), 10, 2 );
	}

	private static function assets( string $name, array $deps = array() ): void {
		$path = "assets/$name";
		$base = dirname( MSC_FILE ) . '/' . $path;
		wp_enqueue_style( "msc-$name", plugins_url( "$path.css", MSC_FILE ), array(), filemtime( "$base.css" ) );
		wp_enqueue_script( "msc-$name", plugins_url( "$path.js", MSC_FILE ), $deps, filemtime( "$base.js" ), true );
	}

	public static function menu( string $parent ): void {
		$hook = add_submenu_page( $parent, 'Top Menu', 'Top Menu', 'edit_others_posts', self::PAGE, array( self::class, 'screen' ) );
		add_action( 'admin_enqueue_scripts', static function ( string $current ) use ( $hook ): void {
			if ( $current === $hook ) { self::assets( 'top-menu-editor', array( 'jquery-ui-sortable' ) ); }
		} );
	}

	private static function settings(): array {
		return get_option( self::OPTION, array() ) + array( 'main' => null, 'home' => null, 'match' => false );
	}

	private static function current(): ?array {
		$settings = self::settings();
		if ( ! is_front_page() ) { return $settings['main']; }
		if ( ! $settings['match'] ) { return $settings['home']; }
		// The five editorial homepages have different native links from their inner pages.
		if ( null === $settings['main'] && HomepageLayout::supported( get_option( 'msc_site_identity', '' ) ) ) {
			return self::defaults();
		}
		return $settings['main'];
	}

	public static function custom(): bool {
		return null !== self::current();
	}

	private static function item( string $label, string $type, string $value = '', array $children = array() ): array {
		return compact( 'label', 'type', 'value', 'children' );
	}

	/** Give editors a starting tree without writing over the original theme or block navigation. */
	private static function defaults( bool $home = false ): array {
		$identity = get_option( 'msc_site_identity', '' );
		$items = array();
		if ( 'e' === $identity && function_exists( 'msc_dogtime_header_links' ) ) {
			foreach ( msc_dogtime_header_links() as $label => [ $url, $links ] ) {
				$children = array();
				foreach ( $links as $title => $href ) { $children[] = self::item( $title, 'url', $href ); }
				$items[] = self::item( $label, 'url', $url, $children );
			}
		} elseif ( HomepageLayout::supported( $identity ) ) {
			$labels = Presentation::identity()['nav'];
			if ( $home ) {
				$labels = array_merge( array( 'News' ), msc_network_homepage_sections( $identity )['nav'] );
				if ( 'b' === $identity && post_type_exists( 'msc_comic' ) ) { $labels[] = 'Comics'; }
			}
			foreach ( $labels as $label ) {
				if ( $home && 'News' === $label && isset( MenuLinks::anchors()['latest'] ) ) {
					$items[] = self::item( $label, 'anchor', 'latest' );
				} elseif ( $home && 'a' === $identity && 'Features' === $label && isset( MenuLinks::anchors()['featured'] )
					&& msc_cs_d_posts( msc_cs_d_featured_ids(), array( 'post' ), 1 ) ) {
					$items[] = self::item( $label, 'anchor', 'featured' );
				} elseif ( $home && 'Comics' === $label ) { $items[] = self::item( $label, 'archive', 'msc_comic' ); }
				elseif ( 'Home' === $label ) { $items[] = self::item( $label, 'home' ); }
				elseif ( 'Reviews' === $label ) {
					if ( Reviews::enabled() ) { $items[] = self::item( $label, 'archive', 'msc_review' ); }
				} elseif ( 'f' === $identity && 'Shows' === $label ) {
					if ( post_type_exists( 'msc_show' ) ) { $items[] = self::item( $label, 'archive', 'msc_show' ); }
				} else {
					$term = get_term_by( 'slug', sanitize_title( $label ), 'category' );
					$items[] = $term ? self::item( $label, 'tax:category', (string) $term->term_id )
						: self::item( $label, 'url', msc_news_category_url( $label ) );
				}
			}
		} else {
			foreach ( get_pages( array( 'parent' => 0, 'number' => self::MAX_ITEMS, 'sort_column' => 'menu_order,post_title' ) ) as $page ) {
				if ( '' === $page->post_password ) { $items[] = self::item( $page->post_title, 'post:page', (string) $page->ID ); }
			}
		}
		return $items;
	}

	private static function version(): string {
		return hash( 'sha256', wp_json_encode( self::settings() ) );
	}

	private static function resolve( array $items, bool $editing ): array {
		$result = array();
		foreach ( $items as $item ) {
			$target = MenuLinks::resolve( $item['type'], $item['value'] );
			$item['children'] = self::resolve( $item['children'], $editing );
			if ( ! $editing ) {
				// An unavailable parent must not strand its public children.
				if ( ! $target && ! $item['children'] ) { continue; }
				if ( ! $target ) { $item['type'] = 'section'; }
				if ( 'section' === $item['type'] && ! $item['children'] ) { continue; }
			}
			$result[] = $item + array( 'name' => $target['name'] ?? '', 'url' => $target['url'] ?? '' );
		}
		return $result;
	}

	private static function checked( array $items, int $depth, int &$count ): array {
		if ( ! array_is_list( $items ) || ( $items && $depth > self::MAX_DEPTH ) || ( $count += count( $items ) ) > self::MAX_ITEMS ) {
			throw new \InvalidArgumentException();
		}
		$clean = array();
		foreach ( $items as $item ) {
			if ( ! is_string( $item['label'] ?? null ) || ! is_string( $item['type'] ?? null ) ||
				! is_string( $item['value'] ?? null ) || ! is_array( $item['children'] ?? null ) ) { throw new \InvalidArgumentException(); }
			$label = sanitize_text_field( $item['label'] );
			$type = $item['type'];
			$value = trim( $item['value'] );
			$link = MenuLinks::resolve( $type, $value );
			if ( '' === $label || mb_strlen( $label ) > 120 || ! $link || ( 'section' === $type && ! $item['children'] ) ) {
				throw new \InvalidArgumentException();
			}
			if ( 'url' === $type ) { $value = $link['url']; }
			if ( in_array( $type, array( 'home', 'section' ), true ) ) { $value = ''; }
			$clean[] = self::item( $label, $type, $value, self::checked( $item['children'], $depth + 1, $count ) );
		}
		return $clean;
	}

	public static function save(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) { wp_die( 'Access denied.', 403 ); }
		check_admin_referer( self::OPTION );
		$json = wp_unslash( $_POST['items'] ?? '' );
		$data = is_string( $json ) ? json_decode( $json, true, 20 ) : null;
		if ( ! is_bool( $data['match'] ?? null ) ) { wp_die( 'Missing menu settings.', 400 ); }
		$changes = array( 'match' => $data['match'] );
		// Only validate trees that changed. A withdrawn item in the other menu must not block saving.
		try {
			foreach ( array( 'main', 'home' ) as $area ) {
				if ( ! array_key_exists( $area, $data ) ) { continue; }
				if ( null === $data[ $area ] ) { $changes[ $area ] = null; continue; }
				if ( ! is_array( $data[ $area ] ) || ! $data[ $area ] ) { throw new \InvalidArgumentException(); }
				$count = 0;
				$changes[ $area ] = self::checked( $data[ $area ], 1, $count );
			}
		} catch ( \InvalidArgumentException $e ) {
			wp_die( 'Check the menu labels, destinations and nesting. Every section needs at least one child.', 400, array( 'back_link' => true ) );
		}
		$status = Database::lock( self::OPTION . get_current_blog_id(), static function () use ( $changes ): string {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			if ( self::version() !== ( $_POST['version'] ?? '' ) ) { return 'changed'; }
			$settings = array_replace( self::settings(), $changes );
			if ( ! update_option( self::OPTION, $settings, false ) && self::settings() !== $settings ) { return 'error'; }
			return 'saved';
		} );
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'result' => $status ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function screen(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) { wp_die( 'Access denied.', 403 ); }
		$settings = self::settings();
		$model = array(
			'match' => $settings['match'],
			'types' => MenuLinks::types(), 'archive' => MenuLinks::archives(), 'anchor' => MenuLinks::anchors(),
			'nonce' => wp_create_nonce( 'msc_menu_search' ), 'limit' => self::MAX_ITEMS, 'depth' => self::MAX_DEPTH,
		);
		foreach ( array( 'main', 'home' ) as $area ) {
			$model['defaults'][ $area ] = self::resolve( self::defaults( 'home' === $area ), true );
			$model['items'][ $area ] = null === $settings[ $area ] ? $model['defaults'][ $area ] : self::resolve( $settings[ $area ], true );
		}
		require dirname( MSC_FILE ) . '/views/top-menu.php';
	}

	/** Scope the block theme replacement to the navigation in the header template part. */
	public static function block_header( string $html, array $block ): string {
		if ( is_admin() || ! wp_is_block_theme() || 'header' !== ( $block['attrs']['slug'] ?? '' ) || ! self::custom() ) { return $html; }
		return preg_replace_callback( '~<nav\b[^>]*\bwp-block-navigation\b[^>]*>.*?</nav>~is', static function (): string {
			ob_start();
			echo '<nav aria-label="Main navigation" class="msc-block-nav">';
			self::render();
			echo '</nav>';
			return ob_get_clean();
		}, $html, 1 );
	}

	public static function render(): void {
		$items = self::resolve( self::current() ?? array(), false );
		if ( ! $items ) { return; }
		$id = wp_unique_id( 'msc-primary-' );
		echo '<div class="msc-top-menu"><button type="button" hidden class="msc-menu-open" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">Menu <span aria-hidden="true">☰</span></button>';
		self::links( $items, $id, true );
		echo '</div>';
	}

	private static function links( array $items, string $id, bool $root = false ): void {
		echo '<ul class="' . ( $root ? 'msc-menu-root' : 'msc-menu-sub' ) . '" id="' . esc_attr( $id ) . '">';
		foreach ( $items as $item ) {
			$label = esc_html( $item['label'] );
			echo '<li>';
			if ( ! $item['children'] ) {
				echo '<a href="' . esc_url( $item['url'] ) . '">' . $label . '</a>';
			} else {
				if ( $item['url'] ) { echo '<a href="' . esc_url( $item['url'] ) . '">' . $label . '</a>'; }
				echo '<details><summary>' . ( $item['url'] ? '<span class="screen-reader-text">' . $label . ' submenu</span>' : $label ) . '</summary>';
				self::links( $item['children'], wp_unique_id( 'msc-sub-' ) );
				echo '</details>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}
}
