<?php
use MSC\Attribution;
use MSC\DogBreeds;

require_once __DIR__ . '/dogtime-finder.php';

function msc_dogtime_site(): bool {
    return 'e' === get_option( 'msc_site_identity' );
}

add_action( 'wp_enqueue_scripts', static function () {
    if ( ! msc_dogtime_site() ) { return; }

    $base = get_template_directory_uri() . '/assets/dogtime/';
    $version = filemtime( __DIR__ . '/../assets/dogtime.css' );
    wp_enqueue_style( 'dogtime-theme', $base . 'theme-dogtime.css', array(), $version );
    wp_enqueue_style( 'dogtime-site', $base . 'site.css', array( 'dogtime-theme' ), (string) filemtime( __DIR__ . '/../assets/dogtime/site.css' ) );
    wp_enqueue_style( 'dogtime-curated-content', $base . 'curated-content.css', array( 'dogtime-site' ), $version );
    if ( is_singular( DogBreeds::TYPE ) ) {
        wp_enqueue_style( 'dogtime-breed-statistics', $base . 'breed-statistics.css', array( 'dogtime-site' ), $version );
        wp_enqueue_style( 'dogtime-breed-card', $base . 'breed-card.css', array( 'dogtime-site' ), $version );
    }
    wp_enqueue_style( 'dogtime', get_template_directory_uri() . '/assets/dogtime.css', array( 'dogtime-curated-content' ), $version );
    if ( is_page_template( 'template-dogtime-breed-preview.php' ) ) {
        wp_enqueue_style( 'dogtime-breed-preview', $base . 'breed-preview.css', array( 'dogtime' ), (string) filemtime( __DIR__ . '/../assets/dogtime/breed-preview.css' ) );
    }
    wp_enqueue_script( 'dogtime-controls', $base . 'controls.js', array(), $version, true );
}, 30 );

function msc_dogtime_filter( string $key ): string {
    return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
}

add_action( 'pre_get_posts', static function ( WP_Query $query ) {
    if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive( DogBreeds::TYPE ) || $query->is_feed() ) { return; }
    $query->set( 'orderby', array( 'title' => 'ASC', 'ID' => 'ASC' ) );
    $query->set( 'posts_per_page', 9 );
    $query->set( 'has_password', false );
    $query->set( 's', msc_dogtime_filter( 'breed_q' ) );
    $query->set( 'search_columns', array( 'post_title' ) );
    $group = msc_dogtime_filter( 'breed_group' );
    if ( in_array( $group, \MSC\Schema::get( DogBreeds::TYPE )['fields']['breed_group']['options'] ?? array(), true ) ) {
        $query->set( 'meta_query', array( array( 'key' => 'msc_breed_group', 'value' => $group ) ) );
    }
} );

function msc_dogtime_logo(): string {
    return get_template_directory_uri() . '/assets/dogtime/logo.svg';
}

function msc_dogtime_icon( string $id, string $class ): void {
    $url = get_template_directory_uri() . '/assets/dogtime/icons.svg#' . $id;
    echo '<svg class="' . esc_attr( $class ) . '" aria-hidden="true"><use href="' . esc_url( $url ) . '"></use></svg>';
}

function msc_dogtime_photo( WP_Post $post, string $size = 'medium_large', bool $priority = false, bool $decorative = false, string $sizes = '' ): string {
    $id = get_post_thumbnail_id( $post );
    if ( ! $id && DogBreeds::TYPE === $post->post_type ) {
        $source = get_post_meta( $post->ID, '_dogtime_linked_photo', true );
        if ( ! empty( $source['url'] ) ) {
            return sprintf( '<img src="%s" alt="%s" loading="%s" decoding="async">', esc_url( $source['url'] ), esc_attr( $decorative ? '' : $source['alt'] ), $priority ? 'eager' : 'lazy' );
        }
    }
    if ( ! $id ) { return ''; }
    $credit = get_post_meta( $id, '_dogtime_photo_credit', true );
    if ( is_array( $credit ) ) {
        Attribution::collect_html( get_the_title( $id ), '<div class="dog-photo-credit">' . Attribution::source_html( array(
            'url' => $credit['source_page'],
            'attribution' => 'Dog API Images',
            'credit' => $credit['credit'],
            'license_url' => $credit['license_url'],
            'license' => 'GPL 3.0 repository license',
            'changes' => 'Resized',
        ) ) . '</div>' );
    }
    $attrs = $priority ? array( 'loading' => 'eager', 'fetchpriority' => 'high' ) : array( 'loading' => 'lazy', 'fetchpriority' => 'low' );
    if ( $decorative ) { $attrs['alt'] = ''; }
    if ( '' !== $sizes ) { $attrs['sizes'] = $sizes; }
    return wp_get_attachment_image( $id, $size, false, $attrs );
}

function msc_dogtime_stories( string $category, int $count, array $extra = array() ): array {
    return get_posts( $extra + array(
        'post_type' => 'post',
        'category_name' => $category,
        'posts_per_page' => $count,
        'has_password' => false,
    ) );
}

