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
