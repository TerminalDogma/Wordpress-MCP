<?php
namespace MSC;

/** Site-local editorial coverage, distinct from the shared fictional chronology records. */
final class EditorialCoverage {
	public const TYPE = 'msc_coverage';
	public const STORIES = '_msc_coverage_stories';
	public const SUBJECT = '_msc_coverage_subject';
	public const STORY_TAG = '_msc_coverage_story_tag';
	public const PROMO_TITLE = '_msc_coverage_promo_title';
	public const TEA_OPTION = 'msc_rt_get_the_tea_topics';
	public const TEA_HEADING = 'msc_rt_get_the_tea_heading';
	public const TOPIC_KIND = '_msc_coverage_kind';
	public const TOPIC_STATUS = '_msc_coverage_status';
	public const ARCHIVE_SOURCES = '_msc_coverage_archive_sources';
	public const KINDS = array( 'celebrity' => 'Celebrity news', 'reality-tv' => 'Reality TV', 'royals' => 'Royals', 'court' => 'Court cases' );
	private const DESTINATION = '_msc_coverage_destination';
	public const LIMIT = 50;
	private const WIDGET_LIMIT = 6;
	private const STORY_TYPES = array( 'post', 'msc_review' );
	private const SUBJECT_TYPES = array( 'msc_person', 'msc_movie', 'msc_show' );
	public const STYLESHEET = 'msc-editorial-coverage';

	public static function enabled( ?string $identity = null ): bool {
		return in_array( $identity ?? get_option( 'msc_site_identity', '' ), array( 'a', 'b', 'f' ), true );
	}

