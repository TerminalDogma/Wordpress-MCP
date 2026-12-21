<?php
/** Standalone plugin contract tests for a disposable WordPress multisite. */
use Evolve\Syndication\Editorial;
use Evolve\Syndication\Settings;
use Evolve\Syndication\Feed;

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
$product = '<!-- wp:msc/affiliate-items {"ids":[99]} --><p><a rel="sponsored" href="https://amzn.to/fixture">Product fallback</a></p><!-- /wp:msc/affiliate-items -->';
$embed = '<!-- wp:group --><div><p>Editorial lead</p>' . $product . '<!-- wp:msc/affiliate-items /--><p>Editorial close</p></div><!-- /wp:group -->';
$article_fields = array( 'post_content' => $body . $embed . '[affiliate_item id="99"]', 'post_excerpt' => 'The latest news from the editorial team.' . $product, 'post_author' => $author, 'post_status' => 'publish' );
$article_id = wp_insert_post( $article_fields + array( 'post_title' => 'Syndication test article' ), true );
$page_id = wp_insert_post( $article_fields + array( 'post_title' => 'Syndication test page', 'post_type' => 'page' ), true );
$protected_id = wp_insert_post( $article_fields + array( 'post_title' => 'Password protected test article', 'post_password' => 'protected-fixture' ), true );
$sample_id = wp_insert_post( $article_fields + array( 'post_title' => 'Prototype sample test article' ), true );
$affiliate_id = wp_insert_post( $article_fields + array( 'post_title' => 'Affiliate test article' ), true );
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
$index = Editorial::selection_key( 'newsbreak' );
global $wpdb;
$fail_index = static function ( string $sql ) use ( $wpdb, $excluded_id, $index ): string {
	return str_starts_with( $sql, "UPDATE `{$wpdb->postmeta}`") && str_contains( $sql, "`post_id` = $excluded_id" )
		&& str_contains( $sql, "`meta_key` = '$index'" ) ? 'UPDATE syndication_missing_index_fixture SET meta_value=1' : $sql;
};
$errors = $wpdb->suppress_errors( true );
add_filter( 'query', $fail_index );
try { $failed = syndication_request( $excluded_id, $control ); }
finally { remove_filter( 'query', $fail_index ); $wpdb->suppress_errors( $errors ); }
syndication_check( 500 === $failed->get_status() && 'exclude' === Editorial::selection( $excluded_id, 'newsbreak' )
	&& 'exclude' === get_post_meta( $excluded_id, $index, true ), 'A failed index update rolls back the editorial choice.' );
syndication_check( 200 === syndication_request( $excluded_id, $control )->get_status() && 'include' === get_post_meta( $excluded_id, $index, true ), 'The same syndication save succeeds after the index recovers.' );
syndication_request( $excluded_id, $excluded );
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

$commerce_pattern = wp_insert_post( array(
	'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'Affiliate editorial pattern',
	'post_content' => $product . '<!-- wp:shortcode -->[affiliate_item id="99"]<!-- /wp:shortcode -->',
) );
$outer_pattern = wp_insert_post( array(
	'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'Outer editorial pattern',
	'post_content' => '<!-- wp:group --><div class="wp-block-group"><!-- wp:block {"ref":' . $commerce_pattern . '} /--></div><!-- /wp:group -->',
) );
$pattern_article = wp_insert_post( $article_fields + array( 'post_title' => 'Article using a commerce pattern' ) );
wp_update_post( array( 'ID' => $pattern_article, 'post_content' => $body . '<!-- wp:block {"ref":' . $outer_pattern . '} /-->' ) );
set_post_thumbnail( $pattern_article, $attachment );
$feed_article = new ReflectionMethod( Feed::class, 'article' );
$config = Settings::get( 'yahoo' );
syndication_check( (bool) $feed_article->invoke( null, get_post( $pattern_article ), 'yahoo', $config ), 'Removed items in nested patterns do not hold the entire article.' );
wp_update_post( array( 'ID' => $commerce_pattern, 'post_content' => $product . '<a href="https://amzn.to/other">Separate sponsored link</a>' ) );
syndication_check( null === $feed_article->invoke( null, get_post( $pattern_article ), 'yahoo', $config )
	&& $feed_article->invoke( null, get_post( $pattern_article ), 'yahoo', array_replace( $config, array( 'allow_affiliate' => true ) ) ),
	'Independent affiliate links in patterns still follow the partner commerce setting.' );
