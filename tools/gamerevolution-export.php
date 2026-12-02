<?php
/** Run with WP-CLI on the GameRevolution WordPress installation. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { return; }

$page = $args[0] ?? '1';
if ( ! preg_match( '/^[1-9][0-9]{0,7}$/D', $page ) || ! post_type_exists( 'game' ) ) {
	WP_CLI::error( 'Run this on GameRevolution with a catalog page number.' );
}

$embed = array( 'wp:term', 'wp:featuredmedia' );
$request = new WP_REST_Request( 'GET', '/wp/v2/game' );
$request->set_query_params( array(
	'page' => (int) $page,
	'per_page' => 20,
	'orderby' => 'id',
	'order' => 'asc',
	'_fields' => 'id,slug,title,excerpt,meta,featured_media,_links,_embedded',
	'_embed' => implode( ',', $embed ),
) );
$response = rest_do_request( $request );
if ( $response->is_error() ) { WP_CLI::error( $response->as_error()->get_error_message() ); }
$games = rest_get_server()->response_to_data( $response, $embed );

$media = array();
foreach ( $games as $game ) {
	foreach ( (array) ( $game['meta']['xe_game_screenshot_ids'] ?? array() ) as $raw_id ) {
		$id = (int) $raw_id;
		if ( ! $id || isset( $media[ $id ] ) || 'attachment' !== get_post_type( $id ) ) { continue; }
		$url = wp_get_attachment_url( $id );
		if ( $url ) { $media[ $id ] = array( 'id' => $id, 'source_url' => $url ); }
	}
}

$headers = $response->get_headers();
echo wp_json_encode( array(
	'games' => $games, 'media' => array_values( $media ),
	'page' => (int) $page, 'total_pages' => (int) ( $headers['X-WP-TotalPages'] ?? 0 ),
), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . PHP_EOL;
