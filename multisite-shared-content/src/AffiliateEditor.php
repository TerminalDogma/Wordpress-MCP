<?php
namespace MSC;

final class AffiliateEditor {
	private const NONCE = 'msc_affiliate_editor';

	public static function boot(): void {
		add_filter( 'posts_search', array( self::class, 'search_brands' ), 10, 2 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'add_meta_boxes', array( self::class, 'boxes' ), 10, 2 );
		add_action( 'enqueue_block_assets', array( self::class, 'block_styles' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'list_assets' ) );
		add_action( 'save_post_' . AffiliateLists::ITEM, array( self::class, 'save_item' ), 10, 2 );
		add_action( 'save_post_' . AffiliateLists::TYPE, array( self::class, 'save_list' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	public static function routes(): void {
		$schema = array(
			'type' => 'array', 'context' => array( 'edit' ), 'maxItems' => AffiliateLists::MAX_ITEMS,
			'items' => array( 'type' => 'object', 'required' => array( 'id' ), 'properties' => array(
				'id' => array( 'type' => 'integer', 'minimum' => 1 ),
				'label' => array( 'type' => 'string', 'maxLength' => 80 ),
				'title' => array( 'type' => 'string' ),
				'image' => array( 'type' => 'string' ),
				'brand' => array( 'type' => 'string' ),
				'description' => array( 'type' => 'string' ),
				'pros' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'cons' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'profile' => array( 'type' => 'string' ),
				'category' => array( 'type' => 'string' ),
				'affiliate' => array( 'type' => 'boolean' ),
				'retailers' => array( 'type' => 'array', 'items' => array(
					'type' => 'object', 'properties' => array(
						'name' => array( 'type' => 'string' ), 'logo' => array( 'type' => 'string' ), 'amazon' => array( 'type' => 'boolean' ),
					),
				) ),
				'review' => array( 'type' => array( 'object', 'null' ), 'properties' => array(
					'url' => array( 'type' => 'string' ), 'title' => array( 'type' => 'string' ),
					'score' => array( 'type' => 'string' ), 'award' => array( 'type' => 'string', 'enum' => array( '', 'gold', 'silver', 'bronze' ) ),
				) ),
				'features' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
				'specs' => array( 'type' => 'array', 'items' => array(
					'type' => 'object', 'properties' => array( 'label' => array( 'type' => 'string' ), 'value' => array( 'type' => 'string' ) ),
				) ),
			) ),
		);
		register_rest_field( AffiliateLists::TYPE, AffiliateLists::FIELD, array(
			'schema' => $schema,
			'get_callback' => static function ( array $data ): array {
				$id = (int) ( $data['id'] ?? 0 );
				return Permissions::edit_post( $id ) ? self::selected( $id ) : array();
			},
			'update_callback' => static function ( array $value, \WP_Post $post ): true|\WP_Error {
				if ( ! Permissions::edit_post( $post->ID ) ) { return self::denied(); }
				return AffiliateLists::save_entries( $post->ID, $value );
			},
		) );

		register_rest_route( 'msc/v1', '/affiliate-items/search', array(
			'methods' => 'GET',
			'permission_callback' => static fn( \WP_REST_Request $request ): bool => self::access( (int) $request['post'], AffiliateLists::TYPE ),
			'args' => array(
				'post' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
				'q' => array( 'type' => 'string', 'required' => true, 'minLength' => 2, 'maxLength' => 120 ),
			),
			'callback' => static function ( \WP_REST_Request $request ): array {
				$items = get_posts( array(
					'post_type' => AffiliateLists::ITEM, 'post_status' => 'publish', 'has_password' => false,
					's' => sanitize_text_field( $request['q'] ), 'search_columns' => array( 'post_title' ),
					'numberposts' => 20, 'orderby' => 'title', 'order' => 'ASC',
					'msc_affiliate_picker' => true, 'suppress_filters' => false,
				) );
				return array_map( array( AffiliateLists::class, 'editor_card' ), $items );
			},
		) );

		register_rest_route( 'msc/v1', '/affiliate-items/library', array(
			'methods' => 'GET',
			'permission_callback' => static fn( \WP_REST_Request $request ): bool => self::access( (int) $request['post'], 'post' ),
			'args' => array(
				'post' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
				'q' => array( 'type' => 'string', 'default' => '', 'maxLength' => 120 ),
				'page' => array( 'type' => 'integer', 'default' => 1, 'minimum' => 1 ),
				'include' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => AffiliateLists::POST_MAX,
					'items' => array( 'type' => 'integer', 'minimum' => 1 ) ),
			),
			'callback' => array( self::class, 'library' ),
		) );

		register_rest_route( 'msc/v1', '/affiliate-items/reviews', array(
			'methods' => 'GET',
			'permission_callback' => static fn( \WP_REST_Request $request ): bool => Reviews::enabled() && self::access( (int) $request['post'], AffiliateLists::ITEM ),
			'args' => array(
				'post' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
				'q' => array( 'type' => 'string', 'required' => true, 'minLength' => 2, 'maxLength' => 120 ),
			),
			'callback' => static function ( \WP_REST_Request $request ): array {
				$matches = get_posts( array(
					'post_type' => 'msc_review', 'post_status' => 'publish', 'has_password' => false,
					's' => sanitize_text_field( $request['q'] ), 'search_columns' => array( 'post_title' ),
					'numberposts' => 20, 'update_post_term_cache' => false,
				) );
				$matches = array_filter( $matches, array( Reviews::class, 'public_review' ) );
				return array_values( array_map( static fn( \WP_Post $review ): array => array(
					'id' => $review->ID, 'title' => Presentation::text( get_the_title( $review ) ),
				), $matches ) );
			},
		) );
		register_rest_route( 'msc/v1', '/affiliate-items/amazon', array(
			'methods' => 'POST',
			'permission_callback' => static fn( \WP_REST_Request $request ): bool => self::access( (int) $request['post'], AffiliateLists::ITEM ),
			'args' => array(
				'post' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
				'query' => array( 'type' => 'string', 'required' => true, 'minLength' => 2, 'maxLength' => 2048 ),
				'source' => array( 'type' => 'string', 'enum' => array( 'catalog', 'google', 'url' ), 'default' => 'catalog' ),
			),
			'callback' => static function ( \WP_REST_Request $request ): array|\WP_Error {
				$query = trim( $request['query'] );
				return match ( $request['source'] ) {
					'url' => AmazonCatalog::import_url( $query ),
					'google' => AmazonCatalog::web_lookup( sanitize_text_field( $query ) ),
					default => AmazonCatalog::lookup( sanitize_text_field( $query ) ),
				};
			},
		) );
	}

	/** Match a brand alongside WordPress's normal search, before limits and pagination. */
	public static function search_brands( string $search, \WP_Query $query ): string {
		global $wpdb;
		if ( ! $search || AffiliateLists::ITEM !== $query->get( 'post_type' )
			|| ! ( $query->get( 'msc_affiliate_picker' ) || ( is_admin() && $query->is_main_query() ) )
			|| ! current_user_can( Permissions::EDITOR ) ) { return $search; }
		$term = trim( (string) $query->get( 's' ) );
		if ( '' === $term ) { return $search; }
		$matches = AffiliateLists::brand_matches( $term );
		if ( ! $matches ) { return $search; }
		return " AND ( ( 1=1 $search ) OR {$wpdb->posts}.ID IN (" . implode( ',', array_map( 'intval', $matches ) ) . ') ) ';
	}

	public static function library( \WP_REST_Request $request ): array {
		$args = array( 'post_type' => AffiliateLists::ITEM, 'post_status' => 'publish', 'has_password' => false );
		// Load the full live preview only for the selected cards.
		if ( $request['include'] ) {
			$items = get_posts( $args + array( 'post__in' => $request['include'], 'orderby' => 'post__in' ) );
			return array( 'items' => array_map( array( AffiliateLists::class, 'editor_card' ), $items ) );
		}
		$size = 6;
		$items = get_posts( $args + array(
			's' => sanitize_text_field( $request['q'] ), 'search_columns' => array( 'post_title' ),
			'numberposts' => $size + 1, 'offset' => ( $request['page'] - 1 ) * $size,
			'msc_affiliate_picker' => true, 'suppress_filters' => false,
			'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ),
		) );
		return array(
			'more' => count( $items ) > $size,
			'items' => array_map( static fn( \WP_Post $item ): array => array(
				'id' => $item->ID, 'title' => Presentation::text( AffiliateLists::title( $item ) ),
				'image' => AffiliateLists::image_url( $item, 'thumbnail' ),
			), array_slice( $items, 0, $size ) ),
		);
	}

	private static function access( int $id, string $type ): bool {
		return Permissions::edit_post( $id ) && $type === get_post_type( $id );
	}

	private static function denied(): \WP_Error {
		return new \WP_Error( 'msc_affiliate_forbidden', 'Editor permission is required.', array( 'status' => 403 ) );
	}

	private static function selected( int $post_id ): array {
		$entries = AffiliateLists::entries( $post_id );
		if ( $entries ) { _prime_post_caches( array_column( $entries, 'id' ), false, false ); }
		foreach ( $entries as &$row ) {
			$id = (int) $row['id'];
			$item = $id ? get_post( $id ) : null;
			$row += AffiliateLists::available_item( $item )
				? AffiliateLists::editor_card( $item ) : array( 'title' => 'Unavailable item' );
		}
		unset( $row );
		return $entries;
	}

	private static function styles(): void {
		$css = 'assets/item-lists.css';
		wp_enqueue_style( 'msc-item-lists-editor', plugins_url( $css, MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/' . $css ) );
	}

	public static function block_styles(): void {
		if ( is_admin() && in_array( get_current_screen()?->post_type, array( AffiliateLists::TYPE, 'post' ), true )
			&& current_user_can( Permissions::EDITOR ) ) { self::styles(); }
	}

	private static function script( string $asset, array $deps, array $configuration ): void {
		self::styles();
		$handle = 'msc-' . basename( $asset, '.js' );
		wp_enqueue_script( $handle, plugins_url( $asset, MSC_FILE ), $deps, (string) filemtime( dirname( MSC_FILE ) . '/' . $asset ), true );
		wp_add_inline_script( $handle, 'window.mscAffiliateEditor=' . wp_json_encode(
			$configuration, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		) . ';', 'before' );
	}

	public static function list_assets(): void {
		$post = get_post();
		if ( ! $post || ! in_array( $post->post_type, array( AffiliateLists::TYPE, 'post' ), true ) || ! Permissions::edit_post( $post->ID ) ) { return; }
		$inline = 'post' === $post->post_type;
		self::script( 'assets/affiliate-list.js', array( 'wp-api-fetch', 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-element', 'wp-plugins' ), array(
			'post' => $post->ID, 'max' => $inline ? AffiliateLists::POST_MAX : AffiliateLists::MAX_ITEMS,
			'inline' => $inline, 'field' => AffiliateLists::FIELD, 'block' => AffiliateLists::BLOCK,
			'insertIntoExisting' => ! $inline && '' !== trim( $post->post_content ) && ! has_block( AffiliateLists::BLOCK, $post ),
			'itemsUrl' => admin_url( 'edit.php?post_type=' . AffiliateLists::ITEM ),
		) );
	}

	public static function boxes( string $type, \WP_Post $post ): void {
		if ( ! Permissions::edit_post( $post->ID ) ) { return; }
		if ( AffiliateLists::ITEM === $type ) {
			wp_enqueue_media( array( 'post' => $post->ID ) );
			add_meta_box( 'msc-amazon-item', 'Product and retailer links', array( self::class, 'item_box' ), $type, 'normal', 'high' );
			self::script( 'assets/amazon-item.js', array( 'wp-api-fetch' ), array(
				'post' => $post->ID, 'profiles' => AffiliateCardProfiles::TYPES,
			) );
		} elseif ( AffiliateLists::TYPE === $type && ! use_block_editor_for_post( $post ) ) {
			add_meta_box( 'msc-item-list', 'List items', array( self::class, 'list_box' ), $type, 'normal' );
			self::script( 'assets/affiliate-list.js', array( 'wp-api-fetch', 'wp-components', 'wp-element' ), array(
				'post' => $post->ID, 'max' => AffiliateLists::MAX_ITEMS,
				'selected' => self::selected( $post->ID ), 'itemsUrl' => admin_url( 'edit.php?post_type=' . AffiliateLists::ITEM ),
			) );
		}
	}

	private const PRODUCT_FIELDS = array( 'brand' => 'Brand', 'description' => 'Product description', 'features' => 'Key features' );

	public static function item_box( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE . '_' . $post->ID, 'msc_affiliate_nonce' );
		$ref = AffiliateLists::product( $post->ID );
		$catalog = AmazonCatalog::enabled();
		$google = ImageSearch::configured();
		$canonical = $ref ? 'https://www.' . $ref['market'] . '/dp/' . $ref['asin'] : '';
		$tagged = AmazonCatalog::link( $ref );
		$value = ! empty( $ref['tag'] ) && $tagged ? $tagged : $canonical;
		$data = array_replace( AffiliateLists::cached_product_data( $post, $ref ), $ref['details'] ?? array() );
		$link = $data['link'] ?? $tagged;
		$destination = $link ?: $canonical;
		$local_image = get_the_post_thumbnail_url( $post, 'medium' );
		$image = $local_image ?: ( $data['image'] ?? '' );
		$profile = $ref['card_type'] ?? '';
		$detected = AffiliateCardProfiles::detect( $data + array( 'title' => $post->post_title ) );
		$active = isset( AffiliateCardProfiles::TYPES[ $profile ] ) ? $profile : $detected;
		$facts = array_replace( AffiliateCardProfiles::facts( $data ), $ref['specs'] ?? array() );
		$shortcode = sprintf( '[%s id="%d"]', AffiliateLists::SHORTCODE, $post->ID );
		$notes = AffiliateLists::editorial( $post->ID );
		?>
		<div class="msc-affiliate-editor" data-msc-amazon-editor>
			<div class="msc-workspace-header msc-amazon-lookup">
				<h3>Import an Amazon product</h3>
				<label for="msc-amazon-lookup">Amazon product URL, name, or ASIN</label>
				<div class="msc-amazon-actions">
					<input type="search" id="msc-amazon-lookup" value="<?php echo esc_attr( $value ); ?>" autocomplete="off" maxlength="2048" placeholder="Paste an Amazon product link">
					<button type="button" class="button button-primary" data-msc-amazon-search="<?php echo $catalog ? 'catalog' : ( $google ? 'google' : 'url' ); ?>">Import product</button>
				</div>
				<?php if ( ! $catalog && ! $google ) : ?>
					<p class="description">Product details and photos need Creators API or the network’s Serper key. A product link still supplies the ASIN and tracking tag.</p>
				<?php endif; ?>
				<p role="status" data-msc-amazon-status></p>
				<div class="msc-amazon-results" data-msc-amazon-results></div>
			</div>
			<input type="hidden" id="msc-amazon-reference" name="msc_amazon_reference" value="<?php echo esc_attr( $value ); ?>">
			<input type="hidden" name="msc_amazon_source" value="<?php echo esc_attr( $ref['source'] ?? '' ); ?>" data-msc-amazon-source>
			<section class="msc-product-details" aria-labelledby="msc-product-details-title">
				<h3 id="msc-product-details-title">Product details</h3>
				<div class="msc-product-fields">
					<div class="msc-product-art">
						<strong>Product image</strong>
						<img data-msc-product-image alt="Product preview" <?php if ( $image ) { echo 'src="' . esc_url( $image ) . '"'; } else { echo 'hidden'; } ?>>
						<?php if ( $local_image ) : ?><p class="description">Saved in the Media Library.</p><?php endif; ?>
						<p class="description" data-msc-image-empty <?php if ( $image ) { echo 'hidden'; } ?>>No photo found for this listing.</p>
					</div>
					<div class="msc-product-data">
						<dl>
							<dt>Product name</dt><dd><a href="#title" data-msc-detail-display="title"><?php echo esc_html( $ref ? AffiliateLists::title( $post, $data ) : '—' ); ?></a></dd>
							<dt>ASIN</dt><dd data-msc-detail-display="asin"><?php echo esc_html( $ref['asin'] ?? '—' ); ?></dd>
							<dt>Marketplace</dt><dd data-msc-detail-display="market"><?php echo esc_html( $ref['market'] ?? '—' ); ?></dd>
							<dt>Amazon link</dt><dd><a data-msc-product-link href="<?php echo esc_url( $destination ); ?>" target="_blank" rel="noopener" <?php if ( ! $destination ) { echo 'hidden'; } ?>><?php echo $link ? 'Open affiliate link' : 'Open product listing'; ?></a></dd>
						</dl>
						<?php foreach ( self::PRODUCT_FIELDS as $field => $label ) :
							$text = $data[ $field ] ?? '';
							$text = is_array( $text ) ? implode( "\n", $text ) : $text;
							?>
							<label for="msc-item-<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $label ); ?></label>
							<textarea id="msc-item-<?php echo esc_attr( $field ); ?>" rows="<?php echo 'brand' === $field ? '1' : '3'; ?>" name="msc_amazon_details[<?php echo esc_attr( $field ); ?>]" data-msc-product-field="<?php echo esc_attr( $field ); ?>" placeholder="No <?php echo esc_attr( strtolower( $label ) ); ?> found"><?php echo esc_textarea( $text ); ?></textarea>
							<input type="hidden" name="msc_amazon_managed[<?php echo esc_attr( $field ); ?>]" data-msc-managed="<?php echo esc_attr( $field ); ?>" value="<?php echo array_key_exists( $field, $ref['details'] ?? array() ) ? '0' : '1'; ?>">
						<?php endforeach; ?>
						<p class="description">Put each feature on its own line.</p>
						<label for="msc-product-card-type">Card type</label>
						<select id="msc-product-card-type" name="msc_amazon_card_type" data-msc-detected="<?php echo esc_attr( $detected ); ?>">
							<option value="">Automatic · <?php echo esc_html( AffiliateCardProfiles::TYPES[ $detected ][0] ); ?></option>
							<?php foreach ( AffiliateCardProfiles::TYPES as $type => $definition ) : ?>
								<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $profile, $type ); ?>><?php echo esc_html( $definition[0] ); ?></option>
							<?php endforeach; ?>
						</select>
						<fieldset class="msc-product-spec-fields">
							<legend>Specifications</legend>
							<p class="description">Imported values appear here. You can correct any value or add a missing one.</p>
							<div class="msc-product-spec-grid">
								<?php foreach ( AffiliateCardProfiles::LABELS as $key => $label ) : ?>
									<div data-msc-spec-row="<?php echo esc_attr( $key ); ?>" <?php if ( ! in_array( $key, AffiliateCardProfiles::TYPES[ $active ][1], true ) ) { echo 'hidden'; } ?>>
										<label for="msc-product-spec-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
										<input type="text" id="msc-product-spec-<?php echo esc_attr( $key ); ?>" maxlength="120" name="msc_amazon_specs[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $facts[ $key ] ?? '' ); ?>" data-msc-spec-field>
										<input type="hidden" name="msc_amazon_spec_managed[<?php echo esc_attr( $key ); ?>]" value="<?php echo array_key_exists( $key, $ref['specs'] ?? array() ) ? '0' : '1'; ?>">
									</div>
								<?php endforeach; ?>
							</div>
						</fieldset>
					</div>
				</div>
			</section>
			<section class="msc-product-details" aria-labelledby="msc-retailers-title">
				<h3 id="msc-retailers-title">Retailer links</h3>
				<p>Amazon links come from the product above. Add a tracked HTTPS link for each additional retailer. Without a logo, the button shows the retailer’s name.</p>
				<div data-msc-retailers>
					<div class="msc-retailer msc-retailer--amazon" data-msc-amazon-retailer <?php if ( ! $destination ) { echo 'hidden'; } ?>>
						<img src="<?php echo esc_url( AffiliateRetailers::amazon_logo() ); ?>" alt="">
						<div>
							<strong>Amazon</strong>
							<span data-msc-amazon-tracking><?php echo $link ? 'Affiliate link' : 'Untagged listing · No public button'; ?></span>
							<a data-msc-amazon-url href="<?php echo esc_url( $destination ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $destination ); ?></a>
						</div>
						<a class="button" href="#msc-amazon-lookup">Change Amazon link</a>
					</div>
					<?php foreach ( AffiliateRetailers::saved( $post->ID ) as $index => $row ) { self::retailer_row( (string) $index, $row ); } ?>
				</div>
				<template id="msc-new-retailer"><?php self::retailer_row( 'INDEX', array( 'name' => '', 'url' => '', 'logo' => 0 ) ); ?></template>
				<button type="button" class="button" data-msc-add-retailer>Add retailer</button>
				<input type="hidden" name="msc_retailers_present" value="1">
			</section>
			<section class="msc-product-details msc-product-editorial" aria-labelledby="msc-product-editorial-title">
				<h3 id="msc-product-editorial-title">Card editorial</h3>
				<label for="msc-editorial-blurb">Blurb</label>
				<textarea id="msc-editorial-blurb" name="msc_affiliate_editorial[blurb]" rows="3" class="large-text" placeholder="Summarize who this product is for and why you’d pick it."><?php echo esc_textarea( $notes['blurb'] ?? '' ); ?></textarea>
				<p class="description" id="msc-editorial-points-help">Enter one point per line.</p>
				<div class="msc-editorial-points">
					<?php foreach ( array( 'pros' => 'Pros', 'cons' => 'Cons' ) as $key => $label ) : ?>
						<div>
							<label for="msc-editorial-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
							<textarea id="msc-editorial-<?php echo esc_attr( $key ); ?>" name="msc_affiliate_editorial[<?php echo esc_attr( $key ); ?>]" rows="4" class="large-text" aria-describedby="msc-editorial-points-help"><?php echo esc_textarea( implode( "\n", $notes[ $key ] ?? array() ) ); ?></textarea>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
			<?php if ( Reviews::enabled() ) : ?>
				<?php
				$review = Reviews::affiliate_review( $post->ID );
				$manual = $review && Reviews::selected_review( $post->ID ) === $review->ID;
				?>
				<section class="msc-product-details msc-product-editorial" data-msc-affiliate-review>
					<h3>Related review</h3>
					<p class="description">The latest published review of this item links automatically. Choose a review to override that link.</p>
					<label for="msc-affiliate-review-search">Find a published review</label>
					<input id="msc-affiliate-review-search" type="search" class="regular-text" autocomplete="off" maxlength="120">
					<input type="hidden" name="msc_affiliate_review" value="<?php echo $manual ? (int) $review->ID : 0; ?>">
					<p data-msc-review-status role="status"></p>
					<ul class="msc-amazon-results" data-msc-review-results></ul>
					<div class="msc-amazon-actions">
						<span data-msc-review-selection><?php echo esc_html( $review ? get_the_title( $review ) : 'Automatic' ); ?></span>
						<button type="button" class="button" data-msc-review-reset <?php if ( ! $manual ) { echo 'hidden'; } ?>>Use automatic link</button>
					</div>
				</section>
			<?php endif; ?>
			<p><label for="msc-item-shortcode"><strong>Article shortcode</strong></label><br>
			<input id="msc-item-shortcode" class="regular-text code" type="text" readonly value="<?php echo esc_attr( $shortcode ); ?>">
			<button type="button" class="button" data-msc-copy-shortcode>Copy shortcode</button></p>
			<p role="status" data-msc-copy-status></p>
		</div>
		<?php
	}

	private static function retailer_row( string $index, array $row ): void {
		$prefix = 'msc_retailers[' . $index . ']';
		$logo = $row['logo'] ? wp_get_attachment_image_url( $row['logo'], 'medium' ) : '';
		?>
		<fieldset class="msc-retailer">
			<label>Retailer name<input name="<?php echo esc_attr( $prefix ); ?>[name]" type="text" maxlength="80" required value="<?php echo esc_attr( $row['name'] ); ?>"></label>
			<label>Affiliate URL<input name="<?php echo esc_attr( $prefix ); ?>[url]" type="url" pattern="https://.+" placeholder="https://" required value="<?php echo esc_attr( $row['url'] ); ?>"></label>
			<a class="button" data-msc-open-retailer target="_blank" rel="noopener" <?php if ( $row['url'] ) { echo 'href="' . esc_url( $row['url'], array( 'https' ) ) . '"'; } else { echo 'hidden'; } ?>>Open link</a>
			<input name="<?php echo esc_attr( $prefix ); ?>[logo]" type="hidden" value="<?php echo $logo ? (int) $row['logo'] : 0; ?>">
			<img alt="Retailer logo" <?php if ( $logo ) { echo 'src="' . esc_url( $logo ) . '"'; } else { echo 'hidden'; } ?>>
			<button type="button" class="button" data-msc-choose-logo>Choose logo</button>
			<button type="button" class="button-link" data-msc-clear-logo <?php if ( ! $logo ) { echo 'hidden'; } ?>>Clear logo</button>
			<button type="button" class="button-link button-link-delete" data-msc-remove-retailer>Remove retailer</button>
		</fieldset>
		<?php
	}

	public static function list_box( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE . '_' . $post->ID, 'msc_affiliate_nonce' );
		echo '<div id="msc-item-list-editor"></div><input type="hidden" id="msc-item-list-entries" name="msc_item_list_entries" value="' . esc_attr( wp_json_encode( AffiliateLists::entries( $post->ID ) ) ) . '">';
	}

	private static function valid_save( \WP_Post $post ): bool {
		$nonce = $_POST['msc_affiliate_nonce'] ?? '';
		return is_string( $nonce ) && wp_verify_nonce( wp_unslash( $nonce ), self::NONCE . '_' . $post->ID )
			&& Permissions::edit_post( $post->ID ) && ! wp_is_post_revision( $post->ID ) && ! wp_is_post_autosave( $post->ID )
			&& ! ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE );
	}

