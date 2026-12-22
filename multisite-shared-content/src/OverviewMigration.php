<?php
namespace MSC;

/** One-time transfer of descriptions formerly rendered from post_excerpt. */
final class OverviewMigration {
	private static function missing( string $type, array $data ): bool {
		return '' === trim( $data[ Overview::source( $type, $data ) ] ?? '' );
	}

	public static function run( bool $preview, ?int $only = null ): array {
		global $wpdb;
		if ( ! current_user_can( 'manage_network_options' ) ) { throw new AccessDenied( 'Network administrator required.' ); }
		$sites = get_sites( array( 'network_id' => get_current_network_id(), 'fields' => 'ids', 'number' => 0, 'archived' => 0, 'deleted' => 0, 'spam' => 0 ) );
		$enabled = array();
		foreach ( $sites as $site ) {
			foreach ( get_blog_option( $site, 'msc_types', array() ) as $type ) { $enabled[ $type ][] = (int) $site; }
		}
		$records = Database::table( 'records' );
		$overrides = Database::table( 'overrides' );
		$totals = array( 'shared' => 0, 'local' => 0 );
		$after = 0;
		do {
			$ids = null !== $only ? array( $only ) : $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM $records r WHERE id > %d AND state='active' AND
				(JSON_EXTRACT(data,'$.excerpt') IS NOT NULL OR EXISTS
				(SELECT 1 FROM $overrides o WHERE o.record_id=r.id AND field='excerpt')) ORDER BY id LIMIT 100", $after
			) );
			Database::check( '' === $wpdb->last_error );
			foreach ( $ids as $id ) {
				$after = (int) $id;
				$changes = Database::record( $after, static fn() => self::transfer( $after, $enabled, $preview ) );
				$totals['shared'] += $changes['shared'];
				$totals['local'] += $changes['local'];
			}
		} while ( count( $ids ) === 100 );
		return $totals;
	}

	private static function transfer( int $id, array $enabled, bool $preview ): array {
		global $wpdb;
		$store = Plugin::store();
		$r = $store->get( $id );
		$counts = array( 'shared' => 0, 'local' => 0 );
		if ( ! $r || 'active' !== $r['state'] ) { return $counts; }
		$type = $r['type'];
		$fields = Schema::all()[ $type ]['fields'] ?? array();
		if ( empty( $enabled[ $type ] ) || 'post_content' !== ( $fields['content']['property'] ?? '' ) ||
			'post_excerpt' !== ( $fields['excerpt']['property'] ?? '' ) ) { return $counts; }
		$data = $r['data'];
		$shared = self::missing( $type, $data ) && '' !== trim( $data['excerpt'] ?? '' );

		// Inspect inherited values before a global write could mask a local description.
		$sites = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT site_id FROM ' . Database::table( 'overrides' ) .
			" WHERE record_id=%d AND field IN ('excerpt','content','editorial_synopsis')", $id ) );
		Database::check( '' === $wpdb->last_error );
		foreach ( array_intersect( $enabled[ $type ], $sites ) as $site ) {
			$local = $store->resolved( $id, $site );
			if ( ! $local['mapping'] || ! self::missing( $type, $local['data'] ) ) { continue; }
			$text = $local['data']['excerpt'] ?? '';
			// Preserve an explicitly blank local excerpt when the network gains a description.
			if ( ! $shared && '' === trim( $text ) ) { continue; }
			if ( $shared && ! array_key_exists( 'content', $local['overrides'] ) && ! array_key_exists( 'excerpt', $local['overrides'] ) ) { continue; }
			++$counts['local'];
			if ( $preview ) { continue; }
			switch_to_blog( $site );
			try { $store->local( $id, array( 'content' => $text ), array(), (int) $local['mapping']['local_version'] ); }
			finally { restore_current_blog(); }
		}
		if ( ! $shared ) { return $counts; }
		++$counts['shared'];
		if ( $preview ) { return $counts; }
		$patch = array( 'content' => $data['excerpt'] );
		$credit = $data['additional_metadata']['open_import']['fields']['excerpt'] ?? null;
		if ( $credit && ( $credit['hash'] ?? '' ) === OpenImport::hash( $data['excerpt'] ) ) {
			$patch['additional_metadata'] = $data['additional_metadata'];
			$patch['additional_metadata']['open_import']['fields']['content'] = $credit;
		}
		switch_to_blog( $enabled[ $type ][0] );
		try { $store->update( $id, $patch, (int) $r['version'] ); }
		finally { restore_current_blog(); }
		return $counts;
	}
}
