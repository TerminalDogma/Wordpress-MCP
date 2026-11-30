<?php
use MSC\Attribution;
use MSC\DogBreeds;

function msc_dogtime_site(): bool {
    return 'e' === get_option( 'msc_site_identity' );
}

add_action( 'wp_enqueue_scripts', static function () {
    if ( msc_dogtime_site() || is_singular( DogBreeds::TYPE ) || is_post_type_archive( DogBreeds::TYPE ) ) {
        wp_enqueue_style( 'dogtime', get_template_directory_uri() . '/assets/dogtime.css', array( 'network-presentation' ), (string) filemtime( __DIR__ . '/../assets/dogtime.css' ) );
    }
}, 30 );

function msc_dogtime_filter( string $key ): string {
    return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
}

add_action( 'pre_get_posts', static function ( WP_Query $query ) {
    if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive( DogBreeds::TYPE ) || $query->is_feed() ) { return; }
    $query->set( 'orderby', array( 'title' => 'ASC', 'ID' => 'ASC' ) );
    $query->set( 'posts_per_page', 24 );
    $query->set( 'has_password', false );
    $query->set( 's', msc_dogtime_filter( 'breed_q' ) );
    $query->set( 'search_columns', array( 'post_title' ) );
    $group = msc_dogtime_filter( 'breed_group' );
    if ( in_array( $group, \MSC\Schema::get( DogBreeds::TYPE )['fields']['breed_group']['options'] ?? array(), true ) ) {
        $query->set( 'meta_query', array( array( 'key' => 'msc_breed_group', 'value' => $group ) ) );
    }
} );

function msc_dogtime_photo( WP_Post $post, string $size = 'medium_large', bool $priority = false, bool $decorative = false ): string {
    $id = get_post_thumbnail_id( $post );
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
    $attrs = $priority ? array( 'loading' => 'eager', 'fetchpriority' => 'high' ) : array( 'loading' => 'lazy' );
    if ( $decorative ) { $attrs['alt'] = ''; }
    return wp_get_attachment_image( $id, $size, false, $attrs );
}

function msc_dogtime_breed_card( WP_Post $post ): void {
    $facts = array_filter( array( get_post_meta( $post->ID, 'msc_breed_group', true ), get_post_meta( $post->ID, 'msc_size', true ) ) );
    ?>
    <article class="dog-breed-card">
        <a href="<?php echo esc_url( get_permalink( $post ) ); ?>">
            <?php if ( $photo = msc_dogtime_photo( $post, 'medium', false, true ) ) : ?><div class="dog-breed-card-art"><?php echo $photo; ?></div><?php endif; ?>
            <div class="dog-breed-card-label">
                <?php if ( $facts ) : ?><p class="dog-kicker"><?php echo esc_html( implode( ' · ', $facts ) ); ?></p><?php endif; ?>
                <h3><?php echo esc_html( get_the_title( $post ) ); ?></h3>
            </div>
        </a>
    </article>
    <?php
}

function msc_dogtime_stories( string $category, int $count, array $extra = array() ): array {
    return get_posts( $extra + array(
        'post_type' => 'post',
        'category_name' => $category,
        'posts_per_page' => $count,
        'has_password' => false,
    ) );
}

function msc_dogtime_story( WP_Post $post, bool $with_image = true, bool $lead = false ): void {
    $category = ( is_search() || is_tag() ) ? ( get_the_category( $post->ID )[0]->name ?? '' ) : '';
    $photo = $with_image ? msc_dogtime_photo( $post, $lead ? 'large' : 'medium_large', $lead, true ) : '';
    ?>
    <article class="dog-story-card<?php echo $lead ? ' dog-story-feature' : ''; ?>">
        <a href="<?php echo esc_url( get_permalink( $post ) ); ?>">
            <?php if ( $photo ) : ?><div class="dog-story-art"><?php echo $photo; ?></div><?php endif; ?>
            <div class="dog-story-copy">
                <?php if ( $category ) : ?><p class="dog-kicker"><?php echo esc_html( $category ); ?></p><?php endif; ?>
                <h3><?php echo esc_html( get_the_title( $post ) ); ?></h3>
                <?php if ( $lead ) : ?><p><?php echo esc_html( get_the_excerpt( $post ) ); ?></p><?php endif; ?>
            </div>
        </a>
    </article>
    <?php
}

function msc_dogtime_breed_link( WP_Term $tag ): string {
    if ( post_type_exists( DogBreeds::TYPE ) ) {
        $breed = get_page_by_path( $tag->slug, OBJECT, DogBreeds::TYPE );
        if ( $breed && 'publish' === $breed->post_status && ! $breed->post_password ) { return (string) get_permalink( $breed ); }
    }
    return (string) get_tag_link( $tag->term_id );
}
