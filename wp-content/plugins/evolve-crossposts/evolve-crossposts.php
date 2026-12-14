<?php
/**
 * Plugin Name: Evolve Crossposts
 * Description: Send editable article drafts between sites and retain their original canonical URL.
 * Version: 1.0.0
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Network: true
 * License: GPL-2.0-or-later
 * Text Domain: evolve-crossposts
 */

namespace Evolve\Crossposts;

defined( 'ABSPATH' ) || exit;
if ( ! is_multisite() ) { return; }

define( 'EVOLVE_CROSSPOSTS_FILE', __FILE__ );
require_once __DIR__ . '/includes/Article.php';
require_once __DIR__ . '/includes/Copies.php';
require_once __DIR__ . '/includes/Editor.php';

Editor::boot();
add_filter( 'get_canonical_url', array( Copies::class, 'canonical' ), 20, 2 );
add_filter( 'wpseo_canonical', array( Copies::class, 'yoast_canonical' ), 20, 2 );
add_filter( 'wpseo_opengraph_url', array( Copies::class, 'yoast_canonical' ), 20, 2 );