	private static function save_error(): void {
		add_filter( 'redirect_post_location', static fn( string $url ): string => add_query_arg( 'msc_affiliate_error', '1', $url ) );
	}

	public static function save_item( int $post_id, \WP_Post $post ): void {
		$raw = $_POST['msc_amazon_reference'] ?? null;
		if ( ! self::valid_save( $post ) || ! is_string( $raw ) ) { return; }
		$input = trim( wp_unslash( $raw ) );
		$ref = '' === $input ? array() : AmazonCatalog::reference( $input );
		if ( null === $ref ) { self::save_error(); return; }
		if ( $ref ) {
			$profile = $_POST['msc_amazon_card_type'] ?? '';
			if ( is_string( $profile ) && isset( AffiliateCardProfiles::TYPES[ $profile ] ) ) { $ref['card_type'] = $profile; }
			$specs = is_array( $_POST['msc_amazon_specs'] ?? null ) ? wp_unslash( $_POST['msc_amazon_specs'] ) : array();
			$spec_modes = is_array( $_POST['msc_amazon_spec_managed'] ?? null ) ? $_POST['msc_amazon_spec_managed'] : array();
			foreach ( array_keys( AffiliateCardProfiles::LABELS ) as $key ) {
				if ( '0' === ( $spec_modes[ $key ] ?? '' ) && is_string( $specs[ $key ] ?? null ) ) {
					$ref['specs'][ $key ] = mb_substr( sanitize_text_field( $specs[ $key ] ), 0, 120 );
				}
			}
			if ( 'google' === ( $_POST['msc_amazon_source'] ?? '' ) ) { $ref['source'] = 'google'; }
			$values = is_array( $_POST['msc_amazon_details'] ?? null ) ? wp_unslash( $_POST['msc_amazon_details'] ) : array();
			$managed = is_array( $_POST['msc_amazon_managed'] ?? null ) ? $_POST['msc_amazon_managed'] : array();
			foreach ( array_keys( self::PRODUCT_FIELDS ) as $field ) {
				if ( '0' !== ( $managed[ $field ] ?? '' ) || ! is_string( $values[ $field ] ?? null ) ) { continue; }
				$text = mb_substr( sanitize_textarea_field( $values[ $field ] ), 0, 2000 );
				$ref['details'][ $field ] = 'features' === $field
					? array_slice( array_values( array_filter( array_map( 'trim', explode( "\n", $text ) ) ) ), 0, 5 )
					: ( 'brand' === $field ? mb_substr( sanitize_text_field( $text ), 0, 150 ) : $text );
			}
		}
		if ( '1' === ( $_POST['msc_retailers_present'] ?? '' )
			&& ! AffiliateRetailers::save( $post_id, wp_unslash( $_POST['msc_retailers'] ?? array() ) ) ) {
			add_filter( 'redirect_post_location', static fn( string $url ): string => add_query_arg( 'msc_retailer_error', '1', $url ) );
			return;
		}
		if ( ! AffiliateLists::save_product( $post, $ref ) ) { self::save_error(); return; }
		if ( is_wp_error( AffiliateLists::save_photo( $post ) ) ) {
			add_filter( 'redirect_post_location', static fn( string $url ): string => add_query_arg( 'msc_affiliate_photo_error', '1', $url ) );
		}
		$review = $_POST['msc_affiliate_review'] ?? null;
		if ( is_string( $review ) && ctype_digit( $review ) && ! Reviews::set_selected_review( $post_id, (int) $review ) ) {
			self::save_error();
		}
		$notes = $_POST['msc_affiliate_editorial'] ?? null;
		if ( is_array( $notes ) && ! AffiliateLists::save_editorial( $post_id, wp_unslash( $notes ) ) ) {
			self::save_error();
		}
	}

