<?php
/**
 * Plugin Name: Local WordPress.org package downloads
 * Description: Let the managed HTTPS proxy resolve official package names in local containers without DNS.
 */
defined( 'ABSPATH' ) || exit;

function msc_dev_package_url( string $url ): string {
	$origin  = 'https://downloads.wordpress.org/';
	$version = '[0-9]+(?:\.[0-9]+){1,4}';
	$package = "(?:plugin|theme)/[a-z0-9][a-z0-9_-]*\\.$version";
	$release = "release/wordpress-$version(?:-no-content|-new-bundled|-partial-$version)?";
	if ( ! str_starts_with( $url, $origin ) ) {
		return '';
	}
	$path = substr( $url, strlen( $origin ) );
	return preg_match( "~\\A(?:$package|$release)\\.zip\\z~", $path ) ? $origin . $path : '';
}

// download_url() validates DNS before contacting the transport. Use a fixed destination
// only for its temporary ZIP streams. Leave checksum and signature handling to core.
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	static $fetching = false;
	if ( false !== $pre || $fetching || empty( $args['reject_unsafe_urls'] ) || empty( $args['stream'] )
		|| 'GET' !== $args['method'] || empty( $args['filename'] ) || ! $args['sslverify']
		|| 'local' !== wp_get_environment_type() || '/run/msc-trust.pem' !== $args['sslcertificates']
		|| ! is_readable( '/run/msc-trust.pem' ) || ! ( getenv( 'HTTPS_PROXY' ) || getenv( 'https_proxy' ) ) ) {
		return $pre;
	}

	$package = msc_dev_package_url( $url );
	$file    = $args['filename'];
	if ( ! $package || dirname( $file ) !== untrailingslashit( get_temp_dir() )
		|| ! is_file( $file ) || is_link( $file ) || 0 !== filesize( $file )
		|| 'downloads.wordpress.org' !== gethostbyname( 'downloads.wordpress.org' ) ) {
		return $pre;
	}

	$fetching = true;
	try {
		return wp_remote_get( $package, array(
			'timeout'             => $args['timeout'],
			'stream'              => true,
			'filename'            => $file,
			'limit_response_size' => $args['limit_response_size'],
			'sslverify'           => true,
			'redirection'         => 0,
		) );
	} finally {
		$fetching = false;
	}
}, 10, 3 );
