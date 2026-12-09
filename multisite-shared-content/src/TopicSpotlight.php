<?php
namespace MSC;

/** A site-local homepage placement for published articles about one editorial topic. */
final class TopicSpotlight {
	public const KEY = 'topic-spotlight';
	public const OPTION = 'msc_topic_spotlight';
	private const PAGE = 'msc-topic-spotlight';
	private const LIMIT = 4;
	private const DEFAULTS = array(
		'story_mode' => 'auto', 'stories' => array(),
		'source' => 'tag', 'tag' => 0, 'title' => 0, 'heading' => '', 'intro' => '',
		'background' => '#161a29', 'text' => '#ffffff', 'image' => 0, 'x' => 50, 'y' => 50, 'zoom' => 100, 'shape' => '2/1',
	);
	private const SHAPES = array( '3/1' => 'Banner (3:1)', '2/1' => 'Wide (2:1)', '16/9' => 'Widescreen (16:9)', '4/3' => 'Classic (4:3)', '1/1' => 'Square (1:1)' );
	private const TITLES = array( 'msc_movie', 'msc_show', 'msc_game' );

	public static function supports_site( ?string $identity = null ): bool {
		return in_array( $identity ?? get_option( 'msc_site_identity', '' ), array( 'a', 'b', 'c', 'd' ), true );
	}

	public static function can_edit(): bool {
		return self::supports_site() && 'msc-screening-room' === get_template() && current_user_can( 'edit_others_posts' );
	}

	public static function is_key( string $key ): bool {
		$prefix = self::KEY . ':';
		return self::KEY === $key || ( str_starts_with( $key, $prefix ) && wp_is_uuid( substr( $key, strlen( $prefix ) ), 4 ) );
	}

	public static function profiles( array $stored ): array {
		if ( array_key_exists( 'spotlights', $stored ) ) {
			if ( ! is_array( $stored['spotlights'] ) ) { return array(); }
			return array_filter( $stored['spotlights'], static fn( $profile, $key ): bool => is_string( $key ) && self::is_key( $key ) && is_array( $profile ), ARRAY_FILTER_USE_BOTH );
		}
		$legacy = get_option( self::OPTION, array() );
		return is_array( $legacy ) && $legacy ? array( self::KEY => $legacy ) : array();
	}

	public static function defaults(): array {
		return self::DEFAULTS;
	}

	public static function title_types(): array {
		return array_values( array_filter( self::TITLES, array( Schema::class, 'enabled' ) ) );
	}

	public static function title( int $post_id ): ?array {
		if ( ! $post_id || ! in_array( get_post_type( $post_id ), self::title_types(), true ) || '' !== get_post_field( 'post_password', $post_id ) ) {
			return null;
		}
		$uuid = get_post_meta( $post_id, '_msc_uuid', true );
		$record = is_string( $uuid ) && $uuid ? Presentation::record( $uuid ) : null;
		return $record && $post_id === (int) $record['mapping']['post_id'] && NetworkSites::show_in_catalog( $record ) ? $record : null;
	}

	private static function tag( int $id ): ?\WP_Term {
		$tag = $id ? get_term( $id, 'post_tag' ) : null;
		return $tag instanceof \WP_Term ? $tag : null;
	}

	private static function image( int $id ): array {
		if ( ! $id || ! wp_attachment_is_image( $id ) || 'publish' !== get_post_status( $id ) ) { return array(); }
		$attachment = get_post( $id );
		if ( '' !== $attachment->post_password || ( $attachment->post_parent && get_post_field( 'post_password', $attachment->post_parent ) ) ) { return array(); }
		return array( 'site_id' => get_current_blog_id(), 'attachment_id' => $id );
	}

	private static function integer( $value ): ?int {
		if ( is_int( $value ) ) { return $value; }
		$number = is_string( $value ) ? filter_var( $value, FILTER_VALIDATE_INT ) : false;
		return false === $number ? null : $number;
	}

	private static function story_ids( array $values ): array {
		$ids = array_map( array( self::class, 'integer' ), array_slice( $values, 0, self::LIMIT ) );
		return array_values( array_unique( array_filter( $ids, static fn( ?int $id ): bool => $id > 0 ) ) );
	}

