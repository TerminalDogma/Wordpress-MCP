<?php
namespace MSC;

/** Find editorial coverage through tags and selected titles. */
final class CatalogArticles {
    public const COVERAGE = array( 'reviews' => 'Reviews', 'interviews' => 'Interviews', 'features' => 'Features', 'guides' => 'Guides', 'news' => 'News' );

    /** Keep featured coverage and catalog pages on the same tag and title matching rules. */
    public static function topic_tax_query( array $record ): array {
        $data = $record['data'];
        $post_id = (int) ( $record['mapping']['post_id'] ?? 0 );
        $slug = $post_id ? get_post_field( 'post_name', $post_id ) : ( $data['slug'] ?? '' );
        $tags = array( $slug );
        $parent_key = array( 'msc_episode' => 'parent_show', 'msc_comic_issue' => 'parent_comic' )[ $record['type'] ] ?? null;
        if ( $parent_key ) {
            // A short episode or issue title can be reused in different series.
            $parent = empty( $data[ $parent_key ] ) ? null : Presentation::record( $data[ $parent_key ] );
            if ( $parent ) { $tags[] = $parent['data']['title'] . ' ' . $data['title']; }
        } else {
            $tags[] = $data['title'];
        }
        $tags = array_values( array_unique( array_filter( array_map( 'sanitize_title', $tags ) ) ) );
        if ( 'msc_franchise' === $record['type'] && array_intersect( $tags, array( 'marvel-cinematic-universe', 'mcu' ) ) ) {
            $tags = array( 'marvel-cinematic-universe', 'mcu', ...$tags );
        }
        $tag_match = array( 'taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => $tags );
        return isset( ArticleMentions::TYPES[ $record['type'] ] ) && ! empty( $record['uuid'] ) ? array( array(
            'relation' => 'OR',
            $tag_match,
            array( 'taxonomy' => ArticleMentions::TAXONOMY, 'field' => 'slug', 'terms' => $record['uuid'] ),
        ) ) : array( $tag_match );
    }

    public static function query( array $record, int $page, string $kind = '', string $order = 'DESC', int $page_size = 4, bool $utc = false ): \WP_Query {
        $tax = self::topic_tax_query( $record );
        if ( isset( self::COVERAGE[ $kind ] ) ) {
            $news = 'news' === $kind;
            $slugs = $news ? array( 'reviews', 'review', 'interviews', 'interview', 'features', 'feature', 'guides', 'guide' ) : array( $kind, rtrim( $kind, 's' ) );
            $coverage = array( 'relation' => $news ? 'AND' : 'OR',
                array( 'taxonomy' => 'category', 'field' => 'slug', 'terms' => $slugs, 'operator' => $news ? 'NOT IN' : 'IN' ),
                array( 'taxonomy' => 'post_tag', 'field' => 'slug', 'terms' => $slugs, 'operator' => $news ? 'NOT IN' : 'IN' ),
            );
            if ( 'a' === TestSitePermalinks::site() && 'interviews' !== $kind ) {
                $coverage = self::typed_coverage( $kind, $coverage );
            }
            $tax[] = $coverage;
        }
        $order = 'ASC' === $order ? 'ASC' : 'DESC';
        $args = array(
            'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false,
            'posts_per_page' => $page_size, 'paged' => $page,
            'ignore_sticky_posts' => true, 'orderby' => array( 'date' => $order, 'ID' => $order ),
            'tax_query' => $tax,
        );
        if ( ! $utc ) { return new \WP_Query( $args ); }

        // The source queries and merged results must use the same clock for pagination.
        $query = new \WP_Query();
        $orderby = static function ( string $sql, \WP_Query $running ) use ( $query, $order ): string {
            global $wpdb;
            return $running === $query ? "$wpdb->posts.post_date_gmt $order, $wpdb->posts.ID $order" : $sql;
        };
        add_filter( 'posts_orderby', $orderby, 10, 2 );
        try { $query->query( $args ); } finally { remove_filter( 'posts_orderby', $orderby, 10 ); }
        return $query;
    }

    private static function typed_coverage( string $kind, array $fallback ): array {
        if ( taxonomy_exists( ArticleTypes::TAXONOMY ) ) {
            $match = array( 'taxonomy' => ArticleTypes::TAXONOMY, 'field' => 'slug', 'terms' => $kind );
            $untyped = array( 'taxonomy' => ArticleTypes::TAXONOMY, 'operator' => 'NOT EXISTS' );
        } else {
            // A SuperHeroHype movie can include ComingSoon posts. Switching blogs doesn't register taxonomies.
            global $wpdb;
            $types = $wpdb->get_results( $wpdb->prepare(
                "SELECT t.slug, x.term_taxonomy_id FROM $wpdb->term_taxonomy x JOIN $wpdb->terms t ON t.term_id=x.term_id WHERE x.taxonomy=%s",
                ArticleTypes::TAXONOMY
            ) );
            $ids = wp_list_pluck( $types, 'term_taxonomy_id', 'slug' );
            $match = array( 'field' => 'term_taxonomy_id', 'terms' => array( $ids[ $kind ] ?? 0 ) );
            $untyped = array( 'field' => 'term_taxonomy_id', 'terms' => array_values( $ids ), 'operator' => 'NOT IN' );
        }
        return array( 'relation' => 'OR', $match, array( $untyped, $fallback ) );
    }

    /** Merge local reviews and articles with coverage from the other entertainment site. */
    public static function movie_coverage( array $record, int $page, string $kind, bool $oldest ): array {
        $local = get_current_blog_id();
        $page_size = 4;
        $order = $oldest ? 'ASC' : 'DESC';
        $reviews = Reviews::enabled() && in_array( $kind, array( '', 'reviews' ), true ) ? get_posts( array(
            'post_type' => 'msc_review', 'post_status' => 'publish', 'has_password' => false,
            'numberposts' => -1, 'meta_key' => '_msc_review_item', 'meta_value' => $record['uuid'],
        ) ) : array();
        $sources = array( $local => '' ) + self::movie_coverage_partners();
        $posts = array();
        $total = count( $reviews );
        foreach ( $sources as $site_id => $source ) {
            if ( $source ) { switch_to_blog( $site_id ); }
            try {
                $movie = $source ? Presentation::record( $record['uuid'] ) : $record;
                if ( ! $movie || ( $source && '' !== get_post_field( 'post_password', (int) $movie['mapping']['post_id'] ) ) ) { continue; }
                $articles = self::query( $movie, 1, $kind, $order, $page_size, true );
                $total += (int) $articles->found_posts;
                $needed = min( (int) $articles->found_posts, $page * $page_size );
                $batch = $needed > $page_size ? self::query( $movie, 1, $kind, $order, $needed, true )->posts : $articles->posts;
                if ( ! $source ) { $batch = array_merge( $batch, $reviews ); }
                foreach ( $batch as $post ) {
                    $posts[] = array( 'post' => $post, 'site_id' => $site_id, 'source' => $source );
                }
            } finally {
                if ( $source ) { restore_current_blog(); }
            }
        }
        $pages = (int) ceil( $total / $page_size );
        if ( $page > $pages ) { return array( 'posts' => array(), 'pages' => $pages ); }
        usort( $posts, static function ( array $a, array $b ) use ( $oldest ): int {
            $left = array( $a['post']->post_date_gmt, $a['site_id'], $a['post']->ID );
            $right = array( $b['post']->post_date_gmt, $b['site_id'], $b['post']->ID );
            return $oldest ? $left <=> $right : $right <=> $left;
        } );
        return array( 'posts' => array_slice( $posts, ( $page - 1 ) * $page_size, $page_size ), 'pages' => $pages );
    }

    private static function movie_coverage_partners(): array {
        $partner = array( 'a' => 'b', 'b' => 'a' )[ get_option( 'msc_site_identity', '' ) ] ?? '';
        if ( ! is_multisite() || ! $partner ) { return array(); }
        $sites = get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'deleted' => 0, 'spam' => 0, 'archived' => 0, 'fields' => 'ids' ) );
        $sources = array();
        foreach ( $sites as $site_id ) {
            if ( $partner === get_blog_option( $site_id, 'msc_site_identity' ) ) { $sources[ $site_id ] = $partner; }
        }
        return $sources;
    }

    public static function coverage_kind( \WP_Post $post ): string {
        if ( 'msc_review' === $post->post_type ) { return 'Reviews'; }
        if ( 'a' === TestSitePermalinks::site() && ( $type = ArticleTypes::assigned( $post->ID ) ) ) { return ucfirst( $type ); }
        $terms = wp_get_post_terms( $post->ID, array( 'category', 'post_tag' ), array( 'fields' => 'slugs' ) );
        foreach ( self::COVERAGE as $slug => $label ) {
            if ( is_array( $terms ) && array_intersect( $terms, array( $slug, rtrim( $slug, 's' ) ) ) ) { return $label; }
        }
        return 'News';
    }

    public static function titles_from_tags( \WP_Post $post, array $types ): array {
        $tags = get_the_tags( $post->ID );
        if ( ! $tags || is_wp_error( $tags ) ) { return array(); }
        $base = array( 'post_type' => $types, 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids', 'posts_per_page' => 24 );
        $by_slug = get_posts( $base + array( 'post_name__in' => wp_list_pluck( $tags, 'slug' ) ) );
        $ids = array_fill_keys( $by_slug, true );
        foreach ( $tags as $tag ) {
            foreach ( get_posts( $base + array( 'title' => $tag->name ) ) as $id ) { $ids[ $id ] = true; }
        }
        $records = array();
        foreach ( array_keys( $ids ) as $id ) {
            $shared = Plugin::store()->by_post( $id );
            if ( $shared && ( $record = Presentation::record( $shared['id'] ) ) ) { $records[] = $record; }
        }
        return $records;
    }
}
