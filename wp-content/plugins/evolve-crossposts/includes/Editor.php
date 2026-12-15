<?php
namespace Evolve\Crossposts;

final class Editor {
	private const NONCE = 'evolve_crossposts';
	private const FIELD = 'evolve_crossposts_settings';

	public static function boot(): void {
		add_action( 'add_meta_boxes_post', array( self::class, 'add_box' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'block_editor' ) );
		add_action( 'save_post_post', array( self::class, 'save' ), 10, 2 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( 'load-post.php', array( self::class, 'sync_canonical_field' ) );
		add_action( 'admin_menu', static function (): void {
			add_submenu_page( 'edit.php', 'Crossposts', 'Crossposts', 'edit_others_posts', 'edit.php?category_name=' . Copies::CATEGORY );
		} );
	}

	public static function sync_canonical_field(): void {
		$input = $_GET['post'] ?? '';
		$id = is_string( $input ) && ctype_digit( $input ) ? (int) $input : 0;
		if ( $id && Copies::can_edit( $id ) ) { Copies::sync_yoast_canonical( $id ); }
	}

	public static function routes(): void {
		register_rest_field( 'post', self::FIELD, array(
			'schema' => array( 'type' => 'object', 'context' => array( 'edit' ), 'properties' => array(
				'marked' => array( 'type' => 'boolean' ),
				'sites' => array( 'type' => 'array', 'maxItems' => 20, 'items' => array( 'type' => 'integer', 'minimum' => 1 ) ),
			) ),
			'get_callback' => static function ( array $value ): ?array {
				$id = (int) ( $value['id'] ?? 0 );
				if ( ! $id || ! Copies::can_edit( $id ) || get_post_meta( $id, Copies::ORIGIN, true ) ) { return null; }
				return array(
					'marked' => '1' === get_post_meta( $id, Copies::MARKED, true ),
					'sites' => wp_parse_id_list( get_post_meta( $id, Copies::DESTINATIONS, true ) ?: array() ),
				);
			},
			'update_callback' => static function ( array $value, \WP_Post $post ): true|\WP_Error {
				if ( ! Copies::can_edit( $post->ID ) || get_post_meta( $post->ID, Copies::ORIGIN, true ) ) {
					return new \WP_Error( 'crossposts_forbidden', 'These settings are available on the original post.', array( 'status' => 403 ) );
				}
				Copies::save_settings( $post->ID, ! empty( $value['marked'] ), $value['sites'] ?? array() );
				return true;
			},
		) );
		register_rest_route( 'evolve-crossposts/v1', '/posts/(?P<id>[1-9]\d*)/send', array(
			'methods' => 'POST',
			'permission_callback' => static fn( \WP_REST_Request $r ): bool => Copies::can_edit( (int) $r['id'] ),
			'args' => array(
				'sites' => array( 'type' => 'array', 'required' => true, 'minItems' => 1, 'maxItems' => 20,
					'items' => array( 'type' => 'integer', 'minimum' => 1 ) ),
			),
			'callback' => static fn( \WP_REST_Request $r ) => Copies::send( (int) $r['id'], $r['sites'] ),
		) );
	}

	public static function add_box( \WP_Post $post ): void {
		if ( ! Copies::can_edit( $post->ID ) || use_block_editor_for_post( $post ) ) { return; }
		add_meta_box( 'evolve-crossposts', 'Crossposts', array( self::class, 'box' ), 'post', 'normal' );
		self::assets();
	}

	public static function block_editor(): void {
		$post = get_post();
		if ( ! $post || ! Copies::can_edit( $post->ID ) ) { return; }
		self::assets( true );
		add_action( 'admin_footer', static function () use ( $post ): void {
			echo '<template id="evolve-crossposts-template">';
			self::box( $post );
			echo '</template>';
		} );
	}

	private static function assets( bool $block = false ): void {
		$script = 'assets/editor.js';
		$style = 'assets/editor.css';
		$root = dirname( EVOLVE_CROSSPOSTS_FILE ) . '/';
		$dependencies = array( 'wp-api-fetch', 'wp-data' );
		if ( $block ) {
			$dependencies = array_merge( $dependencies, array( 'wp-element', 'wp-editor', 'wp-plugins' ) );
		}
		wp_enqueue_script( 'evolve-crossposts', plugins_url( $script, EVOLVE_CROSSPOSTS_FILE ),
			$dependencies, (string) filemtime( $root . $script ), true );
		wp_enqueue_style( 'evolve-crossposts', plugins_url( $style, EVOLVE_CROSSPOSTS_FILE ),
			array(), (string) filemtime( $root . $style ) );
	}

	public static function box( \WP_Post $post ): void {
		if ( get_post_meta( $post->ID, Copies::ORIGIN, true ) ) {
			$url = Copies::source_url( $post->ID );
			echo '<p>This post is a crosspost. Category, tags, and edits are local to this site.</p>';
			foreach ( (array) get_post_meta( $post->ID, Copies::REVIEW_NOTES, true ) as $note ) {
				if ( is_string( $note ) && '' !== $note ) { echo '<p>' . esc_html( $note ) . '</p>'; }
			}
			if ( $url ) {
				echo '<p><a href="' . esc_url( $url ) . '">View the original post</a>. The canonical points to that URL.</p>';
			} else {
				echo '<p>The canonical will point to the original once it is publicly available.</p>';
			}
			return;
		}
		$sites = Copies::destinations();
		if ( ! $sites ) { echo '<p>There are no other sites where you can send post drafts.</p>'; return; }

		$copies = Copies::copies( $post->ID, array_keys( $sites ) );
		$enabled = '1' === get_post_meta( $post->ID, Copies::MARKED, true );
		$selected = (array) get_post_meta( $post->ID, Copies::DESTINATIONS, true );
		wp_nonce_field( self::NONCE . '_' . $post->ID, 'evolve_crossposts_nonce' );
		?>
		<div class="evolve-crossposts" data-crosspost-id="<?php echo (int) $post->ID; ?>" data-crosspost-field="<?php echo esc_attr( self::FIELD ); ?>">
			<p><label><input type="checkbox" name="evolve_crossposts_marked" value="1" <?php checked( $enabled ); ?>> Mark this post for crossposting</label></p>
			<fieldset>
				<legend>Destination sites</legend>
				<div class="evolve-crossposts-sites">
				<?php foreach ( $sites as $id => $name ) :
					$copy = $copies[ $id ] ?? array();
					$status = $copy ? get_post_status_object( $copy['status'] )?->label : '';
					?>
					<div class="evolve-crossposts-site" data-crosspost-site="<?php echo (int) $id; ?>">
						<label><input type="checkbox" name="evolve_crossposts_sites[]" value="<?php echo (int) $id; ?>" <?php checked( in_array( $id, $selected, true ) ); ?>> <?php echo esc_html( $name ); ?></label>
						<div data-crosspost-result>
							<?php if ( ! empty( $copy['url'] ) ) : ?>
								<a href="<?php echo esc_url( $copy['url'] ); ?>"><?php echo esc_html( $status . ' · Open crosspost' ); ?></a>
							<?php elseif ( $status ) : ?>
								<span><?php echo esc_html( $status ); ?></span>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
				</div>
			</fieldset>
			<p class="description">Save the source first. Each destination receives a draft with the featured image, credit and embeds. Links in the article body are stripped. Resending opens the existing copy.</p>
			<button type="button" class="button button-primary" data-crosspost-send>Send drafts</button>
			<p role="status" data-crosspost-status></p>
		</div>
		<?php
	}

	public static function save( int $id, \WP_Post $post ): void {
		$nonce = $_POST['evolve_crossposts_nonce'] ?? '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), self::NONCE . '_' . $id )
			|| ! Copies::can_edit( $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE )
			|| get_post_meta( $id, Copies::ORIGIN, true ) ) { return; }
		$sites = is_array( $_POST['evolve_crossposts_sites'] ?? null )
			? array_filter( wp_unslash( $_POST['evolve_crossposts_sites'] ), 'is_string' ) : array();
		Copies::save_settings( $id, '1' === ( $_POST['evolve_crossposts_marked'] ?? '' ), $sites );
	}
}
