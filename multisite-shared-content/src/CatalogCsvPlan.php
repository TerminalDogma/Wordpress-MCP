<?php
namespace MSC;

/** Read-only matching and validation. Row keys are local to this upload. */
final class CatalogCsvPlan {
	private static function candidates( string $type, string $title, array $ids ): array {
		global $wpdb;
		$tests = array();
		if ( '' !== $title ) {
			$tests[] = $wpdb->prepare( "LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(data,'$.title')))) = LOWER(%s)", trim( $title ) );
		}
		foreach ( $ids as $key => $id ) {
			$tests[] = $wpdb->prepare( "JSON_UNQUOTE(JSON_EXTRACT(data,%s)) = %s", '$.external_ids.' . $key, $id );
		}
		if ( ! $tests ) { return array(); }
		$table = Database::table( 'records' );
		$matches = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $table WHERE type=%s AND (", $type ) . implode( ' OR ', $tests ) . ') ORDER BY id' );
		Database::check( '' === $wpdb->last_error );
		return array_map( static fn( $id ) => Plugin::store()->get( (int) $id ), $matches );
	}

	private static function match( string $type, string $record, array $values, array $ids ): ?array {
		$explicit = null;
		if ( '' !== $record ) {
			if ( ( ! ctype_digit( $record ) && ! wp_is_uuid( $record ) ) || ! ( $explicit = Plugin::store()->get( $record ) ) || $explicit['type'] !== $type ) {
				throw new \InvalidArgumentException( 'No shared record of this type has that record_id.' );
			}
		}
		$exact = $possible = array();
		$date = array( 'msc_show' => 'premiere_date', 'msc_person' => 'birth_date' )[ $type ] ?? 'release_date';
		$length = 'birth_date' === $date ? 10 : 4;
		$when = substr( $values[ $date ] ?? '', 0, $length );
		foreach ( self::candidates( $type, $explicit ? '' : ( $values['title'] ?? '' ), $ids ) as $candidate ) {
			$data = $candidate['data'];
			$known = array_intersect_key( array_filter( (array) ( $data['external_ids'] ?? array() ) ), $ids );
			if ( array_intersect_assoc( $known, $ids ) ) {
				$exact[] = $candidate;
				continue;
			}
			if ( $known ) { continue; }
			$other = substr( $data[ $date ] ?? '', 0, $length );
			if ( $when && $other && $when !== $other ) { continue; }
			if ( 'msc_episode' === $type ) {
				foreach ( array( 'parent_show', 'season_number', 'episode_number' ) as $key ) {
					if ( isset( $values[ $key ], $data[ $key ] ) && (string) $values[ $key ] !== (string) $data[ $key ] ) { continue 2; }
				}
			}
			$possible[] = $candidate;
		}
		if ( count( $exact ) > 1 || ( $explicit && $exact && $explicit['id'] !== $exact[0]['id'] ) ) {
			throw new \InvalidArgumentException( 'Source IDs point to different records. Check the identifiers.' );
		}
		$r = $explicit ?? $exact[0] ?? null;
		if ( ! $r && $possible ) {
			$dated = in_array( $type, array( 'msc_movie', 'msc_show', 'msc_game', 'msc_person' ), true );
			if ( count( $possible ) > 1 || ( $dated && ( ! $when || empty( $possible[0]['data'][ $date ] ) ) ) ) {
				throw new \InvalidArgumentException( 'Confirm the identity with record_id. Possible shared records #' . implode( ', #', array_column( $possible, 'id' ) ) . '.' );
			}
			$r = $possible[0];
		}
		if ( ! $r ) { return null; }
		if ( 'active' !== $r['state'] ) { throw new \InvalidArgumentException( 'The matching record is archived or trashed.' ); }
		if ( array_diff_assoc( array_intersect_key( array_filter( (array) ( $r['data']['external_ids'] ?? array() ) ), $ids ), $ids ) ) {
			throw new \InvalidArgumentException( 'An existing source ID conflicts with this row.' );
		}
		return $r;
	}

	private static function related( string $value, string $type, array $keys, array $rows ): string {
		if ( str_starts_with( $value, '@' ) ) {
			$number = $keys[ substr( $value, 1 ) ] ?? 0;
			if ( ! $number || $rows[ $number ]['type'] !== $type ) { throw new \InvalidArgumentException( "Unknown or incompatible row reference $value." ); }
			return $rows[ $number ]['uuid'] ?: $value;
		}
		if ( ! Schema::enabled( $type ) ) { throw new \InvalidArgumentException( 'The related catalog is disabled on this site.' ); }
		if ( ctype_digit( $value ) || wp_is_uuid( $value ) ) {
			$r = Plugin::store()->get( $value );
		} else {
			$matches = self::candidates( $type, $value, array() );
			$r = 1 === count( $matches ) ? $matches[0] : null;
		}
		if ( ! $r || 'active' !== $r['state'] || $type !== $r['type'] || ! NetworkSites::accepts( Plugin::store()->resolved( $r['uuid'] ) ) ) {
			throw new \InvalidArgumentException( "Cannot resolve $value. Use a unique name, record ID, UUID or @key." );
		}
		return $r['uuid'];
	}

	private static function check_site( string $type, array $data, ?array $record ): void {
		$resolved = $record ? Plugin::store()->resolved( $record['uuid'] ) : null;
		if ( $resolved && ( ! empty( $resolved['mapping']['suppressed'] ) || ! NetworkSites::accepts( $resolved ) ) ) {
			throw new \InvalidArgumentException( 'This record is excluded on this site.' );
		}
		$effective = array_replace( $record['data'] ?? array(), $data, $resolved['overrides'] ?? array() );
		if ( empty( trim( $effective['title'] ?? '' ) ) ) { throw new \InvalidArgumentException( 'A title is required.' ); }
		$parent = array( 'msc_episode' => 'parent_show', 'msc_comic_issue' => 'parent_comic' )[ $type ] ?? '';
		if ( $parent && empty( $effective[ $parent ] ) ) { throw new \InvalidArgumentException( "Provide $parent." ); }
		if ( 'msc_episode' === $type && str_starts_with( $effective['parent_show'], '@' ) ) { return; }
		if ( ! NetworkSites::accepts( array( 'type' => $type, 'data' => $effective ) ) ) {
			throw new \InvalidArgumentException( 'The row does not meet this site’s genre or platform rules.' );
		}
	}

	public static function build( string $csv, string $mode ): array {
		if ( ! isset( CatalogCsv::MODES[ $mode ] ) ) { throw new \InvalidArgumentException( 'Choose an import mode.' ); }
		$rows = $keys = $errors = $seen = $images = array();
		$raw = CatalogCsv::parse( $csv );
		foreach ( $raw as $n => $row ) {
			try {
				$type = CatalogCsv::type( $row['type'] ?? '' );
				$key = $row['key'] ?? '';
				if ( '' !== $key ) {
					if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,80}$/D', $key ) || isset( $keys[ $key ] ) ) {
						throw new \InvalidArgumentException( 'Use a unique key containing letters, numbers, underscores or hyphens.' );
					}
					$keys[ $key ] = $n;
				}
				$rows[ $n ] = array( 'type' => $type, 'key' => $key, 'uuid' => '' );
			} catch ( \InvalidArgumentException $e ) { $errors[ $n ] = $e->getMessage(); }
		}
		// Resolve parent identities before matching children, regardless of CSV row order.
		$parents = array( 'msc_show', 'msc_comic', 'msc_franchise' );
		uasort( $rows, static fn( $a, $b ) => in_array( $b['type'], $parents, true ) <=> in_array( $a['type'], $parents, true ) );
		foreach ( $rows as $n => $row ) {
			$column = '';
			try {
				$type = $row['type'];
				$schema = CatalogCsv::fields( $type );
				$input = $raw[ $n ];
				$target = $input['record_id'] ?? '';
				$synopsis = $input['synopsis'] ?? null;
				unset( $input['type'], $input['key'], $input['record_id'], $input['synopsis'] );
				$ids = CatalogCsv::ids( $input, $schema );
				$values = $dependencies = array();
				foreach ( $input as $column => $cell ) {
					if ( ! isset( $schema[ $column ] ) ) { throw new \InvalidArgumentException( 'Unknown column for this catalog type.' ); }
					$field = $schema[ $column ];
					$value = CatalogCsv::value( $type, $column, $field, $cell );
					if ( in_array( $field['type'], array( 'relationship', 'relationship_list' ), true ) ) {
						$refs = array();
						foreach ( (array) $value as $item ) {
							$ref = self::related( $item, $field['target'], $keys, $rows );
							if ( str_starts_with( $ref, '@' ) ) { $dependencies[ $ref ] = $keys[ substr( $ref, 1 ) ]; }
							$refs[] = $ref;
						}
						$value = 'relationship' === $field['type'] ? $refs[0] : array_values( array_unique( $refs ) );
					}
					if ( in_array( $field['type'], array( 'media', 'media_list' ), true ) ) {
						foreach ( 'media' === $field['type'] ? array( $value ) : $value as $image ) {
							if ( is_string( $image ) ) { $images[ $image ] = $values['title'] ?? $input['title'] ?? 'Catalog artwork'; }
						}
					}
					$values[ $column ] = $value;
				}
				$column = '';
				$r = self::match( $type, $target, $values, $ids );
				if ( null !== $synopsis ) {
					$column = 'synopsis';
					// Older exports can supply both a full description and a separate short synopsis.
					$field = isset( $values['content'] ) || isset( $values['editorial_synopsis'] ) ? 'excerpt' : Overview::source( $type, $r['data'] ?? array() );
					if ( ! isset( $schema[ $field ] ) || isset( $values[ $field ] ) ) { throw new \InvalidArgumentException( 'Invalid or duplicate synopsis column.' ); }
					$values[ $field ] = CatalogCsv::value( $type, $field, $schema[ $field ], $synopsis );
					$column = '';
				}
				$rows[ $n ]['uuid'] = $r['uuid'] ?? '';
				if ( $r && 'create' === $mode ) { throw new \InvalidArgumentException( "Already matches #{$r['id']}. Choose an update mode to replace fields." ); }
				if ( ! $r && 'update' === $mode ) { throw new \InvalidArgumentException( 'No matching record. Supply record_id or a source ID.' ); }
				Permissions::require( $r ? 'msc_edit_global' : 'msc_create_global', $type );
				if ( $ids ) { $values['external_ids'] = array_replace( $r['data']['external_ids'] ?? array(), $ids ); }
				if ( ! $values ) { throw new \InvalidArgumentException( 'Provide at least one catalog field.' ); }
				self::check_site( $type, $values, $r );
				$title = $values['title'] ?? $r['data']['title'];
				$identities = $r ? array( 'record:' . $r['id'] ) : array();
				foreach ( $ids as $provider => $id ) { $identities[] = "$type:$provider:$id"; }
				if ( ! $r && ! $ids ) {
					$disambiguate = array_intersect_key( $values, array_flip( array( 'release_date', 'premiere_date', 'birth_date', 'parent_show', 'season_number', 'episode_number' ) ) );
					$identities[] = $type . ':' . mb_strtolower( $title ) . ':' . wp_json_encode( $disambiguate );
				}
				foreach ( $identities as $identity ) {
					if ( isset( $seen[ $identity ] ) ) { throw new \InvalidArgumentException( 'Duplicate of row ' . $seen[ $identity ] . '.' ); }
					$seen[ $identity ] = $n;
				}
				$rows[ $n ] += array(
					'title' => $title, 'id' => (int) ( $r['id'] ?? 0 ), 'version' => (int) ( $r['version'] ?? 0 ),
					'values' => $values, 'before' => array_intersect_key( $r['data'] ?? array(), $values ),
					'dependencies' => $dependencies,
				);
			} catch ( \InvalidArgumentException | \JsonException | AccessDenied $e ) {
				$errors[ $n ] = ( $column ? "$column – " : '' ) . $e->getMessage();
			}
		}
		$ordered = array();
		if ( ! $errors ) {
			while ( $rows ) {
				$start = count( $rows );
				foreach ( $rows as $n => $row ) {
					if ( array_diff( $row['dependencies'], array_keys( $ordered ) ) ) { continue; }
					$ordered[ $n ] = $row;
					unset( $rows[ $n ] );
				}
				if ( count( $rows ) === $start ) { $errors[ array_key_first( $rows ) ] = 'Circular row references. Link existing records by ID instead.'; break; }
			}
		}
		ksort( $errors );
		return array( 'rows' => $ordered, 'errors' => $errors, 'images' => $images );
	}
}
