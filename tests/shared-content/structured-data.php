<?php
/** Exercise the editor endpoint and actual Yoast presenter in a disposable network. */
use MSC\{BulkPublication, EditorialCoverage, Permissions, Plugin, StructuredData};
use Yoast\WP\SEO\Memoizers\Meta_Tags_Context_Memoizer;

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! function_exists( 'YoastSEO' ) || ! is_super_admin() ) {
	throw new RuntimeException( 'Requires Yoast SEO and a disposable network with a super administrator.' );
}

function check_schema( bool $condition, string $message ): void {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
	WP_CLI::log( 'PASS: ' . $message );
}

function schema_request( string $method, int $post_id, ?string $document = null ): WP_REST_Response {
	$request = new WP_REST_Request( $method, '/msc/v1/structured-data/' . $post_id );
	if ( null !== $document ) { $request->set_param( 'document', $document ); }
	return rest_do_request( $request );
}

$tag = wp_generate_password( 9, false );
$site = get_current_blog_id();
$admin = get_current_user_id();
$author = wp_insert_user( array( 'user_login' => 'schema-author-' . $tag, 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$editor = wp_insert_user( array( 'user_login' => 'schema-editor-' . $tag, 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$article = wp_insert_post( array( 'post_title' => 'Structured data test ' . $tag, 'post_content' => 'A saved article for the schema test.', 'post_author' => $author, 'post_status' => 'publish' ) );
$review = wp_insert_post( array( 'post_type' => 'msc_review', 'post_title' => 'Review permission test', 'post_author' => $author, 'post_status' => 'publish' ) );
$review_revision = _wp_put_post_revision( $review );
check_schema( is_int( $review_revision ) && $review_revision > 0, 'The published Review has a revision to check.' );
$other = wp_insert_post( array( 'post_title' => 'Another article ' . $tag, 'post_author' => $author, 'post_status' => 'publish' ) );
$settings = array( '@context' => 'https://schema.org', '@graph' => array(
	array( '@type' => 'NewsArticle', '@id' => get_permalink( $article ) . '#article', 'headline' => 'Updated headline', 'description' => "A quote \"and\" a literal backslash \\" ),
) );
$document = wp_json_encode( $settings );

wp_set_current_user( $author );
check_schema( current_user_can( 'edit_post', $article ), 'Authors can still edit their own news posts.' );
check_schema( ! current_user_can( 'edit_post', $review ) && ! current_user_can( get_post_type_object( 'msc_review' )->cap->create_posts ), 'Authors cannot edit or create Reviews.' );
check_schema( ! current_user_can( 'edit_post', $review_revision ), 'The editorial floor also applies to revisions of custom content.' );
check_schema( ! current_user_can( get_post_type_object( EditorialCoverage::TYPE )->cap->edit_posts ), 'Authors cannot open Coverage Timelines.' );
check_schema( 403 === schema_request( 'GET', $article )->get_status() && 403 === schema_request( 'PUT', $article, $document )->get_status(), 'Authors cannot read or update the Structured Data editor.' );
$denied = false;
try {
	BulkPublication::start( array( $article ), 'site', 'post' );
} catch ( RuntimeException $error ) {
	$denied = true;
}
check_schema( $denied, 'Authors cannot start the custom bulk publisher.' );
ob_start();
StructuredData::panel( get_post( $article ) );
check_schema( '' === ob_get_clean(), 'The Structured Data panel is hidden from Authors.' );

wp_set_current_user( $editor );
check_schema( ! current_user_can( 'msc_edit_global' ) && current_user_can( Permissions::EDITOR ), 'A site Editor retains local authority without global permission.' );
$response = schema_request( 'GET', $article );
$automatic = $response->get_data()['generated'] ?? '';
check_schema( 200 === $response->get_status() && str_contains( $automatic, get_the_title( $article ) ), 'Editors can inspect the real Yoast graph for a saved article.' );
$response = schema_request( 'PUT', $article, $document );
check_schema( 200 === $response->get_status() && $settings === json_decode( $response->get_data()['override'], true ), 'Editing preserves the graph and JSON escapes.' );
check_schema( 400 === schema_request( 'PUT', $article, '{"@context":"https://schema.org","@graph":[42]}' )->get_status(), 'Invalid graphs are rejected.' );
$response = schema_request( 'GET', $article );
check_schema( $automatic === $response->get_data()['generated'] && $settings === json_decode( $response->get_data()['override'], true ), 'A rejected save leaves the override intact and the automatic graph is still inspectable.' );
$meta = YoastSEO()->meta->for_post( $article );
check_schema( $settings === json_decode( wp_json_encode( $meta->schema ), true ), 'Yoast uses the exact saved graph.' );
check_schema( str_contains( $meta->get_head()->html, 'Updated headline' ), 'Yoast emits the override in its JSON-LD presenter.' );
// The explicit preview must use the second post even when Yoast memoized the first.
$other_graph = schema_request( 'GET', $other )->get_data();
check_schema( '' === $other_graph['override'] && str_contains( $other_graph['generated'], get_the_title( $other ) ), 'The preview and override are scoped to the requested post.' );
$memoizer = YoastSEO()->classes->get( Meta_Tags_Context_Memoizer::class );
$memoizer->clear();
check_schema( ! str_contains( wp_json_encode( YoastSEO()->meta->for_post( $other )->schema ), 'Updated headline' ), 'Yoast leaves the graph for another post intact.' );
$other_sites = get_sites( array( 'site__not_in' => array( $site ), 'number' => 1 ) );
switch_to_blog( (int) $other_sites[0]->blog_id );
try {
	check_schema( ! current_user_can( Permissions::EDITOR ) && 403 === schema_request( 'GET', $article )->get_status(), 'An Editor has no automatic permissions on another site.' );
} finally {
	restore_current_blog();
}

check_schema( 200 === schema_request( 'DELETE', $article )->get_status() && '' === schema_request( 'GET', $article )->get_data()['override'], 'Restoring automatic schema removes the saved override.' );
check_schema( ! str_contains( wp_json_encode( YoastSEO()->meta->for_post( $article )->schema ), 'Updated headline' ), 'Yoast generates its normal graph again.' );
wp_set_current_user( $admin );
$movie = Plugin::store()->create( 'msc_movie', array( 'title' => 'Schema fixture movie ' . $tag ) );
Plugin::materializer()->sync( (int) $movie['id'], $site );
$record = Plugin::store()->resolved( $movie['id'] );
if ( 'publish' !== $record['mapping']['status'] ) {
	Plugin::store()->local( $movie['id'], array(), array(), (int) $record['mapping']['local_version'], 'publish' );
}
$movie_post = (int) msc_local_post_id( $movie['id'] );
$memoizer->clear();
$graph = YoastSEO()->meta->for_post( $movie_post )->schema['@graph'];
$movie_nodes = array_filter( $graph, static fn( $node ) => in_array( 'Movie', (array) ( $node['@type'] ?? array() ), true ) );
check_schema( 1 === count( $movie_nodes ), 'Yoast includes the movie data once in its graph.' );
$show = Plugin::store()->create( 'msc_show', array(
    'title' => 'Schema fixture series ' . $tag, 'premiere_date' => '2024-05-03', 'number_of_seasons' => 3, 'content_rating' => 'TV-14',
) );
Plugin::materializer()->sync( (int) $show['id'], $site );
$record = Plugin::store()->resolved( $show['id'] );
if ( 'publish' !== $record['mapping']['status'] ) {
    Plugin::store()->local( $show['id'], array(), array(), (int) $record['mapping']['local_version'], 'publish' );
}
$memoizer->clear();
$graph = YoastSEO()->meta->for_post( (int) msc_local_post_id( $show['id'] ) )->schema['@graph'];
$series = array_values( array_filter( $graph, static fn( $node ) => in_array( 'TVSeries', (array) ( $node['@type'] ?? array() ), true ) ) );
check_schema( 1 === count( $series ) && 3 === $series[0]['numberOfSeasons'] && '2024-05-03' === $series[0]['startDate'] && 'TV-14' === $series[0]['contentRating'], 'Yoast includes one TVSeries with the local series details.' );
// Simulate an override saved before the visual editor was installed.
$legacy = json_decode( schema_request( 'GET', $article )->get_data()['generated'] );
$legacy->{'@graph'}[] = (object) array(
	'@type' => 'Thing',
	'name' => 'Related editorial record',
	'additionalProperty' => array(
		(object) array( 'name' => 'Exact identifier', 'value' => 9007199254740993 ),
		(object) array( 'name' => 'Enabled', 'value' => true ),
	),
);
check_schema( 200 === schema_request( 'PUT', $article, wp_json_encode( $legacy ) )->get_status(), 'A legacy override is available for the visual editor browser test.' );
WP_CLI::log( 'SCHEMA_BROWSER_ARTICLE=' . $article );
