<?php
/** Exercise Amazon request shapes and a real WordPress editorial save without live credentials. */
use MSC\{AffiliateCardProfiles, AffiliateLists, AffiliateRetailers, AffiliateSchema, AmazonCatalog, ImageSearch, Reviews};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() ) {
	throw new RuntimeException( 'Use a disposable network with a super administrator.' );
}

function affiliate_check( bool $condition, string $message ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
	WP_CLI::log( 'PASS: ' . $message );
}

function affiliate_rest( string $method, string $path, array $fields ): WP_REST_Response {
	$request = new WP_REST_Request( $method, $path );
	foreach ( $fields as $key => $value ) { $request->set_param( $key, $value ); }
	return rest_do_request( $request );
}

$admin = get_current_user_id();
$tag = wp_generate_password( 8, false );
$author = wp_insert_user( array( 'user_login' => 'affiliate-author-' . $tag, 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$editor = wp_insert_user( array( 'user_login' => 'affiliate-editor-' . $tag, 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$item = wp_insert_post( array( 'post_type' => AffiliateLists::ITEM, 'post_title' => 'Our test headphones', 'post_content' => 'A travel pick with comfortable ear cushions.', 'post_status' => 'publish' ) );
$other = wp_insert_post( array( 'post_type' => AffiliateLists::ITEM, 'post_title' => 'Our test speakers ' . $tag, 'post_content' => 'A small speaker for a desk.', 'post_status' => 'publish' ) );
$draft = wp_insert_post( array( 'post_type' => AffiliateLists::ITEM, 'post_title' => 'Affiliate draft', 'post_status' => 'draft' ) );
$list = wp_insert_post( array( 'post_type' => AffiliateLists::TYPE, 'post_title' => 'Affiliate guide fixture', 'post_content' => 'This is the guide introduction.', 'post_author' => $author, 'post_status' => 'publish' ) );

$variants = array(
	'headphones' => array( 'Over-ear headphones with Bluetooth 5.3', 'Up to 30 hours of listening time. Active noise cancellation.', 'Battery life', 'Up to 30 hours' ),
	'display' => array( '27-inch 4K UHD desktop monitor', '144 Hz refresh rate with HDMI 2.1.', 'Refresh rate', '144 Hz' ),
	'game' => array( 'Adventure Deluxe Edition for PlayStation 5', 'Supports 1–4 players.', 'Platform', 'PlayStation 5' ),
	'gaming' => array( 'Gaming console with 1 TB SSD', 'Bluetooth 5.0 connectivity.', 'Storage', '1 TB' ),
	'video' => array( 'Adventure 4K Ultra HD Blu-ray SteelBook', 'Runtime: 124 minutes.', 'Runtime', '124 minutes' ),
	'book' => array( 'Adventure Paperback', 'Includes maps across 320 pages.', 'Pages', '320' ),
	'collectible' => array( 'Collectible action figure', 'Designed in 1:12 scale.', 'Scale', '1:12' ),
	'tech' => array( 'USB-C SSD', 'Transfers at up to 900 MB/s.', 'Transfer speed', 'up to 900 MB/s' ),
	'home' => array( 'Stainless Steel Blender', 'The jug holds 2 liters.', 'Capacity', '2 liters' ),
	'pet' => array( 'Adjustable dog harness', 'Weather-resistant nylon.', 'Material', 'nylon' ),
	'general' => array( 'Everyday item', 'Made for daily use.', 'Model', 'X10' ),
);
foreach ( $variants as $type => list( $name, $copy, $label, $value ) ) {
	$card = AffiliateCardProfiles::view( array( 'title' => $name, 'features' => array( $copy ), 'facts' => array( 'model' => 'X10' ) ), array() );
	affiliate_check( $type === $card['profile'] && in_array( array( 'label' => $label, 'value' => $value ), $card['specs'], true ), "$type shows its relevant product data." );
}
$book = AffiliateCardProfiles::catalog( array(
	'classifications' => array( 'binding' => array( 'displayValue' => 'Hardcover' ) ),
	'byLineInfo' => array( 'contributors' => array( array( 'name' => 'Example Writer', 'roleType' => 'author' ) ) ),
	'contentInfo' => array( 'pagesCount' => array( 'displayValue' => 320 ), 'publicationDate' => array( 'displayValue' => '2026-09-15T00:00:00Z' ) ),
) );
affiliate_check( array( 'author' => 'Example Writer', 'format' => 'Hardcover', 'pages' => '320', 'released' => '2026-09-15' ) === $book['facts'], 'Structured media fields retain contributors, format, pages, and release date.' );
affiliate_check( array() === AffiliateCardProfiles::view( array( 'title' => 'Product with unlisted specs' ), array( 'card_type' => 'display' ) )['specs'], 'Cards omit unknown specifications.' );
// A previous browser run leaves its mock account and product available for the editor.
if ( 'fixture-20' === AmazonCatalog::config()['tag'] ) {
	delete_option( AmazonCatalog::OPTION );
}
delete_transient( 'msc_amazon_item_' . hash( 'sha256', 'amazon.com|fixture-20|B000HZD168' ) );
delete_transient( 'msc_amazon_indexed_' . md5( 'amazon.com|B000HZD168' ) );
delete_transient( 'msc_amazon_short_' . md5( 'https://amzn.to/example' ) );
affiliate_check( ! AmazonCatalog::enabled(), 'Live lookup is off without site credentials.' );
$manual = AmazonCatalog::reference( 'https://www.amazon.com/dp/B000HZD168?tag=fixture-20' );
affiliate_check( $manual && 'https://www.amazon.com/dp/B000HZD168?tag=fixture-20' === AmazonCatalog::link( $manual ), 'A tagged Amazon product URL works without API credentials.' );
affiliate_check( null === AmazonCatalog::reference( 'https://example.com/dp/B000HZD168' ), 'Non-Amazon product URLs are rejected.' );

update_option( AmazonCatalog::OPTION, array( 'market' => 'amazon.com', 'tag' => 'fixture-20', 'client' => 'fixture-client-' . $tag, 'secret' => 'fixture-secret', 'version' => '3.1' ), false );
$catalog_config = AmazonCatalog::config();
update_site_option( 'msc_image_search_key', 'serper-fixture-key-' . $tag );
$google_request = array( 'post' => $item, 'query' => 'travel headphones', 'source' => 'google' );
$calls = array();
$google_calls = 0;
$photo_downloads = 0;
add_filter( 'pre_http_request', static function ( $prior, array $args, string $url ) use ( &$calls, &$google_calls, &$photo_downloads ) {
	if ( 'https://m.media-amazon.com/images/I/google-fixture.jpg' === $url ) {
		++$photo_downloads;
		$picture = imagecreatetruecolor( 32, 18 );
		imagejpeg( $picture, $args['filename'] );
		return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => '' );
	}
	if ( 'https://amzn.to/example' === $url ) {
		affiliate_check( 'HEAD' === $args['method'] && 0 === $args['redirection'], 'Short-link expansion does not automatically follow redirects.' );
		return array(
			'response' => array( 'code' => 302 ),
			'headers' => array( 'location' => 'https://www.amazon.com/dp/B000HZD168?tag=short-20' ),
		);
	}
	if ( 'https://amzn.to/badexample' === $url ) {
		return array( 'response' => array( 'code' => 302 ), 'headers' => array( 'location' => 'https://example.org/dp/B000HZD168' ) );
	}
	if ( 'https://google.serper.dev/images' === $url ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'images' => array(
			array( 'imageUrl' => 'https://m.media-amazon.com/images/I/wrong-fixture.jpg', 'link' => 'https://www.amazon.com/dp/B09B2SBHQK' ),
			array( 'imageUrl' => 'https://m.media-amazon.com/images/I/google-fixture.jpg', 'link' => 'https://www.amazon.com/dp/B000HZD168' ),
		) ) ) );
	}
	if ( 'https://google.serper.dev/search' === $url ) {
		++$google_calls;
		$payload = json_decode( $args['body'], true );
		affiliate_check( in_array( $payload['q'], array( 'travel headphones site:amazon.com', 'B000HZD168 site:amazon.com' ), true ) && ImageSearch::key() === $args['headers']['X-API-KEY'], 'Google product discovery scopes the query to the configured marketplace using the shared key.' );
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'organic' => array(
			array( 'title' => 'Google fixture headphones', 'link' => 'https://www.amazon.com/dp/B000HZD168?tag=external-20', 'snippet' => 'Headphones with a carrying case.' ),
			array( 'title' => 'Duplicate listing', 'link' => 'https://www.amazon.com/gp/product/B000HZD168' ),
			array( 'title' => 'Wrong marketplace', 'link' => 'https://www.amazon.co.uk/dp/B09B2SBHQK' ),
			array( 'title' => 'Lookalike domain', 'link' => 'https://www.amazon.com.example.org/dp/B09B2SBHQK' ),
		) ) ) );
	}
	if ( ! in_array( $url, array( 'https://api.amazon.com/auth/o2/token', 'https://creatorsapi.amazon/catalog/v1/getItems', 'https://creatorsapi.amazon/catalog/v1/searchItems' ), true ) ) { return $prior; }
	$payload = json_decode( $args['body'], true );
	$calls[] = $url;
	if ( 'https://api.amazon.com/auth/o2/token' === $url ) {
		affiliate_check( 'client_credentials' === $payload['grant_type'] && 'creatorsapi::default' === $payload['scope'], 'Amazon OAuth request matches the Creators API.' );
		$body = array( 'access_token' => 'fixture-token', 'expires_in' => 3600 );
	} else {
		affiliate_check( 'Bearer fixture-token' === $args['headers']['Authorization'] && 'www.amazon.com' === $args['headers']['x-marketplace'], 'Amazon catalog calls use the configured marketplace and access token.' );
		affiliate_check( 'fixture-20' === $payload['partnerTag'], 'Amazon catalog calls use the site Associates tag.' );
		affiliate_check( ! array_diff( array( 'itemInfo.classifications', 'itemInfo.productInfo', 'itemInfo.contentInfo', 'itemInfo.technicalInfo' ), $payload['resources'] ), 'Catalog requests include documented identification and spec resources.' );
		$product = array(
			'asin' => 'B000HZD168', 'detailPageURL' => 'https://www.amazon.com/dp/B000HZD168?tag=fixture-20&linkCode=ogi',
			'itemInfo' => array(
				'title' => array( 'displayValue' => 'Manufacturer product title' ),
				'byLineInfo' => array( 'brand' => array( 'displayValue' => 'Test Manufacturer' ) ),
				'classifications' => array( 'productGroup' => array( 'displayValue' => 'Headphones' ) ),
				'features' => array( 'displayValues' => array( 'Travel carrying case', 'Up to 30 hours of listening time with Bluetooth 5.3.' ) ),
			),
			'images' => array( 'primary' => array( 'large' => array( 'url' => 'https://m.media-amazon.com/images/I/fixture.jpg' ) ) ),
		);
		if ( 'https://creatorsapi.amazon/catalog/v1/getItems' === $url ) {
			affiliate_check( array( 'B000HZD168' ) === $payload['itemIds'] && 'ASIN' === $payload['itemIdType'], 'Product URLs and ASINs go through GetItems.' );
			$body = array( 'itemResults' => array( 'items' => array( $product ) ) );
		} elseif ( 'https://creatorsapi.amazon/catalog/v1/searchItems' === $url ) {
			affiliate_check( 'travel headphones' === $payload['keywords'], 'Product names go through SearchItems.' );
			$body = array( 'searchResult' => array( 'items' => array( $product ) ) );
		} else {
			return new WP_Error( 'unexpected_request', 'Unexpected HTTP request in affiliate fixture.' );
		}
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( $body ) );
}, 10, 3 );

