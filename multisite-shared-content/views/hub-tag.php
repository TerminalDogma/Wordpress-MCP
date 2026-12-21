<?php
defined( 'ABSPATH' ) || exit;
// Render first so blocks can enqueue their own assets before wp_head().
$msc_hub_content = \MSC\HubLayout::render();
get_header();
echo $msc_hub_content;
get_footer();
