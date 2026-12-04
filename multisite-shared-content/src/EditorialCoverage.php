<?php
namespace MSC;

/** Site-local editorial coverage, distinct from the shared fictional chronology records. */
final class EditorialCoverage {
	public const TYPE = 'msc_coverage';
	public const STORIES = '_msc_coverage_stories';
	public const SUBJECT = '_msc_coverage_subject';
	private const PROMO_TITLE = '_msc_coverage_promo_title';
	private const DESTINATION = '_msc_coverage_destination';
	public const LIMIT = 50;

	public static function enabled( ?string $identity = null ): bool {
		return in_array( $identity ?? get_option( 'msc_site_identity', '' ), array( 'a', 'b', 'f' ), true );
	}

	public static function register(): void {
		if ( ! self::enabled() || post_type_exists( self::TYPE ) ) { return; }
		register_post_type( self::TYPE, array(
			'labels' => array(
				'name' => 'Coverage Timelines', 'singular_name' => 'Coverage Timeline',
				'add_new_item' => 'Add Coverage Timeline', 'edit_item' => 'Edit Coverage Timeline',
			),
			'public' => true, 'has_archive' => false, 'show_in_rest' => true, 'menu_icon' => 'dashicons-list-view',
			'rewrite' => array( 'slug' => 'coverage-timeline', 'with_front' => false ),
			'capability_type' => 'post', 'map_meta_cap' => true,
			'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
		) );
	}

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ), 9 );
		add_action( 'init', static function (): void {
			if ( self::enabled() && ! get_option( 'msc_coverage_rewrite' ) ) {
				flush_rewrite_rules( false );
				update_option( 'msc_coverage_rewrite', 1, false );
			}
			add_shortcode( 'msc_coverage', static function ( $attrs ): string {
				return self::render( self::id( ( (array) $attrs )['id'] ?? null ), 'embed' );
			} );
			wp_register_script( 'msc-coverage-block', plugins_url( 'assets/coverage-block.js', MSC_FILE ),
				array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-core-data', 'wp-element', 'wp-html-entities' ), self::asset_version( 'coverage-block.js' ), true );
			if ( self::enabled() ) {
				register_block_type( 'msc/coverage-timeline', array(
					'api_version' => 3, 'title' => 'Coverage Timeline', 'category' => 'widgets',
					'attributes' => array( 'id' => array( 'type' => 'integer', 'default' => 0 ) ),
					'editor_script' => 'msc-coverage-block',
					'render_callback' => static fn( array $attrs ): string => self::render( self::id( $attrs['id'] ?? null ), 'embed' ),
				) );
			}
		}, 21 );
		add_action( 'add_meta_boxes_' . self::TYPE, static function (): void {
			add_meta_box( 'msc-coverage-selection', 'Timeline stories and homepage card', array( self::class, 'editor' ), self::TYPE, 'normal', 'high' );
		} );
		add_action( 'save_post_' . self::TYPE, array( self::class, 'save' ), 10, 2 );
		add_action( 'wp_ajax_msc_editorial_lookup', array( self::class, 'lookup' ) );
		add_action( 'admin_enqueue_scripts', static function (): void {
			if ( self::TYPE === ( get_current_screen()->post_type ?? '' ) ) { self::admin_assets(); }
		} );
		add_action( 'wp_enqueue_scripts', static function (): void {
			if ( self::enabled() && ( is_front_page() || is_singular() ) ) {
				wp_enqueue_style( 'msc-editorial-coverage', plugins_url( 'assets/editorial-coverage.css', MSC_FILE ), array(), self::asset_version( 'editorial-coverage.css' ) );
			}
		} );
	}

	private static function asset_version( string $file ): string {
		return (string) filemtime( dirname( MSC_FILE ) . '/assets/' . $file );
	}

	private static function id( $value ): int {
		return is_scalar( $value ) && ctype_digit( (string) $value ) ? (int) $value : 0;
	}

	public static function public_post( int $id, string $mode ): ?\WP_Post {
		$post = $id > 0 ? get_post( $id ) : null;
		$types = match ( $mode ) {
			'article' => array( 'post', 'msc_review' ),
			'subject' => array( 'msc_person', 'msc_movie', 'msc_show' ),
			'topic' => array( self::TYPE ),
			default => array(),
		};
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password || ! in_array( $post->post_type, $types, true ) || ! is_post_publicly_viewable( $post ) ) {
			return null;
		}
		if ( 'subject' === $mode ) {
			$uuid = get_post_meta( $id, '_msc_uuid', true );
			$record = $uuid ? Presentation::record( $uuid ) : null;
			if ( ! $record || $id !== (int) $record['mapping']['post_id'] || ! NetworkSites::show_in_catalog( $record ) ) { return null; }
		}
		return $post;
	}

	public static function articles( array $ids ): array {
		$ids = array_slice( array_values( $ids ), 0, self::LIMIT );
		$ids = array_values( array_unique( array_filter( array_map( static fn( $id ): int => self::id( $id ), $ids ) ) ) );
		if ( ! $ids ) { return array(); }
		$posts = get_posts( array(
			'post_type' => array_values( array_filter( array( 'post', 'msc_review' ), 'post_type_exists' ) ), 'post_status' => 'publish', 'has_password' => false,
			'post__in' => $ids, 'orderby' => 'post__in', 'numberposts' => count( $ids ), 'msc_cs_d_include_samples' => true,
		) );
		return array_values( array_filter( $posts, 'is_post_publicly_viewable' ) );
	}

	public static function save( int $id, \WP_Post $post ): void {
		$nonce = $_POST['msc_coverage_nonce'] ?? '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'msc_coverage_' . $id ) ||
			! current_user_can( 'edit_post', $id ) || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) ) { return; }
		$input = wp_unslash( $_POST );
		$items = $input['msc_coverage_stories'] ?? array();
		$subject = self::public_post( self::id( $input['msc_coverage_subject'] ?? null ), 'subject' );
		$title = $input['msc_coverage_promo'] ?? '';
		update_post_meta( $id, self::STORIES, array_map( static fn( \WP_Post $story ): int => $story->ID, self::articles( is_array( $items ) ? $items : array() ) ) );
		update_post_meta( $id, self::SUBJECT, $subject->ID ?? 0 );
		update_post_meta( $id, self::PROMO_TITLE, is_string( $title ) ? sanitize_text_field( $title ) : '' );
		update_post_meta( $id, self::DESTINATION, $subject && 'subject' === ( $input['msc_coverage_destination'] ?? '' ) ? 'subject' : 'topic' );
	}

	public static function admin_assets(): void {
		wp_enqueue_style( 'msc-editorial-admin', plugins_url( 'assets/editorial-admin.css', MSC_FILE ), array(), self::asset_version( 'editorial-admin.css' ) );
		wp_enqueue_script( 'msc-editorial-admin', plugins_url( 'assets/editorial-admin.js', MSC_FILE ), array(), self::asset_version( 'editorial-admin.js' ), true );
	}

	public static function lookup(): void {
		if ( ! self::enabled() || ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array(), 403 ); }
		check_ajax_referer( 'msc_editorial_lookup' );
		$mode = $_GET['mode'] ?? '';
		$types = match ( $mode ) {
			'article' => array_values( array_filter( array( 'post', 'msc_review' ), 'post_type_exists' ) ),
			'subject' => array_values( array_filter( array( 'msc_person', 'msc_movie', 'msc_show' ), array( Schema::class, 'enabled' ) ) ),
			'topic' => array( self::TYPE ),
			default => array(),
		};
		$search = $_GET['q'] ?? '';
		if ( ! $types || ! is_string( $search ) ) { wp_send_json_success( array() ); }
		$posts = get_posts( array(
			'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 15,
			's' => sanitize_text_field( wp_unslash( $search ) ), 'search_columns' => array( 'post_title' ), 'msc_cs_d_include_samples' => true,
		) );
		$results = array();
		foreach ( $posts as $post ) {
			if ( self::public_post( $post->ID, $mode ) ) {
				$results[] = array( 'id' => $post->ID, 'title' => Presentation::text( $post->post_title ) );
			}
		}
		wp_send_json_success( $results );
	}

	public static function editor( \WP_Post $topic ): void {
		wp_nonce_field( 'msc_coverage_' . $topic->ID, 'msc_coverage_nonce' );
		$subject = self::public_post( (int) get_post_meta( $topic->ID, self::SUBJECT, true ), 'subject' );
		$destination = get_post_meta( $topic->ID, self::DESTINATION, true );
		?>
		<p>Choose published articles to include. Their order here is the order readers will see on the full timeline.</p>
		<?php self::picker( 'coverage-articles', 'article', 'Search published stories', 'msc_coverage_stories[]', self::LIMIT ); ?>
		<ol id="coverage-articles" class="msc-editorial-rows" data-msc-ordered>
			<?php foreach ( self::articles( (array) get_post_meta( $topic->ID, self::STORIES, true ) ) as $post ) {
				self::row( (string) $post->ID, $post->post_title, 'msc_coverage_stories[]' );
			} ?>
		</ol>
		<div class="msc-editorial-details">
			<div>
				<p><label for="msc-coverage-promo">Homepage card headline</label><br>
				<input class="widefat" id="msc-coverage-promo" name="msc_coverage_promo" value="<?php echo esc_attr( get_post_meta( $topic->ID, self::PROMO_TITLE, true ) ); ?>"></p>
				<p><label for="msc-coverage-destination">Get the Tea card links to</label><br>
				<select id="msc-coverage-destination" name="msc_coverage_destination">
					<option value="topic">The full coverage timeline</option>
					<option value="subject" <?php selected( $destination, 'subject' ); ?>>The related database page</option>
				</select></p>
			</div>
			<div>
				<?php self::picker( 'coverage-subject', 'subject', 'Find a related person, movie or TV show', 'msc_coverage_subject', 1 ); ?>
				<input type="hidden" name="msc_coverage_subject" value="0">
				<ul id="coverage-subject" class="msc-editorial-rows" data-msc-ordered>
					<?php if ( $subject ) { self::row( (string) $subject->ID, $subject->post_title, 'msc_coverage_subject', false ); } ?>
				</ul>
			</div>
		</div>
		<p>In an article, add the <strong>Coverage Timeline</strong> block or use <code>[msc_coverage id="<?php echo (int) $topic->ID; ?>"]</code>.</p>
		<?php
	}

	public static function picker( string $target, string $mode, string $label, string $name, int $limit, string $prefix = '' ): void {
		?>
		<div class="msc-editorial-picker" data-msc-picker data-target="<?php echo esc_attr( $target ); ?>"
			data-mode="<?php echo esc_attr( $mode ); ?>" data-name="<?php echo esc_attr( $name ); ?>" data-prefix="<?php echo esc_attr( $prefix ); ?>"
			data-limit="<?php echo esc_attr( $limit ); ?>" data-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'msc_editorial_lookup' ) ); ?>">
			<label for="<?php echo esc_attr( 'search-' . $target ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="search" id="<?php echo esc_attr( 'search-' . $target ); ?>" class="regular-text" autocomplete="off">
			<p class="description" data-msc-search-status role="status"></p>
			<ul data-msc-results></ul>
		</div>
		<?php
	}

	public static function row( string $value, string $title, string $name, bool $ordered = true, bool $removable = true, ?bool $visible = null ): void {
		?>
		<li class="msc-editorial-row" data-msc-row>
			<?php if ( $ordered ) { ?><span class="dashicons dashicons-menu msc-editorial-drag" draggable="true" data-msc-drag aria-hidden="true"></span><?php } ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<span class="msc-editorial-row-title" data-msc-row-title><?php echo esc_html( Presentation::text( $title ) ); ?></span>
			<?php if ( null !== $visible ) { ?><label><input type="checkbox" name="msc_home_visible[]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $visible ); ?>> Show</label><?php } ?>
			<?php if ( $ordered ) { ?>
				<button type="button" class="button" data-msc-move="-1">Move up</button>
				<button type="button" class="button" data-msc-move="1">Move down</button>
			<?php } ?>
			<?php if ( $removable ) { ?><button type="button" class="button-link-delete" data-msc-remove>Remove</button><?php } ?>
		</li>
		<?php
	}

	public static function render( int $id, string $context = 'home' ): string {
		if ( ! self::enabled() ) { return ''; }
		$topic = self::public_post( $id, 'topic' );
		if ( ! $topic ) { return ''; }
		$stories = self::articles( (array) get_post_meta( $id, self::STORIES, true ) );
		if ( ! $stories ) { return ''; }
		$subject = self::public_post( (int) get_post_meta( $id, self::SUBJECT, true ), 'subject' );
		$promo = trim( (string) get_post_meta( $id, self::PROMO_TITLE, true ) );
		$title = 'full' !== $context && $promo ? $promo : $topic->post_title;
		$link = get_permalink( $topic );
		$destination = $subject && 'tea' === $context && 'subject' === get_post_meta( $id, self::DESTINATION, true ) ? get_permalink( $subject ) : $link;
		$art = '';
		if ( in_array( $context, array( 'home', 'tea' ), true ) ) {
			$thumbnail = array( 'loading' => 'lazy', 'decoding' => 'async', 'alt' => '', 'sizes' => '(max-width: 420px) 52px, 76px' );
			$art = get_the_post_thumbnail( $id, 'medium', $thumbnail ) ?: get_the_post_thumbnail( end( $stories )->ID, 'medium', $thumbnail );
		}
		$recent = array_reverse( $stories );
		if ( 'embed' === $context && is_singular( 'post' ) ) {
			$recent = array_filter( $recent, static fn( \WP_Post $story ): bool => $story->ID !== get_queried_object_id() );
		}
		$items = 'full' === $context ? $stories : array_slice( $recent, 0, 3 );
		ob_start();
		include dirname( MSC_FILE ) . '/views/editorial-coverage.php';
		return (string) ob_get_clean();
	}
}