wp_set_current_user( $author );
affiliate_check( ! current_user_can( 'edit_post', $list ), 'Authors cannot edit Affiliate Posts through the native editor.' );
$denied = affiliate_rest( 'POST', '/msc/v1/affiliate-items/amazon', array( 'post' => $item, 'query' => $manual['asin'] ) );
affiliate_check( 403 === $denied->get_status(), 'Authors cannot run Amazon lookup.' );
affiliate_check( 403 === affiliate_rest( 'POST', '/msc/v1/affiliate-items/amazon', $google_request )->get_status(), 'Authors cannot use the Google lookup fallback.' );
wp_set_current_user( $editor );
update_option( AmazonCatalog::OPTION, array( 'market' => 'amazon.com', 'tag' => 'fixture-20' ), false );
$google = affiliate_rest( 'POST', '/msc/v1/affiliate-items/amazon', $google_request );
$products = $google->get_data();
affiliate_check( ! AmazonCatalog::enabled() && 200 === $google->get_status() && 1 === count( $products ) && 'B000HZD168' === $products[0]['asin'], 'Google finds one valid Amazon listing without Creators API credentials.' );
affiliate_check( 'https://www.amazon.com/dp/B000HZD168' === $products[0]['link'], 'Google results drop the source tracking tag.' );
affiliate_check( 200 === affiliate_rest( 'POST', '/msc/v1/affiliate-items/amazon', $google_request )->get_status() && 1 === $google_calls, 'Repeat Google searches reuse cached results.' );
$short = affiliate_rest( 'POST', '/msc/v1/affiliate-items/amazon', array( 'post' => $item, 'query' => 'https://amzn.to/example', 'source' => 'url' ) );
$short_product = $short->get_data()[0] ?? array();
affiliate_check( 200 === $short->get_status() && 'https://www.amazon.com/dp/B000HZD168?tag=short-20' === ( $short_product['reference'] ?? null ), 'URL import expands a SiteStripe short link and retains its affiliate tag.' );
affiliate_check( 'Headphones with a carrying case.' === ( $short_product['description'] ?? null ) && 'https://m.media-amazon.com/images/I/google-fixture.jpg' === ( $short_product['image'] ?? null ), 'URL import finds only the matching product preview when Creators API is unavailable.' );
affiliate_check( is_wp_error( AmazonCatalog::import_url( 'https://amzn.to/badexample' ) ), 'Short links to other hosts are rejected.' );
$indexed_item = wp_insert_post( array( 'post_type' => AffiliateLists::ITEM, 'post_title' => 'Indexed headphones', 'post_status' => 'publish' ) );
$indexed_ref = AmazonCatalog::reference( $short_product['reference'] );
$indexed_ref['source'] = 'google';
affiliate_check( AffiliateLists::save_product( get_post( $indexed_item ), $indexed_ref ), 'An item can use the exact indexed listing.' );
$indexed_card = do_shortcode( '[affiliate_item id="' . $indexed_item . '"]' );
affiliate_check( str_contains( $indexed_card, 'google-fixture.jpg' ) && str_contains( $indexed_card, 'tag=short-20' ), 'The published card automatically uses the Amazon listing image and affiliate tag.' );
$photo_form = $_POST;
$_POST['msc_affiliate_nonce'] = wp_create_nonce( 'msc_affiliate_editor_' . $indexed_item );
$_POST['msc_amazon_reference'] = $short_product['reference'];
$_POST['msc_amazon_source'] = 'google';
try {
	wp_update_post( array( 'ID' => $indexed_item, 'post_title' => 'Indexed headphones saved' ), true );
	$local_photo = (int) get_post_thumbnail_id( $indexed_item );
	affiliate_check( $local_photo > 0 && is_readable( get_attached_file( $local_photo ) )
		&& $indexed_item === wp_get_post_parent_id( $local_photo ), 'Saving an affiliate item creates a local featured image.' );
	$photo_cache = 'msc_amazon_indexed_' . md5( $indexed_ref['market'] . '|' . $indexed_ref['asin'] );
	$present = get_transient( $photo_cache );
	delete_transient( $photo_cache );
	$live_card = do_shortcode( '[affiliate_item id="' . $indexed_item . '"]' );
	affiliate_check( str_contains( $live_card, '/wp-content/uploads/' ) && ! str_contains( $live_card, 'google-fixture.jpg' ), 'Published cards keep their local image after the provider cache is cleared.' );
	wp_update_post( array( 'ID' => $indexed_item, 'post_title' => 'Indexed headphones resaved' ), true );
	affiliate_check( $local_photo === (int) get_post_thumbnail_id( $indexed_item ) && 1 === $photo_downloads, 'Resaving an unchanged affiliate item does not download another copy.' );
	set_transient( $photo_cache, $present, HOUR_IN_SECONDS );
} finally {
	$_POST = $photo_form;
}
update_option( AmazonCatalog::OPTION, $catalog_config, false );
$search = affiliate_rest( 'POST', '/msc/v1/affiliate-items/amazon', array( 'post' => $item, 'query' => 'travel headphones' ) );
affiliate_check( 200 === $search->get_status() && 'Manufacturer product title' === $search->get_data()[0]['title'], 'An editor can preview results from a title search.' );
delete_transient( 'msc_amazon_request_in_flight' );
$lookup = AmazonCatalog::lookup( $manual['asin'], true );
affiliate_check( is_array( $lookup ) && $manual['asin'] === $lookup[0]['asin'], 'An ASIN lookup parses the provider response.' );
affiliate_check( 3 === count( $calls ), 'The token is reused across catalog requests.' );
$imported = AmazonCatalog::import_url( 'https://www.amazon.com/dp/B000HZD168?tag=fixture-20' );
affiliate_check( is_array( $imported ) && 'catalog' === $imported[0]['source'] && 'headphones' === $imported[0]['profile'] && 'Up to 30 hours' === $imported[0]['facts']['battery'], 'A pasted URL previews licensed Amazon product details.' );
affiliate_check( $imported[0]['link'] === $lookup[0]['link'] && ! str_contains( $imported[0]['reference'], 'linkCode' ),
	'Imports preview the provider link while keeping temporary tracking parameters out of the product reference.' );
