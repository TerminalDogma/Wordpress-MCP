<?php
use MSC\{Attribution, CatalogArchive, Presentation, Schema};

/** Serve the requested section from the same public URL and query as regular navigation. */
add_action( 'template_redirect', static function () {
    $fragment = $_GET['msc_fragment'] ?? '';
    if ( ! is_string( $fragment ) || '' === $fragment || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ||
        is_404() || is_preview() || is_feed() ) { return; }

    $part = '';
    $args = array();
    if ( 'catalog-archive' === $fragment && CatalogArchive::current() ) {
        $part = 'catalog-archive';
    } elseif ( is_singular( array_keys( Schema::all() ) ) ) {
        $post_id = get_queried_object_id();
        if ( get_post_field( 'post_password', $post_id, 'raw' ) ) { return; }
        $shared = msc_from_post( $post_id );
        $record = $shared ? Presentation::record( $shared['id'] ) : null;
        if ( ! $record ) { return; }
        $args['record'] = $record;
        if ( 'episodes' === $fragment && 'msc_show' === $record['type'] ) {
            $part = 'episodes';
        } elseif ( 'franchise-titles' === $fragment && 'msc_franchise' === $record['type'] ) {
            $part = 'franchise-titles';
        } elseif ( 'recent-articles' === $fragment ) {
            $part = 'msc_movie' === $record['type'] ? 'movie-coverage' : 'recent-articles';
        }
    }
    if ( ! $part ) { return; }

    // The request discriminator is never part of the links generated inside a section.
    $_SERVER['REQUEST_URI'] = remove_query_arg( 'msc_fragment', wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) );
    unset( $_GET['msc_fragment'] );
    if ( is_user_logged_in() ) { nocache_headers(); }
    else { header( 'Cache-Control: private, max-age=30' ); }
    header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
    get_template_part( 'parts/' . $part, null, $args );
    echo '<div id="msc-source-footer">' . Attribution::footer() . '</div>';
    exit;
}, 12 );
