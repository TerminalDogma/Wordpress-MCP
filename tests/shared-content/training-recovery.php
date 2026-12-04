<?php
use MSC\{Plugin, TrainingFixtureRecovery};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) ) { WP_CLI::error( 'Disposable test network required.' ); }
$store = Plugin::store();
$tag = substr( wp_generate_uuid4(), 0, 8 );
$fixture = '<p>This is a synthetic, fully described catalog integration fixture with a verified source identity, lead performer, director and production company.</p>';
$record = $store->create( 'msc_movie', array( 'title' => "Recovery test $tag", 'content' => '<p>Original overview.</p>', 'runtime' => 90 ) );
$record = $store->update( $record['uuid'], array( 'content' => $fixture, 'runtime' => 112, 'additional_metadata' => array( 'training_catalog' => array( 'version' => 2 ) ) ), (int) $record['version'] );
$record = $store->update( $record['uuid'], array( 'runtime' => 98, 'seo_title' => 'Edited after import' ), (int) $record['version'] );
$id = (int) $record['id'];
$dry_run = TrainingFixtureRecovery::run( false, $id );
if ( array( 'content', 'additional_metadata' ) !== $dry_run[0]['fields'] || $fixture !== $store->get( $id )['data']['content'] ) {
	WP_CLI::error( 'The dry run must preview only unchanged fixture fields and leave the data intact.' );
}
TrainingFixtureRecovery::run( true, $id );
$recovered = $store->get( $id );
if ( '<p>Original overview.</p>' !== $recovered['data']['content'] || 98 !== $recovered['data']['runtime'] || 'Edited after import' !== $recovered['data']['seo_title'] ||
	array() !== $recovered['data']['additional_metadata'] || $record['state'] !== $recovered['state'] || TrainingFixtureRecovery::run( false, $id ) ) {
	WP_CLI::error( 'Recovery must restore earlier fields, preserve later edits and lifecycle state, and be safe to rerun.' );
}
$orphan = $store->create( 'msc_movie', array( 'title' => "No source revision $tag", 'content' => $fixture ) );
$report = TrainingFixtureRecovery::run( true, (int) $orphan['id'] );
if ( $report[0]['fields'] || ! $report[0]['review'] || $fixture !== $store->get( (int) $orphan['id'] )['data']['content'] ) {
	WP_CLI::error( 'Records without a preceding clean revision must remain available for manual recovery.' );
}
$modified = $store->create( 'msc_movie', array( 'title' => "Modified overview $tag", 'content' => '<p>Original overview.</p>' ) );
$modified = $store->update( $modified['uuid'], array( 'content' => $fixture, 'runtime' => 112, 'additional_metadata' => array( 'training_catalog' => array( 'version' => 2 ) ) ), (int) $modified['version'] );
$modified = $store->update( $modified['uuid'], array( 'content' => $fixture . '<p>Later editor notes.</p>' ), (int) $modified['version'] );
$report = TrainingFixtureRecovery::run( true, (int) $modified['id'] );
if ( $report[0]['fields'] || ! $report[0]['review'] || $modified['data'] !== $store->get( (int) $modified['id'] )['data'] ) {
	WP_CLI::error( 'A later edit to the same contaminated overview must remain available for manual recovery.' );
}
WP_CLI::success( 'Training recovery dry-run, selective restoration, later edits, missing revisions and retry checks passed.' );
