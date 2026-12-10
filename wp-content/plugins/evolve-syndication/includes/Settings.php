<?php
namespace Evolve\Syndication;

final class Settings {
	public const OPTION = 'evolve_syndication_settings';
	public const PARTNERS = array(
		'yahoo' => 'Yahoo',
		'aol' => 'AOL',
		'newsbreak' => 'NewsBreak',
		'smartnews' => 'SmartNews',
	);

	private const TAXONOMIES = array( 'category' => 'Excluded categories', 'post_tag' => 'Excluded tags' );

	private const PAGE = 'evolve-syndication';
	private const ACTION = 'evolve_syndication_settings';
	private const MODES = array( 'public', 'basic', 'header' );
	private const CANONICALS = array(
		'unconfirmed' => 'Confirm with partner',
		'source' => 'Source article',
		'partner' => 'Partner article',
		'varies' => 'Varies by placement',
	);

	public static function boot(): void {
		add_action( 'admin_menu', static function (): void {
			$screen = add_options_page( 'Syndication', 'Syndication', 'manage_options', self::PAGE, array( self::class, 'page' ) );
			if ( $screen ) {
				add_action( 'load-' . $screen, array( self::class, 'assets' ) );
			}
		} );
		add_action( 'rest_api_init', array( self::class, 'register_term_search' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
	}

	public static function assets(): void {
		enqueue_admin_style();
		$path = 'assets/settings.js';
		wp_enqueue_script( 'evolve-syndication-settings', plugins_url( $path, EVOLVE_SYNDICATION_FILE ),
			array( 'wp-api-fetch' ), (string) filemtime( dirname( EVOLVE_SYNDICATION_FILE ) . '/' . $path ), true );
	}

	private static function partner_key( $value ): string {
		return is_string( $value ) && isset( self::PARTNERS[ $value ] ) ? $value : 'yahoo';
	}

	private static function defaults( string $partner ): array {
		return array(
			'enabled' => false,
			'default_include' => false,
			'post_types' => array( 'post' ),
			'excluded_terms' => array( 'category' => array(), 'post_tag' => array() ),
			'feed_slug' => 'evolve-' . $partner,
			'format' => 'rss',
			'json_date_format' => 'rfc822',
			'item_limit' => 25,
			'category' => '',
			'logo_url' => '',
			'ttl' => 5,
			'auth_mode' => 'public',
			'basic_user' => '',
			'header_name' => 'X-Token',
			'secret_hash' => '',
			'profile_id' => '',
			'current_feed_url' => '',
			'legacy_id_meta' => '',
			'canonical_policy' => 'unconfirmed',
			'allow_affiliate' => false,
			'commerce_terms' => '',
			'support_url' => '',
		);
	}

	public static function get( string $partner ): array {
		$all = get_option( self::OPTION, array() );
		$saved = is_array( $all[ $partner ] ?? null ) ? $all[ $partner ] : array();
		$defaults = self::defaults( $partner );
		$config = array_replace( $defaults, array_intersect_key( $saved, $defaults ) );
		$config['post_types'] = is_array( $config['post_types'] ) ? $config['post_types'] : $defaults['post_types'];
		$terms = $config['excluded_terms'];
		$config['excluded_terms'] = array();
		foreach ( array_keys( self::TAXONOMIES ) as $taxonomy ) {
			$config['excluded_terms'][ $taxonomy ] = is_array( $terms[ $taxonomy ] ?? null )
				? array_values( array_filter( wp_parse_id_list( $terms[ $taxonomy ] ) ) ) : array();
		}
		return $config;
	}

	public static function register_term_search(): void {
		register_rest_route( 'evolve-syndication/v1', '/terms', array(
			'methods' => 'GET',
			'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
			'args' => array(
				'taxonomy' => array( 'type' => 'string', 'enum' => array_keys( self::TAXONOMIES ), 'required' => true ),
				'q' => array( 'type' => 'string', 'minLength' => 2, 'maxLength' => 100, 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
			),
			'callback' => static function ( \WP_REST_Request $request ): array|\WP_Error {
				$terms = get_terms( array(
					'taxonomy' => $request['taxonomy'],
					'search' => $request['q'],
					'hide_empty' => false,
					'number' => 20,
				) );
				if ( is_wp_error( $terms ) ) { return $terms; }
				return array_map( static fn( \WP_Term $term ): array => array(
					'id' => $term->term_id,
					'label' => self::term_label( $term ),
				), $terms );
			},
		) );
	}

	private static function term_label( \WP_Term $term ): string {
		// Include a slug for subcategories so repeated names can be distinguished.
		$name = wp_specialchars_decode( $term->name, ENT_QUOTES );
		return 'category' === $term->taxonomy && $term->parent ? $name . ' (' . $term->slug . ')' : $name;
	}

	/** Only public-facing content types belong in an article feed. */
	public static function types(): array {
		$labels = array();
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name && is_post_type_viewable( $type ) ) {
				$labels[ $type->name ] = $type->labels->name;
			}
		}
		asort( $labels, SORT_NATURAL | SORT_FLAG_CASE );
		return $labels;
	}

	/** A query endpoint works with plain and pretty permalinks without flushing rewrites. */
	public static function feed_url( string $partner, array $config ): string {
		return add_query_arg( 'evolve_syndication', $config['feed_slug'] ?? self::defaults( $partner )['feed_slug'], home_url( '/' ) );
	}

	private static function request_header( string $name ): string {
		$key = 'HTTP_' . str_replace( '-', '_', strtoupper( $name ) );
		$value = $_SERVER[ $key ] ?? '';
		if ( 'HTTP_AUTHORIZATION' === $key && '' === $value ) {
			$value = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
		}
		return is_string( $value ) && strlen( $value ) <= 8192 ? wp_unslash( $value ) : '';
	}

	private static function basic_credentials(): array {
		$name = $_SERVER['PHP_AUTH_USER'] ?? '';
		$password = $_SERVER['PHP_AUTH_PW'] ?? '';
		if ( is_string( $name ) && is_string( $password ) && '' !== $name ) {
			return array( wp_unslash( $name ), wp_unslash( $password ) );
		}

		$header = self::request_header( 'Authorization' );
		if ( 0 !== stripos( $header, 'Basic ' ) ) {
			return array( '', '' );
		}
		$decoded = base64_decode( trim( substr( $header, 6 ) ), true );
		if ( false === $decoded || ! str_contains( $decoded, ':' ) ) {
			return array( '', '' );
		}
		return explode( ':', $decoded, 2 );
	}

	public static function authorize( array $config ): bool {
		if ( 'public' === $config['auth_mode'] ) {
			return true;
		}
		if ( ! is_ssl() || empty( $config['secret_hash'] ) ) {
			return false;
		}

		switch ( $config['auth_mode'] ) {
			case 'basic':
				list( $name, $secret ) = self::basic_credentials();
				if ( '' === $config['basic_user'] || ! hash_equals( $config['basic_user'], $name ) ) {
					return false;
				}
				break;
			case 'header':
				$secret = self::request_header( $config['header_name'] );
				break;
			default:
				return false;
		}
		return '' !== $secret && strlen( $secret ) <= 4096 && wp_check_password( $secret, $config['secret_hash'] );
	}

	private static function input( array $input, string $key ): string {
		return is_string( $input[ $key ] ?? null ) ? $input[ $key ] : '';
	}

	private static function text( array $input, string $key, int $limit = 200 ): string {
		return sanitize_text_field( wp_html_excerpt( self::input( $input, $key ), $limit ) );
	}

	private static function url( string $value ): string {
		$url = esc_url_raw( $value, array( 'https', 'http' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		return $url;
	}

	private static function integer( array $input, string $key, int $default, int $min, int $max ): int {
		$value = filter_var( self::input( $input, $key ), FILTER_VALIDATE_INT );
		return false === $value ? $default : min( $max, max( $min, $value ) );
	}

	private static function clean( string $partner, array $input, array $types ): array {
		$clean = self::defaults( $partner );
		foreach ( array( 'enabled', 'default_include', 'allow_affiliate' ) as $flag ) {
			$clean[ $flag ] = '1' === self::input( $input, $flag );
		}
		$selected = is_array( $input['post_types'] ?? null ) ? $input['post_types'] : array();
		$clean['post_types'] = array_values( array_intersect( array_keys( $types ), array_filter( $selected, 'is_string' ) ) );
		$exclusions = is_array( $input['excluded_terms'] ?? null ) ? $input['excluded_terms'] : array();
		foreach ( array_keys( self::TAXONOMIES ) as $taxonomy ) {
			$ids = array_filter( wp_parse_id_list( self::input( $exclusions, $taxonomy ) ) );
			if ( ! $ids ) { continue; }
			$terms = get_terms( array( 'taxonomy' => $taxonomy, 'include' => $ids, 'hide_empty' => false, 'fields' => 'ids' ) );
			if ( is_wp_error( $terms ) ) {
				throw new \InvalidArgumentException( 'terms' );
			}
			$clean['excluded_terms'][ $taxonomy ] = $terms;
		}
		$clean['feed_slug'] = strtolower( trim( self::input( $input, 'feed_slug' ) ) );
		if ( ! preg_match( '/^[a-z0-9][a-z0-9-]{0,79}$/D', $clean['feed_slug'] ) ) {
			throw new \InvalidArgumentException( 'slug' );
		}
		if ( in_array( $partner, array( 'yahoo', 'aol' ), true ) && 'json' === self::input( $input, 'format' ) ) {
			$clean['format'] = 'json';
		}
		if ( 'yahoo' === $partner && 'iso8601' === self::input( $input, 'json_date_format' ) ) {
			$clean['json_date_format'] = 'iso8601';
		}
		$clean['item_limit'] = self::integer( $input, 'item_limit', $clean['item_limit'], 1, 100 );
		$clean['ttl'] = self::integer( $input, 'ttl', $clean['ttl'], 1, 1440 );
		$clean['category'] = self::text( $input, 'category' );
		$clean['profile_id'] = self::text( $input, 'profile_id' );
		$clean['commerce_terms'] = sanitize_textarea_field( wp_html_excerpt( self::input( $input, 'commerce_terms' ), 2000 ) );
		foreach ( array( 'logo_url', 'current_feed_url', 'support_url' ) as $url ) {
			$clean[ $url ] = self::url( self::input( $input, $url ) );
		}

		if ( 'smartnews' === $partner && $clean['enabled'] && '' === $clean['logo_url'] ) {
			throw new \InvalidArgumentException( 'logo' );
		}

		$canonical = self::input( $input, 'canonical_policy' );
		if ( isset( self::CANONICALS[ $canonical ] ) ) {
			$clean['canonical_policy'] = $canonical;
		}
		$legacy = trim( self::input( $input, 'legacy_id_meta' ) );
		if ( '' !== $legacy && ( ! preg_match( '/^[a-zA-Z0-9_.:-]{1,127}$/D', $legacy ) || preg_match( '/password|credential|secret|(?:^|[_.:-])(?:token|key|nonce)(?:$|[_.:-])/i', $legacy ) ) ) {
			throw new \InvalidArgumentException( 'legacy' );
		}
		$clean['legacy_id_meta'] = $legacy;

		$mode = self::input( $input, 'auth_mode' );
		if ( ! in_array( $mode, self::MODES, true ) ) {
			throw new \InvalidArgumentException( 'mode' );
		}
		$clean['auth_mode'] = $mode;
		$clean['basic_user'] = self::text( $input, 'basic_user', 100 );
		$header = trim( self::input( $input, 'header_name' ) );
		if ( '' !== $header && 'header' === $mode && ! preg_match( '/^[a-zA-Z][a-zA-Z0-9-]{0,79}$/D', $header ) ) {
			throw new \InvalidArgumentException( 'header' );
		}
		if ( preg_match( '/^[a-zA-Z][a-zA-Z0-9-]{0,79}$/D', $header ) ) {
			$clean['header_name'] = $header;
		}
		$clean['secret_hash'] = '1' === self::input( $input, 'clear_secret' ) ? '' : self::get( $partner )['secret_hash'];
		$secret = self::input( $input, 'secret' );
		if ( '' !== $secret ) {
			if ( strlen( $secret ) > 4096 || trim( $secret ) !== $secret || preg_match( '/[\x00-\x1f\x7f]/', $secret ) ) {
				throw new \InvalidArgumentException( 'secret' );
			}
			$clean['secret_hash'] = wp_hash_password( $secret );
		}
		if ( 'basic' === $clean['auth_mode'] && ( '' === $clean['basic_user'] || str_contains( $clean['basic_user'], ':' ) ) ) {
			throw new \InvalidArgumentException( 'username' );
		}
		if ( $clean['enabled'] && 'public' !== $clean['auth_mode'] && '' === $clean['secret_hash'] ) {
			throw new \InvalidArgumentException( 'credential' );
		}
		return $clean;
	}

	public static function save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You do not have permission to change syndication settings.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$input = isset( $_POST['partners'] ) && is_array( $_POST['partners'] ) ? wp_unslash( $_POST['partners'] ) : array();
		$clean = array();
		$used = array();
		$types = self::types();
		$status = 'saved';
		$active = self::partner_key( $_POST['syndication_partner'] ?? null );
		try {
			foreach ( array_keys( self::PARTNERS ) as $partner ) {
				if ( ! is_array( $input[ $partner ] ?? null ) ) {
					throw new \InvalidArgumentException( 'invalid' );
				}
				$clean[ $partner ] = self::clean( $partner, $input[ $partner ], $types );
				$slug = $clean[ $partner ]['feed_slug'];
				if ( isset( $used[ $slug ] ) ) {
					throw new \InvalidArgumentException( 'duplicate' );
				}
				$used[ $slug ] = true;
			}
			$partner = $active;
			if ( ! update_option( self::OPTION, $clean, false ) && $clean !== get_option( self::OPTION ) ) {
				throw new \InvalidArgumentException( 'storage' );
			}
		} catch ( \InvalidArgumentException $error ) {
			$status = $error->getMessage();
			$active = $partner;
		}
		wp_safe_redirect( add_query_arg( array(
			'page' => self::PAGE, 'partner' => $active, 'syndication_status' => $status,
		), admin_url( 'options-general.php' ) ) );
		exit;
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'You do not have permission to view syndication settings.', '', array( 'response' => 403 ) );
		}
		$errors = array(
			'logo' => 'Enter the SmartNews brand logo URL before enabling its feed.',
			'slug' => 'Enter a feed slug for each destination using letters, numbers, and hyphens.',
			'duplicate' => 'Each destination needs a different feed slug.',
			'mode' => 'Choose how the partner accesses this feed.',
			'header' => 'Enter a valid request header name.',
			'legacy' => 'Enter a published article ID field as the legacy ID key. Use only letters, numbers, underscores, dots, colons, or hyphens.',
			'secret' => 'Enter a credential without surrounding whitespace or control characters.',
			'username' => 'Enter a Basic authentication username without a colon.',
			'credential' => 'Enter a credential before enabling a protected feed.',
			'terms' => 'WordPress could not validate the selected categories or tags. Reload the settings and try again.',
			'invalid' => 'The settings form was incomplete. Reload the page and try again.',
			'storage' => 'WordPress could not save the settings. Try again.',
		);
		$status = isset( $_GET['syndication_status'] ) && is_string( $_GET['syndication_status'] ) ? sanitize_key( wp_unslash( $_GET['syndication_status'] ) ) : '';
		$types = self::types();
		$active = self::partner_key( $_GET['partner'] ?? null );
		$configs = array();
		foreach ( array_keys( self::PARTNERS ) as $partner ) {
			$configs[ $partner ] = self::get( $partner );
		}
		?>
		<div class="wrap es-settings" data-es-settings>
			<h1>Syndication</h1>
			<p class="es-intro"><?php echo esc_html( get_bloginfo( 'name' ) ); ?> · Publisher feeds and article rules</p>
			<?php if ( 'saved' === $status ) : ?>
				<div class="notice notice-success is-dismissible"><p>Syndication settings saved.</p></div>
			<?php elseif ( isset( $errors[ $status ] ) ) : ?>
				<div class="notice notice-error" role="alert"><p><?php echo esc_html( self::PARTNERS[ $active ] . ' · ' . $errors[ $status ] ); ?></p></div>
			<?php endif; ?>
			<nav class="es-partner-nav" aria-label="Syndication partners">
				<?php foreach ( self::PARTNERS as $partner => $label ) :
					$config = $configs[ $partner ];
					?>
					<a href="<?php echo esc_attr( '#evolve-partner-' . $partner ); ?>" class="es-partner-link" data-es-tab="<?php echo esc_attr( $partner ); ?>" <?php if ( $partner === $active ) { echo 'aria-current="location"'; } ?>>
						<span class="es-partner-title">
							<strong><?php echo esc_html( $label ); ?></strong>
							<?php self::badge( $config['enabled'] ? 'Feed on' : 'Feed off', $config['enabled'] ); ?>
						</span>
						<span class="es-partner-default"><?php echo $config['default_include'] ? 'Automatic inclusion' : 'Article opt-in'; ?></span>
					</a>
				<?php endforeach; ?>
			</nav>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" autocomplete="off">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="syndication_partner" value="<?php echo esc_attr( $active ); ?>">
				<?php
				wp_nonce_field( self::ACTION );
				foreach ( self::PARTNERS as $partner => $label ) {
					self::partner_fields( $partner, $label, $configs[ $partner ], $types, $partner === $active ? $status : '' );
				}
				submit_button( 'Save syndication settings' );
				?>
			</form>
		</div>
		<?php
	}