affiliate_check( AffiliateLists::save_product( get_post( $item ), $manual ), 'The approved product can be saved.' );
affiliate_check( true === AffiliateLists::save_photo( get_post( $item ) ) && ! get_post_thumbnail_id( $item )
	&& 1 === $photo_downloads, 'Creators API artwork remains source-hosted.' );
affiliate_check( AffiliateLists::save_product( get_post( $other ), AmazonCatalog::reference( 'B09B2SBHQK' ) ), 'A manually entered item can be saved.' );
$selection = array( array( 'id' => $item, 'label' => 'Best for travel' ), array( 'id' => $other, 'label' => 'Best for a desk' ) );
$saved = affiliate_rest( 'POST', '/wp/v2/msc_item_list/' . $list, array( AffiliateLists::FIELD => $selection ) );
affiliate_check( 200 === $saved->get_status() && $selection === AffiliateLists::entries( $list ), 'An editor can save item order and pick labels.' );
$invalid = affiliate_rest( 'POST', '/wp/v2/msc_item_list/' . $list, array( AffiliateLists::FIELD => array( array( 'id' => $draft ) ) ) );
affiliate_check( 400 === $invalid->get_status() && $selection === AffiliateLists::entries( $list ), 'A draft item cannot replace the saved list.' );

$shortcode = '[affiliate_item id="' . $item . '"]';
$html = do_shortcode( $shortcode );
affiliate_check( ! str_contains( $html, 'Test Manufacturer' ) && str_contains( $html, 'linkCode=ogi' ), 'The shortcode keeps the provider affiliate URL without a redundant brand line.' );
affiliate_check( 'Test Manufacturer' === AffiliateLists::editor_card( get_post( $item ) )['brand'], 'The editor retains the imported brand.' );
affiliate_check( str_contains( $html, 'data-profile="headphones"' ) && str_contains( $html, 'Battery life' ) && str_contains( $html, 'Up to 30 hours' ), 'The shortcode uses the same enriched headphone card.' );
affiliate_check( str_contains( $html, 'Amazon Associate' ) && str_contains( $html, 'rel="sponsored nofollow"' ), 'The product card includes an affiliate disclosure and a sponsored link.' );
affiliate_check( '' === do_shortcode( '[affiliate_item id="' . $draft . '"]' ), 'The shortcode hides a draft item.' );
affiliate_check( 3 === count( $calls ), 'Rendering uses the product cache without a blocking Amazon request.' );

