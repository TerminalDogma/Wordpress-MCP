<?php
$breed_url = get_post_type_archive_link( \MSC\DogBreeds::TYPE ) ?: 'https://dogtime.com/dog-breeds';
$training_url = add_query_arg( 's', 'training', home_url( '/' ) );
$health_url = msc_news_category_url( 'Health Guides' );
$nav = array(
    'Breeds & Groups' => array( $breed_url, array(
        'Breed Groups' => $breed_url . '#breed-filters',
        'Breed Characteristics' => 'https://dogtime.com/dog-breeds/characteristics/',
        'Reference' => 'https://dogtime.com/reference',
        'Puppies!' => 'https://dogtime.com/puppies',
    ) ),
    'Dog Training' => array( $training_url, array(
        'Behavior' => 'https://dogtime.com/dog-health/dog-behavior',
        'Pet Safety' => 'https://dogtime.com/how-to/pet-safety',
    ) ),
    'Health & Nutrition' => array( $health_url, array(
        'Grooming' => 'https://dogtime.com/tag/dog-grooming',
        'Dental Care' => 'https://dogtime.com/dog-health/dog-dental-care',
        'Food & Nutrition' => 'https://dogtime.com/dog-health/dog-food-dog-nutrition',
        'Dog Medical Conditions' => $health_url,
        'Canine Cancer' => 'https://dogtime.com/dog-health/canine-cancer',
        'Dog Medications' => 'https://dogtime.com/tag/medication',
        'Flea & Tick' => 'https://dogtime.com/flea-control',
        'Ages & Dog Stages' => 'https://dogtime.com/dog-health/dog-ages-and-dog-stages',
        'Spay & Neuter' => 'https://dogtime.com/dog-health/spay-neuter',
    ) ),
    'Lifestyle' => array( msc_news_category_url( 'Dog News' ), array(
        'Activities' => 'https://dogtime.com/lifestyle/dog-activities',
        'Dog Names' => 'https://dogtime.com/dog-names',
        'Travel' => 'https://dogtime.com/reference/dog-travel',
        'Parties' => 'https://dogtime.com/dog-parties',
    ) ),
);
$social = array(
    'Pinterest' => 'https://www.pinterest.com/dogtime/',
    'Instagram' => 'https://www.instagram.com/dogtime_com/',
    'Facebook' => 'https://www.facebook.com/dogtime',
    'Twitter' => 'https://twitter.com/dogtime_com/',
);
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head><meta charset="<?php bloginfo( 'charset' ); ?>"><meta name="viewport" content="width=device-width, initial-scale=1"><?php wp_head(); ?>
    <noscript><style>
            :is([data-dogtime-menu], [data-dogtime-search], [data-dogtime-close]) { display: none; }
            #dogtime-search-form { display: flex; position: static; grid-area: auto / 1 / auto / -1; transform: none; width: 100%; }
            @media (max-width: 1249px) {
                .xe-site-header__nav { grid-area: auto / 1 / auto / -1; justify-self: stretch; }
                #xe-header-main-nav { position: static; flex-flow: row wrap; width: 100%; height: auto; padding: 0;
                    visibility: visible; opacity: 1; overflow: visible; border: 0; box-shadow: none; }
                #xe-header-main-nav > .menu-item { width: auto; }
            }
        </style></noscript>
