<?php
/** Development container only. Keep TLS verification and existing caller overrides. */
defined( 'ABSPATH' ) || exit;

add_filter( 'http_request_args', static function ( $args, $url ) {
	$bundle = '/run/msc-trust.pem';
	$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	if ( in_array( $host, array( 'api.wordpress.org', 'downloads.wordpress.org' ), true )
		&& 'https' === wp_parse_url( $url, PHP_URL_SCHEME )
		&& ABSPATH . WPINC . '/certificates/ca-bundle.crt' === ( $args['sslcertificates'] ?? '' )
		&& is_readable( $bundle ) ) {
		$args['sslcertificates'] = $bundle;
	}
	return $args;
}, 10, 2 );