// Model a response that still knows the listing but has stopped reporting its image.
$partial_ref = AmazonCatalog::reference( 'https://www.amazon.com/dp/B000HZD168?tag=short-20' );
$indexed_key = 'msc_amazon_indexed_' . md5( 'amazon.com|B000HZD168' );
$serper_fingerprint = hash( 'sha256', ImageSearch::key() );
$image_results_key = 'msc_product_search_' . hash( 'sha256', $serper_fingerprint . '|B000HZD168 site:amazon.com|1' );
set_site_transient( $image_results_key, array(), MINUTE_IN_SECONDS );
$without_image = AmazonCatalog::indexed_product( $partial_ref );
affiliate_check( is_array( $without_image ) && empty( $without_image['image'] )
	&& str_contains( AmazonCatalog::product_data( $partial_ref )['image'] ?? '', 'google-fixture.jpg' ), 'A partial refresh keeps the previous exact photo until its existing cache expiry.' );
delete_transient( $indexed_key );
delete_site_transient( $image_results_key );
affiliate_check( AmazonCatalog::can_refresh( $partial_ref ) && AmazonCatalog::refresh_product( $partial_ref )
	&& str_contains( AmazonCatalog::product_data( $partial_ref )['image'] ?? '', 'google-fixture.jpg' ), 'Older saved products can recover an expired photo without a saved provider flag.' );

