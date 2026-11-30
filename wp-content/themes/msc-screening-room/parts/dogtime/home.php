<?php
get_header();
$news = msc_dogtime_stories( 'dog-news', 5 );
$guides = msc_dogtime_stories( 'health-guides', 4 );
$breed_url = get_post_type_archive_link( \MSC\DogBreeds::TYPE );
$breeds = $breed_url ? get_posts( array(
    'post_type' => \MSC\DogBreeds::TYPE,
    'post_name__in' => array( 'shiba-inu', 'great-dane', 'chihuahua', 'siberian-husky' ),
    'posts_per_page' => 4,
    'orderby' => 'post_name__in',
    'has_password' => false,
) ) : array();
if ( $breed_url && ! $breeds ) {
    $breeds = get_posts( array( 'post_type' => \MSC\DogBreeds::TYPE, 'posts_per_page' => 4, 'has_password' => false ) );
}
?>
<h1 class="screen-reader-text">DogTime</h1>
<?php if ( $news ) : ?>
    <section class="dog-home-lead" aria-labelledby="dog-latest-news">
        <div class="dog-section-head"><h2 id="dog-latest-news">Dog News</h2><a href="<?php echo esc_url( msc_news_category_url( 'Dog News' ) ); ?>">All news <span aria-hidden="true">↗</span></a></div>
        <div class="dog-lead-grid">
            <?php msc_dogtime_story( $news[0], true, true ); ?>
            <?php if ( count( $news ) > 1 ) : ?>
                <div class="dog-headlines"><?php foreach ( array_slice( $news, 1 ) as $article ) { msc_dogtime_story( $article ); } ?></div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
<?php if ( $breed_url ) : ?>
    <section class="dog-home-breeds" aria-labelledby="dog-discover-breeds">
        <div class="dog-section-head"><h2 id="dog-discover-breeds">Explore Dog Breeds</h2><a href="<?php echo esc_url( $breed_url ); ?>">Browse all breeds <span aria-hidden="true">↗</span></a></div>
        <form class="dog-breed-search" action="<?php echo esc_url( $breed_url ); ?>" method="get">
            <label for="dog-home-breed">Find a breed</label>
            <input type="search" name="breed_q" id="dog-home-breed" placeholder="e.g. Labrador Retriever">
            <button type="submit">Find breeds</button>
        </form>
        <?php if ( $breeds ) : ?><div class="dog-breed-grid"><?php foreach ( $breeds as $breed ) { msc_dogtime_breed_card( $breed ); } ?></div><?php endif; ?>
    </section>
<?php endif; ?>
<?php if ( $guides ) : ?>
    <section class="dog-home-guides" aria-labelledby="dog-health-guides">
        <div class="dog-section-head"><h2 id="dog-health-guides">Health Guides</h2><a href="<?php echo esc_url( msc_news_category_url( 'Health Guides' ) ); ?>">All guides <span aria-hidden="true">↗</span></a></div>
        <div class="dog-guide-grid"><?php foreach ( $guides as $guide ) { msc_dogtime_story( $guide ); } ?></div>
    </section>
<?php endif; ?>
<?php get_footer(); ?>