$allowed = $feed_article->invoke( null, $article, 'yahoo', array_replace( $config, array( 'allow_affiliate' => true ) ) );
syndication_check( $allowed && ! str_contains( wp_json_encode( $allowed ), 'Product fallback' ) && has_block( 'msc/affiliate-items', $article ), 'Blocks stay on site and out of commerce-enabled feeds.' );
$empty = clone $article;
$empty->post_content = $product;
syndication_check( null === $feed_article->invoke( null, $empty, 'newsbreak', $config ), 'Empty stories are not sent after removing products.' );

$candidates = new ReflectionMethod( Feed::class, 'candidates' );
update_post_meta( $article_id, Editorial::DEMO_META, '0' );
delete_post_meta( $excluded_id, Editorial::selection_key( 'yahoo' ) );
delete_option( 'evolve_syndication_selection_upgrade' );
syndication_check( Editorial::upgrade_selections() && 'exclude' === get_post_meta( $excluded_id, Editorial::selection_key( 'yahoo' ), true ), 'Legacy opt-outs are backfilled into the selection index.' );
$selected = iterator_to_array( $candidates->invoke( null, array(
	'post_type' => 'post', 'post_status' => 'publish', 'post__in' => array( $article_id, $sample_id, $excluded_id ), 'posts_per_page' => 10,
), 'post_modified', 'yahoo', true ) );
delete_post_meta( $article_id, Editorial::DEMO_META );
syndication_check( array( $article_id ) === array_column( $selected, 'ID' ), 'Candidate queries skip direct demo markers and opt-outs while retaining falsey demo markers.' );

$other_site = get_sites( array( 'site__not_in' => array( get_current_blog_id() ), 'number' => 1 ) )[0];
switch_to_blog( (int) $other_site->blog_id );
try {
	syndication_check( ! Settings::get( 'yahoo' )['enabled'], 'Feed configuration is isolated by site.' );
	global $wpdb;
	$fixture_title = 'Candidate budget fixture ' . $tag;
	$time = current_time( 'mysql' );
	$row = $wpdb->prepare( "(%s,'Short candidate body.','publish',%s,%s,'','','','')", $fixture_title, $time, $time );
	$inserted = $wpdb->query( "INSERT INTO $wpdb->posts (post_title,post_content,post_status,post_date,post_modified,post_excerpt,to_ping,pinged,post_content_filtered) VALUES " . implode( ',', array_fill( 0, 1001, $row ) ) );
	syndication_check( 1001 === $inserted, 'The disposable network has more plausible candidates than the feed budget.' );
	$fixture_ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_title=%s ORDER BY ID", $fixture_title ) ) );
	$query_args = array(
		'post_type' => 'post', 'post_status' => 'publish', 'post__in' => $fixture_ids, 'posts_per_page' => 30,
		'orderby' => array( 'modified' => 'DESC', 'ID' => 'DESC' ), 'no_found_rows' => true,
	);
	$loaded = iterator_to_array( $candidates->invoke( null, $query_args, 'post_modified', 'aol', true ) );
	syndication_check( count( array_unique( array_column( $loaded, 'ID' ) ) ) === 1000
		&& ! in_array( $fixture_ids[0], array_column( $loaded, 'ID' ), true ), 'Candidate pagination stops at 1,000 before loading the oldest plausible row.' );
	$latest = end( $fixture_ids );
	update_post_meta( $latest, '_evolve_syndication_article', array( 'partners' => array( 'aol' => array( 'selection' => 'exclude' ) ) ) );
	$loaded = array_column( iterator_to_array( $candidates->invoke( null, $query_args, 'post_modified', 'aol', false ) ), 'ID' );
	syndication_check( 1000 === count( $loaded ) && in_array( $fixture_ids[0], $loaded, true ) && ! in_array( $latest, $loaded, true ), 'Legacy opt-outs leave room for eligible content while the backfill is running.' );
} finally {
	restore_current_blog();
	wp_set_current_user( $admin );
}

WP_CLI::log( 'SYNDICATION_BROWSER_POST=' . $article_id );
WP_CLI::log( 'SYNDICATION_BROWSER_TAG=' . $tag_id );
