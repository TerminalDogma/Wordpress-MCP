<?php
/** Verify standalone Crossposts on the disposable multisite. */
use Evolve\Crossposts\Copies;

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_multisite() || ! is_super_admin() ) {
	throw new RuntimeException( 'Use a disposable multisite with a super administrator.' );
}
function crosspost_check( bool $ok, string $message ): void {
	if ( ! $ok ) { throw new RuntimeException( $message ); }
	WP_CLI::log( 'PASS: ' . $message );
}
function crosspost_request( int $id, int $site ): WP_REST_Response {
	$request = new WP_REST_Request( 'POST', "/evolve-crossposts/v1/posts/$id/send" );
	$request->set_param( 'sites', array( $site ) );
	return rest_do_request( $request );
}

$original_site = get_current_blog_id();
$target = get_sites( array( 'network_id' => get_current_network_id(), 'path' => '/site-b/', 'number' => 1 ) )[0];
$target_site = (int) $target->blog_id;
$owner = get_current_user_id();
// Yoast withholds canonical tags on the private sites created by local setup.
update_blog_option( $original_site, 'blog_public', 1 );
update_blog_option( $target_site, 'blog_public', 1 );
$editor = wp_insert_user( array( 'user_login' => 'crosspost-editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$original_author = wp_insert_user( array( 'user_login' => 'crosspost-author', 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$pattern = wp_insert_post( array(
	'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'Source editorial pattern',
	'post_content' => '<!-- wp:paragraph {"metadata":{"name":"Lead","bindings":{"__default":{"source":"core/pattern-overrides"}}}} --><p>Source-only pattern text.</p><!-- /wp:paragraph -->'
		. '<!-- wp:image {"id":123,"metadata":{"name":"Photo","bindings":{"__default":{"source":"core/pattern-overrides"}}}} -->'
		. '<figure class="wp-block-image"><a href="https://example.org/original-photo"><img src="https://example.org/pattern-default.jpg" class="wp-image-123" alt="Default pattern photo"></a></figure><!-- /wp:image -->',
) );
$body = '<!-- wp:paragraph --><p>A <a href="https://example.org/story?arg=1&amp;b=2"><strong>related story</strong></a> and a photo.</p><!-- /wp:paragraph -->'
	. '<!-- wp:embed {"url":"https://www.instagram.com/reel/example/","type":"rich","providerNameSlug":"instagram"} -->'
	. '<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">https://www.instagram.com/reel/example/</div></figure><!-- /wp:embed -->'
	. '<p>[affiliate_item id="456"]</p>';
$original = wp_insert_post( wp_slash( array(
	'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Network fashion headline',
	'post_content' => $body, 'post_excerpt' => '<a href="https://example.org/">Short excerpt</a>',
	'post_author' => $original_author,
) ) );
$original_url = get_permalink( $original );

require_once ABSPATH . 'wp-admin/includes/image.php';
$canvas = imagecreatetruecolor( 32, 18 );
ob_start();
imagepng( $canvas );
$file = wp_upload_bits( 'crossposts-photo.png', null, ob_get_clean() );
$photo = wp_insert_attachment( array(
	'post_mime_type' => 'image/png', 'post_title' => 'Original photo',
	'post_excerpt' => 'Photo credit: Example Photographer', 'post_content' => 'Original image description.',
), $file['file'], $original );
wp_update_attachment_metadata( $photo, wp_generate_attachment_metadata( $photo, $file['file'] ) );
update_post_meta( $photo, '_wp_attachment_image_alt', 'A photograph of the event' );
update_post_meta( $photo, 'image_credit', 'Example Photographer' );
update_post_meta( $photo, '_msc_manual_image_source', array( 'credit' => 'Importer Photographer', 'source_page' => 'https://example.org/credit' ) );
set_post_thumbnail( $original, $photo );
$source_gallery_url = wp_get_attachment_image_url( $photo, 'thumbnail' );
$override_photo = wp_upload_bits( 'crossposts-pattern-photo.png', null, file_get_contents( $file['file'] ) );
$pattern_attrs = array( 'ref' => $pattern, 'content' => array(
	'Lead' => array( 'content' => 'Article-specific pattern text.' ),
	'Photo' => array( 'values' => array( 'url' => $override_photo['url'], 'alt' => 'Article-specific pattern photo' ) ),
) );
$body .= '<!-- wp:block ' . wp_json_encode( $pattern_attrs, JSON_UNESCAPED_SLASHES ) . ' /-->';
wp_update_post( wp_slash( array( 'ID' => $original, 'post_content' => $body . "\n\n" . '[gallery ids="' . $photo . '"]' ) ) );