	public static function badge( string $text, bool $positive = false ): void {
		echo '<span class="es-badge' . ( $positive ? ' es-badge--on' : '' ) . '">' . esc_html( $text ) . '</span>';
	}

	private static function partner_fields( string $partner, string $label, array $config, array $types, string $status ): void {
		$delivery_errors = array( 'slug', 'duplicate', 'mode', 'header', 'secret', 'username', 'credential' );
		?>
		<section id="<?php echo esc_attr( 'evolve-partner-' . $partner ); ?>" class="es-provider" data-es-partner="<?php echo esc_attr( $partner ); ?>" aria-labelledby="<?php echo esc_attr( 'evolve-title-' . $partner ); ?>">
			<div class="es-provider-head">
				<h2 id="<?php echo esc_attr( 'evolve-title-' . $partner ); ?>"><?php echo esc_html( $label ); ?></h2>
				<label for="<?php echo esc_attr( $partner . '-feed-url' ); ?>">Feed URL</label>
				<div class="es-feed-url">
					<input type="text" id="<?php echo esc_attr( $partner . '-feed-url' ); ?>" readonly value="<?php echo esc_attr( self::feed_url( $partner, $config ) ); ?>">
					<button type="button" class="button" data-es-copy hidden>Copy URL</button>
				</div>
				<span class="es-copy-status" role="status"></span>
			</div>

			<section class="es-settings-card" aria-labelledby="<?php echo esc_attr( $partner . '-publishing' ); ?>">
				<h3 id="<?php echo esc_attr( $partner . '-publishing' ); ?>">Publishing rules</h3>
				<table class="form-table" role="presentation">
				<?php
				self::toggle( $partner, 'enabled', 'Feed delivery', 'Enable this feed', $config['enabled'] );
				self::toggle( $partner, 'default_include', 'Default inclusion', 'Include eligible articles automatically', $config['default_include'], 'Editors can change the choice on individual articles.' );
				?>
				<tr>
					<th scope="row">Post types</th>
					<td>
						<fieldset class="es-types">
							<legend class="screen-reader-text">Post types for <?php echo esc_html( $label ); ?></legend>
							<?php foreach ( $types as $type => $name ) : ?>
								<label><input type="checkbox" name="partners[<?php echo esc_attr( $partner ); ?>][post_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $config['post_types'], true ) ); ?>> <?php echo esc_html( $name ); ?></label>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<?php
				foreach ( self::TAXONOMIES as $taxonomy => $term_label ) {
					self::term_picker( $partner, $taxonomy, $term_label, $config['excluded_terms'][ $taxonomy ] );
				}
				self::toggle( $partner, 'allow_affiliate', 'Affiliate content', 'Allow articles with affiliate links', $config['allow_affiliate'], 'Use this setting if the partner agreement permits affiliate links.' );
				if ( 'smartnews' === $partner ) {
					self::field( $partner, 'logo_url', 'Brand logo URL', $config['logo_url'], 'Required for SmartNews. It recommends a 700 × 100 logo.', 'url' );
				}
				?>
				</table>
			</section>

			<details class="es-settings-card es-settings-detail" <?php if ( in_array( $status, $delivery_errors, true ) ) { echo 'open'; } ?>>
				<summary>Feed format and access</summary>
				<table class="form-table" role="presentation">
				<?php
				self::field( $partner, 'feed_slug', 'Feed slug', $config['feed_slug'] );
				if ( in_array( $partner, array( 'yahoo', 'aol' ), true ) ) {
					self::select( $partner, 'format', 'Feed format', $config['format'], array( 'rss' => 'RSS', 'json' => 'JSON' ) );
					self::field( $partner, 'category', 'Feed category', $config['category'], 'Use the category agreed with the partner.' );
				}
				if ( 'yahoo' === $partner ) {
					self::select( $partner, 'json_date_format', 'Yahoo JSON dates', $config['json_date_format'], array( 'rfc822' => 'RFC 822', 'iso8601' => 'ISO 8601' ), 'Applies to JSON feeds. Confirm the date format with Yahoo during onboarding.' );
				}
				if ( 'smartnews' === $partner ) {
					self::field( $partner, 'ttl', 'Fetch interval in minutes', $config['ttl'], '', 'number', 1, 1440 );
				}
				self::field( $partner, 'item_limit', 'Maximum items', $config['item_limit'], '', 'number', 1, 100 );
				self::select( $partner, 'auth_mode', 'Authentication', $config['auth_mode'], array( 'public' => 'Public feed', 'basic' => 'HTTP Basic authentication', 'header' => 'Secret request header' ), 'Protected feeds require HTTPS. Arrange the crawler’s credentials with the partner before enabling delivery.' );
				self::field( $partner, 'basic_user', 'Basic authentication username', $config['basic_user'], 'Applies to HTTP Basic authentication.' );
				self::field( $partner, 'header_name', 'Secret header name', $config['header_name'], 'Applies to secret request header authentication. Use the header agreed with the partner.' );
				self::field( $partner, 'secret', 'Feed credential', '', ( $config['secret_hash'] ? 'A credential is saved. Leave this blank to keep it.' : 'Enter the Basic password or the full request header value.' ), 'password' );
				if ( $config['secret_hash'] ) {
					self::toggle( $partner, 'clear_secret', 'Clear credential', 'Clear the saved credential', false );
				}
				?>
				</table>
			</details>

			<details class="es-settings-card es-settings-detail" <?php if ( 'legacy' === $status ) { echo 'open'; } ?>>
				<summary>Partner account and migration</summary>
				<table class="form-table" role="presentation">
				<?php
				self::field( $partner, 'profile_id', 'Partner profile ID', $config['profile_id'], 'Use the ID of this brand’s existing account when migrating a feed.' );
				self::field( $partner, 'current_feed_url', 'Existing feed URL', $config['current_feed_url'], 'Record the previously registered feed address without credentials or access tokens.', 'url' );
				self::field( $partner, 'legacy_id_meta', 'Legacy article ID field', $config['legacy_id_meta'], 'Optional post meta key containing an existing article ID. Its value is published as the feed item ID.' );
				self::select( $partner, 'canonical_policy', 'Partner canonical behavior', $config['canonical_policy'], self::CANONICALS, 'Record how the partner identifies the original version on its own article pages.' );
				self::field( $partner, 'support_url', 'Partner portal or support URL', $config['support_url'], 'Link for reporting issues and requesting removals.', 'url' );
				self::field( $partner, 'commerce_terms', 'Commerce agreement notes', $config['commerce_terms'], 'Record affiliate and disclosure requirements for the brand.', 'textarea' );
				?>
				</table>
			</details>
		</section>
		<?php
	}

