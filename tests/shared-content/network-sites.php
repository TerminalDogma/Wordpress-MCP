<?php
/** Check the shared-content installation without assuming numeric site IDs. */
if ( ! defined( 'WP_CLI' ) || ! is_multisite() ) {
    throw new RuntimeException( 'The shared-content check requires a Multisite network.' );
}
$expected = array( '/' => '', '/site-a/' => 'a', '/site-b/' => 'b', '/site-c/' => 'c',
    '/site-d/' => 'd', '/site-e/' => 'e', '/site-f/' => 'f' );
$found = array();
foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0 ) ) as $site ) {
    $identity = \MSC\NetworkSites::key( $site->path );
    $path = isset( \MSC\Publications::ORIGINAL[ $identity ] ) ? "/site-$identity/" : $site->path;
    if ( ! isset( $expected[ $path ] ) ) {
        continue; // Other user-created sites should be preserved.
    }
    if ( $site->archived || $site->spam || $site->deleted || isset( $found[ $path ] ) ) {
        WP_CLI::error( "Expected one active site at $path." );
    }
    $id = (int) $site->blog_id;
    $key = $expected[ $path ];
    if ( '' === $key ? ! is_main_site( $id ) : $key !== get_blog_option( $id, 'msc_site_identity' ) ) {
        WP_CLI::error( "Wrong network identity at $path." );
    }
    $found[ $path ] = true;
    if ( $key && is_main_site() ) {
        switch_to_blog( $id );
        try {
            $author = get_userdata( 1 );
            $url = home_url( '/author/' . $author->user_nicename . ( 'f' === $key ? '/' : '' ) );
            if ( $url !== get_author_posts_url( 1 ) ) {
                WP_CLI::error( "Wrong author URL after switching to $path." );
            }
        } finally {
            restore_current_blog();
        }
    }
    WP_CLI::log( "PASS site $id {$site->path} " . get_blog_option( $id, 'blogname' ) );
}
$missing = array_diff_key( $expected, $found );
if ( $missing ) {
    WP_CLI::error( 'Missing sites ' . implode( ', ', array_keys( $missing ) ) );
}
WP_CLI::success( 'Main site and six branded sites verified.' );
