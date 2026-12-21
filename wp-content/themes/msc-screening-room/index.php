<?php if ( msc_dogtime_site() ) { get_template_part( 'parts/dogtime/listing' ); return; } ?>
<?php get_header(); ?>
<?php if ( is_home() && ! is_paged() ) : ?>
<section class="landing-intro"><p class="eyebrow">WORDPRESS MULTISITE / <?php echo esc_html( msc_screen_identity()['label'] ); ?></p><h1><?php echo esc_html( msc_screen_identity()['tagline'] ); ?></h1><p>Movies, TV Shows, Episodes and People use shared records across Sites A, B and C. Each site can override individual fields.</p><a class="text-link" href="<?php echo esc_url( get_post_type_archive_link( 'msc_movie' ) ?: home_url( '/' ) ); ?>">View Movies <span aria-hidden="true"><span class="arrow" aria-hidden="true"></span></span></a><span class="intro-orbit" aria-hidden="true"></span></section>
<?php foreach ( array( 'msc_movie' => array( '01', 'Movies' ), 'msc_show' => array( '02', 'TV Shows' ), 'msc_episode' => array( '03', 'Episodes' ), 'msc_person' => array( '04', 'People' ) ) as $type => $section ) : if ( ! post_type_exists( $type ) ) { continue; } ?>
<section class="collection"><div class="section-heading"><h2><span><?php echo esc_html( $section[0] ); ?></span><?php echo esc_html( $section[1] ); ?></h2><a class="text-link" href="<?php echo esc_url( get_post_type_archive_link( $type ) ); ?>">View all <span class="arrow" aria-hidden="true"></span></a></div><?php msc_screen_grid( $type, 4 ); ?></section>
<?php endforeach; ?>
<?php else : ?>
<?php if ( is_category() || is_tax( 'article_type' ) ) : ?>
<section class="archive-heading">
    <h1><?php echo esc_html( single_term_title( '', false ) ); ?></h1>
    <?php if ( is_category() && ( $sections = \MSC\TestSiteSections::related_hubs( get_queried_object() ) ) ) : ?>
        <nav class="article-sections" aria-label="Related sections">
            <?php foreach ( $sections as $label => $section ) : ?>
                <a href="<?php echo esc_url( get_category_link( $section ) ); ?>"<?php if ( get_queried_object_id() === (int) $section->term_id ) { ?> aria-current="page"<?php } ?>><?php echo esc_html( $label ); ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
</section>
<?php else : ?>
<section class="archive-heading"><p class="eyebrow">CONTENT CATALOG</p><h1><?php echo is_search() ? 'Search results' : esc_html( wp_strip_all_tags( get_the_archive_title() ?: 'Content catalog' ) ); ?></h1><?php if ( is_search() ) { echo '<p>Results for “' . esc_html( get_search_query() ) . '”</p>'; } ?></section>
<?php endif; ?>
<div class="catalog-grid archive-grid"><?php while ( have_posts() ) : the_post(); $r = msc_screen_record(); if ( $r ) { \MSC\Presentation::card( $r ); } elseif ( ! isset( \MSC\Schema::all()[ get_post_type() ] ) ) { ?><article class="catalog-card"><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><?php the_excerpt(); ?></article><?php } endwhile; if ( ! have_posts() && ! $wp_query->post_count ) { echo '<p class="empty-state">No matching content found.</p>'; } ?></div><div class="pagination"><?php the_posts_pagination(); ?></div>
<?php endif; get_footer(); ?>
