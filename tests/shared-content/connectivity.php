<?php
/** Read-only HTTPS checks. No package is installed and no site inventory is sent. */
defined( 'WP_CLI' ) || exit;

$version = rawurlencode( get_bloginfo( 'version' ) );
$urls = array(
	'core'      => 'https://api.wordpress.org/core/version-check/1.7/',
	'checksums' => "https://api.wordpress.org/core/checksums/1.0/?version=$version&locale=en_US",
	'plugins'   => 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=akismet',
	'themes'    => 'https://api.wordpress.org/themes/info/1.2/?action=theme_information&request%5Bslug%5D=twentytwentyfive',
	'download'  => "https://downloads.wordpress.org/release/wordpress-$version.zip",
);
$failed = 0;
foreach ( $urls as $name => $url ) {
	$options = array( 'timeout' => 15, 'sslverify' => true, 'redirection' => 0, 'user-agent' => 'WordPress development connectivity check' );
	$head = 'download' === $name;
	$res = $head ? wp_remote_head( $url, $options ) : wp_remote_get( $url, $options );
	if ( is_wp_error( $res ) ) {
		WP_CLI::warning( "$name " . $res->get_error_message() );
		++$failed;
		continue;
	}
	$status = wp_remote_retrieve_response_code( $res );
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	$valid = match ( $name ) {
		'core'      => ! empty( $data['offers'] ),
		'checksums' => ! empty( $data['checksums']['wp-includes/version.php'] ),
		'plugins'   => 'akismet' === ( $data['slug'] ?? null ),
		'themes'    => 'twentytwentyfive' === ( $data['slug'] ?? null ),
		'download'  => 0 < (int) wp_remote_retrieve_header( $res, 'content-length' ),
	};
	if ( 200 !== $status || ! $valid ) {
		WP_CLI::warning( "$name HTTP $status or unexpected response" );
		++$failed;
	} else {
		WP_CLI::log( "PASS $name HTTPS $status" );
	}
}
if ( $failed ) {
	WP_CLI::error( "$failed WordPress.org checks failed." );
}