function msc_dogtime_story( WP_Post $post, bool $with_image = true, bool $excerpt = false, bool $priority = false ): void {
    $title = get_the_title( $post );
    $permalink = get_permalink( $post );
    $sizes = $priority ? '(max-width: 479px) calc(100vw - 32px), (max-width: 781px) calc(50vw - 28px), (max-width: 1232px) calc(33.33vw - 27px), 384px' : '';
    $photo = $with_image ? msc_dogtime_photo( $post, 'medium_large', $priority, true, $sizes ) : '';
    ?>
    <article class="wp-block-xwp-curated-content__card is-image-style-default">
        <?php if ( $photo ) : ?>
            <figure class="wp-block-xwp-curated-content__card-thumbnail"><a href="<?php echo esc_url( $permalink ); ?>" tabindex="-1" aria-hidden="true"><?php echo $photo; ?></a></figure>
        <?php endif; ?>
        <div class="wp-block-xwp-curated-content__card-header">
            <div class="h3 wp-block-xwp-curated-content__card-title"><a rel="bookmark" href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a></div>
        </div>
        <?php if ( $excerpt ) : ?><div class="wp-block-xwp-curated-content__card-excerpt"><?php echo esc_html( wp_trim_words( get_the_excerpt( $post ), 24 ) ); ?></div><?php endif; ?>
    </article>
    <?php
}

function msc_dogtime_collection( string $label, array $posts, string $layout, bool $excerpt = false, bool $priority = false ): void {
    if ( ! $posts ) { return; }
    get_template_part( 'parts/dogtime/cards', null, compact( 'label', 'posts', 'layout', 'excerpt', 'priority' ) );
}

function msc_dogtime_breed_link( WP_Term $tag ): string {
    if ( post_type_exists( DogBreeds::TYPE ) ) {
        $breed = get_page_by_path( $tag->slug, OBJECT, DogBreeds::TYPE );
        if ( $breed && 'publish' === $breed->post_status && ! $breed->post_password ) { return (string) get_permalink( $breed ); }
    }
    return (string) get_tag_link( $tag->term_id );
}

function msc_dogtime_breed_facts( array $data ): array {
    return array_filter( array(
        'Dog Breed Group' => $data['breed_group_display'] ?? $data['breed_group'] ?? '',
        'Height' => $data['height'] ?? '',
        'Weight' => $data['weight'] ?? '',
        'Life Span' => $data['lifespan'] ?? '',
    ) );
}

function msc_dogtime_breed_card( WP_Post $breed ): void {
    $title = get_the_title( $breed );
    $url = get_permalink( $breed );
    ?>
    <article class="wp-block-xwp-curated-content__card is-image-style-default">
        <?php if ( $photo = msc_dogtime_photo( $breed, 'medium_large', false, true ) ) : ?>
            <figure class="wp-block-xwp-curated-content__card-thumbnail"><a href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true"><?php echo $photo; ?></a></figure>
        <?php endif; ?>
        <div class="wp-block-xwp-curated-content__card-header"><div class="h3 wp-block-xwp-curated-content__card-title"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $title ); ?></a></div></div>
    </article>
    <?php
}

add_filter( 'posts_where', static function ( string $where, WP_Query $query ): string {
    if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive( DogBreeds::TYPE ) ) { return $where; }
    $letter = strtoupper( msc_dogtime_filter( 'breed_letter' ) );
    if ( ! preg_match( '/^[A-Z]$/D', $letter ) ) { return $where; }
    global $wpdb;
    return $where . $wpdb->prepare( " AND {$wpdb->posts}.post_title LIKE %s", $wpdb->esc_like( $letter ) . '%' );
}, 10, 2 );

function msc_dogtime_header_links(): array {
    $breed_url = get_post_type_archive_link( \MSC\DogBreeds::TYPE ) ?: 'https://dogtime.com/dog-breeds';
    $training_url = msc_news_category_url( 'Dog Training' );
    $health_url = msc_news_category_url( 'Health Guides' );
    return array(
        'Breeds & Groups' => array( $breed_url, array(
            'Breed Groups' => $breed_url . '#breed-filters',
            'Breed Characteristics' => 'https://dogtime.com/dog-breeds/characteristics/',
            'Reference' => msc_news_category_url( 'reference' ),
            'Puppies!' => msc_news_category_url( 'puppies' ),
        ) ),
        'Dog Training' => array( $training_url, array(
            'Behavior' => msc_news_category_url( 'dog-behavior' ),
            'Pet Safety' => msc_news_category_url( 'pet-safety' ),
        ) ),
        'Health & Nutrition' => array( $health_url, array(
            'Grooming' => 'https://dogtime.com/tag/dog-grooming',
            'Dental Care' => msc_news_category_url( 'dog-dental-care' ),
            'Food & Nutrition' => msc_news_category_url( 'dog-food-dog-nutrition' ),
            'Dog Medical Conditions' => $health_url,
            'Canine Cancer' => msc_news_category_url( 'canine-cancer' ),
            'Dog Medications' => 'https://dogtime.com/tag/medication',
            'Flea & Tick' => 'https://dogtime.com/flea-control',
            'Ages & Dog Stages' => msc_news_category_url( 'dog-ages-and-dog-stages' ),
            'Spay & Neuter' => msc_news_category_url( 'spay-neuter' ),
        ) ),
        'Lifestyle' => array( msc_news_category_url( 'Dog News' ), array(
            'Activities' => msc_news_category_url( 'dog-activities' ),
            'Dog Names' => msc_news_category_url( 'dog-names' ),
            'Travel' => msc_news_category_url( 'dog-travel' ),
            'Parties' => 'https://dogtime.com/dog-parties',
        ) ),
    );
}
