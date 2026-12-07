<?php
use MSC\{EditorialCoverage, HomepageLayout};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || 'f' !== get_option( 'msc_site_identity' ) ) { WP_CLI::error( 'Disposable Reality Tea site required.' ); }
function editorial_check( $ok, string $message ): void {
	if ( ! $ok ) { WP_CLI::error( $message ); }
	WP_CLI::log( 'PASS: ' . $message );
}

$topic = get_page_by_path( 'alex-cho-baking-school', OBJECT, EditorialCoverage::TYPE );
editorial_check( $topic && 'publish' === $topic->post_status, 'The fictional coverage timeline is published' );
$stories = (array) get_post_meta( $topic->ID, EditorialCoverage::STORIES, true );
editorial_check( count( $stories ) === 5 && count( EditorialCoverage::articles( $stories ) ) === 5, 'The timeline contains five published news stories' );
editorial_check( (int) HomepageLayout::settings( 'f' )['spotlight'] === $topic->ID, 'Get the Tea uses the installed sample spotlight' );
editorial_check( array_merge( ...HomepageLayout::rows( 'f' ) ) === HomepageLayout::defaults( 'f' ), 'Seeding the spotlight preserves the default section order' );
$spotlight = EditorialCoverage::render( $topic->ID, 'tea' );
editorial_check( str_contains( $spotlight, get_permalink( $topic ) ) && substr_count( $spotlight, '<time ' ) === 5 && ! str_contains( $spotlight, '<img' ), 'The spotlight shows the five dated updates without artwork and links to the hub' );
$profile = EditorialCoverage::public_post( (int) get_post_meta( $topic->ID, EditorialCoverage::SUBJECT, true ), 'subject' );
editorial_check( $profile && 'Alex Cho' === $profile->post_title, 'The sample timeline links to Alex Cho’s public profile' );
update_post_meta( $topic->ID, '_msc_coverage_destination', 'subject' );
$spotlight = EditorialCoverage::render( $topic->ID, 'tea' );
editorial_check( str_contains( $spotlight, get_permalink( $profile ) ) && str_contains( $spotlight, get_permalink( $topic ) ), 'Profile destination retains a link to the full timeline' );
delete_post_meta( $topic->ID, '_msc_coverage_destination' );
$public = EditorialCoverage::render( $topic->ID, 'full' );
editorial_check( substr_count( $public, '<time ' ) === 5 && strpos( $public, 'Announces a Baking School' ) < strpos( $public, 'Welcomes Its First Public Class' ), 'The full view keeps all stories in editorial order' );
editorial_check( str_contains( do_shortcode( '[msc_coverage id="' . $topic->ID . '"]' ), 'msc-coverage--embed' ), 'The shortcode renders the published editorial module' );
editorial_check( str_contains( do_blocks( '<!-- wp:msc/coverage-timeline ' . wp_json_encode( array( 'id' => $topic->ID ) ) . ' /-->' ), 'msc-coverage--embed' ), 'The article block renders the same module' );
$draft = wp_insert_post( array( 'post_title' => 'Private fixture draft', 'post_status' => 'draft' ), true );
$protected = wp_insert_post( array( 'post_title' => 'Protected fixture', 'post_status' => 'publish', 'post_password' => 'test-only' ), true );
editorial_check( ! is_wp_error( $draft ) && ! is_wp_error( $protected ), 'Private visibility fixtures were created' );
$ids = array( $stories[2], $draft, $stories[0], $protected, $stories[2], array( 1 ) );
editorial_check( array_column( EditorialCoverage::articles( $ids ), 'ID' ) === array( $stories[2], $stories[0] ), 'Story selections preserve order while excluding drafts, protected posts and duplicate IDs' );
wp_delete_post( $draft, true );
wp_delete_post( $protected, true );

$place = 'coverage:' . $topic->ID;
$settings = HomepageLayout::settings( 'f', array( 'order' => array( 'trending', $place, 'weekly', $place, 'network', 'unknown' ), 'hidden' => array( 'latest', 'unknown' ) ) );
editorial_check( $settings['rows'] === array( array( 'trending' ), array( $place ), array( 'weekly' ), array( 'featured' ), array( 'tea' ) ), 'Legacy layouts preserve section order and hidden sections' );
$settings = HomepageLayout::settings( 'f', array( 'rows' => array( array( 'trending', $place, 'weekly', 'latest', 'tea', 'unknown', $place ) ) ) );
editorial_check( $settings['rows'] === array( array( 'trending', $place, 'weekly', 'latest' ), array( 'tea' ) ), 'Custom rows support four columns, keep overflow sections, and reject duplicates and unknown sections' );
editorial_check( array() === HomepageLayout::settings( 'f', array( 'rows' => array() ) )['rows'], 'Removing every section does not restore the defaults' );
editorial_check( array( array( 'trending', '' ), array( '' ) ) === HomepageLayout::settings( 'f', array( 'rows' => array( array( 'trending', '' ), array( '' ) ) ) )['rows'], 'The editor retains empty column slots and rows after saving' );
editorial_check( array( array( 'weekly' ) ) === HomepageLayout::settings( 'c', array( 'rows' => array( array( 'weekly', $place ) ) ) )['rows'], 'Games homepages exclude unsupported editorial timelines' );
editorial_check( ! EditorialCoverage::enabled( 'e' ) && EditorialCoverage::enabled( 'a' ) && EditorialCoverage::enabled( 'b' ), 'Movie and TV sites support the timeline and DogTime stays on its existing homepage' );
echo 'EDITORIAL_BROWSER_JSON:' . wp_json_encode( array(
	'home' => home_url( '/' ), 'hub' => get_permalink( $topic ),
	'article' => get_permalink( $stories[0] ), 'layout' => HomepageLayout::admin_url(),
) ) . "\n";