	/** Run the shared visibility query and keep only standard posts, in the editor's order. */
	private static function manual_posts( array $ids ): array {
		return array_values( array_filter( EditorialCoverage::articles( $ids ), static fn( \WP_Post $post ): bool => 'post' === $post->post_type ) );
	}

	private static function color( $value ): ?string {
		$hex = is_string( $value ) ? sanitize_hex_color( $value ) : null;
		if ( ! $hex ) { return null; }
		$hex = strtolower( $hex );
		return 4 === strlen( $hex ) ? '#' . preg_replace( '/(.)/', '$1$1', substr( $hex, 1 ) ) : $hex;
	}

	/** Normalize stored recipes without discarding unavailable references. */
	private static function normalize( array $input ): array {
		$shape = $input['shape'] ?? null;
		return array(
			'story_mode' => 'manual' === ( $input['story_mode'] ?? null ) ? 'manual' : 'auto',
			'stories' => is_array( $input['stories'] ?? null ) ? self::story_ids( $input['stories'] ) : array(),
			'source' => 'title' === ( $input['source'] ?? null ) ? 'title' : 'tag',
			'tag' => max( 0, self::integer( $input['tag'] ?? null ) ?? 0 ),
			'title' => max( 0, self::integer( $input['title'] ?? null ) ?? 0 ),
			'heading' => is_string( $input['heading'] ?? null ) ? mb_substr( sanitize_text_field( $input['heading'] ), 0, 120 ) : '',
			'intro' => is_string( $input['intro'] ?? null ) ? mb_substr( sanitize_textarea_field( $input['intro'] ), 0, 260 ) : '',
			'background' => self::color( $input['background'] ?? null ) ?? self::DEFAULTS['background'],
			'text' => self::color( $input['text'] ?? null ) ?? self::DEFAULTS['text'],
			'image' => max( 0, self::integer( $input['image'] ?? null ) ?? 0 ),
			'x' => max( 0, min( 100, self::integer( $input['x'] ?? null ) ?? self::DEFAULTS['x'] ) ),
			'y' => max( 0, min( 100, self::integer( $input['y'] ?? null ) ?? self::DEFAULTS['y'] ) ),
			'zoom' => max( 100, min( 300, self::integer( $input['zoom'] ?? null ) ?? self::DEFAULTS['zoom'] ) ),
			'shape' => is_string( $shape ) && isset( self::SHAPES[ $shape ] ) ? $shape : self::DEFAULTS['shape'],
		);
	}

	/** Validate a submitted recipe against the same site's current catalog and media library. */
	public static function sanitize_profile( array $input, array $previous = array() ): array {
		$previous = self::normalize( $previous );
		$input += array( 'stories' => $previous['stories'] ) + self::DEFAULTS;
		$tag = self::integer( $input['tag'] );
		$title = self::integer( $input['title'] );
		if ( ! in_array( $input['source'], array( 'tag', 'title' ), true ) || null === $tag || $tag < 0 || null === $title || $title < 0 ||
			( $tag && $tag !== $previous['tag'] && ! self::tag( $tag ) ) ||
			( $title && $title !== $previous['title'] && ! self::title( $title ) ) ) { throw new \InvalidArgumentException( 'source' ); }
		$image = self::integer( $input['image'] );
		if ( null === $image || $image < 0 || ( $image && $image !== $previous['image'] && ( ! self::image( $image ) || ! current_user_can( 'read_post', $image ) ) ) ) {
			throw new \InvalidArgumentException( 'image' );
		}
		$background = self::color( $input['background'] );
		$text = self::color( $input['text'] );
		if ( ! $background || ! $text || self::contrast( self::luminance( self::channels( $text ) ), self::luminance( self::channels( $background ) ) ) < 4.5 ) {
			throw new \InvalidArgumentException( 'contrast' );
		}
		if ( ! is_string( $input['heading'] ) || ! is_string( $input['intro'] ) ||
			! is_string( $input['shape'] ) || ! isset( self::SHAPES[ $input['shape'] ] ) ||
			null === self::integer( $input['x'] ) || null === self::integer( $input['y'] ) || null === self::integer( $input['zoom'] ) ) {
			throw new \InvalidArgumentException( 'invalid' );
		}
		if ( ! in_array( $input['story_mode'], array( 'auto', 'manual' ), true ) || ! is_array( $input['stories'] ) ||
			! array_is_list( $input['stories'] ) || count( $input['stories'] ) > self::LIMIT ) {
			throw new \InvalidArgumentException( 'stories' );
		}
		$ids = self::story_ids( $input['stories'] );
		if ( array_filter( $input['stories'], static fn( $id ): bool => self::integer( $id ) <= 0 ) ) {
			throw new \InvalidArgumentException( 'stories' );
		}
		$new_ids = array_diff( $ids, $previous['stories'] );
		if ( count( $new_ids ) !== count( self::manual_posts( $new_ids ) ) ) {
			throw new \InvalidArgumentException( 'stories' );
		}
		return self::normalize( $input );
	}