	private static function term_picker( string $partner, string $taxonomy, string $label, array $ids ): void {
		$id = $partner . '-excluded-' . $taxonomy;
		$terms = $ids ? get_terms( array( 'taxonomy' => $taxonomy, 'include' => $ids, 'hide_empty' => false ) ) : array();
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<div class="es-term-picker" data-es-taxonomy="<?php echo esc_attr( $taxonomy ); ?>">
					<input type="hidden" name="partners[<?php echo esc_attr( $partner ); ?>][excluded_terms][<?php echo esc_attr( $taxonomy ); ?>]" value="<?php echo esc_attr( implode( ',', $ids ) ); ?>">
					<ul class="es-term-selected" aria-label="<?php echo esc_attr( $label ); ?>">
						<?php foreach ( is_array( $terms ) ? $terms : array() as $term ) : ?>
							<li data-es-term="<?php echo esc_attr( $term->term_id ); ?>"><span><?php echo esc_html( self::term_label( $term ) ); ?></span></li>
						<?php endforeach; ?>
					</ul>
					<input type="search" id="<?php echo esc_attr( $id ); ?>" class="regular-text" placeholder="<?php echo esc_attr( 'category' === $taxonomy ? 'Search categories' : 'Search tags' ); ?>" maxlength="100" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>" disabled>
					<p class="description" role="status"></p>
					<ul class="es-term-matches"></ul>
				</div>
				<?php self::help( $id, 'Matching posts are held from this feed, including posts that opt in individually.' ); ?>
			</td>
		</tr>
		<?php
	}

