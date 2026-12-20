<?php
/** Validate both tagging modes on a disposable ComingSoon site, without a live retailer account. */
use MSC\{AffiliateLists, AmazonCatalog};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() ) {
	throw new RuntimeException( 'Use a disposable network as a super administrator.' );
}

$run = static function (): void { require dirname( MSC_FILE ) . '/examples/affiliate-demo.php'; };
$before = get_option( AmazonCatalog::OPTION );
$offline = static fn( $response, $args, $url ) => str_starts_with( $url, 'https://upload.wikimedia.org/' ) ? new WP_Error( 'offline', 'Offline' ) : $response;
add_filter( 'pre_http_request', $offline, 10, 3 );
$last = null;
foreach ( array( '', 'configured-20', '' ) as $tag ) {
	$config = static fn() => array( 'tag' => $tag, 'market' => 'amazon.com' );
	add_filter( 'pre_option_' . AmazonCatalog::OPTION, $config );
	$run();
	$posts = get_posts( array(
		'post_type' => array( 'post', AffiliateLists::ITEM ), 'numberposts' => -1,
		'meta_key' => '_msc_affiliate_demo', 'orderby' => 'ID', 'order' => 'ASC',
	) );
	$article = wp_list_filter( $posts, array( 'post_type' => 'post' ) );
	$items = wp_list_filter( $posts, array( 'post_type' => AffiliateLists::ITEM ) );
	$images = array_map( 'get_post_thumbnail_id', $items );
	$current = array( wp_list_pluck( $posts, 'ID' ), $images );
	if ( 1 !== count( $article ) || 3 !== count( $items ) || in_array( 0, $images, true ) || 3 !== count( array_unique( $images ) )
		|| ( $last && $last !== $current ) ) { throw new RuntimeException( 'The repeat import must reuse one post, three items and three images.' ); }
	$last = $current;
	$post = reset( $article );
	if ( ( '' === $tag ) !== str_contains( $post->post_content, 'Test tracking only' )
		|| ! get_post_meta( $post->ID, '_evolve_demo_content', true ) ) { throw new RuntimeException( 'Missing or stale demo label.' ); }
	$matrix = array();
	foreach ( parse_blocks( $post->post_content ) as $block ) {
		if ( AffiliateLists::BLOCK !== $block['blockName'] ) { continue; }
		$attrs = $block['attrs'];
		$entries = AffiliateLists::post_entries( $attrs );
		if ( array_diff( array_column( $entries, 'id' ), wp_list_pluck( $items, 'ID' ) ) ) { throw new RuntimeException( 'Unexpected demo item.' ); }
		$matrix[] = $attrs['cardLayout'] . count( $entries );
	}
	if ( array( 'compact1', 'compact2', 'compact3', 'normal1', 'normal2', 'normal3', 'expanded1', 'expanded2', 'expanded3' ) !== $matrix ) {
		throw new RuntimeException( 'Missing or repeated preview layouts.' );
	}
	foreach ( $items as $item ) {
		$link = AmazonCatalog::link( AffiliateLists::product( $item->ID ) );
		if ( ! str_ends_with( $link, '?tag=' . ( $tag ?: 'msc-preview-test-20' ) ) || MSC\AffiliateRetailers::saved( $item->ID ) ) {
			throw new RuntimeException( 'The preview should contain only the expected Amazon tracking links.' );
		}
		ob_start();
		MSC\AffiliateEditor::item_box( $item );
		$editor = new WP_HTML_Tag_Processor( ob_get_clean() );
		if ( ! $editor->next_tag( array( 'class_name' => 'msc-retailer--amazon' ) ) || null !== $editor->get_attribute( 'hidden' )
			|| ! $editor->next_tag( 'a' ) || $link !== $editor->get_attribute( 'href' ) ) {
			throw new RuntimeException( 'Retailer links must show the active Amazon URL on each demo product.' );
		}
	}
	remove_filter( 'pre_option_' . AmazonCatalog::OPTION, $config );
}
remove_filter( 'pre_http_request', $offline );
if ( get_option( AmazonCatalog::OPTION ) !== $before ) { throw new RuntimeException( 'Site settings changed.' ); }
WP_CLI::success( 'All nine demo layouts, tracking transitions and repeat imports verified.' );
