<?php
use MSC\{EditorialCoverage, HomepageLayout, HomepageModules, Plugin, TopicSpotlight};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || 'f' !== get_option( 'msc_site_identity' ) ) { WP_CLI::error( 'Disposable Reality Tea site required.' ); }
function editorial_check( $ok, string $message ): void {
	if ( ! $ok ) { WP_CLI::error( $message ); }
	WP_CLI::log( 'PASS: ' . $message );
}

$slugs = array(
	'nicole-kidman-keith-urban-divorce',
	'queen-elizabeth-ii-death-and-funeral',
	'britney-spears-conservatorship',
	'harry-meghan-royal-exit',
	'matthew-perry-death-federal-case',
	'jen-shah-telemarketing-fraud',
);
$hubs = array_map( static fn( string $slug ): ?WP_Post => get_page_by_path( $slug, OBJECT, EditorialCoverage::TYPE ), $slugs );
editorial_check( array_column( $hubs, 'post_status' ) === array_fill( 0, 6, 'publish' ), 'All six developing-story hubs are published' );
editorial_check( array_column( $hubs, 'ID' ) === get_option( EditorialCoverage::TEA_OPTION ), 'The six homepage positions use the developing-story hubs in order' );
$snapshots = require WP_PLUGIN_DIR . '/multisite-shared-content/examples/realitytea-active-coverage.php';
editorial_check( 'Get the Tea' === EditorialCoverage::tea_heading(), 'The homepage uses the default developing-story heading' );
$categories = array();
foreach ( $hubs as $hub ) {
	$milestones = EditorialCoverage::milestones( $hub->ID );
	$tagged = EditorialCoverage::tagged_stories( $hub->ID, 1, $milestones );
	list( $kind, $status ) = EditorialCoverage::story_labels( $hub->ID );
	$snapshot = $snapshots[ $hub->post_name ];
	$categories[] = $kind;
	editorial_check(
		has_post_thumbnail( $hub ) && $snapshot['status'] === $status && count( $milestones ) === 4 && 4 === count( $tagged->posts ),
		$hub->post_title . ' has artwork, a status, four timeline events, and four follow-ups'
	);
	foreach ( array_merge( $milestones, $tagged->posts ) as $story ) {
		$sources = get_post_meta( $story->ID, EditorialCoverage::ARCHIVE_SOURCES, true );
		editorial_check( substr( $story->post_date, 0, 10 ) <= $snapshot['as_of'] && filter_var( $sources[0]['url'] ?? '', FILTER_VALIDATE_URL ), $story->post_title . ' is sourced and falls within the demo coverage date' );
	}
	editorial_check( str_contains( $hub->post_content, esc_html( $snapshot['overview'][0] ) ) && ! str_contains( $hub->post_content, 'From the archive' ), 'The hub opens with the current state of the story' );
}
editorial_check( array( 'Celebrity news', 'Royals', 'Celebrity news', 'Royals', 'Court cases', 'Reality TV' ) === $categories, 'The homepage shows celebrity, royal, court and reality TV coverage' );

