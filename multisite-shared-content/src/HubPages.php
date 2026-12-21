<?php
namespace MSC;

/** The tag owns its URL. Its optional layout is a site-local, revisioned block document. */
final class HubPages {
	public const PAGE = 'msc-hub-pages';
	public const TYPE = 'msc_tag_hub';
	private const LAYOUT = '_msc_hub_layout';
	private const TAG = '_msc_hub_tag';
	private const PER_PAGE = 20;

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'admin_post_msc_hub_layout', array( self::class, 'handle' ) );
		add_action( 'before_delete_post', array( self::class, 'detach' ), 10, 2 );
		add_action( 'trashed_post', array( self::class, 'detach' ) );
		add_filter( 'post_tag_row_actions', array( self::class, 'tag_action' ), 10, 2 );
		add_filter( 'rest_pre_dispatch', array( self::class, 'editor_only' ), 10, 3 );
		add_action( 'wp', array( HubLayout::class, 'archive' ) );
		add_action( 'enqueue_block_editor_assets', array( HubLayout::class, 'editor' ) );
	}

	public static function register(): void {
		register_post_type( self::TYPE, array(
			'labels' => array(
				'name' => 'Hub Pages', 'singular_name' => 'Hub Page', 'edit_item' => 'Edit Hub Page',
				'item_published' => 'The custom layout is live on the tag page.',
				'item_reverted_to_draft' => 'The standard tag layout is live.',
			),
			'public' => false, 'show_ui' => true, 'show_in_menu' => false, 'show_in_rest' => true,
			'rewrite' => false, 'query_var' => false, 'can_export' => false,
			'map_meta_cap' => true,
			'capabilities' => array( 'edit_posts' => Permissions::EDITOR, 'create_posts' => 'do_not_allow' ),
			'supports' => array( 'title', 'editor', 'revisions' ),
		) );
		HubLayout::register();
	}

	/** Only the tag archive is public, including when a saved document is published. */
	public static function editor_only( $result, $server, \WP_REST_Request $request ) {
		if ( preg_match( '~^/wp/v2/' . self::TYPE . '(?:/|$)~i', $request->get_route() ) && ! current_user_can( Permissions::EDITOR ) ) {
			return new \WP_Error( 'msc_hub_forbidden', 'Only editors can access hub layouts.', array( 'status' => 403 ) );
		}
		return $result;
	}

	public static function menu( string $parent ): void {
		$hook = add_submenu_page( $parent, 'Hub Pages', 'Hub Pages', Permissions::EDITOR, self::PAGE, array( self::class, 'screen' ) );
		add_action( 'admin_enqueue_scripts', static function ( string $screen ) use ( $hook ): void {
			if ( $screen === $hook ) {
				$file = 'assets/hub-pages.css';
				wp_enqueue_style( 'msc-hub-pages', plugins_url( $file, MSC_FILE ), array(), filemtime( dirname( MSC_FILE ) . '/' . $file ) );
			}
		} );
	}

	public static function url( array $args = array() ): string {
		return add_query_arg( array( 'page' => self::PAGE ) + $args, admin_url( 'admin.php' ) );
	}

	public static function tag_action( array $links, \WP_Term $tag ): array {
		if ( current_user_can( Permissions::EDITOR ) ) {
			$links['msc_hub'] = '<a href="' . esc_url( self::url( array( 'tag_id' => $tag->term_id ) ) ) . '">Hub Page</a>';
		}
		return $links;
	}

	public static function layout( int $tag_id ): ?\WP_Post {
		$id = (int) get_term_meta( $tag_id, self::LAYOUT, true );
		$post = $id ? get_post( $id ) : null;
		return $post && self::TYPE === $post->post_type && 'trash' !== $post->post_status &&
			$tag_id === (int) get_post_meta( $id, self::TAG, true ) ? $post : null;
	}

	public static function tag( int $post_id ): ?\WP_Term {
		$id = (int) get_post_meta( $post_id, self::TAG, true );
		$tag = $id ? get_term( $id, 'post_tag' ) : null;
		return $tag instanceof \WP_Term && self::layout( $id )?->ID === $post_id ? $tag : null;
	}

	public static function detach( int $id, ?\WP_Post $post = null ): void {
		$post ??= get_post( $id );
		if ( self::TYPE !== ( $post->post_type ?? '' ) ) { return; }
		$tag = (int) get_post_meta( $id, self::TAG, true );
		if ( $tag ) { delete_term_meta( $tag, self::LAYOUT, $id ); }
	}

	public static function active( ?\WP_Post $layout ): bool {
		return $layout && 'publish' === $layout->post_status && '' === $layout->post_password;
	}

	private static function create( \WP_Term $tag ): int {
		$id = wp_insert_post( array(
			'post_type' => self::TYPE, 'post_status' => 'draft',
			'post_title' => wp_slash( $tag->name ),
			'post_content' => '<!-- wp:msc/hub-articles /-->',
			'meta_input' => array( self::TAG => $tag->term_id ),
		), true );
		if ( is_wp_error( $id ) ) { wp_die( esc_html( $id->get_error_message() ), 500 ); }
		$stored = update_term_meta( $tag->term_id, self::LAYOUT, $id );
		if ( is_wp_error( $stored ) || self::layout( $tag->term_id )?->ID !== $id ) {
			wp_delete_post( $id, true );
			wp_die( 'Could not attach this layout to the tag.', 500 );
		}
		return $id;
	}

	private static function nonce( string $action, int $tag_id, ?\WP_Post $post ): string {
		return 'hub-' . get_current_blog_id() . '-' . $action . '-' . $tag_id . '-' . ( $post ? $post->ID . '-' . $post->post_modified_gmt . '-' . $post->post_status : 'new' );
	}

	public static function handle(): void {
		if ( ! current_user_can( Permissions::EDITOR ) ) { wp_die( 'Access denied.', 403 ); }
		$tag_id = absint( $_POST['tag_id'] ?? 0 );
		$action = $_POST['operation'] ?? '';
		if ( ! $tag_id || ! in_array( $action, array( 'create', 'restore' ), true ) ) { wp_die( 'Select a tag and an action.', 400 ); }
		$target = Database::lock( 'hub-' . get_current_blog_id() . '-' . $tag_id, static function () use ( $tag_id, $action ): string {
			$tag = get_term( $tag_id, 'post_tag' );
			if ( ! $tag instanceof \WP_Term ) { wp_die( 'That tag no longer exists.', 404 ); }
			$post = self::layout( $tag_id );
			check_admin_referer( self::nonce( $action, $tag_id, $post ) );
			if ( 'create' === $action && ! $post ) {
				return get_edit_post_link( self::create( $tag ), 'raw' );
			}
			if ( 'restore' !== $action || ! $post || ! Permissions::edit_post( $post->ID ) ) {
				wp_die( 'Reload Hub Pages to see the current layout.', 409 );
			}
			if ( wp_check_post_lock( $post->ID ) ) { wp_die( 'Another editor is editing this Hub Page.', 409 ); }
			$saved = wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'draft' ), true );
			if ( is_wp_error( $saved ) ) { wp_die( esc_html( $saved->get_error_message() ), 500 ); }
			return self::url( array( 'tag_id' => $tag_id, 'restored' => 1 ) );
		} );
		wp_safe_redirect( $target );
		exit;
	}

	public static function screen(): void {
		if ( ! current_user_can( Permissions::EDITOR ) ) { wp_die( 'Access denied.', 403 ); }
		$search = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$custom = ! empty( $_GET['custom'] );
		$single = absint( $_GET['tag_id'] ?? 0 );
		$page = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$query = array( 'taxonomy' => 'post_tag', 'hide_empty' => false, 'search' => $search );
		if ( $custom ) { $query['meta_key'] = self::LAYOUT; }
		if ( $single ) { $query['include'] = array( $single ); }
		$count = wp_count_terms( $query );
		$tags = get_terms( $query + array(
			'orderby' => 'name', 'order' => 'ASC', 'number' => self::PER_PAGE, 'offset' => ( $page - 1 ) * self::PER_PAGE,
		) );
		if ( is_wp_error( $tags ) || is_wp_error( $count ) ) { wp_die( 'Could not load the tags.', 500 ); }
		require dirname( MSC_FILE ) . '/views/hub-pages.php';
	}
}
