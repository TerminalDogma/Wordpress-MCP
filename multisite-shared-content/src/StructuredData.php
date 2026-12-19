<?php
namespace MSC;

use Yoast\WP\SEO\Memoizers\Meta_Tags_Context_Memoizer;

/** Site-local schema overrides use Yoast's existing JSON-LD presenter. */
final class StructuredData {
	private const META = '_evolve_schema_document';
	private const MAX_BYTES = 262144;
	private static bool $automatic_preview = false;

	public static function boot(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'block_editor' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_filter( 'wpseo_schema_graph', array( self::class, 'movie_schema' ), 20, 2 );
		add_filter( 'wpseo_schema_graph', array( self::class, 'product_schema' ), 21, 2 );
		add_action( 'wp_head', array( AffiliateSchema::class, 'fallback' ) );
		add_filter( 'wpseo_frontend_presentation', array( self::class, 'override_presentation' ), PHP_INT_MAX, 2 );
	}

	private static function supported( ?\WP_Post $post ): bool {
		return $post && is_post_type_viewable( $post->post_type ) && empty( $post->post_password )
			&& ! in_array( $post->post_status, array( 'trash', 'inherit' ), true )
			&& ! wp_is_post_revision( $post->ID );
	}

	public static function add_box( string $type, \WP_Post $post ): void {
		if ( use_block_editor_for_post( $post ) || ! self::supported( $post ) || ! Permissions::edit_post( $post->ID ) ) { return; }
		self::assets();
		add_meta_box( 'msc-structured-data', 'Structured Data', array( self::class, 'panel' ), $type, 'normal' );
	}

	public static function block_editor(): void {
		$post = get_post();
		if ( ! self::supported( $post ) || ! Permissions::edit_post( $post->ID ) ) { return; }
		self::assets( true );
		add_action( 'admin_footer', static function () use ( $post ) {
			echo '<template id="msc-structured-data-template">';
			self::render_panel( $post, true );
			echo '</template>';
		} );
	}

	private static function assets( bool $block_editor = false ): void {
		$asset = 'assets/structured-data.js';
		$dependencies = array( 'wp-api-fetch' );
		if ( $block_editor ) {
			$dependencies = array_merge( $dependencies, array( 'wp-components', 'wp-editor', 'wp-element', 'wp-plugins' ) );
		}
		$style = 'assets/structured-data.css';
		wp_enqueue_style( 'msc-structured-data', plugins_url( $style, MSC_FILE ), array(), (string) filemtime( dirname( MSC_FILE ) . '/' . $style ) );
		wp_enqueue_script( 'msc-structured-data', plugins_url( $asset, MSC_FILE ), $dependencies, (string) filemtime( dirname( MSC_FILE ) . '/' . $asset ), true );
	}