list( $topic, $royal ) = $hubs;
$stories = (array) get_post_meta( $topic->ID, EditorialCoverage::STORIES, true );
$place = 'coverage:' . $topic->ID;
$seeded = array( array( 'trending' ), array( 'weekly' ), array( 'featured' ), array( $place ), array( 'tea' ), array( 'latest' ) );
editorial_check( array_merge( ...HomepageLayout::rows( 'f' ) ) === HomepageLayout::defaults( 'f' ), 'Seeding the featured hubs preserves the standard layout' );
$legacy = HomepageLayout::settings( 'f', array( 'spotlight' => $topic->ID ) );
editorial_check( $legacy['rows'] === $seeded && ! isset( $legacy['spotlight'] ), 'A saved spotlight becomes a standalone row' );
$rail = EditorialCoverage::render( $topic->ID, 'home' );
editorial_check( str_contains( $rail, get_permalink( $topic ) ) && substr_count( $rail, '<time ' ) === 4 && ! str_contains( $rail, '<img' ), 'The homepage timeline shows four dated updates and links to the hub' );
editorial_check( $snapshots[ $royal->post_name ]['headline'] === EditorialCoverage::headline( $royal ), 'The royal hub has a separate homepage headline' );
$royal_tag = (int) get_post_meta( $royal->ID, EditorialCoverage::STORY_TAG, true );
$protected_story = wp_insert_post( array( 'post_title' => 'Protected hub story', 'post_status' => 'publish', 'post_password' => 'test-only' ), true );
editorial_check( $royal_tag && ! is_wp_error( $protected_story ), 'The hub has its own tag and a protected test post' );
wp_set_post_tags( $protected_story, array( $royal_tag ) );
$tagged = EditorialCoverage::tagged_stories( $royal->ID, 1 );
$followup_ids = array_column( $tagged->posts, 'ID' );
editorial_check( 4 === count( $followup_ids ) && ! in_array( $protected_story, $followup_ids, true ) && ! array_intersect( get_post_meta( $royal->ID, EditorialCoverage::STORIES, true ), $followup_ids ), 'The hub shows tagged updates once and excludes password-protected posts' );
wp_delete_post( $protected_story, true );
$public = EditorialCoverage::render( $topic->ID, 'full' );
editorial_check( substr_count( $public, '<time ' ) === 4 && strpos( $public, 'Files for Divorce From Keith Urban' ) < strpos( $public, 'Divorce Could Take at Least 90 Days' ) && ! str_contains( $public, 'Finalize Their Divorce' ), 'The full view shows the filing and waiting period in order' );
editorial_check( str_contains( do_shortcode( '[msc_coverage id="' . $topic->ID . '"]' ), 'msc-coverage--embed' ), 'The shortcode renders the published editorial module' );
editorial_check( str_contains( do_blocks( '<!-- wp:msc/coverage-timeline ' . wp_json_encode( array( 'id' => $topic->ID ) ) . ' /-->' ), 'msc-coverage--embed' ), 'The article block renders the same module' );
$draft = wp_insert_post( array( 'post_title' => 'Private fixture draft', 'post_status' => 'draft' ), true );
$protected = wp_insert_post( array( 'post_title' => 'Protected fixture', 'post_status' => 'publish', 'post_password' => 'test-only' ), true );
editorial_check( ! is_wp_error( $draft ) && ! is_wp_error( $protected ), 'Private visibility fixtures were created' );
$ids = array( $stories[2], $draft, $stories[0], $protected, $stories[2], array( 1 ) );
editorial_check( array_column( EditorialCoverage::articles( $ids ), 'ID' ) === array( $stories[2], $stories[0] ), 'Story selections preserve order while excluding drafts, protected posts and duplicate IDs' );
editorial_check( EditorialCoverage::selections( $ids, array( $draft ) ) === array( $stories[2], $draft, $stories[0] ), 'Editing a timeline retains an already selected draft without accepting newly selected protected posts' );
wp_delete_post( $draft, true );
wp_delete_post( $protected, true );