	private static function field( string $partner, string $key, string $label, $value, string $help = '', string $type = 'text', int $min = 0, int $max = 0 ): void {
		$id = $partner . '-' . $key;
		$name = 'partners[' . $partner . '][' . $key . ']';
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php if ( 'textarea' === $type ) : ?>
					<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="3" class="large-text" <?php if ( $help ) { echo 'aria-describedby="' . esc_attr( $id . '-help' ) . '"'; } ?>><?php echo esc_textarea( $value ); ?></textarea>
				<?php else : ?>
					<input id="<?php echo esc_attr( $id ); ?>" type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" class="<?php echo 'number' === $type ? 'small-text' : 'regular-text'; ?>" <?php if ( 'number' === $type ) { echo 'min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '"'; } elseif ( 'password' === $type ) { echo 'autocomplete="new-password"'; } ?> <?php if ( $help ) { echo 'aria-describedby="' . esc_attr( $id . '-help' ) . '"'; } ?>>
				<?php endif; ?>
				<?php self::help( $id, $help ); ?>
			</td>
		</tr>
		<?php
	}

	private static function toggle( string $partner, string $key, string $label, string $text, bool $checked, string $help = '' ): void {
		$id = $partner . '-' . $key;
		?>
		<tr>
			<th scope="row"><?php echo esc_html( $label ); ?></th>
			<td>
				<label><input type="checkbox" name="partners[<?php echo esc_attr( $partner ); ?>][<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?> <?php if ( $help ) { echo 'aria-describedby="' . esc_attr( $id . '-help' ) . '"'; } ?>> <?php echo esc_html( $text ); ?></label>
				<?php self::help( $id, $help ); ?>
			</td>
		</tr>
		<?php
	}

	private static function select( string $partner, string $key, string $label, string $value, array $choices, string $help = '' ): void {
		$id = $partner . '-' . $key;
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<select id="<?php echo esc_attr( $id ); ?>" name="partners[<?php echo esc_attr( $partner ); ?>][<?php echo esc_attr( $key ); ?>]" <?php if ( $help ) { echo 'aria-describedby="' . esc_attr( $id . '-help' ) . '"'; } ?>>
					<?php foreach ( $choices as $choice => $name ) : ?>
						<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $value, $choice ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php self::help( $id, $help ); ?>
			</td>
		</tr>
		<?php
	}

	private static function help( string $id, string $text ): void {
		if ( '' !== $text ) {
			echo '<p class="description" id="' . esc_attr( $id . '-help' ) . '">' . esc_html( $text ) . '</p>';
		}
	}
}
