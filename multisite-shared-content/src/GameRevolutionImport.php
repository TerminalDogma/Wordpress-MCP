<?php
namespace MSC;

/** Reuse source identities, fill missing values and leave publication to the editors. */
final class GameRevolutionImport {
	public static function allowed(): void {
		if ( ! Schema::enabled( 'msc_game' ) || ! OpenImport::allowed() ) { throw new SourceError( 'Use a site with Video Games enabled and a user with global editing permissions.', 403 ); }
		$fields = Schema::get( 'msc_game' )['fields'];
		if ( 'json' !== ( $fields['external_ids']['type'] ?? '' ) || 'json' !== ( $fields['additional_metadata']['type'] ?? '' ) ) { throw new SourceError( 'Video Games needs external_ids and additional_metadata fields to keep source IDs and attribution.' ); }
	}

	private static function duplicate( string $title_field, array $fields ): bool {
		global $wpdb;
		$path = '$.' . $title_field;
		$year = substr( $fields['release_date'] ?? '', 0, 4 );
		$table = Database::table( 'records' );
		$existing = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM $table WHERE type='msc_game' AND state='active' AND LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(data,%s))))=%s
			 AND (%s='' OR COALESCE(LEFT(JSON_UNQUOTE(JSON_EXTRACT(data,'$.release_date')),4),'') IN ('',%s)) LIMIT 1",
			$path, mb_strtolower( trim( $fields[ $title_field ] ) ), $year, $year
		) );
		return (bool) $existing;
	}

	private static function destination( array $ids, string $target ): ?array {
		$matches = OpenImport::matches( 'msc_game', $ids );
		$record = $target ? Plugin::store()->get( $target ) : ( $matches[0] ?? null );
		if ( count( $matches ) > 1 || $target && ( ! $record || 'msc_game' !== $record['type'] || $matches && $matches[0]['uuid'] !== $record['uuid'] ) ) {
			throw new SourceError( 'The source IDs or requested destination identify different shared records. Review the existing games first.', 409 );
		}
		if ( $record ) { OpenImport::compatible( $record, $ids ); }
		return $record;
	}

	private static function blank( $value ): bool {
		return null === $value || '' === $value || array() === $value;
	}

	public static function save( array $game, bool $dry_run, bool $media, bool $screenshots, string $target = '', ?array $exported_media = null ): array {
		self::allowed();
		$source = GameRevolutionSource::normalize( $game );
		$ids = $source['external_ids'];
		$title = $source['fields']['title'];
		$locks = $ids + array( 'game_title' => hash( 'sha256', EntityCatalog::name( $title ) ) );
		return OpenImport::locked( $locks, static function () use ( $source, $ids, $title, $dry_run, $media, $screenshots, $target, $exported_media ): array {
			$record = self::destination( $ids, $target );
			Permissions::require( $record ? 'msc_edit_global' : 'msc_create_global', 'msc_game' );
			$schema = Schema::get( 'msc_game' )['fields'];
			$warnings = array();
			$fields = OpenImport::fit( 'msc_game', $source['fields'], $warnings );
			$title_field = '';
			// Saved schemas use their array keys as fields, including renamed native properties.
			foreach ( $schema as $key => $definition ) {
				if ( 'post_title' === ( $definition['property'] ?? '' ) ) { $title_field = $key; break; }
			}
			if ( ! $title_field || empty( $fields[ $title_field ] ) ) { throw new SourceError( 'A compatible title field is required for Video Games.' ); }
			if ( ! $record && self::duplicate( $title_field, $fields ) ) { throw new SourceError( 'A game with this title and a matching or unknown release year already exists. Use --target with its shared record UUID to link it explicitly.', 409 ); }
			$old = $record['data'] ?? array();
			$values = array_filter( $fields, static fn( $key ) => self::blank( $old[ $key ] ?? null ), ARRAY_FILTER_USE_KEY );
			$external = array_replace( (array) ( $old['external_ids'] ?? array() ), $ids );
			if ( $external !== ( $old['external_ids'] ?? array() ) ) { $values['external_ids'] = $external; }
			$effective = array( 'type' => 'msc_game', 'data' => array_replace( $old, $values ) );
			if ( ! GamePolicy::accepts( $effective ) ) { throw new SourceError( 'This game is outside the site’s platform policy. Run the import on GameRevolution.' ); }
			$cover = $media && $source['cover'] && 'media' === ( $schema['poster']['type'] ?? '' ) && self::blank( $old['poster'] ?? null );
			$gallery = $media && $screenshots && $source['screenshot_ids'] && 'media_list' === ( $schema['promotional_images']['type'] ?? '' ) && self::blank( $old['promotional_images'] ?? null );
			$status = $record ? ( $values || $cover || $gallery ? 'fill missing fields' : 'unchanged' ) : 'create draft';
			$result = compact( 'title', 'status', 'record', 'warnings' ) + array( 'fields' => array_keys( $values ), 'cover' => (bool) $cover, 'screenshots' => $gallery ? count( $source['screenshot_ids'] ) : 0 );
			if ( $dry_run || 'unchanged' === $status ) { return $result; }

			$downloaded = array();
			try {
				if ( $cover ) {
					try {
						$values['poster'] = MediaImport::import( $source['cover'], $title . ' cover', $source['source']['url'], 'GameRevolution cover artwork' );
						$downloaded[] = $values['poster'];
					} catch ( \Throwable $error ) { $result['warnings'][] = 'Cover: ' . $error->getMessage(); }
				}
				if ( $gallery ) {
					$images = array();
					try {
						foreach ( GameRevolutionSource::screenshots( $source['screenshot_ids'], $exported_media ) as $index => $url ) {
							$images[] = MediaImport::import( $url, $title . ' screenshot ' . ( $index + 1 ), $source['source']['url'], 'GameRevolution screenshot' );
						}
						$values['promotional_images'] = $images;
						$downloaded = array_merge( $downloaded, $images );
					} catch ( \Throwable $error ) {
						foreach ( $images as $image ) { wp_delete_attachment( $image['attachment_id'], true ); }
						$result['warnings'][] = 'Screenshots: ' . $error->getMessage();
					}
				}
				if ( ! $values ) { $result['status'] = 'unchanged'; return $result; }
				$values = Schema::values( 'msc_game', $values );
				$values['additional_metadata'] = OpenImport::provenance( $old, $values, $source );
				$result['record'] = $record
					? Plugin::store()->update( $record['uuid'], $values, (int) $record['version'] )
					: Plugin::store()->create( 'msc_game', $values );
			} catch ( \Throwable $error ) {
				foreach ( $downloaded as $image ) { wp_delete_attachment( $image['attachment_id'], true ); }
				throw $error;
			}
			return $result;
		} );
	}
}
