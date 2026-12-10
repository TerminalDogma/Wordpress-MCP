<?php
namespace MSC;

final class AffiliateEditor {
	private const NONCE = 'msc_affiliate_editor';

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'add_meta_boxes', array( self::class, 'boxes' ), 10, 2 );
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
				) );
				return array_map( static fn( \WP_Post $item ): array => array(
					'id' => $item->ID, 'title' => Presentation::text( AffiliateLists::title( $item ) ),
				), $items );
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
			$row['title'] = AffiliateLists::available_item( $item )
				? Presentation::text( AffiliateLists::title( $item ) ) : 'Unavailable item';
		}
		unset( $row );
		return $entries;
	}

	private static function script( string $asset, array $deps, array $configuration ): void {
		$css = 'assets/item-lists.css';
		wp_enqueue_style( 'msc-item-lists-editor', plugins_url( $css, MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/' . $css ) );
		$handle = 'msc-' . basename( $asset, '.js' );
		wp_enqueue_script( $handle, plugins_url( $asset, MSC_FILE ), $deps, (string) filemtime( dirname( MSC_FILE ) . '/' . $asset ), true );
		wp_add_inline_script( $handle, 'window.mscAffiliateEditor=' . wp_json_encode(
			$configuration, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		) . ';', 'before' );
	}

	public static function list_assets(): void {
		$post = get_post();
		if ( ! $post || ! self::access( $post->ID, AffiliateLists::TYPE ) ) { return; }
		self::script( 'assets/affiliate-list.js', array( 'wp-api-fetch', 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins' ), array(
			'post' => $post->ID, 'max' => AffiliateLists::MAX_ITEMS, 'field' => AffiliateLists::FIELD,
			'itemsUrl' => admin_url( 'edit.php?post_type=' . AffiliateLists::ITEM ),
		) );
	}

	public static function boxes( string $type, \WP_Post $post ): void {
		if ( ! Permissions::edit_post( $post->ID ) ) { return; }
		if ( AffiliateLists::ITEM === $type ) {
			add_meta_box( 'msc-amazon-item', 'Amazon product', array( self::class, 'item_box' ), $type, 'normal', 'high' );
			self::script( 'assets/amazon-item.js', array( 'wp-api-fetch' ), array( 'post' => $post->ID ) );
		} elseif ( AffiliateLists::TYPE === $type && ! use_block_editor_for_post( $post ) ) {
			add_meta_box( 'msc-item-list', 'List items', array( self::class, 'list_box' ), $type, 'normal' );
			self::script( 'assets/affiliate-list.js', array( 'wp-api-fetch', 'wp-components', 'wp-element' ), array(
				'post' => $post->ID, 'max' => AffiliateLists::MAX_ITEMS,
				'selected' => self::selected( $post->ID ), 'itemsUrl' => admin_url( 'edit.php?post_type=' . AffiliateLists::ITEM ),
			) );
		}
	}

	public static function item_box( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE . '_' . $post->ID, 'msc_affiliate_nonce' );
		$ref = AffiliateLists::product( $post->ID );
		$link = $ref ? AmazonCatalog::link( $ref ) : '';
		$value = ( $ref['tag'] ?? '' ) && $link ? $link : ( $ref['asin'] ?? '' );
		if ( $ref && '' === ( $ref['tag'] ?? '' ) && $ref['market'] !== AmazonCatalog::config()['market'] ) {
			$value = 'https://www.' . $ref['market'] . '/dp/' . $ref['asin'];
		}
		$shortcode = sprintf( '[%s id="%d"]', AffiliateLists::SHORTCODE, $post->ID );
		$catalog = AmazonCatalog::enabled();
		$google = ImageSearch::configured();
		?>
		<div class="msc-affiliate-editor" data-msc-amazon-editor>
			<p>Use the post title and editor for your own product name and recommendation. The featured image can provide your own artwork.</p>
			<div class="msc-workspace-header msc-amazon-lookup">
				<h3>Import an Amazon product</h3>
				<p class="description">Paste an Amazon product URL to load its details automatically. Review the preview before using it.</p>
				<div class="msc-amazon-actions">
					<label class="screen-reader-text" for="msc-amazon-lookup">Product name, ASIN, or Amazon product URL</label>
					<input class="regular-text" type="search" id="msc-amazon-lookup" autocomplete="off" maxlength="2048" placeholder="Paste an Amazon URL or search by product name">
					<?php if ( $catalog ) : ?><button type="button" class="button" data-msc-amazon-search="catalog">Search Amazon</button><?php endif; ?>
					<?php if ( $google ) : ?><button type="button" class="button" data-msc-amazon-search="google">Find listings with Google</button><?php endif; ?>
					<a class="button" href="<?php echo esc_url( AmazonCatalog::storefront_search_url() ); ?>" target="_blank" rel="noopener" data-msc-amazon-storefront>Open Amazon search<span class="screen-reader-text"> (opens in a new tab)</span></a>
				</div>
				<?php if ( $google ) : ?>
					<p class="description">Google finds Amazon listings. Open the listing to check the product and add your own description and artwork.</p>
				<?php endif; ?>
				<p class="description">You can also paste an ASIN or the full product URL below. To use an existing tracking tag, paste the full SiteStripe link.</p>
				<?php if ( ! $catalog && current_user_can( 'manage_options' ) ) : ?><p><a href="<?php echo esc_url( AmazonCatalog::settings_url() ); ?>">Amazon Items settings</a></p><?php endif; ?>
				<p role="status" data-msc-amazon-status></p>
				<div class="msc-amazon-results" data-msc-amazon-results></div>
			</div>
			<p>
				<label for="msc-amazon-reference"><strong>Selected product</strong></label><br>
				<input class="regular-text" type="text" id="msc-amazon-reference" name="msc_amazon_reference" maxlength="500" value="<?php echo esc_attr( $value ); ?>" placeholder="Amazon product URL or ASIN">
			</p>
			<p class="description">Review the product, then save or publish this item to use it in lists and shortcodes.</p>
			<?php if ( $link ) : ?><p><a href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener">Open saved Amazon link</a></p><?php endif; ?>
			<p><label for="msc-item-shortcode"><strong>Article shortcode</strong></label><br>
			<input id="msc-item-shortcode" class="regular-text code" type="text" readonly value="<?php echo esc_attr( $shortcode ); ?>">
			<button type="button" class="button" data-msc-copy-shortcode>Copy shortcode</button></p>
			<p role="status" data-msc-copy-status></p>
		</div>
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
		if ( null === $ref || ! AffiliateLists::save_product( $post, $ref ) ) { self::save_error(); }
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
		if ( isset( $_GET['msc_affiliate_error'] ) && current_user_can( Permissions::EDITOR ) ) {
			wp_admin_notice( 'The affiliate item settings could not be saved. Check the Amazon reference or selected list items.', array( 'type' => 'error' ) );
		}
	}
}