	public static function editor_data( array $settings ): array {
		$settings = self::normalize( $settings );
		$tag = self::tag( $settings['tag'] );
		$title = self::title( $settings['title'] );
		$ref = self::image( $settings['image'] );
		$public = array_column( self::manual_posts( $settings['stories'] ), 'post_title', 'ID' );
		ob_start();
		foreach ( $settings['stories'] as $id ) {
			EditorialCoverage::row( (string) $id, $public[ $id ] ?? EditorialCoverage::unavailable_label( $id, 'Unavailable story' ), 'spotlight_stories[]' );
		}
		$rows = (string) ob_get_clean();
		return array(
			'settings' => $settings,
			'tagLabel' => $settings['tag'] ? Presentation::text( $tag->name ?? 'Unavailable tag' ) : '',
			'titleLabel' => $settings['title'] ? Presentation::text( $title['data']['title'] ?? 'Unavailable title' ) : '',
			'imageUrl' => $ref ? (string) wp_get_attachment_image_url( $settings['image'], 'full' ) : '',
			'imagePreview' => Media::previews( $ref, false, true ),
			'storyRows' => $rows,
		);
	}

	public static function read( ?array $settings = null ): array {
		$empty = array( 'items' => array() );
		if ( ! self::supports_site() ) { return $empty; }
		$settings = self::normalize( $settings ?? ( self::profiles( (array) get_option( HomepageLayout::OPTION, array() ) )[ self::KEY ] ?? array() ) );
		$topic = 'Topic Spotlight';
		$tax = array();
		$link = $link_label = '';
		if ( 'title' === $settings['source'] ) {
			$record = self::title( $settings['title'] );
			if ( $record ) {
				$topic = $record['data']['title'];
				$tax = CatalogArticles::topic_tax_query( $record );
				$link = Presentation::url( $record );
				$link_label = 'View title profile';
			}
		} elseif ( $tag = self::tag( $settings['tag'] ) ) {
			$topic = $tag->name;
			$tax = array( array( 'taxonomy' => 'post_tag', 'field' => 'term_id', 'terms' => array( $tag->term_id ) ) );
			$link = get_term_link( $tag );
			$link_label = 'More coverage';
		}
		if ( 'manual' === $settings['story_mode'] ) {
			$posts = self::manual_posts( $settings['stories'] );
		} elseif ( $tax ) {
			$posts = get_posts( array(
				'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
				'tax_query' => $tax, 'numberposts' => self::LIMIT,
				'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ), 'msc_cs_d_include_samples' => true,
			) );
		} else {
			return $empty;
		}
		return array(
			'items' => $posts, 'title' => $settings['heading'] ?: $topic, 'intro' => $settings['intro'],
			'url' => is_string( $link ) ? $link : '', 'link_label' => $link_label,
			'image' => self::image( (int) $settings['image'] ), 'style' => self::style( $settings ),
		);
	}

	private static function style( array $settings ): string {
		$background = sanitize_hex_color( $settings['background'] ) ?: self::DEFAULTS['background'];
		$text = sanitize_hex_color( $settings['text'] ) ?: self::DEFAULTS['text'];
		return sprintf( '--spot-bg:%s;--spot-text:%s;--spot-x:%d%%;--spot-y:%d%%;--spot-zoom:%.2F;--spot-ratio:%s;--spot-copy-opacity:%d%%',
			$background, $text,
			(int) $settings['x'], (int) $settings['y'], (int) $settings['zoom'] / 100,
			isset( self::SHAPES[ $settings['shape'] ] ) ? $settings['shape'] : self::DEFAULTS['shape'],
			self::copy_opacity( $background, $text )
		);
	}