$recover = wp_insert_post( array( 'post_type' => AffiliateLists::ITEM, 'post_title' => 'Recovered indexed headphones', 'post_status' => 'publish' ) );
affiliate_check( AffiliateLists::save_product( get_post( $recover ), $partial_ref ), 'An older item can be configured for indexed refresh.' );
delete_transient( $indexed_key );
wp_set_current_user( 0 );
try { do_action( AffiliateLists::REFRESH, $recover ); }
finally { wp_set_current_user( $editor ); }
$recovered_photo = (int) get_post_thumbnail_id( $recover );
affiliate_check( $recovered_photo > 0 && $recover === wp_get_post_parent_id( $recovered_photo )
	&& is_readable( get_attached_file( $recovered_photo ) ), 'The scheduled refresh persists the recovered image without an editor session.' );

wp_set_current_user( $admin );
$story = wp_insert_post( array( 'post_title' => 'Affiliate shortcode fixture', 'post_content' => $shortcode, 'post_status' => 'publish' ) );
$items_block = '<!-- wp:' . AffiliateLists::BLOCK . ' /-->';
$duplicate_body = '<!-- wp:paragraph --><p>Intro stays above the list.</p><!-- /wp:paragraph -->'
	. $items_block
	. '<!-- wp:group --><div class="wp-block-group">' . $items_block . '</div><!-- /wp:group -->'
	. '<!-- wp:paragraph --><p>The closing paragraph stays below the list.</p><!-- /wp:paragraph -->';
$duplicate_list = wp_insert_post( array(
	'post_type' => AffiliateLists::TYPE, 'post_title' => 'Repeated affiliate post blocks',
	'post_content' => $duplicate_body, 'post_status' => 'publish',
) );
add_post_meta( $duplicate_list, '_msc_item_list_entries', array( ...$selection, array( 'id' => $item, 'label' => 'Later duplicate' ) ) );
affiliate_check( $selection === AffiliateLists::entries( $duplicate_list ), 'Older repeated item IDs preserve the first label and position.' );
$previous_post = $GLOBALS['post'] ?? null;
$GLOBALS['post'] = get_post( $duplicate_list );
for ( $attempt = 0; $attempt < 2; ++$attempt ) {
	$body = apply_filters( 'the_content', $duplicate_body );
	affiliate_check( 1 === substr_count( $body, 'aria-label="Recommended items"' ), 'Each content render shows the product list once, even with a nested duplicate block.' );
	affiliate_check( 1 === substr_count( $body, 'msc-shopping-disclosure' ) && strpos( $body, 'msc-shopping-disclosure' ) > strpos( $body, 'The closing paragraph' ),
		'The disclosure follows the closing text of an Affiliate Post.' );
}
$GLOBALS['post'] = $previous_post;
$hardware_review = wp_insert_post( array(
	'post_type' => 'msc_review', 'post_title' => 'Travel Headphones Hardware Review ' . $tag, 'post_status' => 'publish',
	'post_author' => $admin, 'post_content' => 'An editorial test of fit, playback and travel use.',
	'meta_input' => array( '_msc_review_score' => '8.5', '_msc_review_verdict' => 'Comfortable on long trips.',
		'_msc_review_pros' => "Good battery life\nFolds flat", '_msc_review_cons' => 'Bulky case' ),
) );
update_field( 'field_msc_review_item', $item, $hardware_review );
affiliate_check( 'affiliate:' . $item === get_post_meta( $hardware_review, '_msc_review_item', true )
	&& $item === (int) get_field( 'field_msc_review_item', $hardware_review ), 'ACF saves and reloads a hardware product as the review subject.' );
