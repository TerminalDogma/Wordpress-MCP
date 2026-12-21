<?php
namespace MSC;

/** Keep the approved preview on the server. Stage remote images before the database transaction. */
final class CatalogCsvImport {
	private const TTL = 30 * MINUTE_IN_SECONDS;

	public static function allowed(): bool {
		return current_user_can( 'upload_files' ) && ( current_user_can( 'msc_create_global' ) || current_user_can( 'msc_edit_global' ) ) && CatalogCsv::types();
	}

	private static function owner(): array {
		return array( get_current_network_id(), get_current_blog_id(), get_current_user_id() );
	}

	public static function preview( string $csv, string $mode ): array {
		if ( ! self::allowed() ) { throw new AccessDenied( 'You cannot import catalog records.' ); }
		$plan = CatalogCsvPlan::build( $csv, $mode );
		if ( $plan['errors'] ) { return $plan; }
		$token = wp_generate_uuid4();
		$ticket = array(
			'owner' => self::owner(), 'csv' => $csv, 'mode' => $mode, 'digest' => hash( 'sha256', serialize( $plan ) ),
			'images' => $plan['images'], 'saved' => array(), 'ids' => array_filter( array_column( $plan['rows'], 'id' ) ),
		);
		if ( ! set_transient( 'msc_csv_' . $token, $ticket, self::TTL ) ) {
			throw new \RuntimeException( 'The preview could not be saved. Try a smaller file.' );
		}
		return array( 'token' => $token ) + $plan;
	}

	private static function image( string $url, string $title ): array {
		$key = '_msc_csv_image';
		$hash = hash( 'sha256', $url );
		$ids = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids',
			'meta_key' => $key, 'meta_value' => $hash, 'numberposts' => 1 ) );
		if ( $ids && wp_attachment_is_image( $ids[0] ) && is_file( get_attached_file( $ids[0] ) ) ) {
			return Media::sanitize( array( 'site_id' => get_current_blog_id(), 'attachment_id' => $ids[0] ) );
		}
		$ref = MediaImport::import( $url, $title );
		update_post_meta( $ref['attachment_id'], $key, $hash );
		return $ref;
	}

	public static function confirm( string $token ): array {
		if ( ! self::allowed() || ! wp_is_uuid( $token ) ) { throw new AccessDenied( 'Invalid CSV confirmation.' ); }
		$key = 'msc_csv_' . $token;
		return Database::lock( $key, static function () use ( $key ) {
			$ticket = get_transient( $key );
			if ( ! $ticket || $ticket['owner'] !== self::owner() ) {
				throw new \InvalidArgumentException( 'This preview expired or was already used. Upload the file again.' );
			}
			// Keep slow image downloads out of transactions and split them across requests.
			$start = microtime( true );
			foreach ( array_diff_key( $ticket['images'], $ticket['saved'] ) as $url => $title ) {
				try { $ticket['saved'][ $url ] = self::image( $url, $title ); }
				catch ( \RuntimeException | \InvalidArgumentException $e ) {
					throw new \RuntimeException( "Artwork for $title could not be imported. " . $e->getMessage() );
				}
				if ( microtime( true ) - $start > 5 ) {
					if ( ! set_transient( $key, $ticket, self::TTL ) ) { throw new \RuntimeException( 'Could not save image progress.' ); }
					return array( 'progress' => count( $ticket['saved'] ), 'total' => count( $ticket['images'] ) );
				}
			}
			$result = Database::lock( 'csv-import', static function () use ( $ticket ) {
				return Database::transaction( static function () use ( $ticket ) {
					Database::lock_records( $ticket['ids'] );
					$plan = CatalogCsvPlan::build( $ticket['csv'], $ticket['mode'] );
					if ( $plan['errors'] || $ticket['digest'] !== hash( 'sha256', serialize( $plan ) ) ) {
						throw new \RuntimeException( 'The catalog changed since preview. Preview the CSV again before confirming.' );
					}
					return self::apply( $plan['rows'], $ticket['saved'] );
				} );
			} );
			delete_transient( $key );
			return $result;
		} );
	}

	/** The queue must see draft mappings even if a site's normal default is publish. */
	private static function drafts( array $record, array $sites ): void {
		global $wpdb;
		foreach ( $sites as $site ) {
			$id = (int) $site->blog_id;
			if ( Schema::enabled( $record['type'], $id ) && NetworkSites::accepts( $record, $id ) ) {
				Database::check( $wpdb->insert( Database::table( 'maps' ), array(
					'record_id' => $record['id'], 'site_id' => $id, 'status' => 'draft',
				) ) );
			}
		}
	}

	private static function apply( array $rows, array $images ): array {
		$store = Plugin::store();
		$sites = get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'deleted' => 0, 'archived' => 0, 'spam' => 0 ) );
		$results = array();
		foreach ( $rows as $n => $row ) {
			$fields = CatalogCsv::fields( $row['type'] );
			$patch = $row['values'];
			foreach ( $patch as $key => $value ) {
				$kind = $fields[ $key ]['type'];
				if ( in_array( $kind, array( 'relationship', 'relationship_list', 'media', 'media_list' ), true ) ) {
					$many = str_ends_with( $kind, '_list' );
					$refs = array();
					foreach ( $many ? $value : array( $value ) as $ref ) {
						if ( is_string( $ref ) && isset( $row['dependencies'][ $ref ] ) ) {
							$ref = $results[ $row['dependencies'][ $ref ] ]['uuid'];
						} elseif ( is_string( $ref ) && isset( $images[ $ref ] ) ) {
							$ref = $images[ $ref ];
						}
						$refs[] = $ref;
					}
					$patch[ $key ] = $many ? $refs : $refs[0];
				}
				if ( isset( $row['before'][ $key ] ) && OpenImport::hash( $patch[ $key ] ) === OpenImport::hash( $row['before'][ $key ] ) ) {
					unset( $patch[ $key ] );
				}
			}
			if ( ! $row['id'] ) {
				$r = $store->create( $row['type'], $patch );
				self::drafts( $r, $sites );
				$action = 'Draft created';
			} elseif ( $patch ) {
				$r = $store->update( $row['id'], $patch, $row['version'] );
				$action = 'Updated';
			} else {
				$r = $store->get( $row['id'] );
				$action = 'Unchanged';
			}
			if ( ! NetworkSites::accepts( $store->resolved( $r['uuid'] ) ) ) {
				throw new \InvalidArgumentException( "Row $n is not eligible on this site." );
			}
			$results[ $n ] = array( 'action' => $action, 'title' => $row['title'], 'uuid' => $r['uuid'], 'id' => $r['id'], 'version' => $r['version'] );
		}
		ksort( $results );
		return array( 'results' => $results );
	}
}