	public static function boot(): void {
		// Redirect old bookmarks before WordPress rejects the retired menu slug.
		add_action( 'admin_menu', static function (): void {
			if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || self::PAGE !== ( $_GET['page'] ?? '' ) || ! self::can_edit() ) { return; }
			wp_safe_redirect( self::admin_url() );
			exit;
		} );
	}

	public static function admin_url(): string {
		return add_query_arg( 'edit_spotlight', self::KEY, HomepageLayout::admin_url() );
	}

	public static function admin_assets(): void {
		Media::admin_assets();
		$file = 'assets/topic-spotlight.js';
		wp_enqueue_script( 'msc-topic-spotlight', plugins_url( $file, MSC_FILE ), array( 'msc-editorial-admin', 'msc-media' ), (string) filemtime( dirname( MSC_FILE ) . '/' . $file ), true );
	}

	private static function channels( string $color ): array {
		$hex = ltrim( $color, '#' );
		if ( 3 === strlen( $hex ) ) { $hex = preg_replace( '/(.)/', '$1$1', $hex ); }
		return array_map( 'hexdec', str_split( $hex, 2 ) );
	}

	private static function luminance( array $rgb ): float {
		$linear = array_map( static function ( float $component ): float {
			$value = $component / 255;
			return $value <= 0.04045 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
		}, $rgb );
		return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
	}

	private static function contrast( float $first, float $second ): float {
		return ( max( $first, $second ) + 0.05 ) / ( min( $first, $second ) + 0.05 );
	}

	/** Keep the photo visible and test the gradient behind the text against the least favorable image pixel. */
	private static function copy_opacity( string $background, string $text ): int {
		$rgb = self::channels( $background );
		$ink = self::luminance( self::channels( $text ) );
		$light_ink = $ink >= self::luminance( $rgb );
		$pixel = $light_ink ? 255 : 0;
		$round = $light_ink ? 'ceil' : 'floor';
		foreach ( array( 60, 70, 80, 90, 95 ) as $percent ) {
			$alpha = $percent / 100;
			$blend = self::luminance( array_map( static fn( int $channel ): float => $round( $channel * $alpha + $pixel * ( 1 - $alpha ) ), $rgb ) );
			if ( $light_ink === ( $ink >= $blend ) && self::contrast( $ink, $blend ) >= 4.5 ) { return $percent; }
		}
		return 100;
	}

	public static function editor(): void {
		if ( ! self::can_edit() ) { return; }
		$settings = self::DEFAULTS;
		?>
		<dialog class="msc-home-dialog msc-home-spotlight-dialog" data-home-spotlight-dialog aria-labelledby="msc-home-spotlight-title">
			<form method="dialog" data-msc-spotlight>
				<h2 id="msc-home-spotlight-title">Topic Spotlight settings</h2>
				<div class="msc-spotlight-editor">
					<div class="msc-spotlight-form">
						<h2>Articles</h2>
						<label>Story selection <select name="story_mode"><option value="auto">Automatic</option><option value="manual">Manual</option></select></label>
						<div data-spotlight-story-picker hidden>
							<?php EditorialCoverage::picker( 'spotlight-stories', 'spotlight-story', 'Find a published story', 'spotlight_stories[]', self::LIMIT ); ?>
							<p class="description">Choose up to four stories. Drag them or use Move up and Move down to change their order. The tag or title is optional in manual mode.</p>
							<ol id="spotlight-stories" class="msc-editorial-rows" data-msc-ordered></ol>
						</div>
						<label>Coverage source <select name="source"><option value="tag" <?php selected( $settings['source'], 'tag' ); ?>>Article tag</option><option value="title" <?php selected( $settings['source'], 'title' ); ?>>Catalog title</option></select></label>
						<div data-spotlight-source="tag" <?php if ( 'tag' !== $settings['source'] ) { ?>hidden<?php } ?>>
							<?php EditorialCoverage::picker( 'spotlight-tag', 'tag', 'Find an article tag', 'spotlight_tag', 1 ); ?>
							<input type="hidden" name="spotlight_tag" value="0">
							<ul id="spotlight-tag" class="msc-editorial-rows" data-msc-ordered></ul>
						</div>
						<div data-spotlight-source="title" <?php if ( 'title' !== $settings['source'] ) { ?>hidden<?php } ?>>
							<?php EditorialCoverage::picker( 'spotlight-title', 'spotlight-title', 'Find a movie, TV show or game', 'spotlight_title', 1 ); ?>
							<input type="hidden" name="spotlight_title" value="0">
							<ul id="spotlight-title" class="msc-editorial-rows" data-msc-ordered></ul>
							<p class="description">The feed uses the title’s article tags and Media Mentioned links, where available.</p>
						</div>
						<h2>Heading and colors</h2>
						<label>Section headline <input type="text" name="heading" class="large-text" maxlength="120" value="<?php echo esc_attr( $settings['heading'] ); ?>" placeholder="Use the tag or title name"></label>
						<label>Short introduction <textarea name="intro" class="large-text" rows="3" maxlength="260"><?php echo esc_textarea( $settings['intro'] ); ?></textarea></label>
						<div class="msc-spotlight-colors">
							<label>Background color <input type="color" name="background" value="<?php echo esc_attr( $settings['background'] ); ?>"></label>
							<label>Text color <input type="color" name="text_color" value="<?php echo esc_attr( $settings['text'] ); ?>"></label>
						</div>
						<p role="status" data-spotlight-contrast></p>
						<h2>Background image</h2>
						<?php Media::control( 'spotlight_image', 'msc-title-spotlight-image', array(), false, 'spotlight' ); ?>
					</div>
					<div class="msc-spotlight-preview">
						<h2>Crop frame</h2>
						<div class="msc-spotlight-cover" data-spotlight-cover style="<?php echo esc_attr( self::style( $settings ) ); ?>">
							<div class="msc-spotlight-crop" data-spotlight-crop hidden>
								<img alt="">
							</div>
							<div class="msc-spotlight-preview-copy">
								<strong data-spotlight-heading><?php echo esc_html( $settings['heading'] ?: 'Topic Spotlight' ); ?></strong>
								<p data-spotlight-intro><?php echo esc_html( $settings['intro'] ); ?></p>
							</div>
						</div>
						<fieldset class="msc-spotlight-adjustments" data-spotlight-adjustments hidden>
							<legend class="screen-reader-text">Crop controls</legend>
							<p>Choose a shape, then drag the image or use the controls to frame it.</p>
							<label>Crop shape <select name="crop_shape">
								<?php foreach ( self::SHAPES as $ratio => $label ) { ?><option value="<?php echo esc_attr( $ratio ); ?>" <?php selected( $settings['shape'], $ratio ); ?>><?php echo esc_html( $label ); ?></option><?php } ?>
							</select></label>
							<label>Horizontal position <input type="range" name="crop_x" min="0" max="100" value="<?php echo (int) $settings['x']; ?>"></label>
							<label>Vertical position <input type="range" name="crop_y" min="0" max="100" value="<?php echo (int) $settings['y']; ?>"></label>
							<label>Zoom <input type="range" name="crop_zoom" min="100" max="300" value="<?php echo (int) $settings['zoom']; ?>"></label>
							<button type="button" class="button" data-spotlight-reset>Reset crop</button>
						</fieldset>
						<h2>Homepage preview</h2>
						<div class="msc-spotlight-preview-actions">
							<label>Preview device <select data-spotlight-preview-device><option value="desktop">Desktop</option><option value="mobile">Mobile</option></select></label>
							<button type="button" class="button" data-spotlight-preview-refresh>Retry</button>
						</div>
						<p data-spotlight-preview-status role="status"></p>
						<div data-spotlight-preview-stage><iframe title="Homepage spotlight preview" data-spotlight-preview-frame sandbox="allow-same-origin"></iframe></div>
					</div>
				</div>
				<p class="msc-spotlight-dialog-actions">
					<button type="submit" class="button button-primary">Apply spotlight settings</button>
					<button type="button" class="button" data-home-spotlight-close>Cancel</button>
				</p>
			</form>
		</dialog>
		<?php
	}
}