	/** The shared editor is a separate screen and its other fields may save globally. */
	public static function shared_panel( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! self::supported( $post ) || ! Permissions::edit_post( $post_id ) ) { return; }
		self::assets();
		echo '<div class="postbox"><h2 class="hndle" style="padding:0 12px">Structured Data</h2><div class="inside">';
		self::panel( $post );
		echo '</div></div>';
	}

	public static function panel( \WP_Post $post ): void {
		if ( ! self::supported( $post ) || ! Permissions::edit_post( $post->ID ) ) { return; }
		self::render_panel( $post, false );
	}

	private static function render_panel( \WP_Post $post, bool $expanded ): void {
		if ( 'auto-draft' === $post->post_status ) {
			echo '<p>Save this post as a draft and reopen it to inspect its structured data.</p>';
			return;
		}
		$path = '/msc/v1/structured-data/' . $post->ID;
		if ( $expanded ) {
			echo '<div data-msc-schema-path="' . esc_attr( $path ) . '" data-max-bytes="' . (int) self::MAX_BYTES . '">';
		} else {
			echo '<details data-msc-schema-path="' . esc_attr( $path ) . '" data-max-bytes="' . (int) self::MAX_BYTES . '"><summary>View or edit structured data</summary>';
		}
		?>
			<p>Structured data describes this post to search engines. Changes here apply to this post on this site and save separately from post content.</p>
			<p data-schema-status role="status"></p>
			<p data-schema-retry hidden><button type="button" class="button">Retry loading</button></p>
			<div data-schema-controls hidden>
				<div class="msc-schema-actions">
					<button type="button" class="button button-primary" data-schema-edit>Edit fields</button>
					<button type="button" class="button button-primary" data-schema-save hidden>Save changes</button>
					<button type="button" class="button" data-schema-cancel hidden>Cancel</button>
					<button type="button" class="button" data-schema-switch hidden>View Yoast defaults</button>
					<button type="button" class="button" data-schema-reset hidden>Restore Yoast defaults</button>
				</div>
				<div data-schema-records></div>
				<div data-schema-add></div>
			</div>
		<?php
		echo $expanded ? '</div>' : '</details>';
	}

	public static function routes(): void {
		register_rest_route( 'msc/v1', '/structured-data/(?P<id>[1-9]\d*)', array(
			array(
				'methods' => 'GET',
				'permission_callback' => array( self::class, 'permission' ),
				'callback' => array( self::class, 'read' ),
			),
			array(
				'methods' => 'PUT',
				'permission_callback' => array( self::class, 'permission' ),
				'callback' => array( self::class, 'save' ),
				'args' => array( 'document' => array( 'type' => 'string', 'required' => true ) ),
			),
			array(
				'methods' => 'DELETE',
				'permission_callback' => array( self::class, 'permission' ),
				'callback' => array( self::class, 'reset' ),
			),
		) );
	}

	private static function post_id( \WP_REST_Request $request ): int {
		return (int) $request->get_url_params()['id'];
	}

	public static function permission( \WP_REST_Request $request ): bool|\WP_Error {
		$id = self::post_id( $request );
		if ( ! Permissions::edit_post( $id ) ) { return false; }
		$post = get_post( $id );
		return self::supported( $post ) && 'auto-draft' !== $post->post_status
			? true : new \WP_Error( 'msc_schema_unavailable', 'Structured data is unavailable for this post.', array( 'status' => 404 ) );
	}

	private static function stored( int $post_id ): string {
		return (string) get_post_meta( $post_id, self::META, true );
	}

	public static function read( \WP_REST_Request $request ): array {
		$id = self::post_id( $request );
		$schema = null;
		$message = '';
		if ( ! function_exists( 'YoastSEO' ) ) {
			$message = 'Activate Yoast SEO on this site to inspect and edit its generated graph.';
		} else {
			// Exclude only our presentation override so the generated graph remains inspectable.
			self::$automatic_preview = true;
			try {
				$yoast = YoastSEO();
				// On local installs, unsaved indexables share Yoast's memoization key.
				// Start this explicit lookup with a fresh context for the requested post.
				if ( class_exists( Meta_Tags_Context_Memoizer::class ) ) {
					$yoast->classes->get( Meta_Tags_Context_Memoizer::class )->clear();
				}
				$meta = $yoast->meta->for_post( $id );
				$schema = $meta ? $meta->schema : null;
				if ( ! is_array( $schema ) || empty( $schema['@graph'] ) ) { $message = 'Yoast has no generated graph for this saved post.'; }
			} catch ( \Throwable $error ) {
				$message = 'Yoast could not generate the preview. Try reloading the editor.';
			} finally {
				self::$automatic_preview = false;
			}
		}
		$stored = self::stored( $id );
		return array(
			'generated' => is_array( $schema ) && ! empty( $schema['@graph'] ) ? self::format( $schema ) : '',
			'override' => self::editable_value( $stored ),
			'generated_integers' => self::large_integers( $schema ),
			'override_integers' => self::large_integers( self::document( $stored ) ),
			'active' => function_exists( 'YoastSEO' ),
			'message' => $message,
		);
	}

	/** Pass exact values for integers that a browser's JSON parser would round. */
	private static function large_integers( $value, array $path = array() ): array {
		if ( is_int( $value ) && ( $value < -9007199254740991 || $value > 9007199254740991 ) ) {
			return array( array( $path, (string) $value ) );
		}
		$values = array();
		if ( is_array( $value ) || is_object( $value ) ) {
			foreach ( $value as $key => $child ) {
				foreach ( self::large_integers( $child, array( ...$path, (string) $key ) ) as $integer ) {
					$values[] = $integer;
				}
			}
		}
		return $values;
	}

	private static function format( array $schema ): string {
		return (string) wp_json_encode( $schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	private static function editable_value( string $value ): string {
		$document = self::document( $value );
		if ( null === $document ) { return $value; }
		$pretty = self::format( $document );
		return strlen( $pretty ) <= self::MAX_BYTES ? $pretty : $value;
	}

	/** Validate and retain the JSON object/array distinction at every level. */
	private static function document( string $json ): ?array {
		if ( '' === $json || strlen( $json ) > self::MAX_BYTES ) { return null; }
		try {
			$document = json_decode( $json, false, 40, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $error ) {
			return null;
		}
		if ( ! $document instanceof \stdClass || 2 !== count( (array) $document )
			|| 'https://schema.org' !== ( $document->{'@context'} ?? '' )
			|| ! is_array( $document->{'@graph'} ?? null ) || ! $document->{'@graph'} ) { return null; }

		foreach ( $document->{'@graph'} as $node ) {
			if ( ! $node instanceof \stdClass ) { return null; }
			$type = $node->{'@type'} ?? null;
			$id = $node->{'@id'} ?? null;
			$types = is_array( $type ) ? $type : array( $type );
			if ( null === $type && null === $id || null !== $id && ( ! is_string( $id ) || '' === trim( $id ) ) ) { return null; }
			if ( null !== $type && ( ! $types || array_filter( $types, static fn( $name ) => ! is_string( $name ) || '' === trim( $name ) ) ) ) { return null; }
		}

		// Yoast prints JSON in a script element. HTML comments can change how browsers terminate it.
		$encoded = wp_json_encode( $document );
		return false !== $encoded && ! str_contains( $encoded, '<!--' ) ? (array) $document : null;
	}

	public static function save( \WP_REST_Request $request ): array|\WP_Error {
		if ( ! function_exists( 'YoastSEO' ) ) {
			return new \WP_Error( 'msc_schema_yoast_required', 'Activate Yoast SEO before saving schema.', array( 'status' => 409 ) );
		}
		$document = self::document( (string) $request['document'] );
		if ( null === $document ) {
			return new \WP_Error( 'msc_schema_invalid', 'Each record needs a schema type or an identifier. Check the type and identifier fields and remove any HTML comment markers.', array( 'status' => 400 ) );
		}

		$id = self::post_id( $request );
		// Compact storage keeps large graphs under the same limit when validated on later requests.
		$value = wp_json_encode( $document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $value || strlen( $value ) > self::MAX_BYTES ) {
			return new \WP_Error( 'msc_schema_too_large', 'Reduce the schema to 256 KB or less.', array( 'status' => 400 ) );
		}
		update_post_meta( $id, self::META, wp_slash( $value ) );
		if ( self::stored( $id ) !== $value ) {
			return new \WP_Error( 'msc_schema_save_failed', 'The schema could not be saved. Try again.', array( 'status' => 500 ) );
		}
		return array( 'override' => self::editable_value( $value ) );
	}

	public static function reset( \WP_REST_Request $request ): array|\WP_Error {
		$id = self::post_id( $request );
		delete_post_meta( $id, self::META );
		if ( '' !== self::stored( $id ) ) {
			return new \WP_Error( 'msc_schema_reset_failed', 'The schema override could not be cleared. Try again.', array( 'status' => 500 ) );
		}
		return array( 'override' => '' );
	}

	private static function context_post( $context ): ?\WP_Post {
		$indexable = $context->indexable ?? null;
		if ( 'post' !== ( $indexable->object_type ?? null ) ) { return null; }
		$id = (int) ( $indexable->object_id ?? 0 );
		if ( doing_action( 'wpseo_head' ) && (int) get_queried_object_id() !== $id ) { return null; }
		$post = $id ? get_post( $id ) : null;
		return self::supported( $post ) ? $post : null;
	}

	public static function override_presentation( $presentation, $context ) {
		if ( self::$automatic_preview ) { return $presentation; }
		$post = self::context_post( $context );
		if ( ! $post ) { return $presentation; }
		$document = self::document( self::stored( $post->ID ) );
		if ( null === $document ) { return $presentation; }
		// Preserve Yoast's decision to suppress schema on particular requests.
		$presentation = clone $presentation;
		$presentation->schema = $document;
		return $presentation;
	}

	public static function product_schema( array $graph, $context ): array {
		$post = self::context_post( $context );
		if ( ! $post ) { return $graph; }
		$nodes = array_column( AffiliateSchema::nodes( $post ), null, '@id' );
		foreach ( $graph as $index => $node ) {
			$id = $node['@id'] ?? '';
			if ( isset( $nodes[ $id ] ) ) {
				$graph[ $index ] = $node + $nodes[ $id ];
				unset( $nodes[ $id ] );
			}
		}
		return array_merge( $graph, array_values( $nodes ) );
	}

	public static function movie_schema( array $graph, $context ): array {
		$post = self::context_post( $context );
		if ( ! $post || ! in_array( $post->post_type, array( 'msc_movie', 'msc_show' ), true ) ) { return $graph; }
		$record = Plugin::store()->by_post( $post->ID );
		$record = $record ? Presentation::record( $record['id'] ) : null;
		if ( ! $record ) { return $graph; }
		$title_schema = MovieEditorial::schema( $record, EntityCatalog::rows( $record ), Reviews::own( $record ) );
		foreach ( $graph as $index => $node ) {
			if ( ( $node['@id'] ?? null ) === $title_schema['@id'] || in_array( $title_schema['@type'], (array) ( $node['@type'] ?? array() ), true ) ) {
				$graph[ $index ] = $node + $title_schema;
				return $graph;
			}
		}
		$graph[] = $title_schema;
		return $graph;
	}
}
