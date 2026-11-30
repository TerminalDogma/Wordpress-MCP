<?php
$nav = array(
    'Dog Breeds' => get_post_type_archive_link( \MSC\DogBreeds::TYPE ),
    'Dog News' => msc_news_category_url( 'Dog News' ),
    'Health Guides' => msc_news_category_url( 'Health Guides' ),
);
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class( 'dogtime-site' ); ?> data-identity="e">
<?php wp_body_open(); ?>
<a class="skip-link" href="#main">Skip to content</a>
<header class="dog-masthead">
    <div class="dog-network"><div class="dog-shell"><span>Site E · Network demo</span><nav aria-label="Network sites"><?php msc_network_switcher(); ?></nav></div></div>
    <div class="dog-masthead-row dog-shell">
        <a class="dog-wordmark" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="DogTime home">Dog<span>Time</span></a>
        <nav class="dog-primary-nav" aria-label="Main navigation">
            <?php foreach ( array_filter( $nav ) as $label => $url ) : ?>
                <a href="<?php echo esc_url( $url ); ?>"<?php if ( ( 'Dog Breeds' === $label && ( is_post_type_archive( \MSC\DogBreeds::TYPE ) || is_singular( \MSC\DogBreeds::TYPE ) ) ) || is_category( sanitize_title( $label ) ) ) { echo ' aria-current="true"'; } ?>><?php echo esc_html( $label ); ?></a>
            <?php endforeach; ?>
        </nav>
        <form class="dog-search" role="search" action="<?php echo esc_url( home_url( '/' ) ); ?>" method="get">
            <label class="screen-reader-text" for="dog-site-search">Search DogTime</label>
            <input type="search" id="dog-site-search" name="s" placeholder="Search" value="<?php echo get_search_query(); ?>" required>
            <button type="submit">Search</button>
        </form>
    </div>
</header>
<?php do_action( 'msc_screening_room_after_header' ); ?>
<main id="main" class="dog-shell dog-main">
