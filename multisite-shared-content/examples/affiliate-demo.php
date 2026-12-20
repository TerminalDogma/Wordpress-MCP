<?php
/** Install a local, editable ComingSoon article without changing the site's Amazon settings. */
use MSC\{AffiliateLists, AmazonCatalog, NetworkSites};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! is_multisite()
	|| ! current_user_can( 'manage_network_options' ) || 'a' !== NetworkSites::key( get_site()->path )
	|| 'a' !== get_option( 'msc_site_identity' ) || ! post_type_exists( AffiliateLists::ITEM ) ) {
	throw new RuntimeException( 'Run this preview as a network administrator on the local ComingSoon site.' );
}

$products = array(
	'B0CQKLS4RP' => array(
		'title' => 'Sony DualSense Wireless Controller (White)', 'brand' => 'Sony', 'label' => 'For PS5',
		'platform' => 'PlayStation 5', 'connection' => 'Bluetooth, USB-C',
		'blurb' => 'Pull back a bow in a supported PS5 game and the triggers push back as the string tightens.',
		'features' => array( 'A built-in microphone lets you chat without a headset.', 'Tap the mute button to turn the microphone off.' ),
		'pros' => 'Precise haptic feedback', 'cons' => 'Trigger effects depend on the game',
		'illustration' => 'dualsense.png', 'photo' => '3/3c/Playstation_DualSense_Controller.png', 'author' => 'Alex Cochrane',
	),
	'B08DF248LD' => array(
		'title' => 'Microsoft Xbox Wireless Controller (Carbon Black)', 'brand' => 'Microsoft', 'label' => 'For Xbox',
		'platform' => 'Xbox Series X|S, Xbox One', 'connection' => 'Xbox Wireless, Bluetooth, USB-C',
		'blurb' => 'Switch between the living room and a Windows PC with the same controller. Pair over Bluetooth or plug in a USB-C cable.',
		'features' => array( 'The Share button captures clips and screenshots on Xbox.', 'A 3.5 mm jack takes a wired headset.' ),
		'pros' => 'Easy-to-swap AA batteries', 'cons' => 'Rechargeable pack sold separately',
		'illustration' => 'xbox.png', 'photo' => 'c/cb/Xbox_Series_Controller_Carbon_Black.jpg', 'author' => 'uKER',
	),
	'B01NAWKYZ0' => array(
		'title' => 'Nintendo Switch Pro Controller', 'brand' => 'Nintendo', 'label' => 'For Switch',
		'platform' => 'Nintendo Switch', 'connection' => 'Bluetooth, USB-C',
		'blurb' => 'For docked play, the full-size grips and dedicated D-pad give you a different feel from a pair of Joy-Con controllers.',
		'features' => array( 'Motion controls let you fine-tune your aim in compatible games.', 'An NFC reader scans amiibo figures.' ),
		'pros' => 'Built-in rechargeable battery', 'cons' => 'No headphone jack',
		'illustration' => 'switch.png', 'photo' => 'd/d5/Nintendo-Switch-Pro-Controller-FL.jpg', 'author' => 'Evan-Amos', 'public_domain' => true,
	),
);

$slug = 'affiliate-layout-preview';
$marker = '_msc_affiliate_demo';
$find = static function ( string $type, string $key ) use ( $marker ): ?WP_Post {
	$posts = get_posts( array(
		'post_type' => $type, 'post_status' => get_post_stati(), 'posts_per_page' => 2,
		'meta_key' => $marker, 'meta_value' => $key,
	) );
	if ( count( $posts ) > 1 || ( $posts && 'publish' !== $posts[0]->post_status ) ) {
		WP_CLI::error( 'Resolve the duplicate or unpublished preview entry for ' . $key . ' before rerunning.' );
	}
	return $posts[0] ?? null;
};
$insert = static function ( string $key, array $fields ) use ( $marker ): WP_Post {
	$id = wp_insert_post( wp_slash( $fields + array(
		'post_status' => 'publish', 'comment_status' => 'closed', 'ping_status' => 'closed',
		'meta_input' => array( $marker => $key, '_evolve_demo_content' => '1' ),
	) ), true );
	if ( is_wp_error( $id ) ) { WP_CLI::error( $id ); }
	return get_post( $id );
};
$article = $find( 'post', $slug );
if ( ! $article && get_page_by_path( $slug, OBJECT, array( 'post', 'page' ) ) ) {
	WP_CLI::error( 'A different post already uses the preview slug. No changes made.' );
}
$test = '' === AmazonCatalog::tag( AmazonCatalog::config()['tag'] );
$test_tag = 'msc-preview-test-20';
$tracking = $test ? "Test tracking only. The Amazon links use the placeholder tag $test_tag." : 'Amazon links use the Associates tag configured on this site.';
if ( $test ) { WP_CLI::warning( $tracking ); } else { WP_CLI::log( $tracking ); }

