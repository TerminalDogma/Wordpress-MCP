<?php
use MSC\{Database, OpenImport, Plugin, TrainingCatalog};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || 'local' !== wp_get_environment_type() ) { WP_CLI::error( 'Disposable network required.' ); }
require_once '/msc-examples/catalog-records.php';

$check = static function ( $ok, string $label ) {
    if ( ! $ok ) { throw new RuntimeException( 'Failed editorial import check for ' . $label ); }
};
$rollback = new RuntimeException( 'End of temporary fixtures' );
try {
    Database::transaction( static function () use ( $check, $rollback ) {
        $store = Plugin::store();
        $tag = random_int( 1000000, 9999999 );
        $base = array(
            'title' => "Catalog title $tag", 'release_date' => '2010-07-08',
            'external_ids' => array( 'imdb' => "tt99$tag", 'tmdb' => "88$tag" ),
        );
        $find = static fn() => MSC_Editorial_Catalog_Records::find( 'msc_movie', $base );
        $expect_skip = static function ( $id ) use ( $find, $check ) {
            try { $find(); }
            catch ( DomainException $e ) { $check( str_contains( $e->getMessage(), "#$id " ), 'skipped record number' ); return; }
            throw new RuntimeException( 'Expected a skipped match for #' . $id );
        };
        $store->create( 'msc_movie', array( 'title' => $base['title'], 'release_date' => '2000-01-01' ) );
        $check( null === $find(), 'different adaptation' );

        // A confirmed title-only match must never fall back to creating a record or picking a sibling.
        $film = array(
            'title' => "Undated film $tag", 'release_date' => '2026-05-15',
            'external_ids' => array( 'imdb' => "tt5$tag", 'tmdb' => "55$tag" ),
        );
        $lookup = static fn( $id ) => MSC_Editorial_Catalog_Records::find( 'msc_movie', $film, $id );
        $reject = static function ( $id ) use ( $lookup ) {
            try { $lookup( $id ); }
            catch ( DomainException $e ) { return; }
            throw new RuntimeException( 'An incompatible or unconfirmed record must not be selected.' );
        };
        $undated = $store->create( 'msc_movie', array( 'title' => $film['title'] ) );
        $id = (int) $undated['id'];
        $reject( null );
        $reject( 0 );
        $reject( (int) $store->create( 'msc_movie', array( 'title' => 'Different film ' . $tag ) )['id'] );
        $reject( (int) $store->create( 'msc_movie', array( 'title' => $film['title'], 'release_date' => '1976-08-01' ) )['id'] );
        $reject( (int) $store->create( 'msc_movie', array( 'title' => $film['title'], 'score_imdb_id' => "tt6$tag" ) )['id'] );
        $reject( (int) $store->create( 'msc_movie', array( 'title' => $film['title'], 'external_ids' => array( 'imdb' => "tt7$tag" ) ) )['id'] );
        $check( $lookup( $id )['uuid'] === $undated['uuid'], 'selected the confirmed undated record' );
        $store->update( $id, $film, (int) $undated['version'] );
        $check( $lookup( $id )['uuid'] === $undated['uuid'] && $lookup( null )['uuid'] === $undated['uuid'], 'future automatic and explicit matches' );
        $other = $store->create( 'msc_movie', $film );
        $reject( $id );
        $store->update( $other['id'], array(), (int) $other['version'], 'archived' );
        $reject( $id );

        $seed = $base;
        $seed['external_ids'] = array( 'imdb' => "tt99$tag", 'wikidata' => "Q99$tag" );
        $seed['content'] = '<p>Original training summary</p>';
        $hashes = array();
        foreach ( $seed as $key => $value ) { $hashes[ $key ] = array( 'hash' => OpenImport::hash( $value ) ); }
        $seed['additional_metadata'] = array(
            'training_catalog' => array( 'version' => 1, 'source_id' => "Q99$tag", 'retired_for_rebuild' => true ),
            'open_import' => array( 'fields' => $hashes ),
        );
        $r = $store->create( 'msc_movie', $seed );
        $r = $store->update( $r['id'], array(), (int) $r['version'], 'archived' );
        $check( TrainingCatalog::replaceable( $r ) && $find()['id'] === $r['id'], 'automatically retired training entry' );
        $patch = $base + array( 'content' => '<p>Detailed overview</p>', 'additional_metadata' => array( 'editorial_catalog' => array() ) );
        $rebuilt = MSC_Editorial_Catalog_Records::rebuild( $r, $patch );
        $check( $r['uuid'] === $rebuilt['uuid'] && 'active' === $rebuilt['state'] && "Q99$tag" === $rebuilt['data']['external_ids']['wikidata'], 'in-place rebuild' );
        $check( $rebuilt['data']['content'] === $patch['content'] && ! isset( $rebuilt['data']['additional_metadata']['training_catalog'] ), 'retired copy replaced' );
        $archived = $store->update( $r['id'], array(), (int) $rebuilt['version'], 'archived' );
        $expect_skip( $archived['id'] );
        $store->update( $r['id'], array(), (int) $archived['version'], 'trash' );
        $expect_skip( $archived['id'] );

        $store->create( 'msc_movie', array( 'title' => $base['title'] ) );
        $store->create( 'msc_movie', array_diff_key( $base, array( 'external_ids' => true ) ) );
        $exact = $store->create( 'msc_movie', $base );
        $check( $find()['uuid'] === $exact['uuid'], 'active ID wins over title, year and inactive matches' );
        $other = $store->create( 'msc_movie', $base );
        $expect_skip( $other['id'] );
        $ids = array( 'imdb' => "tt99$tag", 'tmdb' => "77$tag" );
        $store->update( $other['id'], array( 'external_ids' => $ids ), (int) $other['version'] );
        $expect_skip( $other['id'] );

        $fields = $base + array(
            'content' => '<p>Updated summary</p>', 'listical_blurb' => '<p>Supplied copy</p>', 'imdb_score' => 8.8,
            'poster' => array( 'site_id' => 2, 'attachment_id' => 100 ),
            'additional_metadata' => array( 'editorial_catalog' => array( 'tmdb' => 'https://example.org/movie', 'imdb' => 'https://example.org/title' ) ),
        );
        $old = array(
            'content' => 'Hand-edited', 'listical_blurb' => 'Earlier recommendation', 'imdb_score' => 5,
            'external_ids' => array( 'wikidata' => "Q99$tag" ), 'additional_metadata' => array( 'custom' => 'keep' ),
            'featured_image' => array( 'site_id' => 2, 'attachment_id' => 123 ),
            'poster' => array( 'site_id' => 2, 'attachment_id' => 456 ),
        );
        $changes = MSC_Editorial_Catalog_Records::changes( $fields, $old );
        foreach ( array( 'content', 'listical_blurb', 'imdb_score', 'poster' ) as $key ) {
            $check( $fields[ $key ] === $changes[ $key ], "replace $key" );
        }
        $check( ! isset( $changes['featured_image'] ) && 'keep' === $changes['additional_metadata']['custom'] && "Q99$tag" === $changes['external_ids']['wikidata'], 'independent artwork and metadata' );
        $check( ! MSC_Editorial_Catalog_Records::changes( $fields, array_replace( $old, $changes ) ), 'repeat import without revisions' );
        unset( $fields['listical_blurb'] );
        $old['featured_image'] = $old['poster'];
        $changes = MSC_Editorial_Catalog_Records::changes( $fields, $old );
        $check( ! isset( $changes['listical_blurb'] ) && $changes['featured_image'] === $fields['poster'], 'no supplied blurb and linked poster' );
        throw $rollback;
    } );
} catch ( RuntimeException $error ) {
    if ( $rollback !== $error ) { throw $error; }
}
WP_CLI::success( 'Editorial catalog identity, retired training records, conflicts, overwrites and repeat imports passed.' );
