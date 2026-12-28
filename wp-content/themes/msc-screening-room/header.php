<?php
if ( msc_dogtime_site() ) { get_template_part( 'parts/dogtime/header' ); return; }
$identity = msc_screen_identity();
$key = msc_network_homepage_identity() ?: 'a';
msc_network_masthead_styles();
?>
<!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class(); ?> data-identity="<?php echo esc_attr( $key ); ?>"><?php wp_body_open(); ?><a class="skip-link" href="#main">Skip to content</a>
<header class="csd-masthead">
<div class="site-ribbon">
	<div class="container">
		<span><?php echo esc_html( $identity['label'] ); ?> <span class="ribbon-note">· Presentation demo</span></span>
		<span class="masthead-tagline"><?php echo esc_html( $identity['tagline'] ); ?></span>
		<details class="network-switcher">
            <summary>Network sites</summary>
            <nav aria-label="Network sites"><?php msc_network_switcher(); ?></nav>
        </details>
	</div>
</div>
<?php get_template_part( 'parts/network-masthead', null, array(
	'identity' => $key,
	'nav' => msc_network_main_links(),
	'catalog' => msc_network_masthead_catalog( $key ),
) ); ?>
</header>
<?php if ( ! \MSC\Publications::has( $key ) ) : ?>
<div class="catalog-navigation"><nav class="container" aria-label="Catalog navigation"><span>Catalog</span><?php foreach ( array( 'msc_movie' => 'Movies', 'msc_show' => 'TV Shows', 'msc_person' => 'People', 'msc_franchise' => 'Franchises', 'msc_timeline' => 'Timelines', 'msc_game' => 'Video Games', 'msc_comic' => 'Comic Books', 'msc_comic_arc' => 'Story Arcs' ) as $type => $label ) { if ( \MSC\Schema::enabled( $type ) && ( $url = get_post_type_archive_link( $type ) ) ) { echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>'; } } ?><?php if ( \MSC\Reviews::enabled() ) { ?><a href="<?php echo esc_url( get_post_type_archive_link( 'msc_review' ) ); ?>">Reviews</a><?php } ?><a class="upcoming-nav-link" href="<?php echo esc_url( \MSC\UpcomingReleases::hub_url() ); ?>">Upcoming Releases</a>
<?php get_template_part( 'parts/header-search' ); ?>
</nav></div>
<?php endif; ?>
<?php do_action( 'msc_screening_room_after_header' ); ?><main id="main" class="container">
<?php if ( empty( $args[ 'section_layout' ] ) && \MSC\AdPlacements::has_sidebar() ) { ?><div class="cs-news-layout"><div class="cs-news-body"><?php } ?>
