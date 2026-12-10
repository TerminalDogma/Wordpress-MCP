<?php
/**
 * Plugin Name: Evolve Syndication
 * Description: Site-specific publisher feeds and editorial delivery controls.
 * Version: 1.1.0
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * License: GPL-2.0-or-later
 * Text Domain: evolve-syndication
 */

namespace Evolve\Syndication;

defined( 'ABSPATH' ) || exit;

define( 'EVOLVE_SYNDICATION_FILE', __FILE__ );

require_once __DIR__ . '/includes/Settings.php';
require_once __DIR__ . '/includes/Editorial.php';
require_once __DIR__ . '/includes/Feed.php';

function enqueue_admin_style(): void {
	$path = 'assets/admin.css';
	wp_enqueue_style( 'evolve-syndication-admin', plugins_url( $path, EVOLVE_SYNDICATION_FILE ),
		array(), (string) filemtime( __DIR__ . '/' . $path ) );
}

Settings::boot();
Editorial::boot();
Feed::boot();
