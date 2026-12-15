<?php
/** Standalone plugin contract tests for a disposable WordPress multisite. */
use Evolve\Syndication\Editorial;
use Evolve\Syndication\Settings;

if ( ! defined( 'WP_CLI' ) || ! is_multisite() || '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) ) {
	throw new RuntimeException( 'Use a disposable WordPress multisite.' );
}

function syndication_check( bool $condition, string $message ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
	WP_CLI::log( 'PASS: ' . $message );
}

function syndication_request( int $post, array $settings ): WP_REST_Response {
	$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post );
	$request->set_param( 'evolve_syndication_article', $settings );
	return rest_do_request( $request );
}

syndication_check( ! defined( 'MSC_FILE' ), 'Syndication runs independently of Multisite Shared Content.' );
foreach ( array_keys( Settings::PARTNERS ) as $partner ) {
	$config = Settings::get( $partner );
	syndication_check( ! $config['enabled'] && ! $config['default_include'] && array( 'post' ) === $config['post_types'], "$partner starts disabled and requires editorial opt-in." );
}

$tag = wp_generate_password( 8, false );
$admin = get_current_user_id();
$author = wp_insert_user( array( 'user_login' => 'syndication-author-' . $tag, 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$editor = wp_insert_user( array( 'user_login' => 'syndication-editor-' . $tag, 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$body = '<p>' . str_repeat( 'The newsroom confirms the release date and shares additional background on the production. ', 15 ) . '</p>';
$article_fields = array( 'post_content' => $body, 'post_excerpt' => 'The latest news from the editorial team.', 'post_author' => $author, 'post_status' => 'publish' );
$article_id = wp_insert_post( $article_fields + array( 'post_title' => 'Syndication test article' ), true );
$page_id = wp_insert_post( $article_fields + array( 'post_title' => 'Syndication test page', 'post_type' => 'page' ), true );
$protected_id = wp_insert_post( $article_fields + array( 'post_title' => 'Password protected test article', 'post_password' => 'protected-fixture' ), true );
$sample_id = wp_insert_post( $article_fields + array( 'post_title' => 'Prototype sample test article' ), true );
$affiliate_id = wp_insert_post( $article_fields + array( 'post_title' => 'Affiliate test article' ), true );
wp_insert_post( array( 'post_content' => $body . '<p>[affiliate_item id="99"]</p>', 'post_status' => 'publish',
	'post_title' => 'Embedded affiliate item is held', 'post_author' => $author ) );
for ( $i = 0; $i < 110; ++$i ) {
	wp_insert_post( $article_fields + array( 'post_title' => 'Spotlight sample ' . $i, 'meta_input' => array( '_msc_movie_spotlight_example' => $i + 1 ) ) );
}
$excluded_id = wp_insert_post( $article_fields + array( 'post_title' => 'Explicitly excluded test article' ), true );
$category = wp_insert_term( 'Internal Coverage', 'category' );
$tag_term = wp_insert_term( 'Syndication Hold', 'post_tag' );
if ( is_wp_error( $category ) || is_wp_error( $tag_term ) ) {
	throw new RuntimeException( 'Could not create the exclusion terms.' );
}
$category_id = (int) $category['term_id'];
$tag_id = (int) $tag_term['term_id'];
$category_post = wp_insert_post( $article_fields + array( 'post_title' => 'Category excluded test article', 'post_category' => array( $category_id ) ), true );
$tag_post = wp_insert_post( $article_fields + array( 'post_title' => 'Tag excluded test article' ), true );
wp_set_post_terms( $tag_post, array( $tag_id ), 'post_tag' );
add_post_meta( $sample_id, '_msc_editorial_coverage_demo', 'syndication-test-sample' );

$image = imagecreatetruecolor( 1600, 900 );
ob_start();
imagejpeg( $image );
$bits = wp_upload_bits( 'syndication-test-' . $tag . '.jpg', null, ob_get_clean() );
if ( $bits['error'] ) { throw new RuntimeException( $bits['error'] ); }
$attachment = wp_insert_attachment( array(
	'post_title' => 'Syndication test image', 'post_excerpt' => 'Editorial photograph',
	'post_mime_type' => 'image/jpeg', 'guid' => $bits['url'],
), $bits['file'] );
update_post_meta( $attachment, '_wp_attachment_metadata', array( 'width' => 1600, 'height' => 900 ) );
foreach ( array( $article_id, $protected_id, $sample_id, $affiliate_id, $excluded_id, $category_post, $tag_post ) as $id ) {
	set_post_thumbnail( $id, $attachment );
}
update_post_meta( $article_id, 'legacy_article_id', 'existing-yahoo-guid' );

update_option( Settings::OPTION, array(
	'yahoo' => array( 'enabled' => true, 'default_include' => true, 'legacy_id_meta' => 'legacy_article_id',
		'excluded_terms' => array( 'category' => array( $category_id ), 'post_tag' => array( $tag_id ) ),
	),
	'aol' => array( 'enabled' => true, 'default_include' => true, 'post_types' => array( 'page' ), 'format' => 'json' ),
	'newsbreak' => array( 'enabled' => true, 'default_include' => false, 'excluded_terms' => array( 'post_tag' => array( $tag_id ) ) ),
	'smartnews' => array( 'enabled' => true, 'default_include' => true, 'logo_url' => $bits['url'] ),
) );

$control = array(
	'partners' => array(
		'yahoo' => array( 'selection' => 'inherit', 'identifier' => '' ),
		'aol' => array( 'selection' => 'include', 'identifier' => '' ),
		'newsbreak' => array( 'selection' => 'include', 'identifier' => 'existing-newsbreak-guid' ),
		'smartnews' => array( 'selection' => 'inherit', 'identifier' => '' ),
	),
	'affiliate' => false,
);
wp_set_current_user( $author );
syndication_check( current_user_can( 'edit_post', $article_id ), 'Author retains ordinary post editing.' );
syndication_check( 403 === syndication_request( $article_id, $control )->get_status(), 'An Author cannot change syndication choices on their own post.' );
wp_set_current_user( $editor );
syndication_check( 200 === syndication_request( $article_id, $control )->get_status(), 'An Editor can save per-destination choices.' );
$excluded = $control;
$excluded['partners']['yahoo']['selection'] = 'exclude';
$excluded['partners']['aol']['selection'] = 'exclude';
$excluded['partners']['newsbreak']['selection'] = 'exclude';
syndication_check( 200 === syndication_request( $excluded_id, $excluded )->get_status(), 'An Editor can opt a post out of a destination.' );
$commerce = $control;
$commerce['affiliate'] = true;
syndication_check( 200 === syndication_request( $affiliate_id, $commerce )->get_status(), 'An Editor can flag an affiliate article.' );

$tag_settings = array( 'partners' => array( 'newsbreak' => array( 'selection' => 'include' ) ) );
syndication_check( 200 === syndication_request( $tag_post, $tag_settings )->get_status(), 'An editor can save an opt-in on a post with an excluded tag.' );
syndication_check( ! Editorial::eligible( get_post( $category_post ), 'yahoo', Settings::get( 'yahoo' ) ), 'An assigned excluded category blocks automatic inclusion.' );
syndication_check( ! Editorial::eligible( get_post( $tag_post ), 'newsbreak', Settings::get( 'newsbreak' ) ), 'An excluded tag takes precedence over a per-article opt-in.' );
syndication_check( Editorial::eligible( get_post( $tag_post ), 'smartnews', Settings::get( 'smartnews' ) ), 'A blocked tag leaves other destinations unaffected.' );

$article = get_post( $article_id );
syndication_check( Editorial::eligible( $article, 'yahoo', Settings::get( 'yahoo' ) ), 'The default rule includes eligible articles.' );
syndication_check( ! Editorial::eligible( $article, 'aol', Settings::get( 'aol' ) ), 'A post override cannot bypass the destination post-type allowlist.' );
syndication_check( Editorial::eligible( get_post( $page_id ), 'aol', Settings::get( 'aol' ) ), 'A different post type can be included on another destination.' );
syndication_check( Editorial::eligible( $article, 'newsbreak', Settings::get( 'newsbreak' ) ), 'A post can opt in despite a default of exclude.' );
syndication_check( ! Editorial::eligible( get_post( $excluded_id ), 'yahoo', Settings::get( 'yahoo' ) ), 'A post can opt out despite a default of include.' );
syndication_check( ! Editorial::eligible( get_post( $protected_id ), 'yahoo', Settings::get( 'yahoo' ) ), 'Password-protected posts are excluded.' );
syndication_check( ! Editorial::eligible( get_post( $sample_id ), 'yahoo', Settings::get( 'yahoo' ) ), 'Prototype samples are excluded.' );
syndication_check( ! Editorial::eligible( get_post( $affiliate_id ), 'yahoo', Settings::get( 'yahoo' ) ), 'Flagged affiliate posts are held when commerce is disabled.' );
syndication_check( 'existing-newsbreak-guid' === Editorial::identifier( $article_id, 'newsbreak' ), 'An existing partner GUID can be retained per article.' );

$other_site = get_sites( array( 'site__not_in' => array( get_current_blog_id() ), 'number' => 1 ) )[0];
switch_to_blog( (int) $other_site->blog_id );
try {
	syndication_check( ! Settings::get( 'yahoo' )['enabled'], 'Feed configuration is isolated by site.' );
} finally {
	restore_current_blog();
	wp_set_current_user( $admin );
}

WP_CLI::log( 'SYNDICATION_BROWSER_POST=' . $article_id );
WP_CLI::log( 'SYNDICATION_BROWSER_TAG=' . $tag_id );
