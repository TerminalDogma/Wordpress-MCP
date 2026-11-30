<?php
get_header();
$heading = is_search() ? 'Search Results' : ( single_cat_title( '', false ) ?: ( single_tag_title( '', false ) ?: wp_strip_all_tags( get_the_archive_title() ) ) );
?>
<header class="dog-page-heading">
    <h1><?php echo esc_html( $heading ); ?></h1>
    <?php if ( is_search() ) : ?><p>Results for “<?php echo get_search_query(); ?>”</p>
    <?php elseif ( is_category( 'dog-news' ) ) : ?><p>Sample stories about dogs, adoption, training and life with pets.</p>
    <?php elseif ( is_category( 'health-guides' ) ) : ?><p>Signs to watch for, when to call your vet, and questions to bring to an appointment.</p>
    <?php endif; ?>
</header>
<?php if ( have_posts() ) : ?>
    <div class="dog-listing-grid">
        <?php while ( have_posts() ) : the_post();
            if ( \MSC\DogBreeds::TYPE === get_post_type() ) { msc_dogtime_breed_card( get_post() ); }
            else { msc_dogtime_story( get_post() ); }
        endwhile; ?>
    </div>
    <?php the_posts_pagination(); ?>
<?php else : ?>
    <p class="dog-empty">No matching results.</p>
<?php endif; ?>
<?php get_footer(); ?>
