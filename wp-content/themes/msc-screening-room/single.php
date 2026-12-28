<?php if ( msc_dogtime_site() ) { get_template_part( 'parts/dogtime/article' ); return; } ?>
<?php
get_header();
while ( have_posts() ) :
    the_post();
    $entry = get_post();
    $section = \MSC\TestSiteSections::primary( $entry );
    $headline_label = \MSC\ArticleTypes::headline_label( $entry, $section );
    if ( has_shortcode( $entry->post_content, \MSC\UpcomingReleases::SHORTCODE ) ) {
        ?><article class="release-guide-page">
            <?php if ( $headline_label ) : ?><p class="eyebrow"><?php echo esc_html( $headline_label ); ?></p><?php endif; ?>
            <h1><?php the_title(); ?></h1>
            <p class="article-byline"><?php echo esc_html( get_the_date() ); ?> · <?php the_author(); ?></p>
            <?php get_template_part( 'parts/article-mentions', null, array( 'post' => $entry ) ); ?>
            <?php the_content(); ?>
            <?php get_template_part( 'parts/article-tags' ); ?>
        </article><?php
        continue;
    }
    $design_sample = get_post_meta( $entry->ID, '_msc_cs_d_sample_slug', true );
    $sample = get_post_meta( $entry->ID, '_msc_network_demo_slug', true ) || get_post_meta( $entry->ID, '_msc_mcu_article', true ) || get_post_meta( $entry->ID, '_msc_movie_preview', true );
    if ( $design_sample ) { require_once __DIR__ . '/inc/comingsoon-preview.php'; }
    ?>
    <article class="news-article">
        <?php get_template_part( 'parts/article-breadcrumbs', null, array( 'section' => $section ) ); ?>
        <?php if ( $section ) : ?>
            <p class="eyebrow"><a href="<?php echo esc_url( get_category_link( $section ) ); ?>"><?php echo esc_html( $headline_label ?? $section->name ); ?></a></p>
        <?php endif; ?>
        <h1><?php the_title(); ?></h1>
        <?php $byline = $design_sample ? msc_cs_preview_meta( $entry, 'byline' ) : get_the_author(); ?>
        <p class="article-byline"><?php echo esc_html( ( $byline ? $byline . ' · ' : '' ) . get_the_date() ); ?></p>
        <?php get_template_part( 'parts/article-mentions', null, array( 'post' => $entry ) ); ?>
        <?php if ( has_post_thumbnail() ) { the_post_thumbnail( 'large', array( 'class' => 'article-art' ) ); } elseif ( $design_sample ) { msc_cs_preview_art( $entry, true ); } elseif ( $sample ) { msc_news_art( $entry, 'article-art' ); } ?>
        <div class="prose"><?php the_content(); ?></div>
        <?php if ( $source = get_post_meta( $entry->ID, '_msc_original_url', true ) ) : ?>
            <?php if ( $ref = msc_names_article_ref( $entry->ID ) ) { get_template_part( 'parts/baby-name-list', null, array( 'ref' => $ref ) ); } ?>
            <a class="text-link original-article" href="<?php echo esc_url( $source ); ?>"><?php echo 'mamaslatinas' === msc_network_homepage_identity() ? 'Artículo original' : 'Original article'; ?> · <?php echo esc_html( get_bloginfo( 'name' ) ); ?> ↗</a>
        <?php elseif ( ! \MSC\Publications::has( msc_network_homepage_identity() ) ) : ?>
        <a class="text-link" href="<?php echo esc_url( \MSC\NetworkSites::calendar_url() ); ?>">View the release calendar →</a>
        <?php endif; ?>
        <?php get_template_part( 'parts/article-tags' ); ?>
    </article>
<?php endwhile; get_footer(); ?>