affiliate_check( Reviews::affiliate_review( $item )?->ID === $hardware_review, 'Cards find the published hardware review automatically.' );
foreach ( array( '10' => 'gold', '9.5' => 'gold', '9' => 'silver', '8.5' => 'bronze', '8' => '' ) as $score => $medal ) {
	update_post_meta( $hardware_review, '_msc_review_score', (string) $score );
	$review_card = AffiliateLists::editor_card( get_post( $item ) )['review'];
	affiliate_check( $medal === $review_card['award'], "The score $score uses its correct medal treatment on the item card." );
}
update_post_meta( $hardware_review, '_msc_review_score', '8.5' );
affiliate_check( ! Reviews::set_selected_review( $item, $story ), 'An ordinary post cannot be selected as a Review.' );
affiliate_check( Reviews::set_selected_review( $other, $hardware_review ), 'A related published review can be selected manually.' );
$related = AffiliateLists::editor_card( get_post( $other ) )['review'];
affiliate_check( $related['url'] === get_permalink( $hardware_review ) && '' === $related['score'], 'A related review links without assigning a score to another product.' );
affiliate_check( Reviews::set_selected_review( $other, 0 ), 'The manual review can be cleared.' );
$hardware_schema = array_column( AffiliateSchema::nodes( get_post( $hardware_review ) ), null, '@type' );
affiliate_check( 'B000HZD168' === $hardware_schema['Product']['asin'] && 8.5 === $hardware_schema['Review']['reviewRating']['ratingValue']
	&& 2 === count( $hardware_schema['Review']['positiveNotes']['itemListElement'] )
	&& $hardware_schema['Product']['@id'] === $hardware_schema['Review']['itemReviewed']['@id'], 'Hardware review schema describes the product, review score, and pros.' );
$list_nodes = AffiliateSchema::nodes( get_post( $duplicate_list ) );
$of_type = static fn( array $nodes, string $type ): array => array_values( array_filter( $nodes, static fn( $node ) => $type === $node['@type'] ) );
$list_node = $of_type( $list_nodes, 'ItemList' )[0];
affiliate_check( 2 === $list_node['numberOfItems'] && array( 1, 2 ) === array_column( $list_node['itemListElement'], 'position' )
	&& 2 === count( $of_type( $list_nodes, 'Product' ) ), 'The structured list contains each displayed product once in order.' );
affiliate_check( 1 === count( $of_type( AffiliateSchema::nodes( get_post( $story ) ), 'Product' ) ), 'An affiliate shortcode supplies Product data on an ordinary article.' );

$third = wp_insert_post( array(
	'post_type' => AffiliateLists::ITEM, 'post_title' => 'Travel case ' . $tag,
	'post_content' => 'A light case for the commute.', 'post_status' => 'publish',
) );
$case_ref = AmazonCatalog::reference( 'B00CASE123' );
$case_ref['details']['brand'] = 'Journey ' . $tag;
AffiliateLists::save_product( get_post( $third ), $case_ref );
AffiliateLists::save_editorial( $third, array( 'pros' => 'Easy to pack', 'cons' => 'One size only' ) );
foreach ( array( 'Stand', 'Cable', 'Charger' ) as $name ) {
	wp_insert_post( array( 'post_type' => AffiliateLists::ITEM, 'post_title' => $name . ' ' . $tag, 'post_status' => 'publish' ) );
}
$protected = wp_insert_post( array(
	'post_type' => AffiliateLists::ITEM, 'post_title' => 'Private case ' . $tag, 'post_status' => 'publish', 'post_password' => $tag,
) );
$article = wp_insert_post( array(
	'post_title' => 'Shopping in a regular article ' . $tag, 'post_author' => $author, 'post_status' => 'publish',
	'post_content' => '<!-- wp:paragraph --><p>Start of the article.</p><!-- /wp:paragraph -->',
) );
$library = static fn( array $params = array() ) => affiliate_rest( 'GET', '/msc/v1/affiliate-items/library', $params + array( 'post' => $article ) );
wp_set_current_user( $author );
affiliate_check( 403 === $library()->get_status(), 'Authors cannot browse the library even in their own article.' );
wp_set_current_user( $editor );
$manual_search = $library( array( 'q' => 'journey ' . $tag ) )->get_data();
affiliate_check( array( $third ) === array_column( $manual_search['items'], 'id' ), 'The article picker matches a saved brand even when the title omits it.' );
affiliate_check( in_array( $item, array_column( $library( array( 'q' => 'manufacturer' ) )->get_data()['items'], 'id' ), true )
	&& in_array( $item, array_column( affiliate_rest( 'GET', '/msc/v1/affiliate-items/search', array( 'post' => $list, 'q' => 'manufacturer' ) )->get_data(), 'id' ), true ),
	'Both pickers find the current catalog brand without a new lookup.' );
