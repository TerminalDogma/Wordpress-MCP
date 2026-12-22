<?php
/** Run on ComingSoon. Roll back all catalog fixtures, including local copies and queue jobs. */
use MSC\{CatalogCsvPlan, Database, EditorLayout, OpenImport, OverviewMigration, Plugin, Presentation, Schema};

if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() || '/site-a/' !== get_site()->path || ! is_super_admin() ) {
	throw new RuntimeException( 'Use the local ComingSoon site as a network administrator.' );
}
function excerpt_check( $ok, string $message ): void {
	if ( ! $ok ) { throw new RuntimeException( 'FAIL ' . $message ); }
	WP_CLI::log( 'PASS ' . $message );
}
final class ExcerptFixtureRollback extends RuntimeException {}

try {
	Database::transaction( static function () {
		$store = Plugin::store();
		$tag = wp_generate_uuid4();
		$text = '<p>Shared <em>description</em> ' . $tag . '</p>';
		$credit = array( 'hash' => OpenImport::hash( $text ), 'source' => array( 'provider' => 'wikipedia' ) );
		$record = $store->create( 'msc_movie', array(
			'title' => 'Legacy film ' . $tag, 'excerpt' => $text,
			'additional_metadata' => array( 'open_import' => array( 'fields' => array( 'excerpt' => $credit ) ) ),
		) );
		$id = (int) $record['id'];
		$site = get_current_blog_id();
		$other = (int) get_sites( array( 'path' => '/site-b/', 'fields' => 'ids' ) )[0];
		foreach ( array( $site, $other ) as $blog ) { Plugin::materializer()->sync( $id, $blog ); }
		$map = $store->mapping( $id );
		$store->local( $id, array( 'excerpt' => 'Local synopsis' ), array(), (int) $map['local_version'] );
		excerpt_check( ! str_contains( msc_screen_overview( $store->resolved( $id ) ), 'Local synopsis' ), 'There is no public fallback to the excerpt field' );
		$counts = array( 'shared' => 1, 'local' => 1 );
		excerpt_check( $counts === OverviewMigration::run( true, $id ) && $record === $store->get( $id )
			&& ! isset( $store->overrides( $id )['content'] ), 'Preview leaves both sites unchanged' );
		excerpt_check( $counts === OverviewMigration::run( false, $id ), 'Shared and local descriptions transfer independently' );
		$local = $store->resolved( $id );
		$inherited = $store->resolved( $id, $other );
		excerpt_check( 'Local synopsis' === $local['data']['content'] && $map['status'] === $local['mapping']['status']
			&& $map['post_id'] === $local['mapping']['post_id'] && $text === $inherited['data']['content']
			&& ! isset( $inherited['overrides']['content'] ), 'Existing IDs, publication state and inheritance survive' );
		excerpt_check( $credit === $inherited['data']['additional_metadata']['open_import']['fields']['content']
			&& $text === $inherited['data']['excerpt'] && 2 === count( $store->revisions( $id ) ), 'Source, rich text, original excerpt and history survive' );
		excerpt_check( 0 === array_sum( OverviewMigration::run( false, $id ) ) && 2 === count( $store->revisions( $id ) ), 'Second run creates no changes' );

		$person = $store->create( 'msc_person', array( 'title' => 'Legacy person ' . $tag, 'excerpt' => $text ) );
		OverviewMigration::run( false, (int) $person['id'] );
		$bio = $store->get( $person['id'] )['data'];
		$schema = Schema::get( 'msc_person' );
		$key = EditorLayout::overview( 'msc_person', $schema, $bio );
		excerpt_check( $text === $bio[ $key ] && 'Biography' === EditorLayout::label( 'msc_person', $key, $schema['fields'][ $key ], $key ), 'Person text reaches the Biography editor' );
		foreach ( array( 'content', 'editorial_synopsis' ) as $key ) {
			$show = $store->create( 'msc_show', array( 'title' => "Existing $key $tag", $key => 'Existing prose', 'excerpt' => $text ) );
			excerpt_check( ! array_sum( OverviewMigration::run( false, (int) $show['id'] ) ) && $show === $store->get( $show['id'] ), "Existing $key is preserved" );
			$csv = CatalogCsvPlan::build( "type,record_id,synopsis\nshow,{$show['id']},Replacement", 'update' );
			excerpt_check( array( $key => 'Replacement' ) === $csv['rows'][2]['values'], "CSV synopsis targets $key" );
		}
		$csv = CatalogCsvPlan::build( "type,record_id,synopsis,description\nmovie,$id,Short,Full", 'update' );
		excerpt_check( 'Short' === $csv['rows'][2]['values']['excerpt'] && 'Full' === $csv['rows'][2]['values']['content'], 'CSV with both fields retains the full description' );
		ob_start();
		Presentation::card( $local );
		$html = ob_get_clean();
		excerpt_check( str_contains( $html, 'Legacy film' ) && ! str_contains( $html, 'Local synopsis' ), 'Catalog cards omit the description' );
		throw new ExcerptFixtureRollback();
	} );
} catch ( ExcerptFixtureRollback $done ) {
	WP_CLI::log( 'Rolled back catalog fixtures.' );
}
Presentation::reader_excerpts();
excerpt_check( '' === apply_filters( 'the_excerpt', 'Teaser' ) && '' === do_blocks( '<!-- wp:post-excerpt /-->' )
	&& 'Saved' === apply_filters( 'get_the_excerpt', 'Saved', get_post( get_posts()[0] ) ), 'Display filters leave the saved excerpt available to other consumers' );
$latest = do_blocks( '<!-- wp:latest-posts {"displayPostContent":true,"displayPostContentRadio":"excerpt"} /-->' );
excerpt_check( str_contains( $latest, 'wp-block-latest-posts__post-title' ) && ! str_contains( $latest, 'post-excerpt' ), 'Latest Posts keeps headlines and removes generated excerpts' );
