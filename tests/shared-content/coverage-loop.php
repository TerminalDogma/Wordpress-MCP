<?php
/** Exercise load_template's shared WordPress globals on the Site A demo. */
if ( ! defined( 'WP_CLI' ) || ! function_exists( 'msc_screen_record' ) ) {
    throw new RuntimeException( 'Run against the Site A screening room.' );
}
global $wp_query, $posts, $id;
$wp_query = new WP_Query( array( 'post_type' => 'msc_movie', 'post_status' => 'publish', 'posts_per_page' => 1 ) );
$posts =& $wp_query->posts;
if ( ! have_posts() ) { WP_CLI::error( 'No sample movie.' ); }
the_post();
$movie = msc_screen_record();
if ( ! $movie ) { WP_CLI::error( 'Missing movie record.' ); }
$original = $posts;
$original_id = $id;
ob_start();
try {
    get_template_part( 'parts/movie', 'coverage', array( 'record' => $movie ) );
} finally {
    ob_end_clean();
}
if ( $original !== $posts || $original_id !== $id || have_posts() || $wp_query->post !== $original[0] ) {
    WP_CLI::error( 'Movie coverage modified the main WordPress loop.' );
}
WP_CLI::success( 'Movie coverage preserved the loop through rewind.' );
