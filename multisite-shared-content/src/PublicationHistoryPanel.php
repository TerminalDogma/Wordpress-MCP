<?php
namespace MSC;

/** The same read-only history panel serves the block and classic editors. */
final class PublicationHistoryPanel {
	private const HANDLE = 'msc-publication-history';

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'route' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'block_editor' ) );
		add_action( 'add_meta_boxes', array( self::class, 'classic_editor' ), 10, 2 );
	}

	private static function allowed( $post ): bool {
		return $post instanceof \WP_Post && PublicationHistory::supported( $post ) && current_user_can( 'edit_post', $post->ID );
	}

	public static function route(): void {
		register_rest_route( 'msc/v1', '/publication-history/(?P<id>[1-9]\d*)', array(
			'methods' => \WP_REST_Server::READABLE,
			'permission_callback' => static fn( $request ) => self::allowed( get_post( (int) $request['id'] ) ),
			'args' => array( 'cursor' => array( 'type' => 'string', 'pattern' => '^(?:[er][1-9][0-9]{0,18})?$', 'default' => '' ) ),
			'callback' => static function ( $request ) {
				return Rest::attempt( static function () use ( $request ) {
					$result = new \WP_REST_Response( PublicationHistory::page( (int) $request['id'], $request['cursor'] ) );
					$result->header( 'Cache-Control', 'private, no-store' );
					return $result;
				} );
			},
		) );
	}

	private static function assets( bool $block ): void {
		$base = 'assets/publication-history';
		$deps = array( 'wp-api-fetch', 'wp-element' );
		if ( $block ) { array_push( $deps, 'wp-data', 'wp-editor', 'wp-plugins' ); }
		wp_enqueue_script( self::HANDLE, plugins_url( $base . '.js', MSC_FILE ), $deps, filemtime( dirname( MSC_FILE ) . '/' . $base . '.js' ), true );
		wp_enqueue_style( self::HANDLE, plugins_url( $base . '.css', MSC_FILE ), array(), filemtime( dirname( MSC_FILE ) . '/' . $base . '.css' ) );
	}

	public static function block_editor(): void {
		global $post;
		if ( is_admin() && 'post' === get_current_screen()?->base && self::allowed( $post ) ) {
			self::assets( true );
		}
	}

	public static function classic_editor( string $type, $post ): void {
		if ( ! self::allowed( $post ) || isset( $_GET['meta-box-loader'] ) || use_block_editor_for_post( $post ) ) { return; }
		self::assets( false );
		add_meta_box( self::HANDLE, 'Publication History', static function ( $article ) {
			echo '<div id="msc-history-classic" data-post="' . (int) $article->ID . '"></div>';
		}, $type, 'side', 'default' );
	}
}
