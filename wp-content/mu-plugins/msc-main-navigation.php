<?php
/** Plugin Name: Local main site navigation list markup */
defined( 'ABSPATH' ) || exit;

// The default Page List produces its own <ul> inside the navigation list.
add_filter( 'block_core_navigation_listable_blocks', static function ( array $blocks ): array {
    if ( 'local' === wp_get_environment_type() && is_multisite() && is_main_site()
        && in_array( get_stylesheet(), array( 'ipsum', 'twentytwentyfive' ), true ) ) {
        $blocks[] = 'core/page-list';
    }
    return $blocks;
} );