	public static function register(): void {
		if ( ! self::enabled() || post_type_exists( self::TYPE ) ) { return; }
		register_post_type( self::TYPE, array(
			'labels' => array(
				'name' => 'Coverage Timelines', 'singular_name' => 'Coverage Timeline',
				'add_new_item' => 'Add Coverage Timeline', 'edit_item' => 'Edit Coverage Timeline',
			),
			'public' => true, 'has_archive' => false, 'show_in_rest' => true, 'menu_icon' => 'dashicons-list-view',
			'rewrite' => array( 'slug' => 'coverage-timeline', 'with_front' => false ),
			'capability_type' => 'post', 'map_meta_cap' => true,
			'capabilities' => array( 'edit_posts' => Permissions::EDITOR ),
			'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions' ),
		) );
	}

	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ), 9 );
		add_action( 'init', static function (): void {
			if ( self::enabled() && ! get_option( 'msc_coverage_rewrite' ) ) {
				flush_rewrite_rules( false );
				update_option( 'msc_coverage_rewrite', 1, false );
			}
			add_shortcode( 'msc_coverage', static function ( $attrs ): string {
				return self::render( self::id( ( (array) $attrs )['id'] ?? null ), 'embed' );
			} );
			if ( self::enabled() ) {
				wp_register_style( self::STYLESHEET, plugins_url( 'assets/editorial-coverage.css', MSC_FILE ), array(), self::asset_version( 'editorial-coverage.css' ) );
				wp_register_script( 'msc-editorial-rail', plugins_url( 'assets/editorial-rail.js', MSC_FILE ), array(), self::asset_version( 'editorial-rail.js' ), true );
				wp_register_script(
					'msc-coverage-block',
					plugins_url( 'assets/coverage-block.js', MSC_FILE ),
					array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-core-data', 'wp-element', 'wp-html-entities' ),
					self::asset_version( 'coverage-block.js' ),
					true
				);
				register_block_type( 'msc/coverage-timeline', array(
					'api_version' => 3, 'title' => 'Coverage Timeline', 'category' => 'widgets',
					'attributes' => array( 'id' => array( 'type' => 'integer', 'default' => 0 ) ),
					'editor_script' => 'msc-coverage-block',
					'render_callback' => static fn( array $attrs ): string => self::render( self::id( $attrs['id'] ?? null ), 'embed' ),
				) );
			}
		}, 21 );
		add_action( 'add_meta_boxes_' . self::TYPE, static function (): void {
			add_meta_box( 'msc-coverage-selection', 'Timeline stories and homepage card', array( self::class, 'editor' ), self::TYPE, 'normal', 'high' );
		} );
		add_action( 'save_post_' . self::TYPE, array( self::class, 'save' ) );
		add_action( 'wp_ajax_msc_editorial_lookup', array( self::class, 'lookup' ) );
		add_action( 'wp', array( self::class, 'collect_archive_credits' ) );
		add_action( 'admin_enqueue_scripts', static function (): void {
			if ( self::TYPE === ( get_current_screen()->post_type ?? '' ) ) { self::admin_assets(); }
		} );
		add_action( 'wp_enqueue_scripts', static function (): void {
			if ( ! self::enabled() || ! is_singular() ) {
				return;
			}
			$post = get_queried_object();
			// Enqueue in the head for ordinary embeds. render() also handles indirect embeds such as patterns.
			if ( $post instanceof \WP_Post && ( self::TYPE === $post->post_type ||
				has_block( 'msc/coverage-timeline', $post ) || has_shortcode( $post->post_content, 'msc_coverage' ) ) ) {
				wp_enqueue_style( self::STYLESHEET );
			}
		} );
	}

	private static function asset_version( string $file ): string {
		return (string) filemtime( dirname( MSC_FILE ) . '/assets/' . $file );
	}

	private static function id( $value ): int {
		return is_scalar( $value ) && ctype_digit( (string) $value ) ? (int) $value : 0;
	}

	public static function public_post( int $id, string $mode ): ?\WP_Post {
		$post = $id > 0 ? get_post( $id ) : null;
		$types = match ( $mode ) {
			'article' => self::STORY_TYPES,
			'spotlight-story' => array( 'post' ),
			'subject' => self::SUBJECT_TYPES,
			'topic' => array( self::TYPE ),
			default => array(),
		};
		if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password || ! in_array( $post->post_type, $types, true ) || ! is_post_publicly_viewable( $post ) ) {
			return null;
		}
		if ( 'subject' === $mode ) {
			$uuid = get_post_meta( $id, '_msc_uuid', true );
			$record = $uuid ? Presentation::record( $uuid ) : null;
			if ( ! $record || $id !== (int) $record['mapping']['post_id'] || ! NetworkSites::show_in_catalog( $record ) ) { return null; }
		}
		return $post;
	}

	public static function articles( array $ids ): array {
		$ids = self::story_ids( $ids );
		if ( ! $ids ) {
			return array();
		}
		$posts = get_posts( array(
			'post_type' => array_values( array_filter( self::STORY_TYPES, 'post_type_exists' ) ),
			'post_status' => 'publish',
			'has_password' => false,
			'post__in' => $ids,
			'orderby' => 'post__in',
			'numberposts' => count( $ids ),
			'msc_cs_d_include_samples' => true,
		) );
		return array_values( array_filter( $posts, 'is_post_publicly_viewable' ) );
	}

	/** Use the editor's homepage headline for both homepage placements. */
	public static function headline( \WP_Post $topic ): string {
		$headline = trim( (string) get_post_meta( $topic->ID, self::PROMO_TITLE, true ) );
		return Presentation::text( '' === $headline ? $topic->post_title : $headline );
	}

	public static function tea_heading(): string {
		return (string) get_option( self::TEA_HEADING, '' ) ?: 'Get the Tea';
	}

	/** Put archive reporting links and illustration credits in the shared page footer. */
	public static function collect_archive_credits(): void {
		if ( ! self::enabled() || ! is_singular( array( 'post', self::TYPE ) ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || post_password_required( $post ) ) {
			return;
		}
		$sources = (array) get_post_meta( $post->ID, self::ARCHIVE_SOURCES, true );
		if ( ! $sources ) {
			return;
		}
		foreach ( $sources as $source ) {
			if ( is_array( $source ) && is_string( $source['url'] ?? null ) && is_string( $source['attribution'] ?? null ) ) {
				$link = '<span class="msc-source"><a href="' . esc_url( $source['url'] ) . '">' . esc_html( $source['attribution'] ) . '</a></span>';
				Attribution::collect_html( get_the_title( $post ), $link );
			}
		}
		self::collect_archive_art( $post );
	}

	public static function collect_archive_art( \WP_Post $post ): void {
		$attachment = get_post_thumbnail_id( $post );
		if ( $attachment ) {
			$ref = array( 'site_id' => get_current_blog_id(), 'attachment_id' => $attachment );
			Attribution::collect_html( get_the_title( $post ) . ' — image', Attribution::media_html( $ref ) );
		}
	}

	/** Treat the status as a short editorial update, for example “Production suspended”. */
	public static function story_labels( int $id ): array {
		$kind = (string) get_post_meta( $id, self::TOPIC_KIND, true );
		return array( self::KINDS[ $kind ] ?? '', (string) get_post_meta( $id, self::TOPIC_STATUS, true ) );
	}

	public static function milestones( int $id ): array {
		return self::articles( (array) get_post_meta( $id, self::STORIES, true ) );
	}

	/** The hub can grow through tagging while the compact timeline keeps its curated milestones. */
	public static function tagged_stories( int $topic_id, int $page, ?array $milestones = null ): ?\WP_Query {
		$tag = (int) get_post_meta( $topic_id, self::STORY_TAG, true );
		if ( ! $tag || ! term_exists( $tag, 'post_tag' ) || ! self::public_post( $topic_id, 'topic' ) ) {
			return null;
		}
		$milestones ??= self::milestones( $topic_id );
		return new \WP_Query( array(
			'post_type' => 'post',
			'post_status' => 'publish',
			'has_password' => false,
			'tag_id' => $tag,
			'post__not_in' => array_column( $milestones, 'ID' ),
			'posts_per_page' => 12,
			'paged' => max( 1, $page ),
			'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ),
			'ignore_sticky_posts' => true,
			'msc_cs_d_include_samples' => true,
		) );
	}

	private static function story_ids( array $ids ): array {
		$ids = array_slice( array_values( $ids ), 0, self::LIMIT );
		return array_values( array_unique( array_filter( array_map( array( self::class, 'id' ), $ids ) ) ) );
	}

	/** Existing placements survive a temporary draft, private status or password change. */
	public static function selections( array $requested, array $saved ): array {
		$ids = self::story_ids( $requested );
		$public = array_fill_keys( array_column( self::articles( $ids ), 'ID' ), true );
		$saved = array_fill_keys( self::story_ids( $saved ), true );
		return array_values( array_filter( $ids, static function ( int $id ) use ( $public, $saved ): bool {
			return isset( $public[ $id ] ) || ( isset( $saved[ $id ] ) && in_array( get_post_type( $id ), self::STORY_TYPES, true ) );
		} ) );
	}

	/** Do not reveal an unavailable post's title to an editor who cannot edit that post. */
	public static function unavailable_label( int $id, string $fallback ): string {
		return current_user_can( 'edit_post', $id ) ? get_the_title( $id ) . ' (unavailable)' : $fallback;
	}

	public static function save( int $id ): void {
		$nonce = $_POST['msc_coverage_nonce'] ?? '';
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'msc_coverage_' . $id ) ||
			! current_user_can( 'edit_post', $id ) || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) ) { return; }
		$input = wp_unslash( $_POST );
		$items = $input['msc_coverage_stories'] ?? array();
		if ( ! is_array( $items ) ) {
			return;
		}
		$subject_id = self::id( $input['msc_coverage_subject'] ?? null );
		$previous_subject = (int) get_post_meta( $id, self::SUBJECT, true );
		$subject = self::public_post( $subject_id, 'subject' );
		$keep_subject = $subject_id && $subject_id === $previous_subject && in_array( get_post_type( $subject_id ), self::SUBJECT_TYPES, true );
		$subject_id = $subject ? $subject->ID : ( $keep_subject ? $subject_id : 0 );
		$title = $input['msc_coverage_promo'] ?? '';
		update_post_meta( $id, self::STORIES, self::selections( $items, (array) get_post_meta( $id, self::STORIES, true ) ) );
		update_post_meta( $id, self::SUBJECT, $subject_id );
		update_post_meta( $id, self::PROMO_TITLE, is_string( $title ) ? sanitize_text_field( $title ) : '' );
		update_post_meta( $id, self::DESTINATION, $subject_id && 'subject' === ( $input['msc_coverage_destination'] ?? '' ) ? 'subject' : 'topic' );
		$kind = $input['msc_coverage_kind'] ?? null;
		if ( is_string( $kind ) ) {
			update_post_meta( $id, self::TOPIC_KIND, isset( self::KINDS[ $kind ] ) ? $kind : '' );
		}
		$status = $input['msc_coverage_status'] ?? null;
		if ( is_string( $status ) ) {
			update_post_meta( $id, self::TOPIC_STATUS, mb_substr( sanitize_text_field( $status ), 0, 85 ) );
		}
		if ( array_key_exists( 'msc_coverage_story_tag', $input ) ) {
			$tag = self::id( $input['msc_coverage_story_tag'] );
			if ( $tag && term_exists( $tag, 'post_tag' ) ) {
				update_post_meta( $id, self::STORY_TAG, $tag );
			} else {
				delete_post_meta( $id, self::STORY_TAG );
			}
		}
	}

	public static function admin_assets(): void {
		wp_enqueue_style( 'msc-editorial-admin', plugins_url( 'assets/editorial-admin.css', MSC_FILE ), array(), self::asset_version( 'editorial-admin.css' ) );
		wp_enqueue_script( 'msc-editorial-admin', plugins_url( 'assets/editorial-admin.js', MSC_FILE ), array(), self::asset_version( 'editorial-admin.js' ), true );
	}

	public static function lookup(): void {
		$mode = $_GET['mode'] ?? '';
		$spotlight_only = in_array( $mode, array( 'spotlight-title', 'spotlight-story' ), true );
		$spotlight = ( $spotlight_only || 'tag' === $mode ) && TopicSpotlight::can_edit();
		if ( ( $spotlight_only ? ! $spotlight : ! self::enabled() && ! $spotlight ) || ! current_user_can( Permissions::EDITOR ) ) { wp_send_json_error( array(), 403 ); }
		check_ajax_referer( 'msc_editorial_lookup' );
		$raw_search = $_GET['q'] ?? '';
		$search = is_string( $raw_search ) ? sanitize_text_field( wp_unslash( $raw_search ) ) : '';
		if ( 'tag' === $mode ) {
			$tags = get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => false, 'search' => $search, 'number' => 15 ) );
			wp_send_json_success( is_wp_error( $tags ) ? array() : array_map( static fn( \WP_Term $tag ): array => array(
				'id' => $tag->term_id,
				'title' => Presentation::text( $tag->name ),
			), $tags ) );
		}
		$types = match ( $mode ) {
			'article' => array_values( array_filter( self::STORY_TYPES, 'post_type_exists' ) ),
			'subject' => array_values( array_filter( self::SUBJECT_TYPES, array( Schema::class, 'enabled' ) ) ),
			'spotlight-title' => $spotlight ? TopicSpotlight::title_types() : array(),
			'spotlight-story' => array( 'post' ),
			'topic' => array( self::TYPE ),
			default => array(),
		};
		if ( ! $types || ! is_string( $raw_search ) ) { wp_send_json_success( array() ); }
		$posts = get_posts( array(
			'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 15,
			's' => $search, 'search_columns' => array( 'post_title' ), 'msc_cs_d_include_samples' => true,
		) );
		$results = array();
		foreach ( $posts as $post ) {
			if ( 'spotlight-title' === $mode ) {
				$record = TopicSpotlight::title( $post->ID );
				if ( $record ) {
					$label = get_post_type_object( $post->post_type )->labels->singular_name;
					$year = substr( $record['data']['release_date'] ?? $record['data']['premiere_date'] ?? '', 0, 4 );
					$results[] = array( 'id' => $post->ID, 'title' => Presentation::text( $post->post_title ) . ' · ' . $label . ( $year ? ' · ' . $year : '' ) );
				}
				continue;
			}
			if ( self::public_post( $post->ID, $mode ) ) {
				$results[] = array( 'id' => $post->ID, 'title' => Presentation::text( $post->post_title ) );
			}
		}
		wp_send_json_success( $results );
	}

	public static function editor( \WP_Post $topic ): void {
		wp_nonce_field( 'msc_coverage_' . $topic->ID, 'msc_coverage_nonce' );
		$subject_id = (int) get_post_meta( $topic->ID, self::SUBJECT, true );
		$subject = self::public_post( $subject_id, 'subject' );
		$destination = get_post_meta( $topic->ID, self::DESTINATION, true );
		$story_ids = self::story_ids( (array) get_post_meta( $topic->ID, self::STORIES, true ) );
		$stories = array_column( self::articles( $story_ids ), null, 'ID' );
		$tag = get_term( (int) get_post_meta( $topic->ID, self::STORY_TAG, true ), 'post_tag' );
		$kind = get_post_meta( $topic->ID, self::TOPIC_KIND, true );
		$status = get_post_meta( $topic->ID, self::TOPIC_STATUS, true );
		?>
		<p>Choose published articles to include. Their order here is the order readers will see on the full timeline.</p>
		<p>Use a 1200 × 675 featured image or another 16:9 size for the homepage card and coverage hub.</p>
		<?php self::picker( 'coverage-articles', 'article', 'Search published stories', 'msc_coverage_stories[]', self::LIMIT ); ?>
		<ol id="coverage-articles" class="msc-editorial-rows" data-msc-ordered>
			<?php foreach ( $story_ids as $id ) {
				$story = $stories[ $id ] ?? null;
				if ( $story || in_array( get_post_type( $id ), self::STORY_TYPES, true ) ) {
					$title = $story ? $story->post_title : self::unavailable_label( $id, 'Unavailable story' );
					self::row( (string) $id, $title, 'msc_coverage_stories[]' );
				}
			} ?>
		</ol>
		<div class="msc-editorial-details">
			<div>
				<p><label for="msc-coverage-promo">Homepage card headline</label><br>
				<input class="widefat" id="msc-coverage-promo" name="msc_coverage_promo" value="<?php echo esc_attr( get_post_meta( $topic->ID, self::PROMO_TITLE, true ) ); ?>"></p>
				<p><label for="msc-coverage-kind">Story category</label><br>
				<select id="msc-coverage-kind" name="msc_coverage_kind">
					<option value="">None</option>
					<?php foreach ( self::KINDS as $key => $label ) { ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $kind, $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php } ?>
				</select></p>
				<p><label for="msc-coverage-status">Current status</label><br>
				<input class="widefat" id="msc-coverage-status" name="msc_coverage_status" maxlength="85" value="<?php echo esc_attr( $status ); ?>"></p>
				<p><label for="msc-coverage-destination">Standalone timeline headline links to</label><br>
				<select id="msc-coverage-destination" name="msc_coverage_destination">
					<option value="topic">The full coverage timeline</option>
					<option value="subject" <?php selected( $destination, 'subject' ); ?>>The related database page</option>
				</select></p>
			</div>
			<div>
				<?php self::picker( 'coverage-subject', 'subject', 'Find a related person, movie or TV show', 'msc_coverage_subject', 1 ); ?>
				<input type="hidden" name="msc_coverage_subject" value="0">
				<ul id="coverage-subject" class="msc-editorial-rows" data-msc-ordered>
					<?php if ( $subject || ( $subject_id && in_array( get_post_type( $subject_id ), self::SUBJECT_TYPES, true ) ) ) {
						$title = $subject ? $subject->post_title : self::unavailable_label( $subject_id, 'Unavailable database entry' );
						self::row( (string) $subject_id, $title, 'msc_coverage_subject', false );
					} ?>
				</ul>
			</div>
		</div>
		<div>
			<?php self::picker( 'coverage-story-tag', 'tag', 'Find a story tag', 'msc_coverage_story_tag', 1 ); ?>
			<p class="description">Use a tag specific to this story. Published posts with the tag appear under More coverage on the hub. The selected timeline stories are shown first.</p>
			<input type="hidden" name="msc_coverage_story_tag" value="0">
			<ul id="coverage-story-tag" class="msc-editorial-rows" data-msc-ordered>
				<?php if ( $tag instanceof \WP_Term ) { self::row( (string) $tag->term_id, $tag->name, 'msc_coverage_story_tag', false ); } ?>
			</ul>
		</div>
		<p>In an article, add the <strong>Coverage Timeline</strong> block or use <code>[msc_coverage id="<?php echo (int) $topic->ID; ?>"]</code>.</p>
		<?php
	}

	public static function picker( string $target, string $mode, string $label, string $name, int $limit, string $prefix = '' ): void {
		?>
		<div class="msc-editorial-picker" data-msc-picker data-target="<?php echo esc_attr( $target ); ?>"
			data-mode="<?php echo esc_attr( $mode ); ?>" data-name="<?php echo esc_attr( $name ); ?>" data-prefix="<?php echo esc_attr( $prefix ); ?>"
			data-limit="<?php echo esc_attr( $limit ); ?>" data-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'msc_editorial_lookup' ) ); ?>">
			<label for="<?php echo esc_attr( 'search-' . $target ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="search" id="<?php echo esc_attr( 'search-' . $target ); ?>" class="regular-text" autocomplete="off">
			<p class="description" data-msc-search-status role="status"></p>
			<ul data-msc-results></ul>
		</div>
		<?php
	}

	public static function row( string $value, string $title, string $name, bool $ordered = true ): void {
		?>
		<li class="msc-editorial-row" data-msc-row>
			<?php if ( $ordered ) { ?><span class="dashicons dashicons-menu msc-editorial-drag" draggable="true" data-msc-drag aria-hidden="true"></span><?php } ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<span class="msc-editorial-row-title" data-msc-row-title><?php echo esc_html( Presentation::text( $title ) ); ?></span>
			<?php if ( $ordered ) { ?>
				<button type="button" class="button" data-msc-move="-1">Move up</button>
				<button type="button" class="button" data-msc-move="1">Move down</button>
			<?php } ?>
			<button type="button" class="button-link-delete" data-msc-remove>Remove</button>
		</li>
		<?php
	}

	public static function render( int $id, string $context = 'home', ?array $milestones = null ): string {
		if ( ! self::enabled() ) { return ''; }
		$topic = self::public_post( $id, 'topic' );
		if ( ! $topic ) { return ''; }
		$stories = $milestones ?? self::milestones( $id );
		if ( ! $stories ) { return ''; }
		$show_subject = 'full' === $context || ( 'home' === $context && 'subject' === get_post_meta( $id, self::DESTINATION, true ) );
		$subject = $show_subject ? self::public_post( (int) get_post_meta( $id, self::SUBJECT, true ), 'subject' ) : null;
		$title = 'full' === $context ? $topic->post_title : self::headline( $topic );
		$link = get_permalink( $topic );
		$destination = $subject && 'home' === $context ? get_permalink( $subject ) : $link;
		// Editors set the full timeline's order. Compact widgets read backward from its latest end.
		$recent = array_reverse( $stories );
		if ( 'embed' === $context && is_singular( self::STORY_TYPES ) ) {
			$recent = array_filter( $recent, static fn( \WP_Post $story ): bool => $story->ID !== get_queried_object_id() );
		}
		$items = 'full' === $context ? $stories : array_slice( $recent, 0, self::WIDGET_LIMIT );
		wp_enqueue_style( self::STYLESHEET );
		if ( 'full' !== $context && count( $items ) > 1 ) { wp_enqueue_script( 'msc-editorial-rail' ); }
		ob_start();
		include dirname( MSC_FILE ) . '/views/editorial-coverage.php';
		return (string) ob_get_clean();
	}
}
