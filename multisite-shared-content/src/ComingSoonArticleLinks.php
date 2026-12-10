<?php
namespace MSC;

final class ComingSoonArticleLinks {
    private const ARTICLE_TYPES = array( 'post', 'msc_review' );
    private const OVERRIDES = '_comingsoon_catalog_link_exclusions';

    public static function boot(): void {
        add_filter( 'the_content', array( self::class, 'filter' ), 20 );
        add_action( 'init', array( self::class, 'register_fields' ) );
        add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
        add_action( 'add_meta_boxes', array( self::class, 'add_box' ), 10, 2 );
        add_action( 'save_post', array( self::class, 'save' ), 10, 2 );
    }

    private static function enabled(): bool {
        return 'a' === get_option( 'msc_site_identity', '' );
    }

    public static function register_fields(): void {
        if ( ! self::enabled() ) { return; }
        foreach ( self::ARTICLE_TYPES as $type ) {
            register_post_meta( $type, self::OVERRIDES, array(
                'type' => 'string',
                'single' => true,
                'show_in_rest' => current_user_can( Permissions::EDITOR ),
                'sanitize_callback' => array( self::class, 'sanitize' ),
                'auth_callback' => static fn( $allowed, $key, $id ) => Permissions::edit_post( (int) $id ),
            ) );
        }
    }

    public static function editor_assets(): void {
        $screen = get_current_screen();
        if ( ! self::enabled() || ! current_user_can( Permissions::EDITOR ) || ! $screen || ! in_array( $screen->post_type, self::ARTICLE_TYPES, true ) ) { return; }
        $asset = 'assets/comingsoon-article-links.js';
        wp_enqueue_script( 'comingsoon-article-links', plugins_url( $asset, MSC_FILE ), array( 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins' ), (string) filemtime( dirname( MSC_FILE ) . '/' . $asset ), true );
    }

    public static function sanitize( $titles ): string {
        return is_string( $titles ) ? trim( sanitize_textarea_field( $titles ) ) : '';
    }

    public static function filter( string $content ): string {
        if ( ! self::enabled() || is_admin() || is_feed() || is_embed() || wp_is_json_request() || ! in_the_loop() || ! is_main_query()
            || ! is_singular( array( ...self::ARTICLE_TYPES, 'page' ) ) ) {
            return $content;
        }
        $post = get_post();
        if ( ! $post || (int) $post->ID !== (int) get_queried_object_id() || post_password_required( $post )
            || ( 'page' === $post->post_type && ! ArticleMentions::is_preview_story( $post ) ) ) { return $content; }

        $catalog = self::catalog();
        $titles = array_map( static fn( $rows ) => $rows[0]['title'], $catalog );
        $skip = array_fill_keys( self::keys( get_post_meta( $post->ID, self::OVERRIDES, true ) ), true );
        $related = get_post_meta( $post->ID, '_msc_review_item', true );
        $tags = wp_get_post_tags( $post->ID, array( 'fields' => 'slugs' ) );
        $tag_slugs = is_wp_error( $tags ) ? array() : array_fill_keys( $tags, true );

        $mentioned = null;
        $url = static function ( $key ) use ( $catalog, $skip, $related, $tag_slugs, $post, &$mentioned ): string {
            if ( isset( $skip[ $key ] ) ) { return ''; }

            $rows = $catalog[ $key ];
            if ( count( $rows ) > 1 ) {
                $reviewed = array_filter( $rows, static fn( $row ) => $related === $row['uuid'] );
                $mentioned ??= array_fill_keys( array_column( ArticleMentions::for_post( $post ), 'uuid' ), true );
                $chosen = array_filter( $rows, static fn( $row ) => isset( $mentioned[ $row['uuid'] ] ) );
                $rows = $reviewed ?: ( $chosen ?: array_filter( $rows, static fn( $row ) => isset( $tag_slugs[ $row['post_name'] ] ) ) );
            }
            if ( 1 !== count( $rows ) ) { return ''; }

            $record = CatalogArchive::related( reset( $rows )['uuid'] );
            return $record ? Presentation::url( $record ) : '';
        };

        global $page, $pages;
        $earlier = $page > 1 ? array_slice( (array) $pages, 0, $page - 1 ) : array();
        return ArticleTitleLinks::apply( $content, $titles, $url, $earlier );
    }

    private static function catalog(): array {
        $types = array_values( array_filter( array_keys( Schema::all() ), static fn( $type ) => Schema::enabled( $type ) ) );
        if ( ! $types ) { return array(); }

        // Read only titles and identifiers from public site projections. Full records are resolved for matches.
        global $wpdb;
        $records = Database::table( 'records' );
        $maps = Database::table( 'maps' );
        $placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
        $sql = "SELECT p.post_title,p.post_name,r.uuid
                FROM $wpdb->posts p
                INNER JOIN $maps m ON m.post_id=p.ID AND m.site_id=%d
                INNER JOIN $records r ON r.id=m.record_id AND r.type=p.post_type
                WHERE p.post_status='publish' AND p.post_password=''
                  AND m.status='publish' AND m.suppressed=0 AND r.state='active'
                  AND r.type IN ($placeholders)";
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, get_current_blog_id(), ...$types ), ARRAY_A );
        $catalog = array();
        foreach ( $rows ?: array() as $row ) {
            $row['title'] = ArticleTitleLinks::title( $row['post_title'] );
            if ( ! preg_match( '/[\p{L}\p{N}]/u', $row['title'] ) ) { continue; }
            $catalog[ ArticleTitleLinks::key( $row['title'] ) ][] = $row;
        }
        return $catalog;
    }

