<?php
namespace MSC;

/** Site-local shopping guides and reusable product cards. */
final class AffiliateLists {
	public const TYPE = 'msc_item_list';
	public const ITEM = 'msc_affiliate_item';
	public const FIELD = 'msc_item_list_entries';
	public const BLOCK = 'msc/affiliate-items';
	public const SHORTCODE = 'affiliate_item';
	public const MAX_ITEMS = 30;
	public const POST_MAX = 3;
	public const LAYOUTS = array( 'compact', 'normal', 'expanded' );
	private const SLUG = 'post';
	private const LEGACY_SLUGS = array( 'affiliate-posts', 'item-lists' );
	private const ROUTE_VERSION = 3;
	private const ENTRIES = '_msc_item_list_entries';
	private const PRODUCT = '_msc_amazon_item_ref';
	private const IMPORTED_PHOTO = '_msc_affiliate_imported_photo';
	private const EDITORIAL = '_msc_affiliate_editorial';
	public const REFRESH = 'msc_refresh_affiliate_item';

	/** One entry per active the_content filter, including nested renders. */
	private static array $content_renders = array();

	public static function boot(): void {
		AmazonCatalog::boot();
		AffiliateEditor::boot();
		add_action( 'init', array( self::class, 'register' ), 9 );
		add_action( 'init', array( self::class, 'rewrites' ), 25 );
		add_filter( 'rewrite_rules_array', array( self::class, 'legacy_routes' ) );
		add_action( 'template_redirect', array( self::class, 'redirect_legacy' ), 1 );
		add_action( self::REFRESH, array( self::class, 'refresh' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'the_content', array( self::class, 'start_content_render' ), 8 );
		add_filter( 'the_content', array( self::class, 'append_list' ), 22 );
	}

	public static function register(): void {
		register_post_type( self::TYPE, array(
			'labels' => array( 'name' => 'Affiliate Posts', 'singular_name' => 'Affiliate Post', 'add_new_item' => 'Add Affiliate Post', 'edit_item' => 'Edit Affiliate Post' ),
			'public' => true, 'show_in_rest' => true, 'has_archive' => self::SLUG,
			'rewrite' => array( 'slug' => self::SLUG, 'with_front' => false ), 'menu_icon' => 'dashicons-list-view',
			'capability_type' => 'post', 'map_meta_cap' => true, 'capabilities' => array( 'edit_posts' => Permissions::EDITOR ),
			'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'revisions' ),
			'template' => array( array( 'core/paragraph', array( 'placeholder' => 'Write the introduction…' ) ), array( self::BLOCK ) ),
		) );
		register_post_type( self::ITEM, array(
			'labels' => array( 'name' => 'Affiliate Items', 'singular_name' => 'Affiliate Item', 'add_new_item' => 'Add Affiliate Item', 'edit_item' => 'Edit Affiliate Item' ),
			'public' => false, 'show_ui' => true, 'show_in_menu' => 'edit.php?post_type=' . self::TYPE,
			'has_archive' => false, 'rewrite' => false, 'capability_type' => 'post', 'map_meta_cap' => true,
			'capabilities' => array( 'edit_posts' => Permissions::EDITOR ),
			'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
		) );
		register_block_type( self::BLOCK, array(
			'api_version' => 3, 'uses_context' => array( 'postId' ),
			'attributes' => array(
				'items' => array( 'type' => 'array', 'maxItems' => self::POST_MAX ),
				'cardLayout' => array( 'type' => 'string', 'enum' => self::LAYOUTS ),
			),
			'render_callback' => array( self::class, 'render_block' ),
		) );
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	public static function rewrites(): void {
		if ( self::ROUTE_VERSION === (int) get_option( 'msc_item_list_routes' ) ) { return; }
		flush_rewrite_rules( false );
		update_option( 'msc_item_list_routes', self::ROUTE_VERSION, false );
	}

	/** Mirror WordPress's own routes for the old slug, including pagination and feeds. */
	public static function legacy_routes( array $rules ): array {
		$aliases = array();
		foreach ( $rules as $pattern => $query ) {
			if ( ! str_starts_with( $pattern, self::SLUG . '/' )
				|| ! preg_match( '/[?&](?:post_type=' . self::TYPE . '(?:&|$)|' . self::TYPE . '=)/', $query ) ) { continue; }
			foreach ( self::LEGACY_SLUGS as $slug ) {
				$aliases[ $slug . substr( $pattern, strlen( self::SLUG ) ) ] = $query;
			}
		}
		return $aliases + $rules;
	}

	public static function redirect_legacy(): void {
		global $wp;
		$slug = explode( '/', $wp->request ?? '', 2 )[0];
		if ( ! in_array( $slug, self::LEGACY_SLUGS, true )
			|| ! str_starts_with( $wp->matched_rule ?? '', $slug . '/' )
			|| ( ! is_singular( self::TYPE ) && ! is_post_type_archive( self::TYPE ) && ! is_feed() ) ) { return; }

		$path = '/' . self::SLUG . substr( $wp->request, strlen( $slug ) );
		$url = home_url( user_trailingslashit( $path ) );
		$query = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_QUERY );
		if ( is_string( $query ) && '' !== $query ) { $url .= '?' . $query; }
		if ( wp_safe_redirect( $url, 301 ) ) { exit; }
	}

	public static function entries( int $post_id ): array {
		$value = get_post_meta( $post_id, self::ENTRIES, true );
		return is_array( $value ) ? self::clean_entries( $value ) : array();
	}

	/** Ordinary posts keep a small, independent selection in each block. */
	public static function post_entries( array $attributes ): array {
		$items = $attributes['items'] ?? null;
		if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) > self::POST_MAX ) { return array(); }
		return self::clean_entries( $items );
	}

	public static function post_layout( array $attributes ): string {
		$layout = $attributes['cardLayout'] ?? 'normal';
		return in_array( $layout, self::LAYOUTS, true ) ? $layout : 'normal';
	}

	private static function clean_entries( array $value ): array {
		$entries = array();
		foreach ( $value as $entry ) {
			$id = $entry['id'] ?? null;
			if ( is_int( $id ) && $id > 0 && ! isset( $entries[ $id ] ) ) {
				$label = is_string( $entry['label'] ?? null ) ? $entry['label'] : '';
				$entries[ $id ] = array( 'id' => $id, 'label' => mb_substr( sanitize_text_field( $label ), 0, 80 ) );
			}
		}
		return array_values( $entries );
	}

	public static function product( int $post_id ): array {
		$value = get_post_meta( $post_id, self::PRODUCT, true );
		return is_array( $value ) ? $value : array();
	}

	/** Search existing references without copying temporary catalog data into permanent metadata. */
	public static function brand_matches( string $term ): array {
		global $wpdb;
		$ids = array();
		$after = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta}
				WHERE meta_key = %s AND post_id > %d ORDER BY post_id LIMIT 200",
				self::PRODUCT, $after
			) );
			$refs = array();
			foreach ( $rows as $row ) {
				$after = (int) $row->post_id;
				$ref = maybe_unserialize( $row->meta_value );
				if ( is_array( $ref ) && isset( $ref['asin'], $ref['market'] ) ) { $refs[ $after ] = $ref; }
			}
			AmazonCatalog::prime_cached_products( $refs );
			foreach ( $refs as $id => $ref ) {
				$brand = $ref['details']['brand'] ?? AmazonCatalog::cached( $ref )['brand'] ?? '';
				if ( is_string( $brand ) && false !== mb_stripos( $brand, $term ) ) { $ids[] = $id; }
			}
		} while ( 200 === count( $rows ) );
		return $ids;
	}

	public static function available_item( ?\WP_Post $item ): bool {
		return $item && self::ITEM === $item->post_type && 'publish' === $item->post_status && '' === $item->post_password;
	}

	public static function save_entries( int $list, array $entries ): true|\WP_Error {
		$stored_ids = array_column( self::entries( $list ), 'id' );
		$value = array();
		foreach ( $entries as $entry ) {
			$id = is_array( $entry ) && is_int( $entry['id'] ?? null ) ? $entry['id'] : 0;
			if ( $id < 1 ) {
				return new \WP_Error( 'msc_item_invalid', 'Choose a valid affiliate item.', array( 'status' => 400 ) );
			}
			if ( isset( $value[ $id ] ) ) { continue; }
			// Retain an existing reference if its item was temporarily unpublished.
			if ( ! in_array( $id, $stored_ids, true ) && ! self::available_item( get_post( $id ) ) ) {
				return new \WP_Error( 'msc_item_unavailable', 'Choose published affiliate items for this list.', array( 'status' => 400 ) );
			}
			$value[ $id ] = array( 'id' => $id, 'label' => mb_substr( sanitize_text_field( $entry['label'] ?? '' ), 0, 80 ) );
			if ( count( $value ) > self::MAX_ITEMS ) {
				return new \WP_Error( 'msc_item_list_full', 'An Affiliate Post can contain up to 30 items.', array( 'status' => 400 ) );
			}
		}
		$value = array_values( $value );
		update_post_meta( $list, self::ENTRIES, wp_slash( $value ) );
		return self::entries( $list ) === $value ? true
			: new \WP_Error( 'msc_item_list_save', 'The ordered items could not be saved. Try again.', array( 'status' => 500 ) );
	}

	public static function save_product( \WP_Post $post, array $reference ): bool {
		$previous = self::product( $post->ID );
		if ( $reference ) {
			update_post_meta( $post->ID, self::PRODUCT, wp_slash( $reference ) );
		} else {
			delete_post_meta( $post->ID, self::PRODUCT );
		}
		if ( self::product( $post->ID ) !== $reference ) { return false; }
		$editorial = array( 'details' => true, 'specs' => true, 'card_type' => true );
		if ( array_diff_key( $previous, $editorial ) !== array_diff_key( $reference, $editorial ) ) {
			wp_clear_scheduled_hook( self::REFRESH, array( $post->ID ) );
		}
		if ( self::available_item( $post ) && $reference ) {
			self::queue_refresh( $post->ID, empty( AmazonCatalog::product_data( $reference )['image'] ) ? 15 : 20 * HOUR_IN_SECONDS );
		}
		return true;
	}

	private static function product_identity( array $ref ): string {
		return isset( $ref['market'], $ref['asin'] ) ? $ref['market'] . ':' . $ref['asin'] : '';
	}

	/** Download the selected product photo once and leave manually chosen artwork alone. */
	public static function save_photo( \WP_Post $post ): true|\WP_Error {
		if ( self::ITEM !== $post->post_type || ! Permissions::edit_post( $post->ID ) ) {
			return new \WP_Error( 'msc_affiliate_photo_permission', 'You cannot edit this affiliate item.' );
		}

		return self::persist_indexed_photo( $post );
	}

	private static function persist_indexed_photo( \WP_Post $post ): true|\WP_Error {
		try {
			return Database::lock( 'affiliate-photo-' . get_current_blog_id() . '-' . $post->ID, static function () use ( $post ) {
				$ref = self::product( $post->ID );
				$identity = self::product_identity( $ref );
				$thumbnail = (int) get_post_thumbnail_id( $post );
				if ( $thumbnail ) {
					$imported = get_post_meta( $thumbnail, self::IMPORTED_PHOTO, true );
					if ( ! $imported || wp_get_post_parent_id( $thumbnail ) !== $post->ID || $imported === $identity ) { return true; }
					// A photo imported for the previous ASIN should not represent its replacement.
					delete_post_thumbnail( $post );
				}

				$url = AmazonCatalog::indexed_photo_for_save( $ref );
				if ( ! $url ) { return true; }
				$source = 'https://www.' . $ref['market'] . '/dp/' . $ref['asin'];
				$media = MediaImport::import_affiliate_photo( $post, $url, self::title( $post ), $source );
				$id = $media['attachment_id'];
				update_post_meta( $id, self::IMPORTED_PHOTO, $identity );

				// A concurrent save may have selected another product or assigned a manual photo.
				wp_cache_delete( $post->ID, 'post_meta' );
				if ( $identity !== self::product_identity( self::product( $post->ID ) ) || get_post_thumbnail_id( $post ) ) {
					wp_delete_attachment( $id, true );
					return true;
				}
				if ( ! set_post_thumbnail( $post, $id ) ) {
					wp_delete_attachment( $id, true );
					return new \WP_Error( 'msc_affiliate_photo_save', 'WordPress could not attach the imported product photo.' );
				}
				return true;
			} );
		} catch ( \InvalidArgumentException | \RuntimeException $error ) {
			return new \WP_Error( 'msc_affiliate_photo_import', $error->getMessage() );
		}
	}

	private static function queue_refresh( int $post_id, int $delay ): void {
		$args = array( $post_id );
		if ( AmazonCatalog::can_refresh( self::product( $post_id ) ) && ! wp_next_scheduled( self::REFRESH, $args ) ) {
			wp_schedule_single_event( time() + $delay, self::REFRESH, $args );
		}
	}

	public static function refresh( int $post_id ): void {
		$ref = self::product( $post_id );
		if ( ! self::available_item( get_post( $post_id ) ) || ! AmazonCatalog::can_refresh( $ref ) ) { return; }
		$refreshed = AmazonCatalog::refresh_product( $ref );
		if ( $refreshed && ! get_post_thumbnail_id( $post_id ) ) {
			$post = get_post( $post_id );
			if ( self::available_item( $post ) && is_wp_error( self::persist_indexed_photo( $post ) ) ) {
				$refreshed = false;
			}
		}
		self::queue_refresh( $post_id, $refreshed ? 20 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	}

	public static function assets(): void {
		$post = get_queried_object();
		if ( is_singular( self::TYPE ) || ( $post instanceof \WP_Post
			&& ( has_block( self::BLOCK, $post ) || has_shortcode( $post->post_content, self::SHORTCODE ) ) ) ) {
			self::assets_for_cards();
		}
	}

	private static function assets_for_cards(): void {
		$asset = 'assets/item-lists.css';
		wp_enqueue_style( 'msc-item-lists', plugins_url( $asset, MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/' . $asset ) );
		$script = 'assets/affiliate-images.js';
		wp_enqueue_script( 'msc-affiliate-images', plugins_url( $script, MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/' . $script ), true );
	}

	public const DISCLOSURES = array(
		'amazon' => 'As an Amazon Associate, we earn from qualifying purchases. Amazon and the Amazon logo are trademarks of Amazon.com, Inc. or its affiliates.',
		'other' => 'We may earn a commission when you buy through retailer links.',
	);

	private static function disclosure( array $retailers ): string {
		if ( ! $retailers ) { return ''; }
		$messages = array_intersect_key( self::DISCLOSURES, $retailers );
		return '<p class="msc-shopping-disclosure">' . esc_html( implode( ' ', $messages ) ) . '</p>';
	}

	/** Collect linked retailers for this article, or disclose directly below a standalone render. */
	private static function card_disclosure( array $retailers ): string {
		$render = array_key_last( self::$content_renders );
		if ( null === $render ) { return self::disclosure( $retailers ); }
		self::$content_renders[ $render ]['retailers'] += $retailers;
		return '';
	}

	public static function shortcode( $attributes ): string {
		if ( is_feed() ) { return ''; }
		$attributes = shortcode_atts( array( 'id' => '' ), $attributes, self::SHORTCODE );
		$id = absint( $attributes['id'] );
		$item = $id ? get_post( $id ) : null;
		if ( ! self::available_item( $item ) ) { return ''; }
		self::assets_for_cards();
		$card = self::card( $item );
		return '<div class="msc-shopping-guide msc-shopping-guide--embed">' . $card['html'] . self::card_disclosure( $card['retailers'] ) . '</div>';
	}

	public static function start_content_render( string $content ): string {
		self::$content_renders[] = array( 'lists' => array(), 'retailers' => array() );
		return $content;
	}

	public static function append_list( string $content ): string {
		$render = array_key_last( self::$content_renders );
		$id = get_the_ID();
		// Legacy Affiliate Posts without a block also contribute to the same footer.
		if ( ! is_admin() && ! is_feed() && is_singular( self::TYPE ) && in_the_loop() && is_main_query()
			&& $id === get_queried_object_id() && ! post_password_required() && ! isset( self::$content_renders[ $render ]['lists'][ $id ] ) ) {
			$content .= self::render_list( self::entries( $id ) );
		}
		$rendered = array_pop( self::$content_renders );
		return $content . self::disclosure( $rendered['retailers'] ?? array() );
	}

	public static function render_block( array $attributes, string $content, \WP_Block $block ): string {
		$id = (int) ( $block->context['postId'] ?? get_the_ID() );
		if ( ! $id || is_feed() || post_password_required( $id ) ) { return ''; }
		if ( 'post' === get_post_type( $id ) ) {
			return self::render_list( self::post_entries( $attributes ), self::post_layout( $attributes ) );
		}
		if ( self::TYPE !== get_post_type( $id ) ) { return ''; }
		$render = array_key_last( self::$content_renders );
		if ( null !== $render ) {
			if ( isset( self::$content_renders[ $render ]['lists'][ $id ] ) ) { return ''; }
			self::$content_renders[ $render ]['lists'][ $id ] = true;
		}
		return self::render_list( self::entries( $id ) );
	}

	private static function render_list( array $entries, ?string $layout = null ): string {
		if ( ! $entries ) { return ''; }

		$ids = array_column( $entries, 'id' );
		_prime_post_caches( $ids, false, true );
		$cards = '';
		$retailers = array();
		$rank = 0;
		foreach ( $entries as $entry ) {
			$item = get_post( $entry['id'] );
			if ( ! self::available_item( $item ) ) { continue; }
			++$rank;
			$card = self::card( $item, $entry['label'], $layout ? 0 : $rank, $layout ?? 'expanded' );
			$cards .= '<li>' . $card['html'] . '</li>';
			$retailers += $card['retailers'];
		}
		if ( ! $cards ) { return ''; }
		$disclosure = self::card_disclosure( $retailers );
		if ( $layout ) {
			self::assets_for_cards();
			$variant = $rank > 1 ? ' msc-shopping-guide--compare' : ( 'expanded' !== $layout ? ' msc-shopping-guide--strip' : '' );
			return '<section class="msc-shopping-guide msc-shopping-guide--inline' . $variant . '" aria-label="Recommended items" data-layout="' . esc_attr( $layout )
				. '" data-count="' . $rank . '">'
				. ( $rank > 1 ? '<p class="msc-shopping-scroll">Scroll to compare all ' . $rank . ' items →</p>' : '' )
				. '<ul class="msc-shopping-list"'
				. ( $rank > 1 ? ' tabindex="0" aria-label="Compare products"' : '' ) . '>' . $cards . '</ul>' . $disclosure . '</section>';
		}
		return '<section class="msc-shopping-guide" aria-label="Recommended items">'
			. '<ol class="msc-shopping-list">' . $cards . '</ol>' . $disclosure . '</section>';
	}

	public static function title( \WP_Post $item, ?array $record = null ): string {
		$title = trim( $item->post_title );
		$ref = self::product( $item->ID );
		if ( '' === $title || $title === AmazonCatalog::default_title( $ref['asin'] ?? '' ) ) {
			$record ??= AmazonCatalog::product_data( $ref );
			return $record['title'] ?? ( $title ?: 'Amazon item' );
		}
		return $title;
	}

	public static function editorial( int $post_id ): array {
		$value = get_post_meta( $post_id, self::EDITORIAL, true );
		return is_array( $value ) ? $value : array();
	}

	public static function save_editorial( int $post_id, array $input ): bool {
		$notes = array();
		if ( is_string( $input['blurb'] ?? null ) ) {
			$notes['blurb'] = trim( sanitize_textarea_field( $input['blurb'] ) );
		}
		foreach ( array( 'pros', 'cons' ) as $field ) {
			if ( ! is_string( $input[ $field ] ?? null ) ) { continue; }
			$lines = preg_split( '/\R/u', sanitize_textarea_field( $input[ $field ] ) ) ?: array();
			$notes[ $field ] = array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
		}
		$notes = array_filter( $notes );
		if ( $notes ) {
			update_post_meta( $post_id, self::EDITORIAL, wp_slash( $notes ) );
		} else {
			delete_post_meta( $post_id, self::EDITORIAL );
		}
		return self::editorial( $post_id ) === $notes;
	}

	public static function image_url( \WP_Post $item, string $size = 'medium' ): string {
		$image = get_the_post_thumbnail_url( $item, $size );
		return $image ?: ( AmazonCatalog::product_data( self::product( $item->ID ) )['image'] ?? '' );
	}

	private static function review_card( int $product ): ?array {
		$review = Reviews::affiliate_review( $product );
		if ( ! $review ) { return null; }
		$score = ( Reviews::product( $review->ID )->ID ?? 0 ) === $product
			? Reviews::score( get_post_meta( $review->ID, '_msc_review_score', true ) ) : null;
		$award = null === $score ? '' : Reviews::award( $score );
		return array(
			'url' => get_permalink( $review ), 'title' => Presentation::text( get_the_title( $review ) ),
			'score' => null === $score ? '' : Reviews::number( $score ) . '/10',
			'award' => 'copper' === $award ? 'bronze' : $award,
		);
	}

	public static function cached_product_data( \WP_Post $item, array $ref ): array {
		$data = AmazonCatalog::product_data( $ref );
		if ( self::available_item( $item ) && ( ! $data || ( empty( $data['image'] ) && ! has_post_thumbnail( $item ) ) ) ) {
			self::queue_refresh( $item->ID, 15 );
		}
		return $data;
	}

	public static function editor_card( \WP_Post $item ): array {
		$ref = self::product( $item->ID );
		$data = array_replace( self::cached_product_data( $item, $ref ), $ref['details'] ?? array() );
		$data['title'] = $data['title'] ?? self::title( $item, $data );
		$notes = self::editorial( $item->ID );
		$links = AffiliateRetailers::links( $item->ID, $data['link'] ?? AmazonCatalog::link( $ref ) );
		return array(
			'id' => $item->ID,
			'title' => Presentation::text( self::title( $item, $data ) ),
			'image' => get_the_post_thumbnail_url( $item, 'medium' ) ?: ( $data['image'] ?? '' ),
			'brand' => $data['brand'] ?? '',
			'description' => self::summary( $item, $data, $notes ),
			'pros' => $notes['pros'] ?? array(),
			'cons' => $notes['cons'] ?? array(),
			'affiliate' => (bool) $links,
			'retailers' => array_map( static fn( $link ) => array_diff_key( $link, array( 'url' => true ) ), $links ),
			'review' => self::review_card( $item->ID ),
			'features' => self::highlights( $data ),
		) + AffiliateCardProfiles::view( $data, $ref );
	}

	private static function highlights( array $data ): array {
		return array_map( static fn( string $feature ): string => wp_trim_words( $feature, 26 ), array_slice( $data['features'] ?? array(), 0, 2 ) );
	}

	private static function summary( \WP_Post $item, array $data, array $notes ): string {
		if ( ! empty( $notes['blurb'] ) ) { return $notes['blurb']; }
		$summary = trim( wp_strip_all_tags( strip_shortcodes( $item->post_excerpt ) ) );
		if ( '' === $summary ) { $summary = wp_trim_words( wp_strip_all_tags( strip_shortcodes( $item->post_content ) ), 65 ); }
		return $summary ?: ( $data['description'] ?? '' );
	}

	private static function card( \WP_Post $item, string $label = '', int $rank = 0, string $layout = 'expanded' ): array {
		$ref = self::product( $item->ID );
		$cached = self::cached_product_data( $item, $ref );
		$links = AffiliateRetailers::links( $item->ID, $cached['link'] ?? AmazonCatalog::link( $ref ) );
		$cached = array_replace( $cached, $ref['details'] ?? array() );

		$title = self::title( $item, $cached );
		$profile = AffiliateCardProfiles::view( $cached + array( 'title' => $title ), $ref );
		$notes = self::editorial( $item->ID );
		$summary = 'compact' === $layout ? '' : self::summary( $item, $cached, $notes );
		$review = self::review_card( $item->ID );
		$expanded = 'expanded' === $layout;
		$tradeoffs = $expanded ? array_intersect_key( $notes, array( 'pros' => true, 'cons' => true ) ) : array();
		$image = get_the_post_thumbnail( $item, 'medium', array( 'loading' => 'lazy' ) );
		if ( ! $image && ! empty( $cached['image'] ) ) {
			$image = '<img src="' . esc_url( $cached['image'] ) . '" loading="lazy" decoding="async" alt="' . esc_attr( $title ) . '">';
		}

		$retailers = array();
		ob_start();
		?>
		<article class="msc-shopping-card<?php if ( ! $image ) { echo ' msc-shopping-card--text'; } ?>" data-profile="<?php echo esc_attr( $profile['profile'] ); ?>">
			<?php if ( '' !== $label ) : ?>
				<div class="msc-shopping-header"><span class="msc-shopping-pick"><?php echo esc_html( $label ); ?></span></div>
			<?php endif; ?>
			<div class="msc-shopping-body">
				<?php if ( $image || $review ) : ?>
					<div class="msc-shopping-media">
						<?php if ( $image ) : ?>
							<div class="msc-shopping-image">
								<?php if ( $rank ) : ?><span class="msc-shopping-position" aria-hidden="true"><?php echo esc_html( (string) $rank ); ?></span><?php endif; ?>
								<?php if ( $links ) : ?>
									<a href="<?php echo esc_url( $links[0]['url'] ); ?>" rel="sponsored nofollow" aria-label="<?php echo esc_attr( 'View ' . $title . ' on ' . $links[0]['name'] ); ?>"><?php echo $image; ?></a>
								<?php else : ?>
									<?php echo $image; ?>
								<?php endif; ?>
							</div>
						<?php endif; ?>
						<?php if ( $review ) : ?>
							<?php
							$review_label = implode( ' ', array_filter( array( $review['score'], ucfirst( $review['award'] ), 'Read our review' ) ) );
							?>
							<a class="msc-shopping-review" data-award="<?php echo esc_attr( $review['award'] ); ?>" href="<?php echo esc_url( $review['url'] ); ?>" aria-label="<?php echo esc_attr( $review_label . ' · ' . $review['title'] ); ?>">
								<?php if ( $review['score'] ) : ?>
									<span class="msc-shopping-review-rating">
										<strong><?php echo esc_html( $review['score'] ); ?></strong>
										<?php if ( $review['award'] ) : ?><span class="msc-shopping-medal"><?php echo esc_html( ucfirst( $review['award'] ) ); ?></span><?php endif; ?>
									</span>
								<?php endif; ?>
								<span class="msc-shopping-review-cta">Read our review <span aria-hidden="true">→</span></span>
							</a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<div class="msc-shopping-copy">
					<h2 class="msc-shopping-title"><?php echo esc_html( $title ); ?></h2>
					<?php if ( $summary ) : ?>
						<p class="msc-shopping-summary"><?php echo esc_html( $summary ); ?></p>
					<?php endif; ?>
					<?php if ( $expanded && $profile['specs'] ) : ?>
						<dl class="msc-shopping-specs">
							<?php foreach ( $profile['specs'] as $spec ) : ?>
								<div><dt><?php echo esc_html( $spec['label'] ); ?></dt><dd><?php echo esc_html( $spec['value'] ); ?></dd></div>
							<?php endforeach; ?>
						</dl>
					<?php endif; ?>
					<?php if ( $expanded && ! empty( $cached['features'] ) ) : ?>
						<ul class="msc-shopping-features">
							<?php foreach ( self::highlights( $cached ) as $feature ) : ?>
								<li><?php echo esc_html( $feature ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( $tradeoffs ) : ?>
						<div class="msc-shopping-tradeoffs">
							<?php foreach ( $tradeoffs as $kind => $points ) : ?>
								<section data-kind="<?php echo esc_attr( $kind ); ?>">
									<h3><?php echo esc_html( ucfirst( $kind ) ); ?></h3>
									<ul>
										<?php foreach ( $points as $point ) : ?>
											<li><?php echo esc_html( $point ); ?></li>
										<?php endforeach; ?>
									</ul>
								</section>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( $links ) : ?>
				<div class="msc-shopping-actions">
					<?php foreach ( $links as $link ) :
						$kind = $link['amazon'] ? 'amazon' : 'other';
						$retailers[ $kind ] = true;
						?>
						<a class="msc-shopping-link" data-retailer="<?php echo esc_attr( $kind ); ?>" href="<?php echo esc_url( $link['url'] ); ?>" rel="sponsored nofollow" aria-label="<?php echo esc_attr( 'Available at ' . $link['name'] . ' · ' . $title ); ?>">
							<?php if ( $link['logo'] ) : ?>
								<img src="<?php echo esc_url( $link['logo'] ); ?>" alt="<?php echo esc_attr( $link['name'] ); ?>" decoding="async">
							<?php else : ?>
								<?php echo esc_html( $link['name'] ); ?>
							<?php endif; ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</article>
		<?php
		return array( 'html' => (string) ob_get_clean(), 'retailers' => $retailers );
	}
}
