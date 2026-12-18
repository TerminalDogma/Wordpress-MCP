<?php
/**
 * Plugin Name: Admin navigation compatibility for WebKitGTK
 * Description: Omit automatic cross-document transitions in the affected Linux WebKitGTK family.
 */

defined( 'ABSPATH' ) || exit;

function msc_needs_webkit_admin_compat( string $agent ): bool {
	// MiniBrowser reports a Safari-compatible token. Chromium reports a different engine.
	return str_contains( $agent, 'Linux' )
		&& str_contains( $agent, 'AppleWebKit/605.1.15' )
		&& str_contains( $agent, 'Safari/605.1.15' )
		&& ! preg_match( '~Android|Chrome/|Chromium/|Edg/|OPR/~i', $agent );
}

add_action( 'admin_enqueue_scripts', static function () {
	if ( msc_needs_webkit_admin_compat( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) ) {
		wp_dequeue_style( 'wp-view-transitions-admin' );
	}
}, 100 );
