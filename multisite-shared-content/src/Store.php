<?php
namespace MSC;

/** Network records, local mappings and overrides. Editors and importers share these write paths. */
final class Store {
	public function get( $id ): ?array {
		global $wpdb;
		// Fresh authoritative reads avoid persistent object-cache races after CAS updates.
		$numeric = is_int( $id ) || ctype_digit( (string) $id );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'records' ) . ' WHERE ' . ( $numeric ? 'id=%d' : 'uuid=%s' ), $id ), ARRAY_A );
		Database::check( '' === $wpdb->last_error );
		if ( ! $row ) { return null; }
		$row['data'] = json_decode( $row['data'], true, 64, JSON_THROW_ON_ERROR );
		return $row;
	}
	public function create( string $type, array $data, ?\WP_Post $origin = null ): array {
		Permissions::require( 'msc_create_global', $type );
		$data = Schema::values( $type, $data );
		return Database::transaction( function () use ( $type, $data, $origin ) {
			global $wpdb;
			Database::check( $wpdb->insert( Database::table( 'records' ), array( 'uuid' => wp_generate_uuid4(), 'type' => $type, 'data' => wp_json_encode( $data ), 'author' => get_current_user_id(), 'updated_at' => current_time( 'mysql', true ) ) ) );
			$r = $this->get( (int) $wpdb->insert_id );
			if ( $origin ) {
				// The worker cannot see the new record or its fan-out until the native post is mapped.
				$status = in_array( $origin->post_status, array( 'publish', 'private', 'pending', 'future' ), true ) ? $origin->post_status : 'draft';
				Database::check( $wpdb->insert( Database::table( 'maps' ), array(
					'record_id' => $r['id'], 'site_id' => get_current_blog_id(), 'post_id' => $origin->ID, 'status' => $status,
				) ) );
			}
			$this->revision( $r ); $this->index( $r, 0, $data, false ); Queue::fanout( (int) $r['id'] );
			return $r;
		} );
	}
	/** Save a versioned change with its revision, index and queued propagation in one transaction. */
	public function update( $id, array $data, int $version, ?string $state = null ): array {
		return $this->save_global( $id, $data, $version, $state, false );
	}

	private function save_global( $id, array $data, int $version, ?string $state, bool $replace ): array {
		$r = $this->get( $id );
		if ( ! $r ) { throw new \InvalidArgumentException( 'Record not found.' ); }
		Permissions::require( $state ? 'msc_trash_global' : 'msc_edit_global', $r['type'] );
		if ( $state && ! current_user_can( 'manage_network_options' ) ) { throw new AccessDenied( 'Only network administrators can change global lifecycle state.' ); }
		if ( $state && ! in_array( $state, array( 'active', 'trash', 'archived' ), true ) ) { throw new \InvalidArgumentException( 'Invalid global state.' ); }
		// A full editor form can resend the current website while the host is offline.
		if ( ! $replace && 'msc_show' === $r['type'] && isset( $data['official_website'] ) && $data['official_website'] === ( $r['data']['official_website'] ?? null ) ) {
			unset( $data['official_website'] );
		}
		$clean = Schema::values( $r['type'], $data );
		if ( ! $replace && ! array_key_exists( 'additional_metadata', $clean ) && isset( $r['data']['additional_metadata']['credit_names'] ) ) {
			$metadata = $r['data']['additional_metadata'];
			$names = array_diff_key( $metadata['credit_names'], $clean );
			if ( $names !== $metadata['credit_names'] ) {
				$metadata['credit_names'] = $names;
				$clean['additional_metadata'] = $metadata;
			}
		}
		return Database::record( (int) $r['id'], function () use ( $r, $clean, $version, $state, $replace ) {
			global $wpdb;
			$current = $this->get( (int) $r['id'] );
			if ( ! $current || (int) $current['version'] !== (int) $r['version'] ) {
				throw new \RuntimeException( 'Conflict: global record changed. Reload before saving.' );
			}
			$r['data'] = $replace ? $clean : array_replace( $r['data'], $clean );
			$result = Database::check( $wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::table( 'records' ) . ' SET data=%s, state=%s, version=version+1, updated_at=%s WHERE id=%d AND version=%d', wp_json_encode( $r['data'] ), $state ?? $r['state'], current_time( 'mysql', true ), $r['id'], $version ) ) );
			if ( 1 !== $result ) { throw new \RuntimeException( 'Conflict: global record changed. Reload before saving.' ); }
			$r = $this->get( (int) $r['id'] ); $this->revision( $r ); $this->index( $r, 0, $r['data'] ); Queue::fanout( (int) $r['id'] );
			return $r;
		} );
	}
	private function revision( array $r ): void {
		global $wpdb;
		Database::check( $wpdb->insert( Database::table( 'revisions' ), array( 'record_id' => $r['id'], 'version' => $r['version'], 'actor' => get_current_user_id(), 'site_id' => get_current_blog_id(), 'snapshot' => wp_json_encode( array( 'data' => $r['data'], 'state' => $r['state'] ) ), 'created_at' => current_time( 'mysql', true ) ) ) );
	}
	public function revisions( $id ): array {
		global $wpdb; $r = $this->get( $id );
		if ( ! $r ) { return array(); }
		Permissions::require( 'msc_edit_global', $r['type'] );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'revisions' ) . ' WHERE record_id=%d ORDER BY version DESC LIMIT 100', $r['id'] ), ARRAY_A );
	}
	public function restore( $id, int $revision, int $expected ): array {
		global $wpdb; $r = $this->get( $id );
		if ( ! $r ) { throw new \InvalidArgumentException( 'Record not found.' ); }
		$row = $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM ' . Database::table( 'revisions' ) . ' WHERE record_id=%d AND version=%d', $r['id'], $revision ) );
		if ( ! $row ) { throw new \InvalidArgumentException( 'Revision not found.' ); }
		$snapshot = json_decode( $row, true, 64, JSON_THROW_ON_ERROR );
		$fields = array_intersect_key( $snapshot['data'], Schema::get( $r['type'] )['fields'] );
		return $this->save_global( $id, $fields, $expected, null, true );
	}
	public function mapping( int $id, ?int $site = null, bool $lock = false ): ?array {
		global $wpdb;
		$mapping = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Database::table( 'maps' ) . ' WHERE record_id=%d AND site_id=%d' . ( $lock ? ' FOR UPDATE' : '' ), $id, $site ?? get_current_blog_id() ), ARRAY_A );
		Database::check( '' === $wpdb->last_error );
		return $mapping;
	}
	public function by_post( int $post, ?int $site = null ): ?array {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT record_id FROM ' . Database::table( 'maps' ) . ' WHERE site_id=%d AND post_id=%d', $site ?? get_current_blog_id(), $post ) );
		Database::check( '' === $wpdb->last_error );
		return $id ? $this->get( (int) $id ) : null;
	}
	/** Look up native post mappings together when rendering a list of public posts. */
	public function record_ids_for_posts( array $posts ): array {
		if ( ! $posts ) { return array(); }
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $posts ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT post_id,record_id FROM ' . Database::table( 'maps' ) . " WHERE site_id=%d AND post_id IN ($placeholders)",
			get_current_blog_id(), ...array_values( $posts )
		), ARRAY_A );
		return array_column( $rows, 'record_id', 'post_id' );
	}
	public function overrides( int $id, ?int $site = null ): array {
		global $wpdb; $result = array();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT field,value FROM ' . Database::table( 'overrides' ) . ' WHERE record_id=%d AND site_id=%d', $id, $site ?? get_current_blog_id() ), ARRAY_A );
		foreach ( $rows as $row ) { $result[ $row['field'] ] = json_decode( $row['value'], true, 64, JSON_THROW_ON_ERROR ); }
		return $result;
	}
	/** Return the mapping, original global values and effective values for the requested site. */
	public function resolved( $id, ?int $site = null ): ?array {
		$r = $this->get( $id );
		if ( ! $r ) { return null; }
		$site = $site ?? get_current_blog_id(); $r['mapping'] = $this->mapping( (int) $r['id'], $site );
		// A rolled-back version can be reused by the next save.
		if ( Database::in_transaction() ) {
			$r['overrides'] = $this->overrides( (int) $r['id'], $site );
		} else {
			$key = 'committed:' . get_current_network_id() . ':' . $r['id'] . ':' . $site . ':' . $r['version'] . ':' . ( $r['mapping']['local_version'] ?? 0 );
			$cached = wp_cache_get( $key, 'msc_resolved' );
			$r['overrides'] = false === $cached ? $this->overrides( (int) $r['id'], $site ) : $cached;
			if ( false === $cached ) { wp_cache_set( $key, $r['overrides'], 'msc_resolved', 300 ); }
		}
		$r['global'] = $r['data']; $r['data'] = array_replace( $r['data'], $r['overrides'] );
		if ( DogBreeds::TYPE === $r['type'] ) {
			$r['global'] = DogBreeds::with_rating_defaults( $r['global'] );
			$r['data'] = DogBreeds::with_rating_defaults( $r['data'] );
		}
		return $r;
	}
	/** Save overrides and publication for the current site. Reset fields inherit their network values again. */
	public function local( $id, array $values, array $reset, int $version, ?string $status = null ): array {
		$r = $this->get( $id );
		if ( ! $r ) { throw new \InvalidArgumentException( 'Record not found.' ); }
		Permissions::require( $values || $reset || ! $status ? 'msc_override_local' : 'msc_publish_local', $r['type'] );
		$schema = Schema::get( $r['type'] );
		foreach ( array_unique( array_merge( array_keys( $values ), $reset ) ) as $key ) {
			if ( ! isset( $schema['fields'][ $key ] ) || false === ( $schema['fields'][ $key ]['override'] ?? true ) ) { throw new \InvalidArgumentException( 'Field cannot be overridden: ' . $key ); }
		}
		if ( $status ) {
			Permissions::require( 'msc_publish_local', $r['type'] );
			if ( ! in_array( $status, array( 'draft', 'publish', 'private', 'pending', 'future', 'unpublished', 'removed' ), true ) ) { throw new \InvalidArgumentException( 'Invalid local status.' ); }
		}
		$values = Schema::values( $r['type'], $values ); $site = get_current_blog_id();
		$id = (int) $r['id'];
		$publication = in_array( $status, array( 'publish', 'future' ), true );
		$save = function () use ( $r, $values, $reset, $version, $status, $site ) {
			global $wpdb;
			$changed = Database::check( $wpdb->query( $wpdb->prepare( 'UPDATE ' . Database::table( 'maps' ) . ' SET local_version=local_version+1' . ( $status ? ',status=%s,suppressed=%d' : '' ) . ' WHERE record_id=%d AND site_id=%d AND local_version=%d', ...array_merge( $status ? array( $status, (int) ( 'removed' === $status ) ) : array(), array( $r['id'], $site, $version ) ) ) ) );
			if ( 1 !== $changed ) { throw new \RuntimeException( 'Conflict: local record changed or is not materialized. Reload.' ); }
			foreach ( $values as $key => $value ) { Database::check( $wpdb->replace( Database::table( 'overrides' ), array( 'record_id' => $r['id'], 'site_id' => $site, 'field' => $key, 'value' => wp_json_encode( $value ) ) ) ); }
			foreach ( $reset as $key ) { Database::check( $wpdb->delete( Database::table( 'overrides' ), array( 'record_id' => $r['id'], 'site_id' => $site, 'field' => $key ) ) ); }
			Queue::sync( (int) $r['id'], $site );
		};
		Database::record( $id, function () use ( $id, $site, $status, $save, $publication ) {
			global $wpdb;
			if ( 'future' === $status ) {
				$before = $this->mapping( $id, $site );
				if ( empty( $before['post_id'] ) || ! Materializer::has_future_date( Publication::lock_native( (int) $before['post_id'] ) ) ) {
					throw new \InvalidArgumentException( 'Set a future publication date in the WordPress editor before scheduling.' );
				}
			}
			$save();
			Plugin::materializer()->sync( $id, $site );
			if ( $publication ) {
				$after = $this->mapping( $id, $site );
				// Do not cache an uncommitted publication inside a larger global save.
				$native = empty( $after['post_id'] ) ? null : $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID=%d", $after['post_id'] ) );
				if ( $status !== ( $after['status'] ?? '' ) || $status !== $native ) {
					throw new \RuntimeException( 'WordPress did not apply the requested publication status.' );
				}
			}
		} );
		return $this->resolved( $id );
	}
	public function clear_index( int $record, int $site ): void {
		global $wpdb;
		$table = Database::table( 'lookup' );
		$fields = $wpdb->get_col( $wpdb->prepare( "SELECT field FROM $table WHERE record_id=%d AND site_id=%d", $record, $site ) );
		Database::check( '' === $wpdb->last_error );
		// Deleting by the full primary key avoids locking gaps for unrelated records.
		foreach ( $fields as $field ) {
			Database::check( $wpdb->delete( $table, array( 'record_id' => $record, 'site_id' => $site, 'field' => $field ) ) );
		}
	}
	public function reindex_global( int $id ): void {
		Database::record( $id, function () use ( $id ) {
			$record = $this->get( $id );
			if ( $record ) { $this->index( $record, 0, $record['data'] ); }
		} );
	}
	public function index( array $r, int $site, array $data, bool $replace = true, array $overrides = array() ): void {
		global $wpdb;
		if ( $replace ) { $this->clear_index( (int) $r['id'], $site ); }
		$local = array_replace( $r, array( 'data' => $data, 'global' => $r['data'], 'overrides' => $overrides ) );
		if ( $site && 'msc_game' === $r['type'] ) { $local = GamePolicy::project( $local, $site ); }
		$indexed = $local['data'];
		foreach ( Schema::get( $r['type'] )['fields'] as $key => $field ) {
			if ( empty( $field['indexed'] ) || ! isset( $indexed[ $key ] ) || ! is_scalar( $indexed[ $key ] ) ) { continue; }
			$value = (string) $indexed[ $key ];
			$prefix = mb_substr( $value, 0, 191, 'UTF-8' );
			Database::check( $wpdb->insert( Database::table( 'lookup' ), array(
				'record_id' => $r['id'], 'site_id' => $site, 'field' => $key,
				'text_value' => $prefix, 'full_text_value' => $prefix === $value ? null : $value,
				'number_value' => 'number' === $field['type'] && is_numeric( $value ) ? wp_json_encode( (float) $indexed[ $key ] ) : null,
				'integer_value' => 'integer' === $field['type'] && is_numeric( $value ) ? $indexed[ $key ] : null,
			) ) );
		}
		ReleaseCalendar::index( $r, $site, $data );
		if ( $site ) { CatalogIndex::index( $local, $site ); }
	}
	/** Indexed global/site-materialized queries. Returns IDs; pagination is bounded. */
	public function query( string $type, array $filters = array(), int $site = 0, int $limit = 50, int $after = 0, bool $editor_list = false ): array {
		global $wpdb; $schema = Schema::get( $type ); $args = array( $type, $after );
		$sql = 'SELECT r.id FROM ' . Database::table( 'records' ) . " r WHERE r.type=%s AND r.id>%d AND r.state='active'";
		if ( $editor_list ) { $sql .= NetworkSites::tv_list_condition( $type ); }
		if ( $site ) {
			if ( NetworkSites::reality_filter( $type, $site ) ) {
				$posts = $wpdb->get_blog_prefix( $site ) . 'posts';
				$sql .= " AND EXISTS (SELECT 1 FROM " . Database::table( 'maps' ) . " tm JOIN $posts tp ON tm.post_id=tp.ID WHERE tm.site_id=%d AND tm.record_id=r.id AND tp.post_status='publish')";
				$args[] = $site;
			}
			$sql .= ' AND EXISTS (SELECT 1 FROM ' . Database::table( 'maps' ) . " m WHERE m.record_id=r.id AND m.site_id=%d AND m.suppressed=0 AND m.status='publish')"; $args[] = $site;
		}
		foreach ( $filters as $field => $value ) {
			if ( empty( $schema['fields'][ $field ]['indexed'] ) ) { throw new \InvalidArgumentException( 'Query field must be indexed.' ); }
			$op = '=';
			if ( is_array( $value ) ) { $op = $value['operator'] ?? '='; $value = $value['value'] ?? ''; }
			if ( ! in_array( $op, array( '=', '>=', '<=', '>', '<' ), true ) ) { throw new \InvalidArgumentException( 'Unsupported comparison.' ); }
			if ( ! is_scalar( $value ) ) { throw new \InvalidArgumentException( 'Query comparison value must be scalar.' ); }
			$field_type = $schema['fields'][ $field ]['type'];
			$comparison = "COALESCE(x.full_text_value,x.text_value)$op%s";
			$include_value = true;
			if ( in_array( $field_type, array( 'number', 'integer' ), true ) ) {
				if ( ! is_numeric( $value ) || ( is_float( $value ) && ! is_finite( $value ) ) ) { throw new \InvalidArgumentException( 'Finite numeric query value required.' ); }
				if ( 'number' === $field_type ) {
					if ( ! is_finite( (float) $value ) ) { throw new \InvalidArgumentException( 'Finite numeric query value required.' ); }
					$value = wp_json_encode( (float) $value );
					$comparison = "x.number_value$op(%s+0e0)";
				} else {
					list( $value, $fraction, $overflow ) = IntegerValue::parts( $value );
					$column = self::integer_index( 'x' );
					if ( ( $fraction || $overflow ) && '=' === $op
						|| ( $overflow > 0 && '>' === $op[0] ) || ( $overflow < 0 && '<' === $op[0] ) ) {
						$comparison = '0=1';
						$include_value = false;
					} elseif ( $overflow ) {
						$comparison = "$column IS NOT NULL";
						$include_value = false;
					} else {
						if ( $fraction > 0 ) { $op = '>' === $op[0] ? '>' : '<='; }
						if ( $fraction < 0 ) { $op = '<' === $op[0] ? '<' : '>='; }
						$comparison = "$column$op%d";
					}
				}
			}
			$sql .= ' AND EXISTS (SELECT 1 FROM ' . Database::table( 'lookup' ) . " x WHERE x.record_id=r.id AND x.site_id=%d AND x.field=%s AND $comparison)";
			array_push( $args, $site, $field );
			if ( $include_value ) { $args[] = $value; }
		}
		$sql .= ' ORDER BY r.id LIMIT %d'; $args[] = min( 500, max( 1, $limit ) );
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, ...$args ) ) );
	}

	/** Integer text is exact in legacy rows until the queued backfill replaces them. */
	public static function integer_index( string $alias ): string {
		return "COALESCE($alias.integer_value, IF($alias.number_value IS NOT NULL, CAST($alias.text_value AS SIGNED), NULL))";
	}
}