$settings = HomepageLayout::settings( 'f', array( 'order' => array( 'trending', $place, 'weekly', $place, 'network', 'unknown' ), 'hidden' => array( 'latest', 'unknown' ) ) );
editorial_check( $settings['rows'] === array( array( 'trending' ), array( $place ), array( 'weekly' ), array( 'featured' ), array( 'tea' ) ), 'Legacy layouts preserve section order and hidden sections' );
$settings = HomepageLayout::settings( 'f', array( 'rows' => array( array( 'trending', $place, 'weekly', 'latest', 'tea', 'unknown', $place ) ) ) );
editorial_check( $settings['rows'] === array( array( 'trending', $place, 'weekly', 'latest' ), array( 'tea' ) ), 'Custom rows support four columns, keep overflow sections, and reject duplicates and unknown sections' );
editorial_check( array() === HomepageLayout::settings( 'f', array( 'rows' => array() ) )['rows'], 'Removing every section does not restore the defaults' );
editorial_check( array( array( 'trending', '' ), array( '' ) ) === HomepageLayout::settings( 'f', array( 'rows' => array( array( 'trending', '' ), array( '' ) ) ) )['rows'], 'The editor retains empty column slots and rows after saving' );
$weighted_rows = array( array( 'trending', '' ), array( 'featured', 'tea', 'weekly' ), array( 'latest' ) );
$widths = array( array( 75, 25 ), array( 48, 30, 22 ), null );
editorial_check( HomepageLayout::settings( 'f', array( 'rows' => $weighted_rows, 'widths' => $widths ) )['widths'] === $widths, 'Valid desktop widths stay aligned to the original slots, including empty slots' );
$migrated = HomepageLayout::settings( 'f', array( 'rows' => $weighted_rows, 'widths' => $widths, 'spotlight' => $topic->ID ) );
editorial_check( array( $weighted_rows[0], array( $place ), $weighted_rows[1], $weighted_rows[2] ) === $migrated['rows'] && array( $widths[0], null, $widths[1], $widths[2] ) === $migrated['widths'], 'Migrating a spotlight preserves existing rows and their widths' );
editorial_check( $seeded === HomepageLayout::settings( 'f', array( 'rows' => $seeded, 'spotlight' => $topic->ID ) )['rows'], 'An already placed timeline stays in its own row without duplication' );
editorial_check( array( array( 'latest' ) ) === HomepageLayout::settings( 'f', array( 'rows' => array( array( 'latest' ) ), 'spotlight' => $topic->ID ) )['rows'], 'A hidden legacy spotlight stays hidden when Get the Tea was removed' );
editorial_check( HomepageLayout::settings( 'f', array( 'rows' => $weighted_rows, 'widths' => array( array( 75, 24 ), array( 51, '30', 19 ) ) ) )['widths'] === array( null, null, null ), 'Malformed and mismatched widths fall back to equal columns' );
editorial_check( array( array( 'weekly' ) ) === HomepageLayout::settings( 'c', array( 'rows' => array( array( 'weekly', $place ) ) ) )['rows'], 'Games homepages exclude unsupported editorial timelines' );
editorial_check( ! EditorialCoverage::enabled( 'e' ) && EditorialCoverage::enabled( 'a' ) && EditorialCoverage::enabled( 'b' ), 'Movie and TV sites support the timeline and DogTime stays on its existing homepage' );
$modules = HomepageModules::available( 'f' );
editorial_check( isset( $modules['latest-recaps'], $modules['catalog-updates'], $modules['streaming-premieres'] ) && ! isset( $modules['comic-issues'] ), 'Optional modules follow site and catalog settings' );
editorial_check( ! isset( HomepageModules::available( 'c' )['streaming-premieres'] ) && ! HomepageModules::available( 'e' ), 'Gaming and DogTime keep their own section choices' );
foreach ( array( 'a' => true, 'b' => true, 'c' => true, 'd' => true, 'e' => false, 'f' => false ) as $identity => $supported ) {
	$available = HomepageModules::available( $identity );
	editorial_check( $supported === isset( $available[ TopicSpotlight::KEY ] ) && ! in_array( TopicSpotlight::KEY, HomepageLayout::defaults( $identity ), true ), 'Topic Spotlight is opt-in for identity ' . $identity );
}
$spotlight_layout = array( 'rows' => array( array( 'featured', 'weekly' ), array( 'latest' ) ), 'widths' => array( array( 75, 25 ), null ) );
$placed_spotlight = HomepageLayout::topic_spotlight_placement( $spotlight_layout, true );
editorial_check( array( array( 'featured', 'weekly' ), array( TopicSpotlight::KEY ), array( 'latest' ) ) === $placed_spotlight['rows'] && array( array( 75, 25 ), null, null ) === $placed_spotlight['widths'], 'Saving a spotlight places it above Latest and preserves existing widths' );
editorial_check( $placed_spotlight === HomepageLayout::topic_spotlight_placement( $placed_spotlight, true ) && $spotlight_layout === HomepageLayout::topic_spotlight_placement( $placed_spotlight, false ), 'Repeated saves leave the position in place and hiding reverses the automatic placement' );
$split_spotlight = array( 'rows' => array( array( TopicSpotlight::KEY, 'latest' ) ), 'widths' => array( array( 25, 75 ) ) );
editorial_check( array( 'rows' => array( array( '', 'latest' ) ), 'widths' => array( array( 25, 75 ) ) ) === HomepageLayout::topic_spotlight_placement( $split_spotlight, false ), 'Hiding a spotlight in a split row keeps its other section and widths' );
$rows = array( array( 'featured', 'interviews' ), array( 'catalog-updates', 'latest-recaps' ) );
editorial_check( HomepageLayout::settings( 'f', array( 'rows' => $rows ) )['rows'] === $rows && ! in_array( array( 'interviews' ), HomepageLayout::rows( 'f', true ), true ), 'Editors can save optional modules and the default layout stays intact' );
$interview = wp_insert_post( array( 'post_title' => 'Homepage interview fixture', 'post_status' => 'publish' ), true );
$private = wp_insert_post( array( 'post_title' => 'Private homepage interview fixture', 'post_status' => 'publish', 'post_password' => 'test-only' ), true );
editorial_check( ! is_wp_error( $interview ) && ! is_wp_error( $private ), 'Interview feed fixtures were created' );
wp_set_post_tags( $interview, array( 'Interview' ) );
wp_set_post_tags( $private, array( 'Interview' ) );
$items = HomepageModules::read( 'interviews', $modules['interviews'] )['items'];
$ids = array_map( static fn( array $item ): int => $item['post']->ID, $items );
editorial_check( in_array( $interview, $ids, true ) && ! in_array( $private, $ids, true ) && count( $ids ) <= 6, 'Optional editorial feeds follow tags, preserve the six-story cap and exclude password-protected posts' );
$store = Plugin::store();
$premiere = current_datetime()->modify( '+3 days' )->format( 'Y-m-d' );
$create_show = static function ( string $title, string $service, bool $publish ) use ( $store, $premiere ): array {
	$show = $store->create( 'msc_show', array( 'title' => $title, 'genres' => array( 'Reality TV' ), 'premiere_date' => $premiere, 'streaming_service' => $service ) );
	Plugin::materializer()->sync( (int) $show['id'], get_current_blog_id() );
	if ( $publish ) {
		$mapping = $store->mapping( (int) $show['id'] );
		$store->local( $show['uuid'], array(), array(), (int) $mapping['local_version'], 'publish' );
	}
	return $show;
};
$streaming = $create_show( 'Optional Streaming Coverage Sample', 'Hulu', true );
$linear = $create_show( 'Optional Network Coverage Sample', '', true );
$draft_show = $create_show( 'Optional Draft Coverage Sample', 'Hulu', false );
$items = HomepageModules::read( 'streaming-premieres', $modules['streaming-premieres'] )['items'];
$matched = array_column( array_column( $items, 'record' ), 'uuid' );
editorial_check( in_array( $streaming['uuid'], $matched, true ) && ! in_array( $linear['uuid'], $matched, true ) && ! in_array( $draft_show['uuid'], $matched, true ), 'Coming to Streaming lists published streaming premieres and excludes broadcast-only and draft titles' );
echo 'EDITORIAL_BROWSER_JSON:' . wp_json_encode( array(
	'home' => home_url( '/' ), 'hub' => get_permalink( $topic ),
	'article' => get_permalink( $stories[0] ), 'layout' => HomepageLayout::admin_url(),
	'royal' => get_permalink( $royal ), 'tea' => msc_cs_d_featured_admin_url( 'get-the-tea' ),
) ) . "\n";
