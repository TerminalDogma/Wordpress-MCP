<?php
namespace Evolve\Syndication;

final class Editorial {
	public const FIELD = 'evolve_syndication_article';
	private const META = '_evolve_syndication_article';
	private const CHOICES = array(
		'inherit' => 'Use site default',
		'include' => 'Include in feed',
		'exclude' => 'Exclude from feed',
	);
	private const DEMO_MARKERS = array(
		'_msc_cs_d_sample_slug', '_msc_network_demo_slug', '_msc_mcu_article', '_msc_movie_preview',
		'_msc_cs_d_sample_review', '_msc_comingsoon_detail_preview', '_msc_comingsoon_preview',
	);

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'register_fields' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'block_editor' ) );
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ), 10, 2 );
		add_action( 'save_post', array( self::class, 'save_classic' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'save_notice' ) );
	}

	private static function can_edit( \WP_Post $post ): bool {
		return current_user_can( 'edit_others_posts' ) && current_user_can( 'edit_post', $post->ID )
			&& 'attachment' !== $post->post_type && is_post_type_viewable( $post->post_type )
			&& ! wp_is_post_revision( $post->ID );
	}

	private static function stored( int $post_id ): array {
		$value = get_post_meta( $post_id, self::META, true );
		return is_array( $value ) ? $value : array();
	}

	public static function selection( int $post_id, string $key ): string {
		return self::stored( $post_id )['partners'][ $key ]['selection'] ?? 'inherit';
	}

	public static function identifier( int $post_id, string $key ): string {
		return self::stored( $post_id )['partners'][ $key ]['identifier'] ?? '';
	}

	public static function affiliate( int $post_id ): bool {
		return ! empty( self::stored( $post_id )['affiliate'] );
	}

	public static function selection_key( string $key ): string {
		return '_evolve_syndication_selection_' . $key;
	}

	public static function eligible( \WP_Post $post, string $partner, array $config ): bool {
		if ( ! $config['enabled'] || 'publish' !== $post->post_status || '' !== $post->post_password
			|| 'attachment' === $post->post_type || ! is_post_type_viewable( $post->post_type )
			|| ! in_array( $post->post_type, $config['post_types'], true ) ) { return false; }
		$selection = self::selection( $post->ID, $partner );
		if ( 'exclude' === $selection || ( 'inherit' === $selection && ! $config['default_include'] )
			|| ( ! $config['allow_affiliate'] && self::affiliate( $post->ID ) ) ) { return false; }
		foreach ( self::DEMO_MARKERS as $marker ) {
			if ( get_post_meta( $post->ID, $marker, true ) ) { return false; }
		}
		return true;
	}

	/** Save the authoritative choices before refreshing the opt-in query index. */
	private static function update( int $post_id, array $input ): true|\WP_Error {
		$value = self::stored( $post_id );
		$changes = $input['partners'] ?? array();
		$invalid = new \WP_Error( 'evolve_syndication_invalid', 'Check the destination choices and existing article IDs.', array( 'status' => 400 ) );
		if ( ! is_array( $changes ) ) { return $invalid; }
		foreach ( $changes as $key => $row ) {
			if ( ! isset( Settings::PARTNERS[ $key ] ) || ! is_array( $row ) ) { return $invalid; }
			if ( isset( $row['selection'] ) ) {
				$selection = $row['selection'];
				if ( ! is_string( $selection ) || ! isset( self::CHOICES[ $selection ] ) ) { return $invalid; }
				$value['partners'][ $key ]['selection'] = $selection;
			}
			if ( isset( $row['identifier'] ) ) {
				$id = $row['identifier'];
				if ( ! is_string( $id ) || strlen( $id ) > 512 || trim( $id ) !== $id
					|| preg_match( '/[\x00-\x1f\x7f]/', $id ) || wp_check_invalid_utf8( $id ) !== $id ) { return $invalid; }
				$value['partners'][ $key ]['identifier'] = $id;
			}
		}
		if ( array_key_exists( 'affiliate', $input ) ) {
			$value['affiliate'] = (bool) $input['affiliate'];
		}
		update_post_meta( $post_id, self::META, wp_slash( $value ) );
		if ( self::stored( $post_id ) !== $value ) {
			return new \WP_Error( 'evolve_syndication_storage', 'WordPress could not save the syndication choices. Try again.', array( 'status' => 500 ) );
		}
		foreach ( array_keys( Settings::PARTNERS ) as $key ) {
			$index = self::selection_key( $key );
			$selection = $value['partners'][ $key ]['selection'] ?? 'inherit';
			if ( 'include' === $selection ) {
				update_post_meta( $post_id, $index, 'include' );
			} else {
				delete_post_meta( $post_id, $index );
			}
		}
		return true;
	}

	public static function register_fields(): void {
		$choice = array(
			'type' => 'object',
			'properties' => array(
				'selection' => array( 'type' => 'string', 'enum' => array_keys( self::CHOICES ) ),
				'identifier' => array( 'type' => 'string', 'maxLength' => 512 ),
			),
			'additionalProperties' => false,
		);
		foreach ( array_keys( Settings::types() ) as $type ) {
			register_rest_field( $type, self::FIELD, array(
				'get_callback' => static function ( array $data ): ?array {
					$id = (int) ( $data['id'] ?? 0 );
					$post = $id ? get_post( $id ) : null;
					return $post && self::can_edit( $post ) ? ( self::stored( $post->ID ) ?: array( 'affiliate' => false ) ) : null;
				},
				'update_callback' => static function ( array $value, \WP_Post $post ): true|\WP_Error {
					if ( ! self::can_edit( $post ) ) {
						return new \WP_Error( 'evolve_syndication_forbidden', 'Editor permission is required to set syndication choices.', array( 'status' => 403 ) );
					}
					return self::update( $post->ID, $value );
				},
				'schema' => array(
					'type' => 'object', 'context' => array( 'edit' ), 'additionalProperties' => false,
					'properties' => array(
						'affiliate' => array( 'type' => 'boolean' ),
						'partners' => array(
							'type' => 'object', 'additionalProperties' => false,
							'properties' => array_fill_keys( array_keys( Settings::PARTNERS ), $choice ),
						),
					),
				),
			) );
		}
	}

	private static function partners( string $type ): array {
		$partners = array();
		foreach ( Settings::PARTNERS as $key => $label ) {
			$config = Settings::get( $key );
			$help = $config['default_include'] ? 'Site default includes eligible posts.' : 'Site default excludes posts.';
			if ( ! $config['enabled'] ) {
				$help .= ' This feed is off.';
			} elseif ( ! in_array( $type, $config['post_types'], true ) ) {
				$help .= ' This post type is outside the feed’s allowed types.';
			}
			$partners[ $key ] = array( 'label' => $label, 'help' => $help );
		}
		return $partners;
	}

	public static function block_editor(): void {
		$post = get_post();
		if ( ! $post || ! self::can_edit( $post ) ) { return; }
		$path = 'assets/article.js';
		wp_enqueue_script( 'evolve-syndication-article', plugins_url( $path, EVOLVE_SYNDICATION_FILE ),
			array( 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins' ),
			(string) filemtime( dirname( EVOLVE_SYNDICATION_FILE ) . '/' . $path ), true );
		wp_add_inline_script( 'evolve-syndication-article', 'window.evolveSyndicationArticle=' . wp_json_encode(
			array( 'field' => self::FIELD, 'partners' => self::partners( $post->post_type ), 'choices' => self::CHOICES ),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		) . ';', 'before' );
	}

	public static function add_box( string $type, \WP_Post $post ): void {
		if ( self::can_edit( $post ) && ! use_block_editor_for_post( $post ) ) {
			add_meta_box( 'evolve-syndication', 'Syndication', array( self::class, 'box' ), $type, 'normal' );
		}
	}

	public static function box( \WP_Post $post ): void {
		if ( ! self::can_edit( $post ) ) { return; }
		wp_nonce_field( self::FIELD, self::FIELD . '_nonce' );
		echo '<p>Choose which partner feeds can include this article. Use the partner portal to remove a copy that is already live.</p>';
		foreach ( self::partners( $post->post_type ) as $key => $partner ) {
			$id = 'evolve-syndication-' . $key;
			echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $partner['label'] ) . '</label> ';
			echo '<select id="' . esc_attr( $id ) . '" name="evolve_syndication_article[partners][' . esc_attr( $key ) . '][selection]" aria-describedby="' . esc_attr( $id . '-help' ) . '">';
			foreach ( self::CHOICES as $choice => $label ) {
				echo '<option value="' . esc_attr( $choice ) . '"' . selected( self::selection( $post->ID, $key ), $choice, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select><br><span class="description" id="' . esc_attr( $id . '-help' ) . '">' . esc_html( $partner['help'] ) . '</span></p>';
		}
		echo '<p><label><input type="checkbox" name="evolve_syndication_article[affiliate]" value="1"' . checked( self::affiliate( $post->ID ), true, false ) . '> Contains affiliate links</label></p>';
		echo '<details><summary>Existing article IDs</summary><p>Enter the exact item ID the partner already uses when migrating an existing story.</p>';
		foreach ( Settings::PARTNERS as $key => $label ) {
			echo '<p><label>' . esc_html( $label . ' article ID' ) . ' <input type="text" maxlength="512" name="evolve_syndication_article[partners][' . esc_attr( $key ) . '][identifier]" value="' . esc_attr( self::identifier( $post->ID, $key ) ) . '"></label></p>';
		}
		echo '</details>';
	}

	public static function save_classic( int $post_id, \WP_Post $post ): void {
		$nonce = $_POST[ self::FIELD . '_nonce' ] ?? '';
		$input = $_POST[ self::FIELD ] ?? null;
		if ( ! is_array( $input ) || ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), self::FIELD )
			|| ! self::can_edit( $post ) || wp_is_post_autosave( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) { return; }
		$input = wp_unslash( $input );
		$input['affiliate'] = ! empty( $input['affiliate'] );
		$result = self::update( $post_id, $input );
		if ( is_wp_error( $result ) ) {
			add_filter( 'redirect_post_location', static fn( string $url ): string => add_query_arg( 'evolve_syndication_error', '1', $url ) );
		}
	}

	public static function save_notice(): void {
		if ( isset( $_GET['evolve_syndication_error'] ) && current_user_can( 'edit_others_posts' ) ) {
			echo '<div class="notice notice-error"><p>The syndication choices could not be saved. Check the selections and existing article IDs.</p></div>';
		}
	}
}