$case_ref['details']['brand'] = 'Packlight ' . $tag;
AffiliateLists::save_product( get_post( $third ), $case_ref );
affiliate_check( ! $library( array( 'q' => 'journey ' . $tag ) )->get_data()['items'], 'Brand edits replace old search matches immediately.' );
AffiliateLists::save_product( get_post( $third ), array() );
$page_one = $library()->get_data();
$page_two = $library( array( 'page' => 2 ) )->get_data();
affiliate_check( $page_one['more'] && ! array_intersect( array_column( $page_one['items'], 'id' ), array_column( $page_two['items'], 'id' ) )
	&& in_array( $third, array_column( $page_one['items'], 'id' ), true ), 'The library opens with published choices and pages without repeating them.' );
affiliate_check( array( $third ) === array_column( $library( array( 'q' => get_the_title( $third ) ) )->get_data()['items'], 'id' )
	&& array( $item ) === array_column( $library( array( 'include' => "$protected,$draft,$item" ) )->get_data()['items'], 'id' ),
	'Editors can filter items by name and reload only published, unprotected products.' );
affiliate_check( 400 === $library( array( 'include' => "$item,$other,$third,$draft" ) )->get_status()
	&& 403 === $library( array( 'post' => $third ) )->get_status(), 'The article preview accepts at most three items and requires an editable regular post.' );
wp_set_current_user( $admin );

$group = static fn( array $entries, string $layout ) => get_comment_delimited_block_content(
	AffiliateLists::BLOCK, array( 'items' => $entries, 'cardLayout' => $layout ), ''
);
$entries = array( ...$selection, array( 'id' => $third ) );
$matrix = '';
$GLOBALS['post'] = get_post( $article );
foreach ( array( 'compact', 'normal', 'expanded' ) as $layout ) {
	$sample = clone $GLOBALS['post'];
	$sample->post_content = $group( array( $selection[0] ), $layout );
	$schema = $of_type( AffiliateSchema::nodes( $sample ), 'Product' )[0];
	affiliate_check( ( 'compact' !== $layout ) === isset( $schema['description'] )
		&& ( 'expanded' === $layout ) === isset( $schema['additionalProperty'] ), "$layout product data matches the visible details." );
	foreach ( range( 1, 3 ) as $count ) {
		$block = $group( array_slice( $entries, 0, $count ), $layout );
		$markup = do_blocks( $block );
		affiliate_check( str_contains( $markup, 'data-layout="' . $layout . '" data-count="' . $count . '"' )
			&& ! str_contains( $markup, 'Test Manufacturer' )
			&& $count === substr_count( $markup, 'class="msc-shopping-title"' )
			&& 1 === substr_count( $markup, 'Amazon Associate' ) && str_contains( $markup, 'rel="sponsored nofollow"' )
			&& ( 'compact' !== $layout ) === str_contains( $markup, 'msc-shopping-summary' )
			&& ( 'expanded' === $layout ) === str_contains( $markup, 'msc-shopping-specs' )
			&& ( 'expanded' === $layout && 3 === $count ) === str_contains( $markup, 'Easy to pack' ),
			"$layout renders $count items with the correct details and one disclosure." );
		$matrix .= 3 === $count ? '<!-- wp:group --><div class="wp-block-group">' . $block . '</div><!-- /wp:group -->' : $block;
	}
}
$partial = do_blocks( $group( array( array( 'id' => $third ), array( 'id' => $draft ), array( 'id' => $protected ) ), 'compact' ) );
affiliate_check( str_contains( $partial, 'data-count="1"' ) && ! str_contains( $partial, 'Amazon Associate' )
	&& '' === do_blocks( $group( array( array( 'id' => $draft ), array( 'id' => $article ) ), 'normal' ) )
	&& '' === do_blocks( $group( array( ...$entries, array( 'id' => $indexed_item ) ), 'normal' ) )
	&& str_contains( do_blocks( $group( array( $selection[0], $selection[0] ), 'compact' ) ), 'data-count="1"' ),
	'Invalid, duplicate and unavailable selections never produce extra cards, disclosures or empty rows.' );
$GLOBALS['post'] = $previous_post;
$matrix_id = wp_insert_post( wp_slash( array( 'post_title' => 'Affiliate layouts ' . $tag, 'post_content' => $matrix, 'post_status' => 'publish' ) ) );
$nodes = AffiliateSchema::nodes( get_post( $matrix_id ) );
affiliate_check( 3 === count( $of_type( $nodes, 'Product' ) ) && 1 === count( $of_type( $nodes, 'Review' ) ) && ! $of_type( $nodes, 'ItemList' ),
	'Repeated and nested article blocks supply unique products and reviews without adding a ranked list.' );
affiliate_check( 'Test Manufacturer' === $of_type( $nodes, 'Product' )[0]['brand']['name'], 'Product schema retains the catalog brand.' );