wp_set_current_user( $original_author );
crosspost_check( 403 === crosspost_request( $original, $target_site )->get_status(), 'An author cannot send a crosspost even from their own story.' );
wp_set_current_user( $editor );
crosspost_check( 400 === crosspost_request( $original, $target_site )->get_status(), 'A source editor cannot send to a site without destination permission.' );
add_user_to_blog( $target_site, $editor, 'editor' );
$reject_origin = static fn( $check, $id, $key ) => get_current_blog_id() === $target_site && Copies::ORIGIN === $key ? false : $check;
add_filter( 'add_post_metadata', $reject_origin, 10, 3 );
try { $failed_delivery = crosspost_request( $original, $target_site )->get_data()[0] ?? array(); }
finally { remove_filter( 'add_post_metadata', $reject_origin, 10 ); }
$original_title = get_the_title( $original );
switch_to_blog( $target_site );
try { $orphan = get_posts( array( 'post_type' => 'post', 'post_status' => 'draft', 'title' => $original_title, 'numberposts' => 1 ) ); }
finally { restore_current_blog(); }
crosspost_check( ! empty( $failed_delivery['error'] ) && ! $orphan, 'A delivery with missing origin metadata reports an error and removes its incomplete draft.' );
$veto_cleanup = static fn( $delete, WP_Post $post ) => get_current_blog_id() === $target_site && $original_title === $post->post_title ? false : $delete;
add_filter( 'add_post_metadata', $reject_origin, 10, 3 );
add_filter( 'pre_delete_post', $veto_cleanup, 10, 2 );
try { $vetoed = crosspost_request( $original, $target_site )->get_data()[0] ?? array(); }
finally { remove_filter( 'pre_delete_post', $veto_cleanup, 10 ); remove_filter( 'add_post_metadata', $reject_origin, 10 ); }
switch_to_blog( $target_site );
try { $staged = get_posts( array( 'title' => $original_title, 'post_status' => 'auto-draft', 'fields' => 'ids' ) ); }
finally { restore_current_blog(); }
crosspost_check( ! empty( $vetoed['error'] ) && count( $staged ) === 1, 'Blocked cleanup keeps the incomplete delivery staged.' );
$response = crosspost_request( $original, $target_site );
$delivery = $response->get_data()[0] ?? array();
crosspost_check( 200 === $response->get_status() && ! empty( $delivery['id'] ) && 'draft' === $delivery['status'], 'A permitted editor can send a draft. ' . ( $delivery['error'] ?? '' ) );
$id = $delivery['id'];
crosspost_check( $id === (int) $staged[0], 'The delivery retry reuses the staged post.' );
switch_to_blog( $target_site );
try {
	$post = get_post( $id );
	$photo_copy = (int) get_post_thumbnail_id( $id );
	crosspost_check( $post && 'draft' === $post->post_status && 'post' === $post->post_type && (int) $post->post_author === $original_author, 'The copy is a regular destination post with the original author.' );
	crosspost_check( has_category( Copies::CATEGORY, $id ), 'The destination is filed under Crossposts.' );
	crosspost_check( $original_url === WPSEO_Meta::get_value( 'canonical', $id ), 'A new draft has the original URL in native Yoast metadata.' );
	crosspost_check( ! str_contains( $post->post_content, 'href=' ) && str_contains( $post->post_content, '<strong>related story</strong>' )
		&& has_block( 'core/embed', $post ) && $post->post_excerpt === 'Short excerpt', 'The copy keeps text and embeds and strips article links.' );
	crosspost_check( str_contains( $post->post_content, 'Article-specific pattern text.' ) && ! str_contains( $post->post_content, 'Source-only pattern text.' ) && ! has_block( 'core/block', $post )
		&& ! str_contains( $post->post_content, '[affiliate_item' ) && get_post_meta( $id, Copies::REVIEW_NOTES, true ), 'The source pattern is expanded and the local Affiliate Item is flagged for review.' );
	crosspost_check( ! $override_photo['error'] && str_contains( $post->post_content, $override_photo['url'] )
		&& str_contains( $post->post_content, 'alt="Article-specific pattern photo"' ) && ! str_contains( $post->post_content, 'pattern-default.jpg' ),
		'The copy keeps the article-specific pattern image and alt text.' );
	$groups = array_filter( parse_blocks( $post->post_content ), static fn( array $block ): bool => 'core/group' === $block['blockName'] );
	$editable = array();
	foreach ( $groups as $group ) {
		foreach ( $group['innerBlocks'] as $block ) { $editable[ $block['attrs']['metadata']['name'] ?? '' ] = $block; }
	}
	crosspost_check( 'core/paragraph' === ( $editable['Lead']['blockName'] ?? null ) && 'core/image' === ( $editable['Photo']['blockName'] ?? null )
		&& empty( $editable['Lead']['attrs']['metadata']['bindings'] ) && empty( $editable['Photo']['attrs']['metadata']['bindings'] ), 'Expanded pattern overrides remain editable as independent paragraph and image blocks.' );
	crosspost_check( $source_gallery_url && str_contains( $post->post_content, $source_gallery_url )
		&& ! str_contains( $post->post_content, '[gallery' ) && ! str_contains( $post->post_content, 'wp-image-' ),
		'A classic gallery and pattern image keep source URLs without destination attachment IDs.' );
	crosspost_check( $photo_copy && is_readable( get_attached_file( $photo_copy ) )
		&& str_contains( get_attached_file( $photo_copy ), '/sites/' . $target_site . '/' )
		&& 'Photo credit: Example Photographer' === wp_get_attachment_caption( $photo_copy )
		&& 'Example Photographer' === get_post_meta( $photo_copy, 'image_credit', true )
		&& array( 'credit' => 'Importer Photographer', 'source_page' => 'https://example.org/credit' ) === get_post_meta( $photo_copy, '_msc_manual_image_source', true )
		&& 'A photograph of the event' === get_post_meta( $photo_copy, '_wp_attachment_image_alt', true ), 'The featured image is copied locally with credit and alt text.' );
	crosspost_check( 409 === crosspost_request( $id, $original_site )->get_status(), 'A copy cannot create a new origin.' );
	wp_update_post( array( 'ID' => $id, 'post_title' => 'Local editor changed this title', 'post_status' => 'publish' ) );
	$copy_url = get_permalink( $id );
	$copy_edit = get_edit_post_link( $id, 'raw' );
	// Reproduce a crosspost created before the editor field was populated.
	delete_post_meta( $id, '_yoast_wpseo_canonical' );
	crosspost_check( $original_url === wp_get_canonical_url( $id ), 'Core canonical points to the original post after destination publication.' );
} finally {
	restore_current_blog();
}
$again = crosspost_request( $original, $target_site )->get_data()[0];
crosspost_check( $again['existing'] && $id === $again['id'], 'A repeated send returns the existing destination.' );
global $wpdb;
$destination_posts = $wpdb->get_blog_prefix( $target_site ) . 'posts';
$fail_lookup = static fn( string $sql ): string => get_current_blog_id() === $target_site && str_contains( $sql, Copies::ORIGIN ) && str_starts_with( ltrim( $sql ), 'SELECT' )
	? "SELECT missing_column FROM $destination_posts" : $sql;
