<?php
get_header();
while ( have_posts() ) :
    the_post();
    $entry = get_post();
    $category = get_the_category()[0] ?? null;
    $tags = get_the_tags();
    $kind = get_post_meta( $entry->ID, '_dogtime_article_kind', true );
    $sources = get_post_meta( $entry->ID, '_dogtime_guide_sources', true );
    foreach ( (array) $sources as $label => $url ) {
        if ( ! $url ) { continue; }
        \MSC\Attribution::collect_html( 'Further reading', '<div><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></div>' );
    }
    ?>
    <article class="dogtime-article is-style-spacing-huge">
        <nav class="dogtime-breadcrumbs" aria-label="Breadcrumb"><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a><?php if ( $category ) : ?><span aria-hidden="true">/</span><a href="<?php echo esc_url( get_category_link( $category ) ); ?>"><?php echo esc_html( $category->name ); ?></a><?php endif; ?></nav>
        <header class="dogtime-article-heading">
            <h1 class="wp-block-post-title"><?php the_title(); ?></h1>
            <p><?php echo esc_html( get_the_date() ); ?><?php if ( 'sample-news' === $kind ) : ?> · Fictional sample story<?php endif; ?></p>
        </header>
        <?php if ( ! post_password_required() && ( $photo = msc_dogtime_photo( $entry, 'large', true ) ) ) : ?>
            <figure class="wp-block-post-featured-image"><?php echo $photo; ?><?php if ( $kind ) : ?><figcaption>Breed photo</figcaption><?php endif; ?></figure>
        <?php endif; ?>
        <div class="entry-content wp-block-post-content">
            <?php the_content(); ?>
            <?php if ( ! post_password_required() && $tags ) : ?>
                <nav class="dogtime-breed-tags" aria-label="Tagged dog breeds">
                    <strong>Dog breeds in this article</strong>
                    <?php foreach ( $tags as $tag ) : ?><a href="<?php echo esc_url( msc_dogtime_breed_link( $tag ) ); ?>"><?php echo esc_html( $tag->name ); ?></a><?php endforeach; ?>
                </nav>
            <?php endif; ?>
        </div>
    </article>
<?php endwhile; get_footer(); ?>
