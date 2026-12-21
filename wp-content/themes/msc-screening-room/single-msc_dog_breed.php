<?php
use MSC\Attribution;
use MSC\DogBreeds;

get_header();
the_post();
$breed = get_post();
if ( post_password_required() ) {
    ?><article class="alignwide"><h1><?php the_title(); ?></h1><?php the_content(); ?></article><?php
    get_footer();
    return;
}

$data = msc_screen_record()['data'] ?? array();
$editorial = 'editorial' === ( $data['breed_format'] ?? '' );
$sections = $data['breed_headings'] ?? DogBreeds::SECTIONS;
$tag = get_term_by( 'slug', sanitize_title( get_the_title() ), 'post_tag' ) ?: get_term_by( 'slug', $breed->post_name, 'post_tag' );
$news = $tag ? msc_dogtime_stories( 'dog-news', 4, array( 'tag_id' => $tag->term_id ) ) : array();
$guides = $tag ? msc_dogtime_stories( 'health-guides', 4, array( 'tag_id' => $tag->term_id ) ) : array();
$trending = msc_dogtime_stories( 'dog-news', 4 );

$reference = $data['breed_reference'] ?? '';
if ( preg_match( '~^https?://~i', $reference ) ) {
    Attribution::collect_html( 'Breed profile', '<div><a href="' . esc_url( $reference ) . '">DogTime</a></div>' );
}
?>
<div class="wp-block-columns alignwide is-style-spacing-huge dogtime-columns">
    <article class="wp-block-column left-panel dogtime-main-column">
        <?php if ( $photo = msc_dogtime_photo( $breed, 'large', true ) ) : ?>
            <figure class="wp-block-post-featured-image"><?php echo $photo; ?></figure>
            <?php
            $thumbnail = get_post_thumbnail_id( $breed );
            $caption = $thumbnail ? wp_get_attachment_caption( $thumbnail ) : ( get_post_meta( $breed->ID, '_dogtime_linked_photo', true )['credit'] ?? '' );
            if ( $caption ) : ?><small class="dogtime-photo-credit"><?php echo esc_html( $caption ); ?></small><?php endif; ?>
        <?php endif; ?>
        <h1 class="wp-block-post-title"><?php the_title(); ?></h1>
        <div class="entry-content wp-block-post-content is-layout-flow wp-block-post-content-is-layout-flow">
            <?php the_content(); ?>
            <?php if ( $editorial ) : ?>
                <div class="wp-block-buttons is-layout-flex"><div class="wp-block-button"><a class="wp-block-button__link" href="<?php echo esc_url( get_post_type_archive_link( DogBreeds::TYPE ) ); ?>">Dog Breeds A-Z</a></div></div>
            <?php endif; ?>
            <?php msc_dogtime_collection( '', array_slice( array_merge( $news, $guides ), 0, $editorial ? 2 : 4 ), '2-columns' ); ?>
            <?php if ( ! empty( $data['quick_facts'] ) ) : ?>
                <h2 class="wp-block-heading"><?php echo esc_html( ( $data['quick_facts_heading'] ?? '' ) ?: 'Quick Facts' ); ?></h2>
                <?php echo wp_kses_post( wpautop( $data['quick_facts'] ) ); ?>
            <?php endif; ?>
            <?php if ( ! empty( $data['breed_before_ratings'] ) ) { echo wp_kses_post( wpautop( $data['breed_before_ratings'] ) ); } ?>
            <?php if ( ! $editorial ) { get_template_part( 'parts/dogtime/ratings', null, compact( 'data' ) ); } ?>
            <?php if ( $editorial ) : ?>
                <?php foreach ( $sections as $key => $title ) : if ( empty( $data[ $key ] ) ) { continue; } ?>
                    <section>
                        <h2 class="wp-block-heading" id="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $title ); ?></h2>
                        <?php echo wp_kses_post( wpautop( $data[ $key ] ) ); ?>
                    </section>
                <?php endforeach; ?>
            <?php else : ?>
                <div class="xe-breed-card">
                    <?php foreach ( $sections as $key => $title ) : if ( empty( $data[ $key ] ) ) { continue; } ?>
                        <section class="xe-breed-card__description-field<?php echo 'highlights' === $key ? ' special' : ''; ?>">
                            <h3 class="xe-breed-card__description-field-title" id="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $title ); ?></h3>
                            <div class="xe-breed-card__description-field-content"><?php echo wp_kses_post( wpautop( $data[ $key ] ) ); ?></div>
                        </section>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php msc_dogtime_collection( 'More Info For You', array_slice( array_merge( $guides, $news ), 0, 4 ), '2-columns' ); ?>
        </div>
    </article>
    <aside class="wp-block-column right-panel dogtime-side-column">
        <?php if ( $facts = msc_dogtime_breed_facts( $data ) ) : ?>
            <h2 class="wp-block-heading is-style-heading-underlined h3">Statistics</h2>
            <dl class="xe-breed-statistics">
                <?php foreach ( $facts as $label => $value ) : ?>
                    <dt class="breed-statistics-title"><?php echo esc_html( $label ); ?></dt>
                    <dd class="breed-statistics-description">
                        <?php if ( 'Dog Breed Group' === $label && ! empty( $data['breed_group'] ) ) : ?>
                            <a href="<?php echo esc_url( add_query_arg( 'breed_group', $data['breed_group'], get_post_type_archive_link( DogBreeds::TYPE ) ) . '#breed-filters' ); ?>"><?php echo esc_html( $value ); ?></a>
                        <?php else : ?><?php echo esc_html( $value ); ?><?php endif; ?>
                    </dd>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
        <?php msc_dogtime_collection( 'Trending', $trending, '1-column' ); ?>
    </aside>
</div>
<?php get_footer(); ?>
