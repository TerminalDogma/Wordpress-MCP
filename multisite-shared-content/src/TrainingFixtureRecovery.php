<?php
namespace MSC;

/** Recover unchanged fields overwritten by the historical synthetic training import. */
final class TrainingFixtureRecovery {
	private const MARKERS = array(
		'This is a synthetic, fully described catalog integration fixture with a verified source identity, lead performer, director and production company.',
		'A fully described television fixture following the cast through a series of documented adventures.',
	);

	private static function marked_fields( array $data ): array {
		return array_keys( array_filter( $data, static function ( $value ) {
			if ( ! is_string( $value ) ) { return false; }
			foreach ( self::MARKERS as $marker ) {
				if ( str_contains( $value, $marker ) ) { return true; }
			}
			return false;
		} ) );
	}

	private static function plan( array $record ): array {
		$store = Plugin::store();
		$current = $record['data'];
		$fixture = null;
		$history = $store->revisions( (int) $record['id'] );
		if ( ! $history || (int) $history[0]['version'] !== (int) $record['version'] ) {
			return array( 'changes' => array(), 'review' => array( 'Record changed during inspection or lacks a matching revision' ) );
		}
		foreach ( $history as $revision ) {
			$snapshot = json_decode( $revision['snapshot'], true, 64, JSON_THROW_ON_ERROR )['data'];
			if ( self::marked_fields( $snapshot ) ) { $fixture = $snapshot; continue; }
			if ( null === $fixture ) { break; }
			if ( 2 !== (int) ( $fixture['additional_metadata']['training_catalog']['version'] ?? 0 ) ) {
				return array( 'changes' => array(), 'review' => array( 'The revision lacks training-import provenance' ) );
			}

			$changes = array();
			$review = array();
			$schema = Schema::get( $record['type'] )['fields'];
			foreach ( $fixture as $name => $value ) {
				$existed = array_key_exists( $name, $snapshot );
				if ( $existed && $value === $snapshot[ $name ] ) { continue; }
				if ( ! array_key_exists( $name, $current ) || $value !== $current[ $name ] ) {
					// Another revision changed this field after the fixture import.
					continue;
				}
				if ( ! isset( $schema[ $name ] ) || 'title' === $name ) {
					$review[] = $name;
					continue;
				}
				$field = $schema[ $name ];
				$value = $existed ? $snapshot[ $name ] : match ( $field['type'] ) {
					'json', 'media', 'media_list', 'relationship_list', 'multiselect' => array(),
					'boolean' => false,
					default => '',
				};
				try { $changes[ $name ] = Schema::sanitize( $field, $value ); }
				catch ( \InvalidArgumentException $error ) { $review[] = $name; }
			}

			$review = array_merge( $review, self::marked_fields( array_replace( $current, $changes ) ) );
			if ( ! array_intersect_key( $changes, array_flip( self::marked_fields( $current ) ) ) ) {
				// Do not partially recover related fields if the contaminated overview was edited later.
				return array( 'changes' => array(), 'review' => array_values( array_unique( $review ) ) );
			}
			return array( 'changes' => $changes, 'review' => array_values( array_unique( $review ) ) );
		}
		return array( 'changes' => array(), 'review' => array( 'No preceding revision without fixture text' ) );
	}

	/** The optional record ID lets the integration test exercise a single fixture. */
	public static function run( bool $apply, ?int $only = null ): array {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
			throw new AccessDenied( 'Training recovery requires WP-CLI and a local network administrator.' );
		}
		global $wpdb;
		$store = Plugin::store();
		$table = Database::table( 'records' );
		$reports = array();
		foreach ( array( 'msc_movie', 'msc_show' ) as $type ) {
			$ids = $only ? array( $only ) : $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM $table WHERE type=%s AND state='active' AND (data LIKE %s OR data LIKE %s) ORDER BY id",
				$type, '%' . $wpdb->esc_like( self::MARKERS[0] ) . '%', '%' . $wpdb->esc_like( self::MARKERS[1] ) . '%'
			) );
			if ( ! $ids ) { continue; }
			$sites = get_sites( array( 'network_id' => get_current_network_id(), 'archived' => 0, 'spam' => 0, 'deleted' => 0, 'number' => 0 ) );
			$eligible = array_values( array_filter( $sites, static fn( $site ) => Schema::enabled( $type, (int) $site->blog_id ) ) );
			if ( ! $eligible ) { throw new \RuntimeException( 'Enable the affected content type on a site before recovery.' ); }
			switch_to_blog( (int) $eligible[0]->blog_id );
			try {
				foreach ( $ids as $id ) {
					$record = $store->get( (int) $id );
					if ( ! $record || $type !== $record['type'] || 'active' !== $record['state'] || ! self::marked_fields( $record['data'] ) ) { continue; }
					$plan = self::plan( $record );
					if ( $apply && $plan['changes'] ) {
						try { $store->update( (int) $id, $plan['changes'], (int) $record['version'] ); }
						catch ( \RuntimeException | \InvalidArgumentException $error ) {
							$plan = array( 'changes' => array(), 'review' => array( $error->getMessage() ) );
						}
					}
					$reports[] = array(
						'id' => (int) $id, 'title' => $record['data']['title'] ?? '',
						'fields' => array_keys( $plan['changes'] ), 'review' => $plan['review'],
					);
				}
			} finally { restore_current_blog(); }
		}
		return $reports;
	}
}