</head>
<body <?php body_class( 'dogtime-site' ); ?> data-identity="e">
<?php wp_body_open(); ?>
<div id="page" class="site">
    <a class="skip-link screen-reader-text" href="#primary">Skip to content</a>
    <div class="xe-site-header-wrapper xe-site-header-wrapper--inverted-colors xe-site-header-wrapper--background-quinar xe-site-header-wrapper--highlight-primary xe-site-header-wrapper--social-foreground">
        <header id="masthead" class="xe-block-container">
            <div class="wp-block-group alignwide xe-header-social">
                <nav class="xe-header-social-nav" aria-label="Social menu">
                    <ul class="xe-header-social-nav__menu">
                        <?php foreach ( $social as $label => $url ) : ?><li class="menu-item"><a href="<?php echo esc_url( $url ); ?>"><?php msc_dogtime_icon( 'svg-social-icon-' . strtolower( $label ), 'xe-header-social-nav__icon' ); ?><span class="screen-reader-text"><?php echo esc_html( $label ); ?></span></a></li><?php endforeach; ?>
                    </ul>
                </nav>
            </div>
            <div class="wp-block-group alignwide xe-site-header">
                <a class="xe-site-header__branding xe-site-header__branding--dogtime" href="<?php echo esc_url( home_url( '/' ) ); ?>">
                    <img class="xe-site-header__logo xe-site-header__logo--dogtime" src="<?php echo esc_url( msc_dogtime_logo() ); ?>" alt="DogTime" width="564" height="108">
                </a>
                <nav class="xe-site-header__nav" aria-label="Main navigation">
                    <div class="xe-header-main-nav">
                        <button type="button" class="xe-header-main-nav__toggle" aria-label="Menu" aria-controls="xe-header-main-nav" aria-expanded="false" data-dogtime-menu><span class="xe-header-main-nav__toggle-label">Menu</span><span class="xe-hamburger" aria-hidden="true"><span></span><span></span><span></span></span></button>
                        <ul id="xe-header-main-nav" class="xe-header-main-nav__menu xe-header-main-nav__menu--inverted-colors">
                            <?php foreach ( $nav as $label => list( $url, $links ) ) : ?>
                                <li class="menu-item menu-item-has-children">
                                    <?php $submenu = wp_unique_id( 'dogtime-submenu-' ); ?>
                                    <button type="button" class="sub-menu-toggle" aria-controls="<?php echo esc_attr( $submenu ); ?>" aria-expanded="false" data-dogtime-menu><span class="xe-expander" aria-hidden="true"></span><span class="screen-reader-text"><?php echo esc_html( $label . ' menu' ); ?></span></button>
                                    <a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
                                    <ul class="sub-menu" id="<?php echo esc_attr( $submenu ); ?>">
                                        <?php foreach ( $links as $sub_label => $sub_url ) : ?><li class="menu-item"><a href="<?php echo esc_url( $sub_url ); ?>"><?php echo esc_html( $sub_label ); ?></a></li><?php endforeach; ?>
                                    </ul>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </nav>
                <div class="xe-site-header__search-form" id="dogtime-search-form">
                    <form action="<?php echo esc_url( home_url( '/' ) ); ?>" role="search" method="get">
                        <div class="xe-site-header__search-form--input-wrapper">
                            <?php msc_dogtime_icon( 'dogtime-search', 'xe-site-header__search-form--icon' ); ?>
                            <input class="xe-site-header__search-form--input" type="search" aria-label="Search DogTime" placeholder="Type here to search..." name="s" value="<?php echo get_search_query(); ?>" required>
                        </div>
                        <div class="xe-site-header__search-form--submit wp-block-button"><button class="wp-block-button__link" type="submit">Search</button></div>
                    </form>
                    <button type="button" class="xe-site-header__search-button xe-site-header__search-form--button close" aria-label="Close search" data-dogtime-close><span class="xe-site-header__search-button-close-icon"><span class="xe-site-header__search-button-close-icon-bar"></span><span class="xe-site-header__search-button-close-icon-bar"></span></span><span class="xe-site-header__search-label xe-site-header__search-form--label">Close</span></button>
                </div>
                <div class="xe-site-header__search">
                    <button type="button" class="xe-site-header__search-button open" aria-label="Open search" aria-controls="dogtime-search-form" aria-expanded="false" data-dogtime-search><?php msc_dogtime_icon( 'dogtime-search', 'xe-site-header__search-icon' ); ?><span class="xe-site-header__search-label">Search</span></button>
                </div>
            </div>
        </header>
    </div>
    <?php do_action( 'msc_screening_room_after_header' ); ?>
    <main id="primary" class="xe-block-container">
    <?php if ( \MSC\AdPlacements::has_sidebar() ) { ?><div class="cs-news-layout alignwide"><div class="cs-news-body"><?php } ?>
