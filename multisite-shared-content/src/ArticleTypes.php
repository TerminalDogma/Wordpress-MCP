<?php
namespace MSC;

/** ComingSoon uses separate topic categories and an article_type taxonomy. */
final class ArticleTypes {
	public const TAXONOMY = 'article_type';
	private const OPTIONS = array( 'news' => 'News', 'features' => 'Features', 'reviews' => 'Reviews', 'trailers' => 'Trailers' );

	public static function register(): void {
		if ( 'a' !== TestSitePermalinks::site() ) { return; }
		register_taxonomy( self::TAXONOMY, 'post', array(
			'labels' => array( 'name' => 'Article Types', 'singular_name' => 'Article Type' ),
			'public' => true, 'hierarchical' => true, 'show_in_rest' => true, 'show_admin_column' => true,
			'show_in_quick_edit' => false, 'rewrite' => false, 'query_var' => false,
			'meta_box_cb' => array( self::class, 'box' ),
		) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor' ) );
		add_filter( 'rest_pre_insert_post', array( self::class, 'validate' ), 10, 2 );
		add_action( 'wp_after_insert_post', array( self::class, 'ensure_type' ), 7, 2 );
		add_action( 'pre_get_posts', array( TestSiteSections::class, 'hub_query' ) );
	}

	public static function install( string $site ): bool {
		if ( 'a' !== $site ) { return true; }
		foreach ( self::OPTIONS as $slug => $label ) {
			if ( ! get_term_by( 'slug', $slug, self::TAXONOMY ) &&
				is_wp_error( wp_insert_term( $label, self::TAXONOMY, array( 'slug' => $slug ) ) ) ) { return false; }
		}
		return true;
	}

	private static function options(): array {
		$options = array();
		foreach ( self::OPTIONS as $slug => $label ) {
			$term = get_term_by( 'slug', $slug, self::TAXONOMY );
			if ( $term ) { $options[] = array( 'label' => $term->name, 'value' => $term->term_id ); }
		}
		return $options;
	}

	public static function editor(): void {
		if ( 'post' !== ( get_current_screen()->post_type ?? '' ) ) { return; }
		$file = 'assets/article-type.js';
		wp_enqueue_script( 'msc-article-type', plugins_url( $file, MSC_FILE ),
			array( 'wp-hooks', 'wp-element', 'wp-data', 'wp-components', 'wp-editor' ), filemtime( dirname( MSC_FILE ) . '/' . $file ), true );
		wp_add_inline_script( 'msc-article-type', 'window.mscArticleTypes=' . wp_json_encode( self::options(), JSON_HEX_TAG ) . ';', 'before' );
	}

	public static function box( \WP_Post $post ): void {
		$ids = wp_get_object_terms( $post->ID, self::TAXONOMY, array( 'fields' => 'ids' ) );
		echo '<label for="msc-type">Article Type</label> <select id="msc-type" name="tax_input[article_type][]">';
		foreach ( self::options() as $option ) {
			printf( '<option value="%d" %s>%s</option>', $option['value'], selected( $ids[0] ?? 0, $option['value'], false ), esc_html( $option['label'] ) );
		}
		echo '</select>';
	}

	public static function validate( $prepared, \WP_REST_Request $request ) {
		$values = array_values( (array) $request[ self::TAXONOMY ] );
		if ( ! empty( $values ) && ( 1 !== count( $values ) || ! in_array( (int) $values[0], array_column( self::options(), 'value' ), true ) ) ) {
			return new \WP_Error( 'msc_article_type', 'Select one article type.', array( 'status' => 400 ) );
		}
		return $prepared;
	}

	public static function ensure_type( int $id, \WP_Post $post ): void {
		if ( 'post' !== $post->post_type || 'a' !== TestSitePermalinks::site() ||
			in_array( $post->post_status, array( 'auto-draft', 'trash' ), true ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) { return; }
		if ( self::assigned( $id ) || DemoSections::pending( $id ) ) { return; }
		self::set( $id, self::infer_post( $id ) );
	}

	public static function set( int $id, string $slug ): void {
		$term = get_term_by( 'slug', $slug, self::TAXONOMY );
		if ( $term ) { wp_set_object_terms( $id, array( (int) $term->term_id ), self::TAXONOMY ); }
	}

	public static function assigned( int $id ): string {
		if ( taxonomy_exists( self::TAXONOMY ) ) {
			$terms = get_the_terms( $id, self::TAXONOMY );
			return $terms && ! is_wp_error( $terms ) && isset( self::OPTIONS[ $terms[0]->slug ] ) ? $terms[0]->slug : '';
		}
		// Crossposts and network cards can build this site's URL from another site's request.
		if ( ! ms_is_switched() ) { return ''; }
		global $wpdb;
		$slug = (string) $wpdb->get_var( $wpdb->prepare(
			"SELECT t.slug FROM $wpdb->term_relationships r JOIN $wpdb->term_taxonomy x ON x.term_taxonomy_id=r.term_taxonomy_id
			JOIN $wpdb->terms t ON t.term_id=x.term_id WHERE r.object_id=%d AND x.taxonomy=%s LIMIT 1", $id, self::TAXONOMY
		) );
		return isset( self::OPTIONS[ $slug ] ) ? $slug : '';
	}

	public static function infer_post( int $id ): string {
		$categories = wp_list_pluck( get_the_category( $id ), 'slug' );
		$tags = get_the_tags( $id );
		if ( $tags && ! is_wp_error( $tags ) ) {
			$categories = array_merge( $categories, array_intersect( wp_list_pluck( $tags, 'slug' ), array( 'features', 'feature', 'interview', 'interviews', 'review', 'reviews' ) ) );
		}
		return self::infer( $categories );
	}

	public static function infer( array $categories ): string {
		$slugs = implode( ' ', $categories );
		return match ( true ) {
			(bool) preg_match( '/\b(trailers?|teasers?)\b/', $slugs ) => 'trailers',
			(bool) preg_match( '/\breviews?\b/', $slugs ) => 'reviews',
			(bool) preg_match( '/\b(features?|interviews?|first-look|recaps?)\b/', $slugs ) => 'features',
			default => 'news',
		};
	}
}
