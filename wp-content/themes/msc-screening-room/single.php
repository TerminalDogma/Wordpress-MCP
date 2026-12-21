<?php if ( msc_dogtime_site() ) { get_template_part( 'parts/dogtime/article' ); return; } ?>
<?php
get_header();
while ( have_posts() ) :
    the_post();
    $entry = get_post();
    if ( has_shortcode( $entry->post_content, \MSC\UpcomingReleases::SHORTCODE ) ) {
        ?><article class="release-guide-page">
            <?php get_template_part( 'parts/article-heading' ); ?>
            <?php get_template_part( 'parts/article-mentions', null, array( 'post' => $entry ) ); ?>
            <?php the_content(); ?>
        </article><?php
        continue;
    }
    $design_sample = get_post_meta( $entry->ID, '_msc_cs_d_sample_slug', true );
    $sample = get_post_meta( $entry->ID, '_msc_network_demo_slug', true ) || get_post_meta( $entry->ID, '_msc_mcu_article', true ) || get_post_meta( $entry->ID, '_msc_movie_preview', true );
    if ( $design_sample ) { require_once __DIR__ . '/inc/comingsoon-preview.php'; }
    ?>
    <article class="news-article">
        <?php if ( has_post_thumbnail() ) : ?>
            <?php the_post_thumbnail( 'large', array( 'class' => 'article-art' ) ); ?>
            <?php if ( $caption = get_the_post_thumbnail_caption() ) : ?><p class="article-credit"><?php echo wp_kses_post( $caption ); ?></p><?php endif; ?>
        <?php elseif ( $design_sample ) : ?>
            <?php msc_cs_preview_art( $entry, true ); ?>
        <?php elseif ( $sample ) : ?>
            <?php msc_news_art( $entry, 'article-art' ); ?>
        <?php endif; ?>
        <?php get_template_part( 'parts/article-heading', null, array( 'byline' => $design_sample ? msc_cs_preview_meta( $entry, 'byline' ) : '' ) ); ?>
        <?php get_template_part( 'parts/article-mentions', null, array( 'post' => $entry ) ); ?>
        <div class="prose"><?php the_content(); ?></div>
        <a class="text-link" href="<?php echo esc_url( \MSC\NetworkSites::calendar_url() ); ?>">View the release calendar →</a>
    </article>
<?php endwhile; get_footer(); ?>
