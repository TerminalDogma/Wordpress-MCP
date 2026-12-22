<?php
use MSC\{CatalogCsv, CatalogCsvImport, CatalogCsvPlan, Database, NetworkSites, Plugin, Presentation, Schema};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() || 'a' !== NetworkSites::key( get_site()->path ) ) {
	throw new RuntimeException( 'Use the disposable ComingSoon test site.' );
}
define( 'MSC_IMAGE_TEST_FIXTURES', true );
require __DIR__ . '/image-fixtures.php';
function csv_check( $ok, string $label ): void {
	if ( ! $ok ) { throw new RuntimeException( "FAIL $label" ); }
	WP_CLI::log( "PASS $label" );
}
function csv_reject( callable $action, string $label ): void {
	try { $action(); }
	catch ( InvalidArgumentException | RuntimeException $error ) { csv_check( true, $label ); return; }
	throw new RuntimeException( "Unexpected success for $label" );
}
function csv_apply( string $text, string $mode ): array {
	$preview = CatalogCsvImport::preview( $text, $mode );
	if ( $preview['errors'] ) { throw new RuntimeException( wp_json_encode( $preview['errors'] ) ); }
	return CatalogCsvImport::confirm( $preview['token'] )['results'];
}

$sites = array();
foreach ( get_sites() as $site ) { $sites[ NetworkSites::key( $site->path ) ] = (int) $site->blog_id; }
$store = Plugin::store();
$tag = random_int( 1000000, 9999999 );
$imdb = 'tt81' . $tag;
$poster = 'https://93.184.216.34/msc-url-fixture-image.png';
$csv = "\xEF\xBB\xBFtype,key,title,release_date,imdb_id,actors,blurb,genres,metacritic_score,poster\r\n"
	. "movie,m,\"Film, $tag\",2019-02-04,$imdb,@star,\"First line\n<strong>Second \"\"quoted\"\" line</strong>\",Drama|Comedy,0,$poster\r\n"
	. "person,star,Player $tag,,nm81$tag,,,,,\r\n";
global $wpdb;
$count = static fn() => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Database::table( 'records' ) );
$before = $count();
$preview = CatalogCsvImport::preview( $csv, 'create' );
csv_check( ! $preview['errors'] && 2 === count( $preview['rows'] ) && $count() === $before, 'Preview is read-only and handles BOM, quotes, multiline fields and forward links' );
$results = CatalogCsvImport::confirm( $preview['token'] )['results'];
csv_reject( static fn() => CatalogCsvImport::confirm( $preview['token'] ), 'Cannot replay confirmation' );
$id = (int) $results[2]['id'];
$movie = $store->get( $id );
$d = $movie['data'];
csv_check( array( $results[3]['uuid'] ) === $d['actors'] && array( 'Drama', 'Comedy' ) === $d['genres'] && 0 === (int) $d['metacritic_score']
	&& str_contains( $d['listical_blurb'], '<strong>Second "quoted" line</strong>' ) && wp_attachment_is_image( $d['poster']['attachment_id'] ), 'Movie, credits, rich blurb, zero score and poster imported' );
foreach ( array( 'a', 'b' ) as $key ) {
	Plugin::materializer()->sync( $id, $sites[ $key ] );
	$map = $store->mapping( $id, $sites[ $key ] );
	csv_check( 'draft' === $map['status'] && 'draft' === get_blog_post( $sites[ $key ], (int) $map['post_id'] )->post_status, "New draft on $key" );
}
$store->local( $id, array( 'listical_blurb' => '<p>Protected override</p>' ), array(), (int) $store->mapping( $id )['local_version'], 'publish' );
$map = $store->mapping( $id );
$changed = "type,imdb_id,blurb,genres,metacritic_score,content\nmovie,$imdb,New copy,Thriller,21,";
csv_check( ! empty( CatalogCsvImport::preview( $changed, 'create' )['errors'] ), 'Create-only mode never overwrites' );
$report = csv_apply( $changed, 'update' );
$after = $store->resolved( $id );
$revisions = $store->revisions( $id );
$previous = json_decode( $revisions[1]['snapshot'], true )['data'];
csv_check( $before + 2 === $count() && $report[2]['uuid'] === $movie['uuid'] && $previous === $d && 2 === count( $revisions )
	&& 'New copy' === $after['global']['listical_blurb'] && array( 'Thriller' ) === $after['global']['genres']
	&& $d['poster'] === $after['global']['poster'] && $map['post_id'] === $after['mapping']['post_id'] && 'publish' === $after['mapping']['status']
	&& '<p>Protected override</p>' === $after['data']['listical_blurb'], 'Replacements preserve ID, old revision, unrelated fields, local overrides and publication' );
