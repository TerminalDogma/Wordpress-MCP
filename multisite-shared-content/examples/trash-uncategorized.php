<?php
/** Move uncategorized regular posts without a featured image to Trash on the local network. */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
	throw new RuntimeException( 'Run this command as a network administrator on a local installation.' );
}
if ( array() !== $args && array( 'apply' ) !== $args ) {
	WP_CLI::error( 'Usage: sh bin/shared-content.sh trash-uncategorized [apply]' );
}
$apply = array( 'apply' ) === $args;
if ( $apply && ( ! defined( 'EMPTY_TRASH_DAYS' ) || EMPTY_TRASH_DAYS < 1 ) ) {
	WP_CLI::error( 'Enable WordPress Trash before applying this cleanup.' );
}

$failed = false;
$sites = get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'archived' => 0, 'spam' => 0, 'deleted' => 0 ) );
foreach ( $sites as $site ) {
	switch_to_blog( (int) $site->blog_id );
	try {
		$count = 0;
		$posts = get_posts( array(
			'post_type'      => 'post',
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		) );
		foreach ( $posts as $post ) {
			$categories = get_the_terms( $post, 'category' );
			if ( is_wp_error( $categories ) || array_diff( wp_list_pluck( $categories ?: array(), 'slug' ), array( 'uncategorized' ) ) || has_post_thumbnail( $post ) ) {
				continue;
			}
			if ( $apply && ( ! current_user_can( 'delete_post', $post->ID ) || ! wp_trash_post( $post->ID ) || 'trash' !== get_post_status( $post->ID ) ) ) {
				WP_CLI::warning( sprintf( 'Could not trash post %d on %s.', $post->ID, $site->path ) );
				$failed = true;
				continue;
			}
			++$count;
			WP_CLI::log( sprintf( '%s %d [%s] %s', $site->path, $post->ID, $post->post_status, sanitize_text_field( $post->post_title ) ) );
		}
		WP_CLI::log( sprintf( '%s %s: %d', get_bloginfo( 'name' ), $apply ? 'trashed' : 'matches', $count ) );
	} finally {
		restore_current_blog();
	}
}
if ( $failed ) {
	WP_CLI::error( 'Some posts could not be moved to Trash.' );
}
if ( ! $apply ) {
	WP_CLI::log( 'Dry run. Add the apply argument to move these posts to Trash.' );
}
