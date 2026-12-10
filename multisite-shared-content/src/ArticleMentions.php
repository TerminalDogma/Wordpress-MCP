<?php
namespace MSC;

final class ArticleMentions {
    public const TYPES = array( 'msc_movie' => 'Movie', 'msc_show' => 'TV Show' );
    public const TAXONOMY = 'msc_article_title';
    public const PICKER = 'article_titles';
    private const FIELD = 'msc_article_titles';
    private const CONFIGURED = '_msc_article_titles_configured';

    public static function boot(): void {
        add_action( 'init', static function () {
            register_taxonomy( self::TAXONOMY, 'post', array(
                'public' => false, 'rewrite' => false, 'sort' => true, 'show_ui' => false,
                'capabilities' => array(
                    'manage_terms' => Permissions::EDITOR, 'edit_terms' => Permissions::EDITOR,
                    'delete_terms' => Permissions::EDITOR, 'assign_terms' => Permissions::EDITOR,
                ),
            ) );
        } );
        add_action( 'add_meta_boxes_post', static function ( \WP_Post $post ) {
            if ( Permissions::edit_post( $post->ID ) && self::enabled_types() && ! use_block_editor_for_post( $post ) ) {
                add_meta_box( 'msc-article-mentions', 'Media Mentioned', array( self::class, 'box' ), 'post', 'normal', 'default' );
            }
        } );
        add_action( 'rest_api_init', array( self::class, 'register_field' ) );
        add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
        add_action( 'save_post_post', array( self::class, 'save' ) );
    }

    public static function register_field(): void {
        if ( ! self::enabled_types() || ! current_user_can( Permissions::EDITOR ) ) { return; }
        register_rest_field( 'post', self::FIELD, array(
            'get_callback' => static function ( $response ) {
                $post_id = (int) ( $response['id'] ?? 0 );
                $post = $post_id ? get_post( $post_id ) : null;
                return $post && Permissions::edit_post( $post->ID ) ? self::choices( $post ) : array();
            },
            'update_callback' => static function ( array $choices, \WP_Post $post ) {
                if ( ! Permissions::edit_post( $post->ID ) ) {
                    return new \WP_Error( 'msc_article_titles_forbidden', 'You cannot edit this post.', array( 'status' => 403 ) );
                }
                return self::save_titles( $post->ID, array_column( $choices, 'id' ) );
            },
            'schema' => array( 'type' => 'array', 'context' => array( 'edit' ), 'maxItems' => 200, 'items' => array(
                'type' => 'object', 'required' => array( 'id' ),
                'properties' => array_fill_keys( array( 'id', 'label', 'title', 'type', 'year' ), array( 'type' => 'string' ) ),
            ) ),
        ) );
    }