	public static function save_list( int $post_id, \WP_Post $post ): void {
		$raw = $_POST['msc_item_list_entries'] ?? null;
		if ( ! self::valid_save( $post ) || ! is_string( $raw ) ) { return; }
		$entries = json_decode( wp_unslash( $raw ), true, 8 );
		if ( ! is_array( $entries ) || ! array_is_list( $entries ) || is_wp_error( AffiliateLists::save_entries( $post_id, $entries ) ) ) {
			self::save_error();
		}
	}

	public static function notice(): void {
		if ( isset( $_GET['msc_retailer_error'] ) && current_user_can( Permissions::EDITOR ) ) {
			wp_admin_notice( 'Item settings were not saved. Check each retailer name, HTTPS affiliate link and logo.', array( 'type' => 'error' ) );
		}
		if ( isset( $_GET['msc_affiliate_photo_error'] ) && current_user_can( Permissions::EDITOR ) ) {
			wp_admin_notice( 'The item was saved. WordPress could not save its product photo to the Media Library. Save the item again to retry.', array( 'type' => 'warning' ) );
		}
		if ( isset( $_GET['msc_affiliate_error'] ) && current_user_can( Permissions::EDITOR ) ) {
			wp_admin_notice( 'The affiliate item settings could not be saved. Check the Amazon reference, related review, or selected list items.', array( 'type' => 'error' ) );
		}
	}
}
