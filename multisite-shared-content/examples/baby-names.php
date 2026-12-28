<?php
use MSC\{BabyNames, Database, Plugin, Publications, Schema};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit; }

/** LocalPublicationImport runs this inside its existing admin, environment and import locks. */
final class LocalNameCollection {
	private array $sources;
	private array $new = array();

	public function __construct( array $snapshot, array $articles ) {
		global $wpdb;
		$profiles = Publications::profiles();
		$this->sources = $snapshot['sources'] ?? array();
		if ( ! $this->sources || empty( $snapshot['names'] ) || ! is_array( $snapshot['names'] ) ) {
			throw new RuntimeException( 'Missing name data.' );
		}
		$urls = array();
		foreach ( $this->sources as $ref => $source ) {
			$key = $source['site'];
			if ( ! preg_match( '/^[0-9]+-[0-9]+$/D', $ref ) || ! isset( $articles[ $key ] )
				|| ! is_int( $source['post'] ) || isset( $urls[ $key ][ $source['post'] ] ) || $source['post'] <= 0 || ! is_string( $source['title'] ) || ! trim( $source['title'] )
				|| ! str_starts_with( $source['url'], $profiles[ $key ]['source'] ) || ! filter_var( $source['url'], FILTER_VALIDATE_URL ) ) {
				throw new RuntimeException( "Invalid name list $ref." );
			}
			$urls[ $key ][ $source['post'] ] = $source['url'];
		}
		foreach ( $articles as $key => $posts ) {
			foreach ( $posts as $post => $row ) {
				if ( ( $urls[ $key ][ $post ] ?? '' ) !== $row['url'] ) { throw new RuntimeException( "Missing source for $key #$post." ); }
			}
		}
		// A stable import key keeps a subsequent editorial rename from creating a duplicate.
		$imported = $titles = $slugs = $seen = $paths = $linked = array();
		$records = $wpdb->get_col( $wpdb->prepare( 'SELECT data FROM ' . Database::table( 'records' ) . ' WHERE type=%s', BabyNames::TYPE ) );
		Database::check( '' === $wpdb->last_error );
		foreach ( $records as $json ) {
			$values = json_decode( $json, true, 32, JSON_THROW_ON_ERROR );
			if ( ! empty( $values['name_key'] ) ) { $imported[ $values['name_key'] ] = true; }
			$titles[ mb_strtolower( $values['title'] ?? '' ) ] = $slugs[ $values['slug'] ?? '' ] = true;
		}
		foreach ( $snapshot['names'] as $name ) {
			$key = mb_strtolower( $name['title'] );
			$slug = $name['slug'];
			$refs = $name['name_lists'];
			if ( ! preg_match( "/^[\\p{L}\\p{M} .'-]{2,60}$/uD", $name['title'] ) || ! preg_match( '/^[a-z0-9-]+$/D', $slug )
				|| isset( $seen[ $key ] ) || isset( $paths[ $slug ] ) || ! is_array( $refs ) || ! $refs
				|| count( $refs ) !== count( array_unique( $refs ) ) || array_diff( $refs, array_keys( $this->sources ) )
				|| ! is_array( $name['name_notes'] ) || array_diff( array_keys( $name['name_notes'] ), $refs )
				|| array_filter( $name['name_notes'], static fn( $note ) => ! is_string( $note ) || mb_strlen( $note ) > 300 )
				|| ! is_array( $name['name_collections'] ) || array_diff( $name['name_collections'], array_keys( BabyNames::COLLECTIONS ) ) ) {
				throw new RuntimeException( "Check the spelling, slug or source references for $key." );
			}
			$seen[ $key ] = $paths[ $slug ] = true;
			$linked += array_fill_keys( $refs, true );
			if ( isset( $imported[ $key ] ) ) { continue; }
			if ( isset( $titles[ $key ] ) || isset( $slugs[ $slug ] ) ) { throw new RuntimeException( "Review an existing name before importing $key." ); }
			$values = array_intersect_key( $name, array_flip( array( 'title', 'slug', 'name_lists', 'name_notes', 'name_collections' ) ) );
			$this->new[] = Schema::values( BabyNames::TYPE, $values + array( 'name_key' => $key ) );
		}
		if ( array_diff_key( $this->sources, $linked ) ) { throw new RuntimeException( 'A list has no associated names.' ); }
	}

	public function import( array $sites ): void {
		global $wpdb;
		foreach ( $sites as $site ) {
			if ( ! Schema::enabled( BabyNames::TYPE, $site ) ) {
				$types = get_blog_option( $site, 'msc_types', array() );
				$types[] = BabyNames::TYPE;
				Schema::participate( $site, $types );
			}
		}
		$network = get_current_network_id();
		$sources = $this->sources + get_network_option( $network, BabyNames::SOURCES, array() );
		if ( ! update_network_option( $network, BabyNames::SOURCES, $sources ) && get_network_option( $network, BabyNames::SOURCES ) !== $sources ) {
			throw new RuntimeException( 'Could not save the name source directory.' );
		}
		switch_to_blog( reset( $sites ) );
		try {
			$total = count( $this->new );
			WP_CLI::log( "Adding $total new shared names." );
			foreach ( $this->new as $i => $data ) {
				Database::transaction( static function () use ( $wpdb, $data, $sites ) {
					$record = Plugin::store()->create( BabyNames::TYPE, $data );
					$id = (int) $record['id'];
					foreach ( $sites as $site ) {
						// Only the new demo records go live. Regular editorial entries start as drafts.
						Database::check( $wpdb->insert( Database::table( 'maps' ), array( 'record_id' => $id, 'site_id' => $site, 'status' => 'publish' ) ) );
						Plugin::materializer()->sync( $id, $site );
						if ( empty( Plugin::store()->mapping( $id, $site )['post_id'] ) ) { throw new RuntimeException( "Name $id failed to publish on site $site." ); }
					}
					// This transaction has already delivered the new record to all three sites.
					Database::check( $wpdb->delete( Database::table( 'jobs' ), array( 'job_key' => "fanout:$id" ) ) );
				} );
				if ( 0 === ( $i + 1 ) % 50 ) { wp_cache_flush_runtime(); }
				if ( 0 === ( $i + 1 ) % 250 ) { WP_CLI::log( ( $i + 1 ) . " of $total names added." ); }
			}
		} finally { restore_current_blog(); }
	}
}
