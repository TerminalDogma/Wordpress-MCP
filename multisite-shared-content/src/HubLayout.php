<?php
namespace MSC;

/** Render the selected tag's layout without replacing the main archive query. */
final class HubLayout {
	private const BLOCK = 'msc/hub-articles';
	private const STYLES = array( 'cards', 'list', 'headlines' );
	private static ?\WP_Post $layout = null;
	private static bool $rendering = false;

	public static function register(): void {
		register_block_type( self::BLOCK, array(
			'api_version' => 3,
			'attributes' => array(
				'display' => array( 'type' => 'string', 'default' => 'cards', 'enum' => self::STYLES ),
			),
			'render_callback' => array( self::class, 'articles' ),
		) );
	}

	public static function editor(): void {
		global $post;
		if ( HubPages::TYPE !== ( $post->post_type ?? '' ) || ! Permissions::edit_post( $post->ID ) ) { return; }
		$tag = HubPages::tag( $post->ID );
		$stories = $tag ? get_posts( array(
			'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
			'tag_id' => $tag->term_id, 'numberposts' => 4, 'suppress_filters' => false,
		) ) : array();
		$file = 'assets/hub-articles.js';
		wp_enqueue_script( 'msc-hub-articles', plugins_url( $file, MSC_FILE ),
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-html-entities', 'wp-plugins', 'wp-editor' ),
			filemtime( dirname( MSC_FILE ) . '/' . $file ), true );
		$data = array(
			'name' => $tag?->name, 'url' => $tag ? get_tag_link( $tag ) : '',
			'manage' => HubPages::url( $tag ? array( 'tag_id' => $tag->term_id ) : array() ),
			'stories' => array_map( static fn( \WP_Post $story ): array => array(
				'title' => get_the_title( $story ), 'image' => get_the_post_thumbnail_url( $story, 'medium' ),
				'date' => get_the_date( '', $story ),
			), $stories ),
		);
		wp_add_inline_script( 'msc-hub-articles', 'window.mscHubTag = ' . wp_json_encode( $data, JSON_HEX_TAG ) . ';', 'before' );
	}

	public static function archive(): void {
		if ( ! is_tag() || is_paged() || is_feed() || is_embed() || is_search() || is_404() || is_preview() ) { return; }
		$tag = get_queried_object();
		if ( ! $tag instanceof \WP_Term || 'post_tag' !== $tag->taxonomy || strpbrk( (string) get_query_var( 'tag' ), ',+ ' ) ) { return; }
		$layout = HubPages::layout( $tag->term_id );
		if ( ! HubPages::active( $layout ) ) { return; }

		self::$layout = $layout;
		if ( wp_is_block_theme() ) {
			// Keep the theme's main element and let AdPlacements add its usual archive rail afterwards.
			add_filter( 'render_block_core/group', array( self::class, 'main_block' ), 8, 2 );
		} elseif ( 'msc-screening-room' === get_template() ) {
			add_filter( 'tag_template', static fn(): string => dirname( MSC_FILE ) . '/views/hub-tag.php' );
		} else { return; }
		add_action( 'wp_enqueue_scripts', static function (): void {
			$file = 'assets/hub-tag.css';
			wp_enqueue_style( 'msc-hub-tag', plugins_url( $file, MSC_FILE ), array(), filemtime( dirname( MSC_FILE ) . '/' . $file ) );
		}, 30 );
	}

	public static function main_block( string $html, array $block ): string {
		if ( 'main' !== ( $block['attrs']['tagName'] ?? '' ) || ! preg_match( '~\A(\s*<main\b[^>]*>).*(</main>\s*)\z~is', $html, $parts ) ) {
			return $html;
		}
		remove_filter( 'render_block_core/group', array( self::class, 'main_block' ), 8 );
		return $parts[1] . self::render() . $parts[2];
	}

	public static function render(): string {
		if ( ! self::$layout || self::$rendering ) { return ''; }
		global $post;
		$original = $post;
		$post = self::$layout;
		self::$rendering = true;
		try {
			$title = trim( $post->post_title ) ?: single_tag_title( '', false );
			$content = do_shortcode( do_blocks( $post->post_content ) );
			return '<div class="msc-tag-hub alignwide"><h1>' . esc_html( $title ) . '</h1>' .
				'<div class="msc-hub-content">' . $content . '</div>' . get_the_posts_pagination() . '</div>';
		} finally {
			self::$rendering = false;
			$post = $original;
		}
	}

	public static function articles( array $attributes ): string {
		if ( ! self::$rendering ) { return ''; }
		global $wp_the_query;
		$display = $attributes['display'] ?? 'cards';
		if ( ! in_array( $display, self::STYLES, true ) ) { $display = 'cards'; }
		$items = '';
		foreach ( $wp_the_query->posts as $story ) {
			if ( ! $story instanceof \WP_Post || 'publish' !== $story->post_status || '' !== $story->post_password ) { continue; }
			$image = 'headlines' === $display ? '' : get_the_post_thumbnail( $story, 'medium_large', array( 'alt' => '' ) );
			$items .= '<li><a href="' . esc_url( get_permalink( $story ) ) . '">' . $image . '<span>';
			if ( 'headlines' !== $display ) {
				$items .= '<time datetime="' . esc_attr( get_the_date( 'c', $story ) ) . '">' . esc_html( get_the_date( '', $story ) ) . '</time>';
			}
			$items .= '<strong>' . esc_html( get_the_title( $story ) ?: 'Untitled' ) . '</strong></span></a></li>';
		}
		return $items ? '<ul class="msc-hub-stories is-' . esc_attr( $display ) . '">' . $items . '</ul>' : '<p>No articles yet.</p>';
	}
}
