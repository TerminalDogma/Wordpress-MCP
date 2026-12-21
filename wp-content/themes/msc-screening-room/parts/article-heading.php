<?php
$entry = get_post();
$section = \MSC\TestSiteSections::primary( $entry );
$trail = array();
if ( $section ) {
    foreach ( array_reverse( get_ancestors( $section->term_id, 'category', 'taxonomy' ) ) as $id ) {
        $parent = get_category( $id );
        if ( $parent instanceof WP_Term ) { $trail[] = $parent; }
    }
    $trail[] = $section;
}
$dogtime = msc_dogtime_site();
$separator = 'b' === \MSC\TestSitePermalinks::site() ? '/' : '»';
$byline = $args['byline'] ?? '';
?>
<header class="article-heading<?php if ( $dogtime ) { ?> dogtime-article-heading<?php } ?>">
    <?php if ( $section ) : ?>
        <p class="eyebrow"><a href="<?php echo esc_url( get_category_link( $section ) ); ?>"><?php echo esc_html( $section->name ); ?></a></p>
    <?php endif; ?>
    <nav class="<?php echo $dogtime ? 'dogtime-breadcrumbs' : 'breadcrumbs'; ?>" aria-label="Breadcrumb">
        <a href="<?php echo esc_url( home_url( '/' ) ); ?>">Home</a>
        <?php foreach ( $trail as $term ) : ?>
            <span aria-hidden="true"><?php echo esc_html( $separator ); ?></span>
            <a href="<?php echo esc_url( get_category_link( $term ) ); ?>"><?php echo esc_html( $term->name ); ?></a>
        <?php endforeach; ?>
        <span aria-hidden="true"><?php echo esc_html( $separator ); ?></span>
        <span aria-current="page"><?php echo esc_html( get_the_title() ); ?></span>
    </nav>
    <h1 class="wp-block-post-title"><?php the_title(); ?></h1>
    <p class="article-byline">
        <time datetime="<?php echo esc_attr( get_the_date( DATE_W3C ) ); ?>"><?php echo esc_html( get_the_date( 'F j, Y' ) ); ?></time>
        <?php if ( $byline ) : ?>
            By <?php echo esc_html( $byline ); ?>
        <?php else : ?>
            By <a rel="author" href="<?php echo esc_url( get_author_posts_url( $entry->post_author ) ); ?>"><?php the_author(); ?></a>
        <?php endif; ?>
        <?php if ( ! empty( $args['sample_news'] ) ) : ?> · Fictional sample story<?php endif; ?>
    </p>
</header>