$suppressed = $wpdb->suppress_errors( true );
add_filter( 'query', $fail_lookup );
try { $unavailable = crosspost_request( $original, $target_site )->get_data()[0]; }
finally { remove_filter( 'query', $fail_lookup ); $wpdb->suppress_errors( $suppressed ); }
switch_to_blog( $target_site );
try {
	$linked = get_posts( array( 'post_status' => array( 'draft', 'publish' ), 'meta_key' => Copies::ORIGIN,
		'meta_value' => "$original_site:$original", 'fields' => 'ids' ) );
} finally { restore_current_blog(); }
crosspost_check( ! empty( $unavailable['error'] ) && array( $id ) === $linked, 'A failed duplicate lookup reports a retryable error without creating another draft.' );
crosspost_check( $original_site === get_current_blog_id() && 'Network fashion headline' === get_the_title( $original ), 'Crossposting leaves the original and current site intact.' );
switch_to_blog( $target_site );
try {
	crosspost_check( 'Local editor changed this title' === get_the_title( $id ), 'A repeated send preserves destination edits.' );
} finally {
	restore_current_blog();
}

wp_set_current_user( $owner );
$browser_post = wp_insert_post( array(
	'post_title' => 'Crossposts browser source', 'post_content' => '<p>Saved editorial content.</p>', 'post_status' => 'draft', 'post_author' => $owner,
) );
WP_CLI::log( 'CROSSPOST_FIXTURE=' . wp_json_encode( array(
	'post' => $browser_post, 'site' => $target_site, 'canonical' => $original_url, 'copy' => $copy_url, 'copy_edit' => $copy_edit,
) ) );
