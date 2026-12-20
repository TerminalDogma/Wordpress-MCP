<?php
namespace MSC;

/** Site-local Amazon Associates configuration and short-lived Creators API data. */
final class AmazonCatalog {
	public const OPTION = 'msc_amazon_catalog';
	private const ENDPOINT = 'https://creatorsapi.amazon/catalog/v1/';
	private const TOKEN_URLS = array(
		'3.1' => 'https://api.amazon.com/auth/o2/token',
		'3.2' => 'https://api.amazon.co.uk/auth/o2/token',
		'3.3' => 'https://api.amazon.co.jp/auth/o2/token',
	);
	private const MARKETS = array(
		'amazon.com' => 'United States', 'amazon.ca' => 'Canada', 'amazon.com.mx' => 'Mexico',
		'amazon.com.br' => 'Brazil', 'amazon.co.uk' => 'United Kingdom', 'amazon.de' => 'Germany',
		'amazon.fr' => 'France', 'amazon.it' => 'Italy', 'amazon.es' => 'Spain',
		'amazon.nl' => 'Netherlands', 'amazon.se' => 'Sweden', 'amazon.pl' => 'Poland',
		'amazon.com.be' => 'Belgium', 'amazon.ie' => 'Ireland', 'amazon.in' => 'India',
		'amazon.ae' => 'United Arab Emirates', 'amazon.sa' => 'Saudi Arabia', 'amazon.eg' => 'Egypt',
		'amazon.com.tr' => 'Türkiye', 'amazon.co.jp' => 'Japan', 'amazon.sg' => 'Singapore',
		'amazon.com.au' => 'Australia',
	);
	private const RESOURCES = array(
		'itemInfo.title', 'itemInfo.byLineInfo', 'itemInfo.features', 'itemInfo.classifications',
		'itemInfo.contentInfo', 'itemInfo.contentRating', 'itemInfo.manufactureInfo',
		'itemInfo.productInfo', 'itemInfo.technicalInfo', 'images.primary.large',
	);

	public static function boot(): void {
		add_action( 'admin_menu', static function (): void {
			add_options_page( 'Amazon Items', 'Amazon Items', 'manage_options', 'msc-amazon-items', array( self::class, 'screen' ) );
		} );
		add_action( 'admin_post_msc_amazon_catalog_settings', array( self::class, 'save' ) );
	}