    public static function editor_assets(): void {
        if ( 'post' !== get_current_screen()?->post_type || ! self::enabled_types() || ! current_user_can( Permissions::EDITOR ) ) { return; }
        $asset = 'assets/article-mentions.js';
        wp_enqueue_script( 'msc-article-mentions', plugins_url( $asset, MSC_FILE ), array( 'msc-field-picker', 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-plugins' ), (string) filemtime( dirname( MSC_FILE ) . '/' . $asset ), true );
    }

    public static function enabled_types(): array {
        return array_values( array_filter( array_keys( self::TYPES ), array( Schema::class, 'enabled' ) ) );
    }

    private static function stored( int $post_id ): array {
        $terms = wp_get_object_terms( $post_id, self::TAXONOMY, array( 'fields' => 'slugs', 'orderby' => 'term_order' ) );
        return is_array( $terms ) ? $terms : array();
    }

    private static function public_title( string $uuid ): ?array {
        $record = CatalogArchive::related( $uuid );
        return $record && isset( self::TYPES[ $record['type'] ] ) && '' === get_post_field( 'post_password', (int) $record['mapping']['post_id'] ) ? $record : null;
    }

    public static function is_preview_story( \WP_Post $post ): bool {
        return 'page' === $post->post_type
            && 'story' === get_post_meta( $post->ID, '_msc_comingsoon_preview', true )
            && 'page-comingsoon-preview-story.php' === get_page_template_slug( $post );
    }

    private static function preview_titles( \WP_Post $post ): array {
        if ( 'a' !== get_option( 'msc_site_identity', '' ) ) { return array(); }
        $slug = $post->post_name;
        $catalog_slug = '';
        if ( self::is_preview_story( $post ) ) {
            $catalog_slug = match ( $slug ) {
                'last-meridian', 'meridian-effects' => 'the-last-meridian',
                'harbor-nine', 'harbor-nine-the-mooring-line' => 'harbor-nine',
                default => '',
            };
        } elseif ( 'post' === $post->post_type && in_array( $slug, array( 'article-preview-a', 'article-preview-b', 'article-preview-c' ), true )
            && $slug === get_post_meta( $post->ID, '_msc_comingsoon_detail_preview', true ) ) {
            $catalog_slug = 'the-last-meridian';
        }
        if ( ! $catalog_slug ) { return array(); }

        $title = get_page_by_path( $catalog_slug, OBJECT, array_keys( self::TYPES ) );
        $uuid = $title ? get_post_meta( $title->ID, '_msc_uuid', true ) : '';
        $record = $uuid ? self::public_title( $uuid ) : null;
        $text = ArticleTitleLinks::key( wp_strip_all_tags( $post->post_title . ' ' . $post->post_content ) );
        return $record && str_contains( $text, ArticleTitleLinks::key( $record['data']['title'] ) ) ? array( $record ) : array();
    }

    private static function default_titles( \WP_Post $post, array $types ): array {
        return CatalogArticles::titles_from_tags( $post, $types ) ?: self::preview_titles( $post );
    }

    public static function for_post( \WP_Post $post ): array {
        if ( post_password_required( $post ) || ! ( $types = self::enabled_types() ) ) { return array(); }
        if ( 'post' !== $post->post_type ) { return self::preview_titles( $post ); }
        $ids = self::stored( $post->ID );
        if ( ! $ids && ! get_post_meta( $post->ID, self::CONFIGURED, true ) ) {
            return self::default_titles( $post, $types );
        }
        return array_values( array_filter( array_map( array( self::class, 'public_title' ), $ids ) ) );
    }

    private static function choice( array $record ): array {
        $data = $record['data'];
        $year = substr( $data['release_date'] ?? $data['premiere_date'] ?? '', 0, 4 );
        $title = Presentation::text( $data['title'] );
        $type = self::TYPES[ $record['type'] ];
        return array(
            'id' => $record['uuid'],
            'label' => $title . ' · ' . $type . ( $year ? ' · ' . $year : '' ),
            'title' => $title,
            'type' => $type,
            'year' => $year,
        );
    }

    public static function search( string $query ): array {
        $types = self::enabled_types();
        if ( ! $types || mb_strlen( $query ) < 2 ) { return array(); }
        $posts = get_posts( array(
            'post_type' => $types, 'post_status' => 'publish', 'has_password' => false,
            'fields' => 'ids', 's' => $query, 'search_columns' => array( 'post_title' ), 'posts_per_page' => 25,
            'orderby' => 'title', 'order' => 'ASC',
        ) );
        $choices = array();
        foreach ( $posts as $id ) {
            $uuid = get_post_meta( $id, '_msc_uuid', true );
            $record = $uuid ? self::public_title( $uuid ) : null;
            if ( $record && (int) $record['mapping']['post_id'] === $id ) { $choices[] = self::choice( $record ); }
        }
        return $choices;
    }

    private static function choices( \WP_Post $post ): array {
        $ids = self::stored( $post->ID );
        $choices = array();
        foreach ( $ids as $uuid ) {
            $record = self::public_title( $uuid );
            $choices[] = $record ? self::choice( $record ) : array( 'id' => $uuid, 'label' => 'Unavailable title' );
        }
        if ( ! $ids && ! get_post_meta( $post->ID, self::CONFIGURED, true ) ) {
            $choices = array_map( array( self::class, 'choice' ), self::default_titles( $post, self::enabled_types() ) );
        }
        return $choices;
    }

    public static function box( \WP_Post $post ): void {
        wp_nonce_field( 'msc_article_titles_' . $post->ID, 'msc_article_titles_nonce' );
        echo '<div class="msc-record-editor msc-article-mentions"><label for="msc-article-title-search"><strong>Find movies or TV shows</strong></label>';
        echo '<p class="description">Published catalog titles appear below the article headline.</p>';
        FieldPicker::control( self::FIELD, 'msc-article-title-search', array( 'type' => 'relationship_list', 'target' => self::PICKER ), array(), self::choices( $post ) );
        echo '</div>';
    }

    public static function save( int $post_id ): void {
        $nonce = $_POST['msc_article_titles_nonce'] ?? null;
        $raw = $_POST[ self::FIELD ] ?? null;
        if ( ! is_string( $nonce ) || ! is_string( $raw ) || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id )
            || ! Permissions::edit_post( $post_id ) || ! wp_verify_nonce( wp_unslash( $nonce ), 'msc_article_titles_' . $post_id ) ) { return; }
        $ids = json_decode( wp_unslash( $raw ), true );
        if ( ! is_array( $ids ) || ! array_is_list( $ids ) || count( $ids ) > 200 ) { return; }

        self::save_titles( $post_id, $ids );
    }

    private static function save_titles( int $post_id, array $ids ) {
        $previous = array_fill_keys( self::stored( $post_id ), true );
        $valid = array_filter( $ids, static fn( $uuid ) =>
            is_string( $uuid ) && wp_is_uuid( $uuid, 4 ) && ( isset( $previous[ $uuid ] ) || self::public_title( $uuid ) )
        );
        $result = wp_set_object_terms( $post_id, array_values( array_unique( $valid ) ), self::TAXONOMY );
        if ( is_wp_error( $result ) ) { return $result; }
        update_post_meta( $post_id, self::CONFIGURED, true );
        return true;
    }
}
