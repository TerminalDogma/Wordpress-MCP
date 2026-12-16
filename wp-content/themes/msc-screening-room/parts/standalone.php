<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<header class="container">
    <p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php bloginfo( 'name' ); ?></a></p>
    <?php get_search_form(); ?>
</header>
<main class="container" id="content">
    <?php if ( is_search() ) : ?>
        <h1><?php printf( esc_html__( 'Search results for %s', 'msc-screening-room' ), esc_html( get_search_query( false ) ) ); ?></h1>
    <?php elseif ( is_archive() ) : ?>
        <?php the_archive_title( '<h1>', '</h1>' ); ?>
    <?php endif; ?>

    <?php if ( have_posts() ) : ?>
        <?php while ( have_posts() ) : the_post(); ?>
            <article <?php post_class(); ?>>
                <?php if ( is_singular() ) : ?>
                    <?php the_title( '<h1>', '</h1>' ); ?>
                    <?php the_content(); ?>
                    <?php wp_link_pages(); ?>
                <?php else : ?>
                    <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
                    <?php the_excerpt(); ?>
                <?php endif; ?>
            </article>
        <?php endwhile; ?>
        <?php the_posts_pagination(); ?>
    <?php else : ?>
        <p><?php esc_html_e( 'No matching content found.', 'msc-screening-room' ); ?></p>
    <?php endif; ?>
</main>
<?php wp_footer(); ?>
</body>
</html>
