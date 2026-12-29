<?php
/** Fill empty fields on the existing shared demo records. Never create or publish a post. */
use MSC\{BabyNames, Database, Plugin, Schema};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! is_multisite()
	|| is_subdomain_install() || '/' !== get_network()->path || ! is_main_site() || ! current_user_can( 'manage_network_options' ) ) {
	throw new RuntimeException( 'Run on the local network root as a network administrator.' );
}

function msc_demo_name_details(): void {
	global $wpdb;
	$sites = array();
	$other_sites = false;
	foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0 ) ) as $site ) {
		$key = trim( $site->path, '/' );
		$id = (int) $site->blog_id;
		if ( ! in_array( $key, BabyNames::SITES, true ) ) {
			$other_sites = $other_sites || Schema::enabled( BabyNames::TYPE, $id );
			continue;
		}
		if ( isset( $sites[ $key ] ) || $site->domain !== get_network()->domain || $site->deleted || $site->archived || $site->spam
			|| get_blog_option( $id, 'msc_site_identity' ) !== $key || ! get_blog_option( $id, 'msc_snapshot_site' )
			|| ! Schema::enabled( BabyNames::TYPE, $id ) ) {
			throw new RuntimeException( "Check the demo installation at /$key/ and import the original baby names pack first." );
		}
		$sites[ $key ] = $id;
	}
	$sources = get_network_option( get_current_network_id(), BabyNames::SOURCES, array() );
	if ( ! $sources || array_diff( BabyNames::SITES, array_keys( $sites ) ) ) {
		throw new RuntimeException( 'Import wordpress-baby-names.zip with the publications command first.' );
	}
	$details = BabyNames::research();
	if ( ! $details ) { throw new RuntimeException( 'The reference data at data/baby-name-references/details.json is missing or unreadable.' ); }
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, version, data FROM " . Database::table( 'records' ) . " WHERE type=%s AND state='active' ORDER BY id", BabyNames::TYPE ) );
	Database::check( '' === $wpdb->last_error );
	$seen = $updates = array();
	$counts = array_fill_keys( BabyNames::DETAILS, 0 );
	foreach ( $rows as $row ) {
		$data = json_decode( $row->data, true, 32, JSON_THROW_ON_ERROR );
		$title = $data['title'];
		if ( ! isset( $details[ $title ] ) || ( $data['name_key'] ?? '' ) !== mb_strtolower( $title ) || empty( $data['name_lists'] ) ) { continue; }
		if ( isset( $seen[ $title ] ) ) { throw new RuntimeException( "Duplicate shared name: $title" ); }
		$seen[ $title ] = true;
		$delta = BabyNames::missing_details( $data, $details[ $title ] );
		if ( ! $delta ) { continue; }
		foreach ( $delta as $field => $value ) {
			foreach ( $details[ $title ]['refs'][ $field ] as $ref ) {
				if ( str_starts_with( $ref, 'a:' ) && ! isset( $sources[ substr( $ref, 2 ) ] ) ) { throw new RuntimeException( "Missing article reference for $title." ); }
			}
			++$counts[ $field ];
		}
		$updates[ (int) $row->id ] = array( (int) $row->version, $delta );
	}
	if ( ! $seen ) { throw new RuntimeException( 'No matching imported names. Check the original baby names pack.' ); }
	$total = count( $updates );
	WP_CLI::log( count( $seen ) . " spellings matched. Filling fields on $total shared names." );
	$done = 0;
	switch_to_blog( reset( $sites ) );
	try {
		foreach ( $updates as $id => [ $version, $delta ] ) {
			Database::transaction( static function () use ( $wpdb, $id, $version, $delta, $sites, $other_sites ) {
				Plugin::store()->update( $id, $delta, $version );
				foreach ( $sites as $site ) {
					if ( empty( Plugin::store()->mapping( $id, $site )['post_id'] ) ) { throw new RuntimeException( "Check the mapping for name $id on site $site." ); }
					Plugin::materializer()->sync( $id, $site );
				}
				// Do not consume earlier queued work or jobs needed by additional subscribers.
				if ( ! $other_sites ) {
					Database::check( $wpdb->delete( Database::table( 'jobs' ), array( 'job_key' => "fanout:$id", 'generation' => 1 ) ) );
				}
			} );
			if ( 0 === ++$done % 50 ) { wp_cache_flush_runtime(); }
			if ( 0 === $done % 250 ) { WP_CLI::log( "$done of $total names updated." ); }
		}
	} finally { restore_current_blog(); }
	WP_CLI::success( "$done names updated. Fields added: " . wp_json_encode( $counts ) );
}

try {
	Database::lock( 'local-publications', 'msc_demo_name_details' );
} catch ( Throwable $error ) {
	WP_CLI::error( $error->getMessage() );
}