// Prefer the Commons photo. Offline installations get a bundled illustration in the Media Library.
$import_image = static function ( WP_Post $item, array $product ): void {
	$filename = basename( $product['photo'] );
	$license = ! empty( $product['public_domain'] ) ? 'public domain' : '<a href="https://creativecommons.org/licenses/by-sa/4.0/">CC BY-SA 4.0</a>';
	$credit = '<a href="https://commons.wikimedia.org/wiki/File:' . $filename . '">' . $product['author'] . '</a> (' . $license . ')';
	$url = 'https://upload.wikimedia.org/wikipedia/commons/thumb/' . $product['photo'] . '/960px-' . $filename;
	$sideload = static function ( string $tmp, string $name, string $caption ) use ( $item ): int|WP_Error {
		$file = array( 'name' => $name, 'tmp_name' => $tmp );
		$id = media_handle_sideload( $file, $item->ID, $item->post_title, array( 'post_excerpt' => $caption ) );
		if ( is_wp_error( $id ) && file_exists( $tmp ) ) { wp_delete_file( $tmp ); }
		return $id;
	};
	$tmp = download_url( $url, 10 );
	$photo = is_wp_error( $tmp ) ? $tmp : $sideload( $tmp, $filename, $credit );
	if ( is_wp_error( $photo ) ) {
		WP_CLI::log( 'Photo unavailable. Using the bundled illustration for ' . $item->post_title . '.' );
		$filename = $product['illustration'];
		$tmp = wp_tempnam( $filename );
		if ( ! $tmp || ! copy( dirname( MSC_FILE ) . '/examples/controllers/' . $filename, $tmp ) ) {
			WP_CLI::error( 'Could not copy ' . $filename );
		}
		$photo = $sideload( $tmp, $filename, 'Local preview illustration' );
		if ( is_wp_error( $photo ) ) { WP_CLI::error( $photo ); }
	}
	update_post_meta( $photo, '_wp_attachment_image_alt', $product['title'] );
	if ( ! set_post_thumbnail( $item->ID, $photo ) ) { WP_CLI::error( 'Could not set artwork for ' . $item->post_title ); }
};

$entries = array();
$credits = array();
foreach ( $products as $asin => $product ) {
	$item = $find( AffiliateLists::ITEM, $asin );
	$item ??= $insert( $asin, array( 'post_type' => AffiliateLists::ITEM, 'post_title' => $product['title'] ) );
	$entries[] = array( 'id' => $item->ID, 'label' => $product['label'] );
	// Keep editorial changes on reruns. Only update the demo's automatic tracking and retry missing images.
	$existing = AffiliateLists::product( $item->ID );
	if ( $existing && ( $existing['asin'] !== $asin || ! in_array( $existing['tag'], array( '', $test_tag ), true ) ) ) {
		WP_CLI::warning( 'Kept the manually changed product link for ' . $item->post_title );
		continue;
	}
	$ref = AmazonCatalog::reference( $asin );
	if ( $test ) { $ref['tag'] = $test_tag; }
	if ( ! AmazonCatalog::link( $ref ) ) { WP_CLI::error( 'Check the marketplace in Settings → Amazon Items.' ); }
	$ref += $existing ?: array(
		'card_type' => 'gaming',
		'details' => array( 'brand' => $product['brand'], 'features' => $product['features'] ),
		'specs' => array( 'platform' => $product['platform'], 'connection' => $product['connection'] ),
	);
	if ( ! has_post_thumbnail( $item ) ) { $import_image( $item, $product ); }
	$credit = wp_get_attachment_caption( get_post_thumbnail_id( $item ) );
	if ( $credit && 'Local preview illustration' !== $credit ) { $credits[] = wp_kses_post( $credit ); }
	if ( ( ! $existing && ! AffiliateLists::save_editorial( $item->ID, $product ) ) || ! AffiliateLists::save_product( $item, $ref ) ) {
		WP_CLI::error( 'Could not save ' . $product['title'] );
	}
}

$notice = '<!-- wp:paragraph --><p><strong>Local preview.</strong> ' . $tracking . '</p><!-- /wp:paragraph -->';
if ( ! $article ) {
	$blocks = array( $notice );
	foreach ( AffiliateLists::LAYOUTS as $layout ) {
		foreach ( range( 1, AffiliateLists::POST_MAX ) as $count ) {
			$heading = ucfirst( $layout ) . ' · ' . $count . ( 1 === $count ? ' product' : ' products' );
			$blocks[] = '<!-- wp:heading --><h2 class="wp-block-heading">' . $heading . '</h2><!-- /wp:heading -->';
			$blocks[] = get_comment_delimited_block_content( AffiliateLists::BLOCK, array(
				'items' => array_slice( $entries, 0, $count ), 'cardLayout' => $layout,
			), '' );
		}
	}
	if ( $credits ) {
		$blocks[] = '<!-- wp:paragraph --><p>Controller photos by ' . implode( ', ', $credits ) . ' via Wikimedia Commons.</p><!-- /wp:paragraph -->';
	}
	$article = $insert( $slug, array(
		'post_type' => 'post', 'post_name' => $slug, 'post_title' => 'Affiliate layout preview · Three controllers for game night',
		'post_content' => implode( "\n\n", $blocks ),
	) );
} else {
	$previous = get_post_meta( $article->ID, '_msc_demo_tracking_notice', true );
	if ( $previous && $previous !== $tracking && str_contains( $article->post_content, $previous ) ) {
		$result = wp_update_post( wp_slash( array( 'ID' => $article->ID, 'post_content' => str_replace( $previous, $tracking, $article->post_content ) ) ), true );
		if ( is_wp_error( $result ) ) { WP_CLI::error( $result ); }
	}
}
update_post_meta( $article->ID, '_msc_demo_tracking_notice', $tracking );
WP_CLI::success( 'ComingSoon affiliate preview at ' . get_permalink( $article ) );
