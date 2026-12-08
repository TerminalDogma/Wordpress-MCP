<?php
namespace MSC;

/** A site-local homepage placement for published articles about one editorial topic. */
final class TopicSpotlight {
	public const KEY = 'topic-spotlight';
	public const OPTION = 'msc_topic_spotlight';
	private const PAGE = 'msc-topic-spotlight';
	private const ACTION = 'msc_save_topic_spotlight';
	private const LIMIT = 4;
	private const DEFAULTS = array(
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

	private static function settings(): array {
		return array_replace( self::DEFAULTS, (array) get_option( self::OPTION, array() ) );
	}

	public static function read(): array {
		$empty = array( 'items' => array() );
		if ( ! self::supports_site() ) { return $empty; }
		$settings = self::settings();
		if ( 'title' === $settings['source'] ) {
			$record = self::title( (int) $settings['title'] );
			if ( ! $record ) { return $empty; }
			$topic = $record['data']['title'];
			$tax = CatalogArticles::topic_tax_query( $record );
			$link = Presentation::url( $record );
			$link_label = 'View title profile';
		} else {
			$tag = self::tag( (int) $settings['tag'] );
			if ( ! $tag ) { return $empty; }
			$topic = $tag->name;
			$tax = array( array( 'taxonomy' => 'post_tag', 'field' => 'term_id', 'terms' => array( $tag->term_id ) ) );
			$link = get_term_link( $tag );
			$link_label = 'More coverage';
		}
		$posts = get_posts( array(
			'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
			'tax_query' => $tax, 'numberposts' => self::LIMIT,
			'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ), 'msc_cs_d_include_samples' => true,
		) );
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
		add_action( 'admin_menu', static function (): void {
			if ( ! self::can_edit() ) { return; }
			$screen = add_submenu_page( HomepageLayout::PAGE, 'Topic Spotlight', 'Topic Spotlight', 'edit_others_posts', self::PAGE, array( self::class, 'screen' ) );
			add_action( 'admin_enqueue_scripts', static function ( string $hook ) use ( $screen ): void {
				if ( $hook !== $screen ) { return; }
				EditorialCoverage::admin_assets();
				Media::admin_assets();
				$file = 'assets/topic-spotlight.js';
				wp_enqueue_script( 'msc-topic-spotlight', plugins_url( $file, MSC_FILE ), array( 'msc-editorial-admin', 'msc-media' ), (string) filemtime( dirname( MSC_FILE ) . '/' . $file ), true );
			} );
		}, 20 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
	}

	public static function admin_url(): string {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	private static function token(): string {
		return hash( 'sha256', wp_json_encode( get_option( self::OPTION, array() ) ) );
	}

	private static function scalar( array $input, string $key ): string {
		return is_string( $input[ $key ] ?? null ) ? $input[ $key ] : '';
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

	/** Keep the photo visible and test the small text backings against the least favorable image pixel. */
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

	public static function save(): void {
		if ( ! self::can_edit() ) { wp_die( 'You cannot edit this spotlight.', '', array( 'response' => 403 ) ); }
		check_admin_referer( self::ACTION );
		$input = wp_unslash( $_POST );
		$token = self::scalar( $input, 'spotlight_token' );
		$status = HomepageLayout::with_write_lock( static function () use ( $input, $token ): string {
			wp_cache_delete( self::OPTION, 'options' );
			if ( ! hash_equals( self::token(), $token ) ) { return 'conflict'; }
			$previous = self::settings();
			$source = self::scalar( $input, 'source' );
			$tag = max( 0, (int) self::scalar( $input, 'spotlight_tag' ) );
			$title = max( 0, (int) self::scalar( $input, 'spotlight_title' ) );
			if ( ! in_array( $source, array( 'tag', 'title' ), true ) ||
				( $tag && $tag !== $previous['tag'] && ! self::tag( $tag ) ) ||
				( $title && $title !== $previous['title'] && ! self::title( $title ) ) ) { return 'source'; }
			$media = json_decode( self::scalar( $input, 'spotlight_image' ), true, 4 );
			$id = is_array( $media ) ? ( $media['attachment_id'] ?? 0 ) : 0;
			if ( ! is_int( $id ) || ( $id && ( ( $media['site_id'] ?? 0 ) !== get_current_blog_id() || ! self::image( $id ) || ! current_user_can( 'read_post', $id ) ) ) ) { return 'image'; }
			$background = sanitize_hex_color( self::scalar( $input, 'background' ) );
			$text = sanitize_hex_color( self::scalar( $input, 'text_color' ) );
			if ( ! $text || ! $background ) { return 'contrast'; }
			if ( self::contrast( self::luminance( self::channels( $text ) ), self::luminance( self::channels( $background ) ) ) < 4.5 ) { return 'contrast'; }
			$shape = self::scalar( $input, 'crop_shape' );
			$settings = array(
				'source' => $source, 'tag' => $tag, 'title' => $title,
				'heading' => mb_substr( sanitize_text_field( self::scalar( $input, 'heading' ) ), 0, 120 ),
				'intro' => mb_substr( sanitize_textarea_field( self::scalar( $input, 'intro' ) ), 0, 260 ),
				'background' => $background, 'text' => $text, 'image' => $id,
				'x' => max( 0, min( 100, (int) self::scalar( $input, 'crop_x' ) ) ),
				'y' => max( 0, min( 100, (int) self::scalar( $input, 'crop_y' ) ) ),
				'zoom' => max( 100, min( 300, (int) self::scalar( $input, 'crop_zoom' ) ) ),
				'shape' => isset( self::SHAPES[ $shape ] ) ? $shape : self::DEFAULTS['shape'],
				'placement_configured' => true,
			);
			if ( $settings !== get_option( self::OPTION ) && ! update_option( self::OPTION, $settings, false ) ) { return 'write-error'; }

			$layout = HomepageLayout::settings( get_option( 'msc_site_identity', '' ) );
			$placement = HomepageLayout::topic_spotlight_placement( $layout, '0' !== self::scalar( $input, 'show_spotlight' ) );
			if ( null === $placement ) { return 'layout-full'; }
			if ( $placement !== $layout && ! update_option( HomepageLayout::OPTION, $placement, false ) ) { return 'placement-error'; }
			return 'saved';
		} );
		wp_safe_redirect( add_query_arg( 'status', $status, self::admin_url() ) );
		exit;
	}

	public static function screen(): void {
		if ( ! self::can_edit() ) { wp_die( 'You cannot edit this spotlight.', '', array( 'response' => 403 ) ); }
		$settings = self::settings();
		$tag = self::tag( $settings['tag'] );
		$record = self::title( $settings['title'] );
		$ref = self::image( $settings['image'] );
		$placed = in_array( self::KEY, array_merge( array(), ...HomepageLayout::rows( get_option( 'msc_site_identity', '' ) ) ), true );
		$matches = $placed && ! empty( self::read()['items'] );
		$source_exists = 'title' === $settings['source'] ? (bool) $record : (bool) $tag;
		$status = self::scalar( $_GET, 'status' );
		$show = $placed || empty( $settings['placement_configured'] ) || in_array( $status, array( 'layout-full', 'placement-error' ), true );
		$notices = array(
			'saved' => 'Topic Spotlight saved.', 'source' => 'Choose an available tag or title.',
			'image' => 'Choose a public image from this site’s Media Library.',
			'contrast' => 'Choose text and background colors with stronger contrast.',
			'conflict' => 'Someone changed this spotlight while it was open. Review their changes and try again.',
			'write-error' => 'The spotlight could not be saved. Please try again.',
			'layout-full' => 'Spotlight settings saved. Free a slot in Homepage Layout, then check Show on homepage and save again.',
			'placement-error' => 'Spotlight settings saved. The homepage placement could not be updated. Please save again.',
		);
		?>
		<div class="wrap msc-editorial-wrap">
			<h1>Topic Spotlight</h1>
			<p><a href="<?php echo esc_url( HomepageLayout::admin_url() ); ?>">Open Homepage Layout</a>
				<?php if ( $matches ) { ?> · <a href="<?php echo esc_url( home_url( '/#csd-spotlight-title' ) ); ?>">View spotlight on homepage</a><?php } ?>
			</p>
			<?php if ( isset( $notices[ $status ] ) ) { ?><div class="notice <?php echo 'saved' === $status ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html( $notices[ $status ] ); ?></p></div><?php } ?>
			<?php if ( $placed && ! $matches ) { ?>
				<div class="notice notice-warning"><p><?php echo $source_exists
					? 'No published articles match this spotlight. It will appear when a matching article is published.'
					: 'Choose an article tag or catalog title to show this spotlight on the homepage.'; ?></p></div>
			<?php } ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-msc-spotlight>
				<?php wp_nonce_field( self::ACTION ); ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="spotlight_token" value="<?php echo esc_attr( self::token() ); ?>">
				<div class="msc-spotlight-editor">
					<div class="msc-spotlight-form">
						<h2>Articles</h2>
						<label>Coverage source <select name="source"><option value="tag" <?php selected( $settings['source'], 'tag' ); ?>>Article tag</option><option value="title" <?php selected( $settings['source'], 'title' ); ?>>Catalog title</option></select></label>
						<div data-spotlight-source="tag" <?php if ( 'tag' !== $settings['source'] ) { ?>hidden<?php } ?>>
							<?php EditorialCoverage::picker( 'spotlight-tag', 'tag', 'Find an article tag', 'spotlight_tag', 1 ); ?>
							<input type="hidden" name="spotlight_tag" value="0">
							<ul id="spotlight-tag" class="msc-editorial-rows" data-msc-ordered><?php if ( $settings['tag'] ) { EditorialCoverage::row( (string) $settings['tag'], $tag->name ?? 'Unavailable tag', 'spotlight_tag', false ); } ?></ul>
						</div>
						<div data-spotlight-source="title" <?php if ( 'title' !== $settings['source'] ) { ?>hidden<?php } ?>>
							<?php EditorialCoverage::picker( 'spotlight-title', 'spotlight-title', 'Find a movie, TV show or game', 'spotlight_title', 1 ); ?>
							<input type="hidden" name="spotlight_title" value="0">
							<ul id="spotlight-title" class="msc-editorial-rows" data-msc-ordered><?php if ( $settings['title'] ) { EditorialCoverage::row( (string) $settings['title'], $record['data']['title'] ?? 'Unavailable title', 'spotlight_title', false ); } ?></ul>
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
						<?php Media::control( 'spotlight_image', 'msc-title-spotlight-image', $ref, false, 'spotlight' ); ?>
					</div>
					<div class="msc-spotlight-preview">
						<h2>Preview and crop</h2>
						<div class="msc-spotlight-cover" data-spotlight-cover style="<?php echo esc_attr( self::style( $settings ) ); ?>">
							<div class="msc-spotlight-crop" data-spotlight-crop <?php if ( ! $ref ) { ?>hidden<?php } ?>>
								<img alt="" <?php if ( $ref ) { ?>src="<?php echo esc_url( wp_get_attachment_image_url( $settings['image'], 'full' ) ); ?>"<?php } ?>>
							</div>
							<div class="msc-spotlight-preview-copy">
								<strong data-spotlight-heading><?php echo esc_html( $settings['heading'] ?: 'Topic Spotlight' ); ?></strong>
								<p data-spotlight-intro><?php echo esc_html( $settings['intro'] ); ?></p>
							</div>
						</div>
						<fieldset class="msc-spotlight-adjustments" data-spotlight-adjustments <?php if ( ! $ref ) { ?>hidden<?php } ?>>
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
					</div>
				</div>
				<p><input type="hidden" name="show_spotlight" value="0"><label><input type="checkbox" name="show_spotlight" value="1" <?php checked( $show ); ?>> Show on homepage</label></p>
				<?php submit_button( 'Save spotlight' ); ?>
			</form>
		</div>
		<?php
	}
}
