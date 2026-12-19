<?php
/** Keep HTTP fixtures on their own stack when WP-CLI runs inside Apache's container. */
defined( 'WP_CLI' ) || exit;

function msc_test_http_target(): string {
	$base = getenv( 'WORDPRESS_URL' ) ?: 'http://localhost:8080';
	$host = wp_parse_url( $base, PHP_URL_HOST );
	$port = wp_parse_url( $base, PHP_URL_PORT ) ?: 80;
	if ( ! in_array( $host, array( 'localhost', '127.0.0.1' ), true ) ) {
		throw new RuntimeException( 'Use a disposable local network.' );
	}
	// Only the web service sets this variable. Use the same port and virtual host as the browser.
	$target = getenv( 'WORDPRESS_LOOPBACK_PORT' ) ? '127.0.0.1:' . $port : 'wordpress:80';
	return "$host:$port:$target";
}