$store = array( 'name' => 'Audio & More', 'url' => 'https://retailer.example/product?ref=example&item=345%2F6', 'logo' => $local_photo );
$another = array( 'name' => 'Sound Shop', 'url' => 'https://store.example/p/3?src=partner', 'logo' => 0 );
affiliate_check( AffiliateRetailers::save( $item, array( $store, $another ) ), 'An Amazon item can also link to multiple retailers.' );
$mixed = html_entity_decode( do_shortcode( $shortcode ) );
affiliate_check( 3 === substr_count( $mixed, 'class="msc-shopping-link"' ) && 4 === substr_count( $mixed, 'rel="sponsored nofollow"' )
	&& str_contains( $mixed, 'available-at-amazon.png' ) && str_contains( $mixed, wp_get_attachment_image_url( $local_photo, 'medium' ) )
	&& str_contains( $mixed, $store['url'] ) && str_contains( $mixed, 'Sound Shop' ) && str_contains( $mixed, 'linkCode=ogi' )
	&& 1 === substr_count( $mixed, 'msc-shopping-disclosure' ) && str_contains( $mixed, 'commission' ) && str_contains( $mixed, 'Amazon Associate' ),
	'All retailer URLs, logos, name fallbacks and disclosures render together without losing tracking parameters.' );
$preview = AffiliateLists::editor_card( get_post( $item ) )['retailers'];
affiliate_check( array( 'Amazon', $store['name'], $another['name'] ) === array_column( $preview, 'name' )
	&& ! array_column( $preview, 'url' ), 'Previews keep retailer order without embedding tracking URLs.' );
foreach ( array( array( 'url' => 'javascript:alert(1)' ), array( 'url' => 'https://name@shop.example/' ), array( 'logo' => $article ), array( 'name' => '' ) ) as $invalid ) {
	affiliate_check( ! AffiliateRetailers::save( $item, array( $another, $invalid + $store ) )
		&& array( $store, $another ) === AffiliateRetailers::saved( $item ), 'Invalid retailer details leave all previous offers intact.' );
}
affiliate_check( AffiliateRetailers::save( $third, array( $another ) ) && AffiliateRetailers::save( $item, array() ), 'Items can use only custom retailers or remove all extra offers.' );
$custom = do_shortcode( '[affiliate_item id="' . $third . '"]' );
$GLOBALS['post'] = get_post( $matrix_id );
$article_html = apply_filters( 'the_content', $matrix . "\n\n" . $shortcode . "\n\n<p>Final thoughts.</p>" );
affiliate_check( 9 === substr_count( $article_html, 'msc-shopping-guide--inline' ) && 1 === substr_count( $article_html, 'msc-shopping-guide--embed' )
	&& 1 === substr_count( $article_html, 'msc-shopping-disclosure' ) && 1 === substr_count( $article_html, 'Amazon Associate' )
	&& 1 === substr_count( $article_html, 'commission' ) && strpos( $article_html, 'msc-shopping-disclosure' ) > strpos( $article_html, 'Final thoughts.' ),
	'All nine groups and a shortcode share one disclosure for both retailer types after the article text.' );
$was_feed = $GLOBALS['wp_query']->is_feed;
try {
	$GLOBALS['wp_query']->is_feed = true;
	$feed_html = apply_filters( 'the_content', '<p>Editorial lead.</p>' . $matrix . $shortcode . '<p>Final thoughts.</p>' );
	affiliate_check( str_contains( $feed_html, 'Editorial lead.' ) && str_contains( $feed_html, 'Final thoughts.' )
		&& ! str_contains( $feed_html, 'msc-shopping-' ) && ! str_contains( $feed_html, 'affiliate_item' ),
		'WordPress feeds keep editorial paragraphs without product groups, shortcodes or disclosures.' );
} finally {
	$GLOBALS['wp_query']->is_feed = $was_feed;
}
affiliate_check( ! str_contains( apply_filters( 'the_content', $group( array( array( 'id' => $draft ) ), 'compact' ) ), 'msc-shopping-disclosure' ),
	'An article with only unavailable products inherits no disclosure.' );
$GLOBALS['post'] = $previous_post;
affiliate_check( str_contains( $custom, 'commission' ) && str_contains( $custom, $another['url'] ) && ! str_contains( $custom, 'Amazon' )
	&& AffiliateRetailers::save( $third, array() ), 'A card with only a custom retailer uses a general disclosure.' );

WP_CLI::log( 'AFFILIATE_FIXTURE=' . wp_json_encode( array(
	'article' => $article, 'matrix' => $matrix_id, 'third_title' => get_the_title( $third ),
	'speaker_title' => get_the_title( $other ), 'review_title' => get_the_title( $hardware_review ),
	'list' => $list, 'list_url' => get_permalink( $list ), 'story' => $story, 'item' => $item, 'other' => $other, 'duplicate_list' => $duplicate_list, 'review' => $hardware_review, 'review_url' => get_permalink( $hardware_review ),
) ) );
