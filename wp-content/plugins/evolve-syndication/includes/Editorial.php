<?php
namespace Evolve\Syndication;

final class Editorial {
	public const FIELD = 'evolve_syndication_article';
	private const META = '_evolve_syndication_article';
	private const SELECTION_UPGRADE = 'evolve_syndication_selection_upgrade';
	private const CHOICES = array(
		'inherit' => 'Use site default',
		'include' => 'Include in feed',
		'exclude' => 'Exclude from feed',
	);
	public const DEMO_META = '_evolve_demo_content';
	private const DEMO_MARKERS = array(
		self::DEMO_META, '_msc_editorial_coverage_demo', '_msc_editorial_demo_seeded', '_dogtime_seed_article',
		'_msc_movie_spotlight_example', '_msc_movie_spotlight_pending', '_msc_iron_man_coverage_story',
		'_msc_realitytea_example', '_msc_comingsoon_story_source', '_msc_studio_design',
		'_msc_cs_d_sample_slug', '_msc_network_demo_slug', '_msc_mcu_article', '_msc_movie_preview',
		'_msc_cs_d_sample_review', '_msc_comingsoon_detail_preview', '_msc_comingsoon_preview',
	);

	public static function boot(): void {
		add_action( 'rest_api_init', array( self::class, 'register_fields' ) );
		add_filter( 'evolve_crosspost_demo_content', static fn( $demo, $id ) => $demo || self::demo_content( $id ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'block_editor' ) );
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ), 10, 2 );
		add_action( 'save_post', array( self::class, 'save_classic' ), 10, 2 );
		add_action( 'admin_notices', array( self::class, 'save_notice' ) );
		add_action( 'admin_init', array( self::class, 'upgrade_selections' ) );
		add_action( self::SELECTION_UPGRADE, array( self::class, 'upgrade_selections' ) );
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

	/** Backfill exclusions saved before the feed query indexed them. */
	public static function upgrade_selections(): bool {
		global $wpdb;
		if ( 'done' === get_option( self::SELECTION_UPGRADE ) ) { return true; }
		$lock = 'evolve-syndication-' . md5( DB_NAME . ':' . $wpdb->postmeta );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) { return false; }
		$changed = false;
		try {
			$cursor = get_option( self::SELECTION_UPGRADE, 0 );
			if ( 'done' === $cursor ) { return true; }
			$meta = $wpdb->postmeta;
			$batch_size = 200;
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT meta_id, post_id, meta_value FROM $meta WHERE meta_key=%s AND meta_id>%d ORDER BY meta_id LIMIT %d",
				self::META, $cursor, $batch_size
			) );
			if ( $wpdb->last_error ) { return false; }
			foreach ( $rows as $row ) {
				$stored = maybe_unserialize( $row->meta_value );
				if ( ! is_array( $stored ) ) { $stored = array(); }
				foreach ( array_keys( Settings::PARTNERS ) as $partner ) {
					if ( 'exclude' !== ( $stored['partners'][ $partner ]['selection'] ?? '' ) ) { continue; }
					$key = self::selection_key( $partner );
					// Keep a newer editor choice if the canonical value changed after this batch was read.
					$inserted = $wpdb->query( $wpdb->prepare(
						"INSERT INTO $meta (post_id, meta_key, meta_value)
						 SELECT src.post_id, %s, 'exclude' FROM $meta src
						 WHERE src.meta_id=%d AND BINARY src.meta_value=%s
						 AND NOT EXISTS (SELECT 1 FROM $meta idx WHERE idx.post_id=src.post_id AND idx.meta_key=%s)",
						$key, $row->meta_id, $row->meta_value, $key
					) );
					if ( false === $inserted ) { return false; }
					if ( $inserted ) {
						wp_cache_delete( (int) $row->post_id, 'post_meta' );
						$changed = true;
					}
				}
				$cursor = (int) $row->meta_id;
			}
			$complete = count( $rows ) < $batch_size;
			update_option( self::SELECTION_UPGRADE, $complete ? 'done' : $cursor, true );
			return $complete;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
			if ( $changed ) { wp_cache_set_posts_last_changed(); }
			if ( 'done' !== get_option( self::SELECTION_UPGRADE ) && ! wp_next_scheduled( self::SELECTION_UPGRADE ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::SELECTION_UPGRADE );
			}
		}
	}

	public static function eligible( \WP_Post $post, string $partner, array $config ): bool {
		if ( ! $config['enabled'] || 'publish' !== $post->post_status || '' !== $post->post_password
			|| 'attachment' === $post->post_type || ! is_post_type_viewable( $post->post_type )
			|| ! in_array( $post->post_type, $config['post_types'], true ) ) { return false; }
		$selection = self::selection( $post->ID, $partner );
		if ( 'exclude' === $selection || ( 'inherit' === $selection && ! $config['default_include'] )
			|| ( ! $config['allow_affiliate'] && self::affiliate( $post->ID ) ) ) { return false; }
		$exclusions = array_filter( $config['excluded_terms'] );
		if ( $exclusions && self::term_exclusion( self::post_terms( $post->ID, array_keys( $exclusions ) ), $exclusions ) ) { return false; }
		return ! self::demo_content( $post->ID ) && apply_filters( 'evolve_syndication_post_eligible', true, $post );
	}

	/** Skip posts whose own stored metadata already makes them ineligible. */
	public static function candidate_filter( string $partner ): string {
		global $wpdb;
		$posts = $wpdb->posts;
		$meta = $wpdb->postmeta;
		$keys = implode( ',', array_fill( 0, count( self::DEMO_MARKERS ), '%s' ) );
		return $wpdb->prepare(
			" AND NOT EXISTS (SELECT 1 FROM $meta hold WHERE hold.post_id=$posts.ID
			    AND ((hold.meta_key IN ($keys) AND hold.meta_value NOT IN ('','0'))
			    OR (hold.meta_key=%s AND hold.meta_value='exclude')))",
			...array_merge( self::DEMO_MARKERS, array( self::selection_key( $partner ) ) )
		);
	}

	private static function has_demo_marker( int $id ): bool {
		foreach ( self::DEMO_MARKERS as $marker ) {
			if ( get_post_meta( $id, $marker, true ) ) { return true; }
		}
		return false;
	}

	public static function demo_content( int $id ): bool {
		if ( self::has_demo_marker( $id ) ) { return true; }

		// Recognize existing crossposts sent before the common marker was introduced.
		$origin = get_post_meta( $id, '_evolve_crosspost_origin', true );
		if ( ! is_string( $origin ) || ! preg_match( '/^([1-9]\d*):([1-9]\d*)$/D', $origin, $parts ) ) { return false; }
		$site = get_site( (int) $parts[1] );
		if ( ! $site || (int) $site->network_id !== get_current_network_id() || (int) $site->blog_id === get_current_blog_id() ) { return false; }
		switch_to_blog( (int) $site->blog_id );
		try { return self::has_demo_marker( (int) $parts[2] ); }
		finally { restore_current_blog(); }
	}

	private static function post_terms( int $post_id, array $taxonomies = array( 'category', 'post_tag' ) ): array {
		$assigned = array();
		foreach ( $taxonomies as $taxonomy ) {
			$terms = get_the_terms( $post_id, $taxonomy );
			$assigned[ $taxonomy ] = is_array( $terms ) ? wp_list_pluck( $terms, 'term_id' ) : array();
		}
		return $assigned;
	}

	private static function term_exclusion( array $assigned, array $exclusions ): string {
		foreach ( array( 'category' => 'Category excluded', 'post_tag' => 'Tag excluded' ) as $taxonomy => $reason ) {
			if ( array_intersect( $assigned[ $taxonomy ] ?? array(), $exclusions[ $taxonomy ] ?? array() ) ) {
				return $reason;
			}
		}
		return '';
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
		$write = static function () use ( $post_id, $value ): void {
			update_post_meta( $post_id, self::META, wp_slash( $value ) );
			if ( self::stored( $post_id ) !== $value ) { throw new \RuntimeException( 'Syndication choices were not stored.' ); }
			foreach ( array_keys( Settings::PARTNERS ) as $partner ) {
				$key = self::selection_key( $partner );
				$selection = $value['partners'][ $partner ]['selection'] ?? 'inherit';
				if ( 'inherit' === $selection ) {
					delete_post_meta( $post_id, $key );
					$saved = ! metadata_exists( 'post', $post_id, $key );
				} else {
					update_post_meta( $post_id, $key, $selection );
					$saved = $selection === get_post_meta( $post_id, $key, true );
				}
				if ( ! $saved ) { throw new \RuntimeException( 'The syndication index was not updated.' ); }
			}
		};
		global $wpdb;
		try {
			if ( class_exists( '\\MSC\\Database' ) ) {
				\MSC\Database::transaction( $write );
			} else {
				if ( false === $wpdb->query( 'START TRANSACTION' ) ) { throw new \RuntimeException( 'The syndication transaction could not start.' ); }
				try {
					$write();
					if ( false === $wpdb->query( 'COMMIT' ) ) { throw new \RuntimeException( 'The syndication transaction could not commit.' ); }
				} catch ( \Throwable $error ) {
					$wpdb->query( 'ROLLBACK' );
					throw $error;
				}
			}
		} catch ( \Throwable $error ) {
			wp_cache_delete( $post_id, 'post_meta' );
			return new \WP_Error( 'evolve_syndication_storage', 'WordPress could not save the syndication choices. Try again.', array( 'status' => 500 ) );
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
			$availability = '';
			if ( ! $config['enabled'] ) {
				$availability = 'Feed off';
			} elseif ( ! in_array( $type, $config['post_types'], true ) ) {
				$availability = 'Post type excluded';
			}
			$partners[ $key ] = array(
				'label' => $label,
				'default' => $config['default_include'],
				'availability' => $availability,
				'allowAffiliate' => $config['allow_affiliate'],
				'excludedTerms' => $config['excluded_terms'],
			);
		}
		return $partners;
	}

	private static function status( array $partner, string $selection, bool $affiliate ): array {
		if ( 'exclude' === $selection ) { return array( 'Excluded', false ); }
		if ( $partner['availability'] ) { return array( $partner['availability'], false ); }
		if ( $affiliate && ! $partner['allowAffiliate'] ) { return array( 'Affiliate links restricted', false ); }
		if ( 'include' === $selection ) { return array( 'Opted in', true ); }
		return $partner['default'] ? array( 'Included by default', true ) : array( 'Opt-in required', false );
	}

	public static function block_editor(): void {
		$post = get_post();
		if ( ! $post || ! self::can_edit( $post ) ) { return; }
		self::assets( true );
		wp_add_inline_script( 'evolve-syndication-article', 'window.evolveSyndicationArticle=' . wp_json_encode(
			array(
				'field' => self::FIELD, 'partners' => self::partners( $post->post_type ),
				'choices' => self::CHOICES, 'savedTerms' => self::post_terms( $post->ID ),
			),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		) . ';', 'before' );
	}

	private static function assets( bool $block_editor = false ): void {
		enqueue_admin_style();
		$path = 'assets/article.js';
		$dependencies = $block_editor ? array( 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins' ) : array();
		wp_enqueue_script( 'evolve-syndication-article', plugins_url( $path, EVOLVE_SYNDICATION_FILE ), $dependencies,
			(string) filemtime( dirname( EVOLVE_SYNDICATION_FILE ) . '/' . $path ), true );
	}

	public static function add_box( string $type, \WP_Post $post ): void {
		if ( self::can_edit( $post ) && ! use_block_editor_for_post( $post ) ) {
			self::assets();
			add_meta_box( 'evolve-syndication', 'Syndication', array( self::class, 'box' ), $type, 'normal' );
		}
	}

	public static function box( \WP_Post $post ): void {
		if ( ! self::can_edit( $post ) ) { return; }
		wp_nonce_field( self::FIELD, self::FIELD . '_nonce' );
		$affiliate = self::affiliate( $post->ID );
		$terms = self::post_terms( $post->ID );
		?>
		<div class="es-article es-article--classic" data-es-classic>
			<p class="es-help">Choose destinations for this article. Choices apply when the post is saved and meets the feed rules.</p>
			<div class="es-article-list">
				<?php foreach ( self::partners( $post->post_type ) as $key => $partner ) :
					$partner['availability'] = $partner['availability'] ?: self::term_exclusion( $terms, $partner['excludedTerms'] );
					$id = 'evolve-syndication-' . $key;
					$selection = self::selection( $post->ID, $key );
					list( $status, $positive ) = self::status( $partner, $selection, $affiliate );
					?>
					<div class="es-article-partner" data-es-default="<?php echo $partner['default'] ? '1' : '0'; ?>" data-es-availability="<?php echo esc_attr( $partner['availability'] ); ?>" data-es-affiliate="<?php echo $partner['allowAffiliate'] ? '1' : '0'; ?>">
						<div class="es-article-partner-title">
							<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $partner['label'] ); ?></strong></label>
							<?php Settings::badge( $status, $positive ); ?>
						</div>
						<select id="<?php echo esc_attr( $id ); ?>" name="evolve_syndication_article[partners][<?php echo esc_attr( $key ); ?>][selection]" aria-describedby="<?php echo esc_attr( $id . '-help' ); ?>">
							<?php foreach ( self::CHOICES as $choice => $label ) : ?>
								<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $selection, $choice ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description" id="<?php echo esc_attr( $id . '-help' ); ?>"><?php echo $partner['default'] ? 'The site default includes eligible articles.' : 'The site default requires opt-in.'; ?></p>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="es-article-affiliate">
				<label><input type="checkbox" name="evolve_syndication_article[affiliate]" value="1" <?php checked( $affiliate ); ?>> Contains affiliate links</label>
				<p class="description">Feeds that restrict affiliate links will hold this article.</p>
			</div>
			<details class="es-article-disclosure">
				<summary>Existing article IDs</summary>
				<p class="es-help">Enter a partner’s existing item ID when migrating an article.</p>
				<?php foreach ( Settings::PARTNERS as $key => $label ) : ?>
					<p><label><?php echo esc_html( $label . ' article ID' ); ?>
						<input type="text" maxlength="512" name="evolve_syndication_article[partners][<?php echo esc_attr( $key ); ?>][identifier]" value="<?php echo esc_attr( self::identifier( $post->ID, $key ) ); ?>">
					</label></p>
				<?php endforeach; ?>
			</details>
			<p class="description">Use the partner portal to remove a copy that is already live.</p>
		</div>
		<?php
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