csv_check( 'Unchanged' === csv_apply( $changed, 'both' )[2]['action'] && 2 === count( $store->revisions( $id ) ), 'Identical imports do not create revisions' );
$stale = CatalogCsvImport::preview( "type,record_id,genres\nmovie,$id,Drama", 'update' );
$store->update( $id, array( 'content' => 'Concurrent edit' ), (int) $after['version'] );
csv_reject( static fn() => CatalogCsvImport::confirm( $stale['token'] ), 'Stale preview cannot overwrite an edit' );
$restored = $store->restore( $id, 1, (int) $store->get( $id )['version'] );
csv_check( $restored['data'] === $d && $restored['uuid'] === $movie['uuid'], 'Recover the original through shared revision history' );

$older = $store->create( 'msc_movie', array(
	'title' => "Older film $tag", 'excerpt' => 'Handwritten synopsis', 'listical_blurb' => 'Handwritten copy',
	'country' => 'France', 'language' => 'French',
) );
$ambiguous = CatalogCsvImport::preview( "type,title,blurb\nmovie,Older film $tag,New copy", 'both' );
csv_check( isset( $ambiguous['errors'][2] ) && str_contains( $ambiguous['errors'][2], '#' . $older['id'] ), 'Ask for a shared ID when the old record has no date or source ID' );
$update = csv_apply( "type,record_id,synopsis,blurb,country\nmovie,{$older['id']},New synopsis,New copy,", 'both' );
$updated = $store->get( $older['id'] );
$prior = json_decode( $store->revisions( $older['id'] )[1]['snapshot'], true )['data'];
csv_check( 'Updated' === $update[2]['action'] && $older['uuid'] === $updated['uuid'] && $prior === $older['data']
	&& $updated['data'] === array_replace( $prior, array( 'content' => 'New synopsis', 'listical_blurb' => 'New copy' ) ),
	'CSV synopsis updates the Overview, preserving the legacy excerpt, previous revision and omitted fields' );

$tv = "type,key,title,parent_show,season_number,episode_number,premiere_date,genres\nepisode,ep,Episode $tag,@tv,1,3,,\nshow,tv,Series $tag,,,,2018-05-01,Drama";
$created = csv_apply( $tv, 'create' );
$repeat = csv_apply( $tv, 'both' );
csv_check( $store->get( $created[2]['uuid'] )['data']['parent_show'] === $created[3]['uuid'] && $repeat[2]['uuid'] === $created[2]['uuid'], 'Episodes link to their parent on create and repeat upload' );
csv_check( ! $store->mapping( $created[3]['id'], $sites['f'] ), 'Scripted series do not appear on Reality Tea' );
$bad = CatalogCsvImport::preview( "type,title,release_date,actors\nmovie,Good $tag,2022-01-02,\nmovie,Bad,2025-02-29,\nmovie,Broken,,@missing\ngame,Disabled,,", 'both' );
csv_check( ! isset( $bad['token'] ) && array_keys( $bad['errors'] ) === array( 3, 4, 5 ), 'Invalid date, broken reference and disabled type block the full upload' );
csv_reject( static fn() => CatalogCsv::parse( "type,blurb,listical_blurb\nmovie,a,b" ), 'Duplicate headers and aliases rejected' );
csv_reject( static fn() => CatalogCsv::parse( "type,title\nmovie,extra,column" ), 'Invalid column count rejected' );
csv_reject( static fn() => CatalogCsv::parse( "type,title\nmovie,\"Open\nmovie,Lost row" ), 'Open quote cannot swallow the next record' );
csv_reject( static fn() => CatalogCsv::parse( "type,title\n" . str_repeat( "movie,A\n", CatalogCsv::MAX_ROWS + 1 ) ), 'Row limit enforced' );
$conflicts = CatalogCsvPlan::build( "type,record_id,title\nmovie,$id,First\nmovie,$id,Second", 'update' );
csv_check( isset( $conflicts['errors'][3] ), 'Duplicate targets blocked' );
switch_to_blog( $sites['c'] );
try {
	$games = csv_apply( "type,title,platforms,metacritic_score,blurb\ngame,Race $tag,PlayStation 5|PC,45,Review copy", 'create' );
	csv_check( 'draft' === $store->mapping( $games[2]['id'], $sites['d'] )['status'], 'Eligible games start as drafts on both gaming sites' );
} finally { restore_current_blog(); }
switch_to_blog( $sites['f'] );
try {
	csv_check( ! empty( CatalogCsvPlan::build( "type,title,genres\nshow,Scripted $tag,Drama", 'create' )['errors'] ), 'Reality Tea rejects scripted shows' );
} finally { restore_current_blog(); }
wp_set_current_user( 0 );
csv_reject( static fn() => CatalogCsvImport::preview( $csv, 'both' ), 'Guest import rejected' );
wp_set_current_user( 1 );