    private static function keys( $titles ): array {
        if ( ! is_string( $titles ) ) { return array(); }
        return array_values( array_filter(
            array_map( array( ArticleTitleLinks::class, 'key' ), (array) preg_split( '/\R/u', $titles ) ),
            static fn( $title ) => '' !== $title
        ) );
    }

    public static function add_box( string $type, \WP_Post $post ): void {
        if ( ! self::enabled() || ! in_array( $type, self::ARTICLE_TYPES, true ) || use_block_editor_for_post( $post ) || ! Permissions::edit_post( $post->ID ) ) { return; }
        add_meta_box( 'comingsoon-catalog-links', 'Automatic Catalog Links', array( self::class, 'box' ), $type, 'normal', 'default' );
    }

    public static function box( \WP_Post $post ): void {
        wp_nonce_field( 'comingsoon_catalog_links_' . $post->ID, 'comingsoon_catalog_links_nonce' );
        ?>
        <label for="comingsoon-skip-catalog-titles"><strong>Titles to skip</strong></label>
        <p class="description" id="comingsoon-skip-catalog-help">Enter one catalog title per line. Skipping a title applies to every mention in this article.</p>
        <textarea id="comingsoon-skip-catalog-titles" name="comingsoon_skip_catalog_titles" aria-describedby="comingsoon-skip-catalog-help" class="widefat" rows="3"><?php echo esc_textarea( (string) get_post_meta( $post->ID, self::OVERRIDES, true ) ); ?></textarea>
        <?php
    }

    public static function save( int $post_id, \WP_Post $post ): void {
        $nonce = $_POST['comingsoon_catalog_links_nonce'] ?? '';
        $titles = $_POST['comingsoon_skip_catalog_titles'] ?? null;
        if ( ! self::enabled() || ! in_array( $post->post_type, self::ARTICLE_TYPES, true )
            || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id )
            || ! is_string( $nonce ) || ! is_string( $titles )
            || ! Permissions::edit_post( $post_id )
            || ! wp_verify_nonce( wp_unslash( $nonce ), 'comingsoon_catalog_links_' . $post_id ) ) {
            return;
        }

        $titles = self::sanitize( wp_unslash( $titles ) );
        if ( '' === $titles ) {
            delete_post_meta( $post_id, self::OVERRIDES );
        } else {
            update_post_meta( $post_id, self::OVERRIDES, wp_slash( $titles ) );
        }
    }
}
