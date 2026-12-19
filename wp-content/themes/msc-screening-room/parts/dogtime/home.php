<?php
get_header();
$news = msc_dogtime_stories( 'dog-news', 12 );
$training = msc_dogtime_stories( 'dog-training', 7 );
$essentials = msc_dogtime_stories( 'dog-essentials', 7 );
$archive = get_post_type_archive_link( \MSC\DogBreeds::TYPE );
$breeds = $archive ? get_posts( array(
    'post_type' => \MSC\DogBreeds::TYPE,
    'post_name__in' => array( 'labrador-retriever', 'siberian-husky', 'chihuahua', 'great-dane', 'shiba-inu' ),
    'posts_per_page' => 5,
    'orderby' => 'post_name__in',
    'has_password' => false,
) ) : array();
?>
<h1 class="screen-reader-text">DogTime</h1>
<div class="alignwide"><?php msc_dogtime_collection( 'TOP STORIES', array_slice( $news, 0, 3 ), '3-columns', true, true ); ?></div>
<div class="alignwide"><?php msc_dogtime_collection( 'DOG TRAINING', $training, 'carousel' ); ?></div>
<div class="alignwide"><?php msc_dogtime_collection( 'DOG ESSENTIALS', $essentials, 'carousel' ); ?></div>
<div class="wp-block-columns alignwide is-style-spacing-huge dogtime-columns">
    <div class="wp-block-column dogtime-main-column">
        <?php msc_dogtime_collection( 'BREAKING NEWS', array_slice( $news, 3 ), 'stream', true ); ?>
    </div>
    <?php if ( $breeds || \MSC\AdPlacements::enabled( 'rail_a' ) ) : ?>
        <aside class="wp-block-column dogtime-side-column">
            <?php \MSC\AdPlacements::render( 'rail_a' ); ?>
            <?php if ( $breeds ) : ?>
            <section class="wp-block-xwp-curated-content is-layout-1-column has-title dogtime-collection">
                <h2 class="wp-block-xwp-curated-content__title is-style-heading-underlined h4">TRENDING DOG BREEDS</h2>
                <div class="wp-block-xwp-curated-content__cards"><?php foreach ( $breeds as $breed ) { msc_dogtime_breed_card( $breed ); } ?></div>
            </section>
            <?php endif; ?>
        </aside>
    <?php endif; ?>
</div>
<?php get_footer(); ?>
