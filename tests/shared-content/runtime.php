<?php
/** Exercise development HTTP settings without external requests. */
defined( 'WP_CLI' ) || exit;
$check = static function ( $ok, $label ) {
    if ( ! $ok ) { WP_CLI::error( $label ); }
    WP_CLI::log( 'PASS ' . $label );
};
$stock = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
$dev = '/run/msc-trust.pem';
if ( is_readable( $dev ) ) {
    $check( $dev === ini_get( 'curl.cainfo' ), 'WP-CLI uses the managed CA bundle before WordPress loads' );
}
foreach ( array(
    array( 'https://api.wordpress.org/', $stock, is_readable( $dev ) ? $dev : $stock ),
    array( 'https://downloads.wordpress.org/', $stock, is_readable( $dev ) ? $dev : $stock ),
    array( 'https://example.org/', $stock, $stock ),
    array( 'https://api.wordpress.org/', '/custom.pem', '/custom.pem' ),
    array( 'http://api.wordpress.org/', $stock, $stock ),
) as [ $url, $initial, $expected ] ) {
    $args = apply_filters( 'http_request_args', array( 'sslverify' => true, 'sslcertificates' => $initial ), $url );
    $check( true === $args['sslverify'] && $expected === $args['sslcertificates'], "Verified TLS settings for $url using $initial" );
}
foreach ( array(
    'X11; Linux x86_64 AppleWebKit/605.1.15 Safari/605.1.15' => true,
    'Macintosh AppleWebKit/605.1.15 Safari/605.1.15' => false,
    'X11; Linux x86_64 AppleWebKit/537.36 Chrome/141 Safari/537.36' => false,
    'X11; Linux x86_64 Firefox/153.0' => false,
) as $agent => $affected ) {
    $check( msc_needs_webkit_admin_compat( $agent ) === $affected, "Admin navigation settings for $agent" );
}

// Fresh 7.2 networks and upgraded networks can use different main-site themes.
if ( is_multisite() && is_main_site() && 'local' === wp_get_environment_type() ) {
    foreach ( array( 'ipsum', 'twentytwentyfive' ) as $theme ) {
        $stylesheet = static fn() => $theme;
        add_filter( 'stylesheet', $stylesheet );
        try {
            $nav = do_blocks( '<!-- wp:navigation {"overlayMenu":"never"} --><!-- wp:page-list /--><!-- /wp:navigation -->' );
        } finally {
            remove_filter( 'stylesheet', $stylesheet );
        }
        $check(
            preg_match( '/<ul\b[^>]*>\s*<li\b[^>]*>\s*<ul\b/i', $nav ) && ! preg_match( '/<ul\b[^>]*>\s*<ul\b/i', $nav ),
            "$theme wraps the navigation Page List in a list item"
        );
    }
}

// MySQL named locks are shared by every database on the same server.
global $wpdb;
$resource = 'audit-' . wp_generate_uuid4();
$key = 'msc:' . md5( DB_NAME . ':' . MSC\Database::table( $resource ) );
$owner = static fn() => $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)', $key ) );
MSC\Database::lock( $resource, static function () use ( $check, $owner, $wpdb ) {
    $check( (int) $owner() === (int) $wpdb->get_var( 'SELECT CONNECTION_ID()' ), 'Named locks include the database and network' );
} );
$check( null === $owner(), 'The lock is released after the callback' );

// Only fixed-origin, versioned release paths qualify for proxy resolution.
$origin = 'https://downloads.wordpress.org/';
foreach ( array(
    'plugin/wordpress-seo.29.1.zip', 'theme/twentytwentyfive.1.5.zip',
    'release/wordpress-7.2.zip', 'release/wordpress-7.2-no-content.zip',
    'release/wordpress-7.2.1-partial-7.2.zip',
) as $path ) {
    $check( $origin . $path === msc_dev_package_url( $origin . $path ), "Official archive $path" );
}
$path = 'plugin/wordpress-seo.29.1.zip';
foreach ( array(
    "http://downloads.wordpress.org/$path", "https://example.org/$path",
    "https://downloads.wordpress.org:443/$path", "https://downloads.wordpress.org.example.org/$path",
    $origin . $path . '?other=1', $origin . $path . "#fragment", $origin . $path . "\n",
    $origin . 'plugin/latest.zip', $origin . 'theme/example.1.2.php',
    $origin . 'plugin/../' . $path, $origin . 'plugin/example%2ftest.1.2.zip',
) as $index => $url ) {
    $check( '' === msc_dev_package_url( $url ), "Unrelated or noncanonical URL $index stays on the default path" );
}
