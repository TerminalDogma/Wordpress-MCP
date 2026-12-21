<?php
if ( msc_dogtime_site() ) { get_template_part( 'parts/dogtime/header' ); return; }
$identity = msc_screen_identity();
$key = get_option( 'msc_site_identity', 'a' );
$article_header = msc_network_homepage_identity() && is_singular( array(
	'post', 'msc_review', \MSC\AutoListicals::TYPE, \MSC\AffiliateLists::TYPE, \MSC\EditorialCoverage::TYPE,
) );
if ( $article_header ) { msc_network_masthead_styles(); }
?>
<!doctype html><html <?php language_attributes(); ?>><head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?></head>
<body <?php body_class(); ?> data-identity="<?php echo esc_attr( $key ); ?>"><?php wp_body_open(); ?><a class="skip-link" href="#main">Skip to content</a>
<header<?php if ( $article_header ) { echo ' class="csd-masthead"'; } ?>>
<div class="site-ribbon">
	<div class="container">
		<span><?php echo esc_html( $identity['label'] ); ?> <span class="ribbon-note">· Presentation demo</span></span>
		<?php if ( $article_header ) : ?><span class="masthead-tagline"><?php echo esc_html( $identity['tagline'] ); ?></span><?php endif; ?>
		<nav aria-label="Test sites"><?php msc_network_switcher(); ?></nav>
	</div>
</div>
<?php if ( $article_header ) : ?>
	<?php get_template_part( 'parts/network-masthead', null, array(
		'identity' => $key,
		'nav' => msc_network_main_links(),
		'catalog' => msc_network_masthead_catalog( $key ),
	) ); ?>
<?php else : ?>
<div class="network-masthead"><div class="container masthead-top"><a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $identity['name'] . ' home' ); ?>"><img src="<?php echo esc_url( get_template_directory_uri() . '/assets/network/logo-' . $key . '.svg' ); ?>" alt=""></a><span class="masthead-tagline"><?php echo esc_html( $identity['tagline'] ); ?></span><button type="button" class="menu-toggle" aria-expanded="false" aria-controls="network-navigation" hidden>Menu <span aria-hidden="true">☰</span></button></div>
<div id="network-navigation" class="container network-navigation"><nav class="primary-nav" aria-label="Main navigation"><?php if ( \MSC\TopMenu::custom() ) { \MSC\TopMenu::render(); } else { ?>
<?php foreach ( msc_network_main_links() as $label => $url ) { echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>'; } ?>
<?php } ?></nav><?php get_template_part( 'parts/header-search' ); ?></div></div>
<?php
// Initialize the mobile disclosure before the content below it can paint.
wp_print_inline_script_tag( (string) file_get_contents( get_theme_file_path( 'assets/network.js' ) ) );
?>
<?php endif; ?>
</header>
<div class="catalog-navigation"><nav class="container" aria-label="Catalog navigation"><span>Catalog</span><?php foreach ( array( 'msc_movie' => 'Movies', 'msc_show' => 'TV Shows', 'msc_person' => 'People', 'msc_franchise' => 'Franchises', 'msc_timeline' => 'Timelines', 'msc_game' => 'Video Games', 'msc_comic' => 'Comic Books', 'msc_comic_arc' => 'Story Arcs' ) as $type => $label ) { if ( \MSC\Schema::enabled( $type ) && ( $url = get_post_type_archive_link( $type ) ) ) { echo '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>'; } } ?><?php if ( \MSC\Reviews::enabled() ) { ?><a href="<?php echo esc_url( get_post_type_archive_link( 'msc_review' ) ); ?>">Reviews</a><?php } ?><a class="upcoming-nav-link" href="<?php echo esc_url( \MSC\UpcomingReleases::hub_url() ); ?>">Upcoming Releases</a>
<?php if ( $article_header ) : ?>
	<?php get_template_part( 'parts/header-search' ); ?>
<?php else : ?>
	<a class="calendar-nav-link" href="<?php echo esc_url( \MSC\NetworkSites::calendar_url() ); ?>">Release Calendar <span aria-hidden="true">↗</span></a>
<?php endif; ?>
</nav></div>
<?php do_action( 'msc_screening_room_after_header' ); ?><main id="main" class="container">
<?php if ( \MSC\AdPlacements::has_sidebar() ) { ?><div class="cs-news-layout"><div class="cs-news-body"><?php } ?>
