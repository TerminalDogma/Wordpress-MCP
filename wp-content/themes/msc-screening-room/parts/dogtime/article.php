<?php
get_header();
while ( have_posts() ) :
    the_post();
    $entry = get_post();
    $section = \MSC\TestSiteSections::primary( $entry );
    $headline_label = \MSC\ArticleTypes::headline_label( $entry, $section );
    $kind = get_post_meta( $entry->ID, '_dogtime_article_kind', true );
    $sources = get_post_meta( $entry->ID, '_dogtime_guide_sources', true );
    foreach ( (array) $sources as $label => $url ) {
        if ( ! $url ) { continue; }
        \MSC\Attribution::collect_html( 'Further reading', '<div><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></div>' );
    }
    ?>
    <article class="dogtime-article is-style-spacing-huge">
        <?php get_template_part( 'parts/article-breadcrumbs', null, array( 'section' => $section ) ); ?>
        <header class="dogtime-article-heading">
            <?php if ( $headline_label ) : ?><p class="eyebrow"><?php echo esc_html( $headline_label ); ?></p><?php endif; ?>
            <h1 class="wp-block-post-title"><?php the_title(); ?></h1>
            <p><?php echo esc_html( get_the_date() ); ?><?php if ( 'sample-news' === $kind ) : ?> · Fictional sample story<?php endif; ?></p>
        </header>
        <?php if ( ! post_password_required() && ( $photo = msc_dogtime_photo( $entry, 'large', true ) ) ) : ?>
            <figure class="wp-block-post-featured-image"><?php echo $photo; ?><?php if ( $kind ) : ?><figcaption>Breed photo</figcaption><?php endif; ?></figure>
        <?php endif; ?>
        <div class="entry-content wp-block-post-content">
            <?php the_content(); ?>
            <?php get_template_part( 'parts/article-tags' ); ?>
        </div>
    </article>
<?php endwhile; get_footer(); ?>
