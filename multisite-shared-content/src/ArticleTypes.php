<?php
namespace MSC;

/** ComingSoon uses separate topic categories and an article_type taxonomy. */
final class ArticleTypes {
	public const TAXONOMY = 'article_type';
	private const OPTIONS = array( 'news' => 'News', 'features' => 'Features', 'reviews' => 'Reviews', 'guides' => 'Guides', 'trailers' => 'Trailers' );
	private const LABELS = array( 'news' => 'News', 'features' => 'Feature', 'reviews' => 'Review', 'guides' => 'Guide' );

	public static function register(): void {
		if ( TestSitePermalinks::demo_network() && is_main_site() ) {
			add_filter( 'render_block_core/post-title', array( self::class, 'main_title' ), 10, 3 );
		}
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

	/** Combine explicit assignments only. A permalink's default format is not an editorial choice. */
	public static function headline_label( \WP_Post $post, ?\WP_Term $section ): ?string {
		if ( ! $section || 'post' !== $post->post_type ) { return null; }
		$comingsoon = 'a' === TestSitePermalinks::site();
		$type = $comingsoon ? self::assigned( $post->ID ) : '';
		$formats = array();
		$topics = array();
		foreach ( get_the_category( $post->ID ) as $term ) {
			$hub = $comingsoon ? TestSiteSections::hub( $term->slug ) : array();
			if ( $hub ) {
				$formats[ $hub[1] ] = true;
				// primary() resolves legacy hub categories to their topic.
				if ( $section->slug === $hub[0] ) { $topics[ $section->slug ] = $section->name; }
			} elseif ( in_array( $term->slug, array( 'dog-news', 'reality-news' ), true ) ) {
				$formats['news'] = true;
			} elseif ( in_array( $term->slug, array( 'feature', 'features-2' ), true ) ) {
				$formats['features'] = true;
			} elseif ( isset( self::LABELS[ $term->slug ] ) ) {
				$formats[ $term->slug ] = true;
			} elseif ( ! in_array( $term->slug, array( 'uncategorized', 'trailers', 'recaps', 'interviews' ), true ) ) {
				$topics[ $term->slug ] = $term->name;
			}
		}
		if ( ! $type && 1 === count( $formats ) ) { $type = array_key_first( $formats ); }
		$topic = $topics[ $section->slug ] ?? ( 1 === count( $topics ) ? reset( $topics ) : '' );
		if ( ! $topic || ! isset( self::LABELS[ $type ] ) ) { return null; }

		// PlayStation's full archive names already include "News" and a list of coverage.
		if ( preg_match( '/^(PS[456]|PlayStation Plus|PlayStation VR):? News\b/', $topic, $platform ) ) {
			$topic = $platform[1];
		}
		// Only singularize known topics. Sports and editor-created names keep their spelling.
		$prefix = array(
			'movies' => 'Movie', 'tv' => 'TV', 'games' => 'Game', 'video games' => 'Video Game',
			'comics' => 'Comic', 'books' => 'Book', 'toys' => 'Toy', 'documentaries' => 'Documentary',
			'celebrities' => 'Celebrity', 'deals' => 'Deal',
		)[ strtolower( $topic ) ] ?? $topic;
		return $prefix . ' ' . self::LABELS[ $type ];
	}

	/** The network root uses the WordPress title block instead of the shared article template. */
	public static function main_title( string $html, array $block, \WP_Block $instance ): string {
		if ( ! is_singular( 'post' ) || 1 !== ( $block['attrs']['level'] ?? 2 )
			|| get_queried_object_id() !== (int) ( $instance->context['postId'] ?? 0 ) ) { return $html; }
		$post = get_queried_object();
		$label = self::headline_label( $post, TestSiteSections::primary( $post ) );
		return $label ? '<p class="eyebrow">' . esc_html( $label ) . '</p>' . $html : $html;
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
		foreach ( $categories as $slug ) {
			if ( 'guides' === $slug || 'guides' === ( TestSiteSections::hub( $slug )[1] ?? '' ) ) { return 'guides'; }
		}
		$slugs = implode( ' ', $categories );
		return match ( true ) {
			(bool) preg_match( '/\b(trailers?|teasers?)\b/', $slugs ) => 'trailers',
			(bool) preg_match( '/\breviews?\b/', $slugs ) => 'reviews',
			(bool) preg_match( '/\b(features?|interviews?|first-look|recaps?)\b/', $slugs ) => 'features',
			default => 'news',
		};
	}
}