	public static function config(): array {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), array(
			'market' => 'amazon.com',
			'tag' => '',
			'client' => '',
			'secret' => '',
			'version' => '3.1',
		) );
	}

	public static function enabled(): bool {
		$c = self::config();
		return '' !== $c['client'] && '' !== $c['secret'] && '' !== $c['tag']
			&& isset( self::MARKETS[ $c['market'] ], self::TOKEN_URLS[ $c['version'] ] );
	}

	private static function value( $input ): string {
		return is_string( $input ) ? trim( wp_unslash( $input ) ) : '';
	}

	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Site administrator permission is required.', '', array( 'response' => 403 ) ); }
		check_admin_referer( 'msc_amazon_catalog_settings' );
		$current = self::config();
		$market = self::value( $_POST['market'] ?? '' );
		$tag = self::value( $_POST['tag'] ?? '' );
		$client = self::value( $_POST['client'] ?? '' );
		$secret = self::value( $_POST['secret'] ?? '' );
		$version = self::value( $_POST['version'] ?? '' );
		$clear = isset( $_POST['clear_credentials'] );
		$status = 'saved';
		if ( ! isset( self::MARKETS[ $market ], self::TOKEN_URLS[ $version ] )
			|| ( '' !== $tag && '' === self::tag( $tag ) )
			|| strlen( $client ) > 256 || strlen( $secret ) > 512
			|| preg_match( '/[\x00-\x1f\x7f]/', $client . $secret ) ) {
			$status = 'invalid';
		} else {
			$credentials_changed = $client !== $current['client'] || $version !== $current['version'];
			if ( $clear || '' === $client ) {
				$client = $secret = '';
			} elseif ( '' === $secret && ! $credentials_changed ) {
				$secret = $current['secret'];
			}
			$settings = compact( 'market', 'tag', 'client', 'secret', 'version' );
			update_option( self::OPTION, $settings, false );
			if ( self::config() !== $settings ) { $status = 'storage'; }
		}
		wp_safe_redirect( add_query_arg( 'amazon_status', $status, self::settings_url() ) );
		exit;
	}

	public static function settings_url(): string {
		return admin_url( 'options-general.php?page=msc-amazon-items' );
	}

	public static function screen(): void {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Site administrator permission is required.', '', array( 'response' => 403 ) ); }
		$c = self::config();
		$status = sanitize_key( self::value( $_GET['amazon_status'] ?? '' ) );
		?>
		<div class="wrap msc">
			<header class="msc-workspace-header">
				<h1>Amazon Items</h1>
				<p>Amazon Associates settings for <?php echo esc_html( get_bloginfo( 'name' ) ); ?>.</p>
				<strong class="msc-workspace-badge"<?php if ( self::enabled() ) { echo ' data-status="publish"'; } ?>>
					<?php echo self::enabled() ? 'Product lookup configured' : 'Product lookup needs credentials'; ?>
				</strong>
			</header>
			<?php if ( 'saved' === $status ) : ?>
				<div class="notice notice-success"><p>Amazon settings saved.</p></div>
			<?php elseif ( 'invalid' === $status || 'storage' === $status ) : ?>
				<div class="notice notice-error"><p><?php echo 'storage' === $status ? 'WordPress could not save these settings.' : 'Check the marketplace, Associates tag, and credentials.'; ?></p></div>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="msc-workspace-header" autocomplete="off">
				<input type="hidden" name="action" value="msc_amazon_catalog_settings">
				<?php wp_nonce_field( 'msc_amazon_catalog_settings' ); ?>
				<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="msc-amazon-market">Marketplace</label></th><td>
					<select id="msc-amazon-market" name="market">
						<?php foreach ( self::MARKETS as $host => $name ) : ?>
							<option value="<?php echo esc_attr( $host ); ?>" <?php selected( $c['market'], $host ); ?>><?php echo esc_html( $name . ' · ' . $host ); ?></option>
						<?php endforeach; ?>
					</select>
				</td></tr>
				<tr><th scope="row"><label for="msc-amazon-tag">Associates tag</label></th><td>
					<input type="text" id="msc-amazon-tag" name="tag" maxlength="64" value="<?php echo esc_attr( $c['tag'] ); ?>" class="regular-text">
					<p class="description">Used for links you build from an ASIN. A product URL can supply its own tag.</p>
				</td></tr>
				<tr><th scope="row"><label for="msc-amazon-client">Creators API credential ID</label></th><td>
					<input type="text" id="msc-amazon-client" name="client" maxlength="256" value="<?php echo esc_attr( $c['client'] ); ?>" class="regular-text">
				</td></tr>
				<tr><th scope="row"><label for="msc-amazon-secret">Creators API credential secret</label></th><td>
					<input type="password" id="msc-amazon-secret" name="secret" maxlength="512" autocomplete="new-password" class="regular-text">
					<?php if ( $c['secret'] ) : ?>
						<p class="description">A secret is saved. Leave blank to keep it when the ID and version stay the same.</p>
						<label><input type="checkbox" name="clear_credentials" value="1"> Clear the saved credentials</label>
					<?php endif; ?>
				</td></tr>
				<tr><th scope="row"><label for="msc-amazon-version">Credential version</label></th><td>
					<select id="msc-amazon-version" name="version">
						<?php foreach ( array( '3.1' => '3.1 · North America', '3.2' => '3.2 · Europe', '3.3' => '3.3 · Far East' ) as $version => $name ) : ?>
							<option value="<?php echo esc_attr( $version ); ?>" <?php selected( $c['version'], $version ); ?>><?php echo esc_html( $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</td></tr>
				</table>
				<?php submit_button( 'Save Amazon settings' ); ?>
			</form>
		</div>
		<?php
	}

	public static function tag( $value ): string {
		return is_string( $value ) && preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D', $value ) ? $value : '';
	}

	public static function asin( $value ): string {
		$value = is_string( $value ) ? strtoupper( trim( $value ) ) : '';
		return preg_match( '/^[A-Z0-9]{10}$/D', $value ) ? $value : '';
	}

	/** Accept a stable ASIN or a full product URL without following user-supplied URLs. */
	public static function reference( string $value ): ?array {
		$default = self::config();
		$asin = self::asin( $value );
		if ( $asin ) { return array( 'asin' => $asin, 'market' => $default['market'], 'tag' => '' ); }
		$url = AmazonAffiliate::url( $value );
		if ( '' === $url ) { return null; }
		$parts = wp_parse_url( $url );
		$market = preg_replace( '/^www\./', '', strtolower( $parts['host'] ?? '' ) );
		if ( ! isset( self::MARKETS[ $market ] )
			|| ! preg_match( '#/(?:dp|gp/product|gp/aw/d)/([A-Z0-9]{10})(?:/|$)#i', $parts['path'] ?? '', $match ) ) { return null; }
		parse_str( $parts['query'] ?? '', $query );
		return array( 'asin' => strtoupper( $match[1] ), 'market' => $market, 'tag' => self::tag( $query['tag'] ?? '' ) );
	}

	public static function link( array $ref ): string {
		$asin = self::asin( $ref['asin'] ?? '' );
		$market = $ref['market'] ?? '';
		if ( ! $asin || ! isset( self::MARKETS[ $market ] ) ) { return ''; }
		$c = self::config();
		$tag = self::tag( $ref['tag'] ?? '' ) ?: ( $market === $c['market'] ? self::tag( $c['tag'] ) : '' );
		return '' !== $tag ? add_query_arg( 'tag', $tag, 'https://www.' . $market . '/dp/' . $asin ) : '';
	}

	private static function token_key( array $c ): string {
		return 'msc_amazon_token_' . hash( 'sha256', $c['version'] . '|' . $c['client'] . '|' . $c['secret'] );
	}

	private static function product_key( array $c, string $asin ): string {
		return 'msc_amazon_item_' . hash( 'sha256', $c['market'] . '|' . $c['tag'] . '|' . $asin );
	}

	private static function token( array $c ): string|\WP_Error {
		$key = self::token_key( $c );
		$cached = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) { return $cached; }
		$response = self::request( self::TOKEN_URLS[ $c['version'] ], array(
			'grant_type' => 'client_credentials', 'client_id' => $c['client'], 'client_secret' => $c['secret'], 'scope' => 'creatorsapi::default',
		) );
		if ( is_wp_error( $response ) ) { return $response; }
		$token = $response['access_token'] ?? '';
		if ( ! is_string( $token ) || '' === $token || preg_match( '/[\x00-\x20\x7f]/', $token ) ) {
			return new \WP_Error( 'msc_amazon_token', 'Amazon did not return a usable access token.', array( 'status' => 502 ) );
		}
		set_transient( $key, $token, max( 1, min( 3500, (int) ( $response['expires_in'] ?? 3600 ) - 30 ) ) );
		return $token;
	}

	private static function request( string $url, array $payload, array $headers = array() ): array|\WP_Error {
		$response = wp_safe_remote_post( $url, array(
			'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ) + $headers,
			'body' => wp_json_encode( $payload ),
			'redirection' => 0,
			'timeout' => 8,
			'limit_response_size' => 524288,
		) );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'msc_amazon_connect', 'Amazon could not be reached. Try the lookup again.', array( 'status' => 502 ) );
		}
		$status = wp_remote_retrieve_response_code( $response );
		if ( in_array( $status, array( 400, 401, 403 ), true ) ) {
			return new \WP_Error( 'msc_amazon_denied', 'Amazon rejected the request. Check the Creators API credentials, marketplace, and Associates tag.', array( 'status' => 502 ) );
		}
		if ( 429 === $status ) {
			return new \WP_Error( 'msc_amazon_throttled', 'Amazon has rate-limited lookups. Try again shortly.', array( 'status' => 429 ) );
		}
		$result = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $result ) ) {
			return new \WP_Error( 'msc_amazon_response', 'Amazon did not return usable product data.', array( 'status' => 502 ) );
		}
		return $result;
	}

	private static function image( $url ): string {
		if ( ! is_string( $url ) ) { return ''; }
		$parts = wp_parse_url( $url );
		$host = strtolower( $parts['host'] ?? '' );
		if ( 'https' !== ( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] )
			|| ! preg_match( '/^(?:[a-z0-9-]+\.)?(?:media-amazon\.com|ssl-images-amazon\.com|images-amazon\.com)$/D', $host ) ) { return ''; }
		return esc_url_raw( $url, array( 'https' ) );
	}

	/** Avoid a query per transient when searching a batch of product brands. */
	public static function prime_cached_products( array $refs ): void {
		if ( ! self::enabled() ) { return; }
		$config = self::config();
		$keys = array();
		foreach ( $refs as $ref ) {
			if ( isset( $ref['details']['brand'] ) || ! self::can_use_catalog( $ref, $config ) ) { continue; }
			$keys[] = self::product_key( $config, $ref['asin'] );
		}
		if ( ! $keys ) { return; }
		if ( wp_using_ext_object_cache() ) {
			wp_cache_get_multiple( $keys, 'transient' );
		} else {
			$options = array();
			foreach ( $keys as $key ) {
				$options[] = '_transient_' . $key;
				$options[] = '_transient_timeout_' . $key;
			}
			wp_prime_option_caches( $options );
		}
	}

	public static function cached( array $ref ): array {
		$c = self::config();
		if ( ( $ref['market'] ?? '' ) !== $c['market'] || ! self::enabled()
			|| ( ! empty( $ref['tag'] ) && $ref['tag'] !== $c['tag'] ) ) { return array(); }
		$value = get_transient( self::product_key( $c, $ref['asin'] ) );
		return is_array( $value ) ? $value : array();
	}

	public static function storefront_search_url(): string {
		$market = self::config()['market'];
		return 'https://www.' . ( isset( self::MARKETS[ $market ] ) ? $market : 'amazon.com' ) . '/s';
	}

	/** Use Google results for editorial discovery. Save the selected ASIN through the normal editor workflow. */
	public static function web_lookup( string $input, ?string $market = null, string $name = '' ): array|\WP_Error {
		$market ??= self::config()['market'];
		if ( ! isset( self::MARKETS[ $market ] ) ) {
			return new \WP_Error( 'msc_amazon_market', 'Choose an Amazon marketplace in Amazon Items settings.', array( 'status' => 409 ) );
		}
		$ref = self::reference( $input );
		if ( str_contains( $input, '://' ) && ( ! $ref || $market !== $ref['market'] ) ) {
			return new \WP_Error( 'msc_amazon_product_url', 'Enter a product name, ASIN, or product URL from the configured marketplace.', array( 'status' => 400 ) );
		}
		$asin = $ref['asin'] ?? '';
		$query = $name ?: ( $asin ?: trim( mb_substr( $input, 0, 160 ) ) );
		if ( '' === $query ) {
			return new \WP_Error( 'msc_amazon_search_query', 'Enter a product name or ASIN.', array( 'status' => 400 ) );
		}
		try {
			$results = ImageSearch::web_results( $query . ' site:' . $market );
		} catch ( SourceError $error ) {
			return new \WP_Error( 'msc_amazon_web_search', $error->getMessage(), array( 'status' => $error->status ) );
		}
		$products = array();
		foreach ( $results as $result ) {
			$link = $result['link'] ?? '';
			$match = is_string( $link ) ? self::reference( $link ) : null;
			if ( ! $match || $market !== $match['market'] || ( $asin && $asin !== $match['asin'] ) || isset( $products[ $match['asin'] ] ) ) { continue; }
			$title = $result['title'] ?? '';
			$products[ $match['asin'] ] = array(
				'asin' => $match['asin'],
				'link' => 'https://www.' . $market . '/dp/' . $match['asin'],
				'title' => is_string( $title ) && '' !== $title ? sanitize_text_field( $title ) : $match['asin'],
				'description' => mb_substr( sanitize_text_field( $result['snippet'] ?? '' ), 0, 400 ),
				'image' => self::image( $result['imageUrl'] ?? $result['thumbnailUrl'] ?? '' ),
				'features' => array(),
			);
			if ( 6 === count( $products ) ) { break; }
		}
		return array_values( $products );
	}

	/** Resolve full and official short links without allowing arbitrary fetches. */
	private static function resolve_product_url( string $input ): string {
		$url = AmazonAffiliate::url( $input );
		if ( '' === $url || self::reference( $url ) ) { return $url; }
		$parts = wp_parse_url( $url );
		$host = strtolower( $parts['host'] ?? '' );
		$path = $parts['path'] ?? '';
		if ( ! in_array( $host, array( 'amzn.to', 'a.co', 'amzn.eu' ), true )
			|| ! preg_match( '#^/(?:d/)?[A-Za-z0-9_-]{3,40}/?$#D', $path ) ) { return ''; }

		$short_url = 'https://' . $host . $path;
		$key = 'msc_amazon_short_' . md5( $short_url );
		$cached = get_transient( $key );
		if ( is_string( $cached ) ) { return $cached; }
		$response = wp_safe_remote_head( $short_url, array( 'redirection' => 0, 'timeout' => 5 ) );
		$location = wp_remote_retrieve_header( $response, 'location' );
		if ( ! is_string( $location ) || ! self::reference( $location ) || ! in_array( wp_remote_retrieve_response_code( $response ), array( 301, 302, 303, 307, 308 ), true ) ) {
			return '';
		}
		set_transient( $key, $location, HOUR_IN_SECONDS );
		return $location;
	}

	private static function indexed_image( string $asin, string $market ): string {
		try {
			$images = ImageSearch::normalize( ImageSearch::web_results( $asin . ' site:' . $market, true ) );
		} catch ( SourceError $error ) {
			return '';
		}
		foreach ( $images as $image ) {
			$ref = self::reference( $image['source_url'] );
			if ( ! $ref || $asin !== $ref['asin'] || $market !== $ref['market'] ) { continue; }
			$url = self::image( $image['url'] );
			if ( $url ) { return $url; }
		}
		return '';
	}

	private static function indexed_key( array $ref ): string {
		return 'msc_amazon_indexed_' . md5( $ref['market'] . '|' . $ref['asin'] );
	}

	public static function indexed_product( array $ref, string $name = '' ): array|\WP_Error {
		$asin = $ref['asin'];
		$market = $ref['market'];
		$result = self::web_lookup( $asin, $market );
		if ( array() === $result && $name ) {
			$result = self::web_lookup( $asin, $market, mb_substr( $name, 0, 140 ) );
		}
		$record = is_array( $result ) ? ( $result[0] ?? array() ) : array();
		$image = ( $record['image'] ?? '' ) ?: self::indexed_image( $asin, $market );
		if ( $image ) { $record['image'] = $image; }
		if ( $record ) { self::cache_product( self::indexed_key( $ref ), $record ); }
		return $record ?: $result;
	}

	/** Leave a working photo in place through its original expiry after a partial refresh. */
	private static function cache_product( string $key, array $record ): void {
		if ( empty( $record['image'] ) ) {
			$previous = get_transient( $key );
			if ( is_array( $previous ) && ! empty( $previous['image'] ) ) { return; }
		}
		set_transient( $key, $record, DAY_IN_SECONDS - MINUTE_IN_SECONDS );
	}

	/** Creators API photos remain at their source. Only import the displayed search image. */
	public static function indexed_photo_for_save( array $ref ): string {
		if ( empty( $ref['asin'] ) || empty( $ref['market'] ) || ! ImageSearch::configured()
			|| ! empty( self::cached( $ref )['image'] ) ) { return ''; }
		$record = get_transient( self::indexed_key( $ref ) );
		if ( ! is_array( $record ) && 'google' === ( $ref['source'] ?? '' ) ) {
			$record = self::indexed_product( $ref );
		}
		return is_array( $record ) ? self::image( $record['image'] ?? '' ) : '';
	}

	public static function product_data( array $ref ): array {
		$catalog = self::cached( $ref );
		if ( ! empty( $catalog['image'] ) || empty( $ref['asin'] ) || empty( $ref['market'] ) || ! ImageSearch::configured() ) { return $catalog; }
		$indexed = get_transient( self::indexed_key( $ref ) );
		// Feed cards use the item's affiliate link, not the link from the search index.
		if ( ! is_array( $indexed ) ) { return $catalog; }
		if ( ! $catalog ) { return array_diff_key( $indexed, array( 'link' => true ) ); }
		if ( ! empty( $indexed['image'] ) ) { $catalog['image'] = $indexed['image']; }
		return $catalog;
	}

	private static function can_use_catalog( array $ref, array $config ): bool {
		return self::enabled() && $config['market'] === $ref['market'] && ( empty( $ref['tag'] ) || $config['tag'] === $ref['tag'] );
	}

	public static function can_refresh( array $ref ): bool {
		return ! empty( $ref['asin'] ) && isset( self::MARKETS[ $ref['market'] ?? '' ] )
			&& ( ImageSearch::configured() || self::can_use_catalog( $ref, self::config() ) );
	}

	public static function refresh_product( array $ref ): bool {
		if ( self::can_use_catalog( $ref, self::config() ) ) {
			$items = self::lookup( $ref['asin'], true );
			if ( is_array( $items ) && ! empty( $items[0]['image'] ) ) { return true; }
		}
		$record = ImageSearch::configured() ? self::indexed_product( $ref ) : array();
		return is_array( $record ) && ! empty( $record['image'] );
	}

	public static function default_title( string $asin ): string {
		return 'Amazon product ' . $asin;
	}

	/** Preview the exact product. Only approved references are written to the post. */
	public static function import_url( string $input ): array|\WP_Error {
		$asin_only = self::asin( $input );
		$url = $asin_only ? 'https://www.' . self::config()['market'] . '/dp/' . $asin_only : self::resolve_product_url( $input );
		$ref = self::reference( $url );
		if ( ! $ref ) {
			return new \WP_Error( 'msc_amazon_product_url', 'Paste a full Amazon product URL or an Amazon short link that opens a product.', array( 'status' => 400 ) );
		}

		$asin = $ref['asin'];
		$market = $ref['market'];
		$config = self::config();
		$canonical = 'https://www.' . $market . '/dp/' . $asin;
		$link = self::link( $ref );
		$reference = $ref['tag'] ? $link : $canonical;
		$record = array();
		$source = 'link';
		$notes = array();
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$name = '';
		if ( preg_match( '#/([^/]+)/dp/#', $path, $match ) ) {
			$name = sanitize_text_field( str_replace( '-', ' ', rawurldecode( $match[1] ) ) );
		}
		if ( self::can_use_catalog( $ref, $config ) ) {
			$results = self::lookup( $asin );
			if ( is_array( $results ) && $results ) {
				$record = $results[0];
				$source = 'catalog';
			} elseif ( is_wp_error( $results ) ) {
				$notes[] = $results->get_error_message();
			}
		}

		if ( empty( $record['image'] ) && ImageSearch::configured() ) {
			$result = self::indexed_product( $ref, $name );
			if ( is_array( $result ) && $result ) {
				if ( ! $record ) {
					$record = $result;
					$source = 'google';
				} elseif ( ! empty( $result['image'] ) ) {
					$record['image'] = $result['image'];
				}
			} elseif ( ! $record ) {
				$notes[] = is_wp_error( $result ) ? $result->get_error_message() : 'Google has no indexed product details for this listing.';
			}
		} elseif ( ! $record ) {
			$notes[] = 'Product details need Creators API or the network’s Serper key.';
		}
		$draft_title = 'google' === $source ? ( $record['title'] ?? $name ) : $name;
		$record += array( 'title' => $name ?: self::default_title( $asin ), 'features' => array() );
		$record['facts'] = AffiliateCardProfiles::facts( $record );
		$record['profile'] = AffiliateCardProfiles::detect( $record );
		return array( array(
			'asin' => $asin,
			'link' => 'catalog' === $source && ! empty( $record['link'] ) ? $record['link'] : ( $link ?: $canonical ),
			'reference' => $reference,
			'source' => $source,
			'market' => $market,
			'notice' => implode( ' ', $notes ),
			'draftTitle' => mb_substr( $draft_title ?: self::default_title( $asin ), 0, 180 ),
			'affiliate' => '' !== $link,
		) + $record );
	}

	public static function lookup( string $input, bool $refresh = false ): array|\WP_Error {
		$c = self::config();
		if ( ! self::enabled() ) {
			return new \WP_Error( 'msc_amazon_unconfigured', 'Set up Amazon Creators API credentials and an Associates tag to look up products.', array( 'status' => 409 ) );
		}

		$ref = self::reference( $input );
		if ( $ref && $ref['market'] !== $c['market'] ) {
			return new \WP_Error( 'msc_amazon_market', 'That URL uses a different marketplace. Search the configured Amazon marketplace or enter the item manually.', array( 'status' => 400 ) );
		}
		if ( ! $ref && str_contains( $input, '://' ) ) {
			return new \WP_Error( 'msc_amazon_product_url', 'Enter a full Amazon product URL, an ASIN, or a product name.', array( 'status' => 400 ) );
		}
		if ( $ref && ! $refresh && ( $cached = self::cached( $ref ) ) ) { return array( $cached ); }
		if ( get_transient( 'msc_amazon_request_in_flight' ) ) {
			return new \WP_Error( 'msc_amazon_busy', 'Wait a moment before requesting more Amazon product data.', array( 'status' => 429 ) );
		}
		set_transient( 'msc_amazon_request_in_flight', 1, 2 );
		$token = self::token( $c );
		if ( is_wp_error( $token ) ) { return $token; }

		$market = 'www.' . $c['market'];
		$request = array( 'marketplace' => $market, 'partnerTag' => $c['tag'], 'resources' => self::RESOURCES );
		$operation = $ref ? 'getItems' : 'searchItems';
		$request += $ref ? array( 'itemIds' => array( $ref['asin'] ), 'itemIdType' => 'ASIN' ) : array( 'keywords' => $input, 'itemCount' => 6 );
		$result = self::request( self::ENDPOINT . $operation, $request, array(
			'Authorization' => 'Bearer ' . $token, 'x-marketplace' => $market,
		) );
		if ( is_wp_error( $result ) ) { return $result; }
		$items = $ref ? ( $result['itemResults']['items'] ?? array() ) : ( $result['searchResult']['items'] ?? array() );
		$found = array();
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			$asin = self::asin( $item['asin'] ?? '' );
			$title = sanitize_text_field( $item['itemInfo']['title']['displayValue'] ?? '' );
			if ( ! $asin || '' === $title || ( $ref && $asin !== $ref['asin'] ) ) { continue; }
			$details = $item['itemInfo']['features']['displayValues'] ?? array();
			$detail_url = AmazonAffiliate::url( $item['detailPageURL'] ?? '' );
			$detail_ref = $detail_url ? self::reference( $detail_url ) : null;
			$record = array(
				'asin' => $asin,
				'link' => $detail_ref && $asin === $detail_ref['asin'] && $c['market'] === $detail_ref['market'] && $c['tag'] === $detail_ref['tag']
					? $detail_url : self::link( array( 'asin' => $asin, 'market' => $c['market'], 'tag' => $c['tag'] ) ),
				'title' => $title,
				'brand' => sanitize_text_field( $item['itemInfo']['byLineInfo']['brand']['displayValue'] ?? '' ),
				'image' => self::image( $item['images']['primary']['large']['url'] ?? '' ),
				'features' => array_slice( array_values( array_filter( array_map( 'sanitize_text_field', (array) $details ) ) ), 0, 5 ),
			) + AffiliateCardProfiles::catalog( (array) ( $item['itemInfo'] ?? array() ) );
			// Amazon product content is temporary. Keep the ASIN on the item, and keep artwork at its source.
			self::cache_product( self::product_key( $c, $asin ), $record );
			$found[] = $record;
		}
		return $found;
	}
}
