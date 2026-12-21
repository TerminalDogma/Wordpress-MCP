<?php
namespace MSC;

/** A feature belongs to one newsroom. Previewing never creates a post. */
final class AutoListicals {
	public const TYPE = 'msc_auto_listical';
	public const PAGE = 'msc-auto-listicals';
	private const META = '_msc_listical_snapshot';

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ), 12 );
		add_action( 'admin_menu', array( self::class, 'menu' ), 9 );
		add_action( 'admin_post_msc_generate_listical', array( self::class, 'generate' ) );
		add_action( 'add_meta_boxes_' . self::TYPE, array( self::class, 'meta_box' ) );
		add_filter( 'manage_' . self::TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . self::TYPE . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'the_content', array( self::class, 'content' ), 30 );
	}

	public static function register(): void {
		if ( ! AutoListicalCatalog::types() ) { return; }
		register_post_type( self::TYPE, array(
			'labels' => array(
				'name' => 'Auto-Listicals', 'singular_name' => 'Auto-Listical', 'all_items' => 'All Auto-Listicals',
				'edit_item' => 'Edit Auto-Listical', 'view_item' => 'View feature', 'search_items' => 'Search Auto-Listicals',
				'not_found' => 'No features yet. Open Auto-Listicals to preview a ranking.',
			),
			'public' => true, 'show_in_rest' => true, 'show_in_menu' => self::PAGE, 'has_archive' => true,
			'rewrite' => array( 'slug' => 'auto-listicals', 'with_front' => false ),
			'capability_type' => 'post', 'map_meta_cap' => true,
			'capabilities' => array( 'edit_posts' => Permissions::EDITOR, 'create_posts' => 'do_not_allow' ),
			'supports' => array( 'title', 'author', 'editor', 'revisions', 'excerpt', 'thumbnail' ),
			'template' => array( array( 'core/paragraph', array( 'placeholder' => 'Write an introduction. The ranked entries follow this text.' ) ) ),
		) );
		register_post_meta( self::TYPE, self::META, array( 'type' => 'object', 'single' => true, 'revisions_enabled' => true ) );
		if ( ! get_option( 'msc_listical_routes' ) ) {
			update_option( 'msc_flush_rewrite', 1 );
			update_option( 'msc_listical_routes', 1 );
		}
	}

	public static function menu(): void {
		if ( ! post_type_exists( self::TYPE ) ) { return; }
		add_menu_page( 'Auto-Listicals', 'Auto-Listicals', Permissions::EDITOR, self::PAGE, array( self::class, 'page' ), 'dashicons-editor-ol' );
		add_submenu_page( self::PAGE, 'Auto-Listicals', 'Build a feature', Permissions::EDITOR, self::PAGE, array( self::class, 'page' ) );
	}

	public static function assets( string $hook = '' ): void {
		$builder = 'toplevel_page_' . self::PAGE === $hook;
		if ( is_admin() ? ! $builder && self::TYPE !== get_current_screen()?->post_type : ! is_singular( self::TYPE ) ) { return; }
		$assets = plugin_dir_url( MSC_FILE ) . 'assets/auto-listicals';
		wp_enqueue_style( self::PAGE, $assets . '.css', array(), filemtime( dirname( MSC_FILE ) . '/assets/auto-listicals.css' ) );
		if ( $builder ) {
			wp_enqueue_script( self::PAGE, $assets . '.js', array(), filemtime( dirname( MSC_FILE ) . '/assets/auto-listicals.js' ), true );
		}
	}

	public static function url( int $feature = 0 ): string {
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		return $feature ? add_query_arg( 'feature', $feature, $url ) : $url;
	}

	private static function existing( int $id ): array {
		if ( ! $id ) { return array(); }
		$post = get_post( $id );
		if ( ! $post || self::TYPE !== $post->post_type || 'trash' === $post->post_status || ! Permissions::edit_post( $id )
			|| ( 'publish' === $post->post_status && ! current_user_can( 'publish_posts' ) ) ) {
			throw new \InvalidArgumentException( 'You cannot refresh this feature.' );
		}
		return array( 'status' => $post->post_status, 'snapshot' => get_post_meta( $id, self::META, true ) );
	}

	public static function page(): void {
		if ( ! current_user_can( Permissions::EDITOR ) ) { wp_die( 'Access denied.', 403 ); }
		$id = absint( $_GET['feature'] ?? 0 );
		$preview = null;
		$error = '';
		$token = '';
		$c = AutoListicalCatalog::criteria( array() );
		try {
			$existing = self::existing( $id );
			$submitted = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' );
			if ( $submitted ) { check_admin_referer( 'msc_listical_preview_' . $id ); }
			$c = AutoListicalCatalog::criteria( $submitted ? wp_unslash( $_POST ) : ( $existing['snapshot']['criteria'] ?? array() ) );
			if ( $submitted ) {
				$preview = AutoListicalCatalog::rank( $c );
				if ( $preview['entries'] ) {
					$token = wp_generate_uuid4();
					$ticket = array(
						'user' => get_current_user_id(), 'site' => get_current_blog_id(), 'feature' => $id, 'criteria' => $c,
						'digest' => self::digest( $preview, $existing ),
					);
					if ( ! set_transient( 'msc_listical_' . $token, $ticket, 30 * MINUTE_IN_SECONDS ) ) {
						throw new \RuntimeException( 'Could not save this preview. Please try again.' );
					}
				}
			}
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			$error = $e->getMessage();
			$token = '';
		}
		require dirname( MSC_FILE ) . '/views/auto-listicals.php';
	}

	private static function digest( array $preview, array $existing ): string {
		return hash( 'sha256', serialize( array( $preview['entries'], $preview['start'], $preview['end'], $existing ) ) );
	}

	/** Only the server-side recipe may determine entries. Recheck publication and scores at confirmation. */
	public static function confirm( string $token, string $title ): int {
		if ( ! current_user_can( Permissions::EDITOR ) || ! post_type_exists( self::TYPE ) || ! wp_is_uuid( $token ) ) {
			throw new \InvalidArgumentException( 'You cannot generate this feature.' );
		}
		$key = 'msc_listical_' . $token;
		return Database::lock( 'listicals-' . get_current_blog_id(), static function () use ( $key, $title ) {
			$ticket = get_transient( $key );
			if ( ! $ticket || $ticket['user'] !== get_current_user_id() || $ticket['site'] !== get_current_blog_id() ) {
				throw new \InvalidArgumentException( 'This preview expired or was already used. Preview the list again.' );
			}
			$id = $ticket['feature'];
			$existing = self::existing( $id );
			$preview = AutoListicalCatalog::rank( $ticket['criteria'] );
			if ( ! $preview['entries'] || $ticket['digest'] !== self::digest( $preview, $existing ) ) {
				throw new \InvalidArgumentException( 'The entries or feature changed. Preview the list again before confirming.' );
			}
			$snapshot = array(
				'criteria' => $ticket['criteria'], 'entries' => $preview['entries'],
				'start' => $preview['start'], 'end' => $preview['end'], 'generated' => current_time( 'mysql' ),
			);
			$title = sanitize_text_field( $title );
			if ( ! $id && '' === $title ) { throw new \InvalidArgumentException( 'Enter a headline.' ); }
			if ( ! delete_transient( $key ) ) { throw new \RuntimeException( 'This preview has already been used.' ); }
			if ( $id ) {
				if ( ! update_post_meta( $id, self::META, wp_slash( $snapshot ) ) && get_post_meta( $id, self::META, true ) !== $snapshot ) {
					throw new \RuntimeException( 'The ranking could not be saved.' );
				}
				PublicationHistory::ranking_refreshed( $id );
				wp_save_post_revision( $id );
				clean_post_cache( $id );
				return $id;
			}
			$result = wp_insert_post( wp_slash( array(
				'post_type' => self::TYPE, 'post_status' => 'draft', 'post_title' => $title,
				'meta_input' => array( self::META => $snapshot ),
			) ), true );
			if ( is_wp_error( $result ) ) { throw new \RuntimeException( $result->get_error_message() ); }
			if ( ! get_post_meta( $result, self::META, true ) ) {
				wp_trash_post( $result );
				throw new \RuntimeException( 'Could not save the entries. Please preview again.' );
			}
			return $result;
		} );
	}

	public static function generate(): void {
		$token = sanitize_text_field( wp_unslash( $_POST['preview'] ?? '' ) );
		check_admin_referer( 'msc_generate_' . $token );
		try {
			$id = self::confirm( $token, is_string( $_POST['headline'] ?? null ) ? wp_unslash( $_POST['headline'] ) : '' );
			wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ), 303 );
			exit;
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			wp_die( esc_html( $e->getMessage() ) . ' <a href="' . esc_url( self::url() ) . '">Return to Auto-Listicals</a>', 'Auto-Listicals', array( 'response' => 409 ) );
		}
	}

	public static function columns( array $columns ): array {
		return array_slice( $columns, 0, 2, true ) + array( 'msc_ranking' => 'Ranking' ) + $columns;
	}

	public static function column( string $name, int $id ): void {
		if ( 'msc_ranking' !== $name ) { return; }
		$snapshot = get_post_meta( $id, self::META, true );
		if ( empty( $snapshot['entries'] ) ) { return; }
		$c = $snapshot['criteria'];
		$type = AutoListicalCatalog::TYPES[ $c['type'] ] ?? 'Movies & TV Shows';
		$source = AutoListicalCatalog::sources( $c['type'] )[ $c['source'] ] ?? 'Internal reviews';
		$label = 'worst' === ( $c['ranking'] ?? 'best' ) ? 'Worst' : 'Best';
		echo esc_html( $label . ' ' . count( $snapshot['entries'] ) . ' · ' . $type . ' · ' . $source );
		echo '<br><a href="' . esc_url( self::url( $id ) ) . '">Preview a refresh</a>';
	}

	public static function meta_box(): void {
		add_meta_box( 'msc-listical-entries', 'Auto-Listical entries', static function ( $post ) {
			$snapshot = get_post_meta( $post->ID, self::META, true );
			if ( empty( $snapshot['entries'] ) ) { return; }
			echo '<p>The article text appears above this ranking. Scores and blurbs were captured on ' . esc_html( $snapshot['generated'] ) . '.</p>';
			echo '<p><a class="button" href="' . esc_url( self::url( $post->ID ) ) . '">Preview a refresh</a></p>';
			echo AutoListicalCards::render( $snapshot, true );
		}, self::TYPE, 'normal', 'high' );
	}

	public static function content( string $content ): string {
		$post = get_post();
		if ( ! $post || self::TYPE !== $post->post_type || post_password_required( $post ) || is_admin() ) { return $content; }
		$snapshot = get_post_meta( $post->ID, self::META, true );
		return empty( $snapshot['entries'] ) ? $content : $content . AutoListicalCards::render( $snapshot );
	}
}
