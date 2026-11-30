<?php
get_header();
$heading = is_search() ? 'Search Results' : ( single_cat_title( '', false ) ?: ( single_tag_title( '', false ) ?: wp_strip_all_tags( get_the_archive_title() ) ) );
?>
<div class="alignwide is-style-spacing-huge">
    <h1 class="wp-block-heading"><?php echo esc_html( $heading ); ?></h1>
    <?php if ( is_search() ) : ?><p>Results for “<?php echo get_search_query(); ?>”</p><?php endif; ?>
    <?php if ( have_posts() ) : ?>
        <div class="wp-block-xwp-curated-content is-layout-3-columns">
            <div class="wp-block-xwp-curated-content__cards">
                <?php while ( have_posts() ) : the_post();
                    if ( \MSC\DogBreeds::TYPE === get_post_type() ) { msc_dogtime_breed_card( get_post() ); }
                    else { msc_dogtime_story( get_post(), true, true ); }
                endwhile; ?>
            </div>
        </div>
        <?php the_posts_pagination(); ?>
    <?php else : ?>
        <p>No matching results.</p>
    <?php endif; ?>
</div>
<?php get_footer(); ?>
