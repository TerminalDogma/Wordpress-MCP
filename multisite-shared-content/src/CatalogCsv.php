<?php
namespace MSC;

/** CSV interchange for the shared schemas enabled on the importing site. */
final class CatalogCsv {
	public const MAX_ROWS = 500;
	public const MAX_BYTES = 2097152;
	public const MODES = array(
		'create' => 'Create new drafts only',
		'update' => 'Update existing records only',
		'both'   => 'Create drafts and update matches',
	);
	public const PROVIDERS = array( 'imdb', 'tmdb', 'tvmaze', 'wikidata', 'igdb', 'gcd' );
	private const ALIASES = array(
		'record_uuid' => 'record_id', 'uuid' => 'record_id', 'name' => 'title', 'synopsis' => 'excerpt',
		'description' => 'content', 'biography' => 'content', 'blurb' => 'listical_blurb', 'poster_url' => 'poster',
		'headshot_url' => 'headshot', 'featured_image_url' => 'featured_image', 'row_key' => 'key',
	);

	public static function types(): array {
		$types = array();
		foreach ( Schema::all() as $type => $schema ) {
			if ( Schema::enabled( $type ) ) { $types[ $type ] = $schema['label']; }
		}
		return $types;
	}

	public static function fields( string $type ): array {
		$fields = Schema::get( $type )['fields'];
		// Import history, ownership markers and internal bookkeeping are managed by the plugin.
		unset( $fields['additional_metadata'] );
		return array_filter( $fields, static fn( $field ) => empty( $field['hidden'] ) );
	}

	public static function template( string $type ): array {
		$fields = self::fields( $type );
		$names = array( 'type', 'key', 'record_id', 'title' );
		if ( isset( $fields['external_ids'] ) ) {
			foreach ( self::PROVIDERS as $provider ) { $names[] = $provider . '_id'; }
		}
		$first = array( 'release_date', 'premiere_date', 'birth_date', 'content', 'listical_blurb', 'genres', 'poster',
			'headshot', 'platforms', 'imdb_score', 'metacritic_score', 'rotten_tomatoes_score', 'actors', 'directors' );
		return array_values( array_unique( array_merge( $names, array_intersect( $first, array_keys( $fields ) ), array_keys( $fields ) ) ) );
	}

	/** fgetcsv otherwise accepts an open quote at EOF and consumes the remaining records. */
	private static function validate_quotes( string $csv ): void {
		$quoted = $after = false;
		$start = true;
		$row = 1;
		for ( $i = 0, $length = strlen( $csv ); $i < $length; ++$i ) {
			$char = $csv[ $i ];
			if ( $quoted ) {
				if ( '"' !== $char ) { continue; }
				if ( '"' === ( $csv[ $i + 1 ] ?? '' ) ) { ++$i; continue; }
				$quoted = false;
				$after = true;
			} elseif ( ',' === $char || "\n" === $char ) {
				if ( "\n" === $char ) { ++$row; }
				$start = true;
				$after = false;
			} elseif ( $start && '"' === $char ) {
				$quoted = true;
				$start = false;
			} elseif ( $after || '"' === $char ) {
				throw new \InvalidArgumentException( "Check the quotation marks in row $row." );
			} else { $start = false; }
		}
		if ( $quoted ) { throw new \InvalidArgumentException( "Missing closing quote in row $row." ); }
	}

	public static function parse( string $csv ): array {
		if ( '' === $csv || strlen( $csv ) > self::MAX_BYTES || ! mb_check_encoding( $csv, 'UTF-8' ) || str_contains( $csv, "\0" ) ) {
			throw new \InvalidArgumentException( 'Choose a nonempty UTF-8 CSV up to 2 MB.' );
		}
		$csv = preg_replace( '/^\xEF\xBB\xBF/', '', str_replace( array( "\r\n", "\r" ), "\n", $csv ) );
		self::validate_quotes( $csv );
		$stream = fopen( 'php://temp', 'w+b' );
		fwrite( $stream, $csv );
		rewind( $stream );
		try {
			$headers = fgetcsv( $stream, 0, ',', '"', '' );
			if ( ! $headers || count( $headers ) > 256 ) { throw new \InvalidArgumentException( 'Provide a header with up to 256 columns.' ); }
			$names = array();
			foreach ( $headers as $raw ) {
				$key = strtolower( preg_replace( '/[ -]+/', '_', trim( (string) $raw ) ) );
				$key = self::ALIASES[ $key ] ?? $key;
				if ( ! preg_match( '/^[a-z][a-z0-9_]*$/D', $key ) || isset( $names[ $key ] ) ) {
					throw new \InvalidArgumentException( 'Blank, invalid or repeated column heading at column ' . ( count( $names ) + 1 ) . '.' );
				}
				$names[ $key ] = true;
			}
			if ( ! isset( $names['type'] ) ) { throw new \InvalidArgumentException( 'The first row needs a type column. Use a comma as the separator.' ); }
			$rows = array();
			$line = 1;
			while ( false !== ( $cells = fgetcsv( $stream, 0, ',', '"', '' ) ) ) {
				++$line;
				if ( array( null ) === $cells ) { continue; }
				if ( count( $cells ) !== count( $names ) ) { throw new \InvalidArgumentException( "Row $line has the wrong column count. Quote cells that contain commas or newlines." ); }
				$row = array_filter( array_map( 'trim', array_combine( array_keys( $names ), $cells ) ), 'strlen' );
				if ( ! $row ) { continue; }
				if ( count( $rows ) >= self::MAX_ROWS ) { throw new \InvalidArgumentException( 'Split this file into imports of up to 500 rows.' ); }
				$rows[ $line ] = $row;
			}
			if ( ! $rows ) { throw new \InvalidArgumentException( 'Add at least one data row below the headings.' ); }
			return $rows;
		} finally { fclose( $stream ); }
	}

	public static function type( string $input ): string {
		$key = str_replace( array( ' ', '-' ), '_', strtolower( $input ) );
		$key = array( 'tv_show' => 'show', 'tv' => 'show', 'video_game' => 'game', 'people' => 'person' )[ $key ] ?? $key;
		$type = str_starts_with( $key, 'msc_' ) ? $key : 'msc_' . $key;
		if ( ! isset( self::types()[ $type ] ) ) { throw new \InvalidArgumentException( 'Choose a catalog type enabled on this site.' ); }
		return $type;
	}

	public static function ids( array &$row, array $schema ): array {
		$ids = array();
		if ( isset( $row['external_ids'] ) ) {
			$ids = json_decode( $row['external_ids'], true, 8, JSON_THROW_ON_ERROR );
			if ( ! is_array( $ids ) || array_is_list( $ids ) ) { throw new \InvalidArgumentException( 'Use a JSON object for external_ids.' ); }
			unset( $row['external_ids'] );
		}
		foreach ( self::PROVIDERS as $key ) {
			$column = $key . '_id';
			if ( ! isset( $row[ $column ] ) ) { continue; }
			if ( isset( $ids[ $key ] ) && (string) $ids[ $key ] !== $row[ $column ] ) { throw new \InvalidArgumentException( "Conflicting $column values." ); }
			$ids[ $key ] = $row[ $column ];
			unset( $row[ $column ] );
		}
		if ( $ids && ! isset( $schema['external_ids'] ) ) { throw new \InvalidArgumentException( 'This type does not support external IDs.' ); }
		foreach ( $ids as $key => $value ) {
			if ( ! preg_match( '/^[a-z][a-z0-9_]{0,40}$/D', $key ) || ! is_scalar( $value ) || ! preg_match( '/^[a-zA-Z0-9_.:-]{1,100}$/D', (string) $value ) ) {
				throw new \InvalidArgumentException( 'Invalid external ID or provider name.' );
			}
			$ids[ $key ] = (string) $value;
		}
		if ( isset( $ids['imdb'] ) && ! preg_match( '/^(tt|nm)[0-9]{7,10}$/D', $ids['imdb'] ) ) { throw new \InvalidArgumentException( 'Use an IMDb ID beginning with tt or nm.' ); }
		return $ids;
	}

	/** Validate values through the same field definitions used by the record editor. */
	public static function value( string $type, string $key, array $field, string $text ) {
		$kind = $field['type'];
		$many = in_array( $kind, array( 'multiselect', 'relationship_list', 'media_list' ), true );
		$value = $many ? array_values( array_unique( array_map( 'trim', explode( '|', $text ) ) ) ) : $text;
		if ( $many && in_array( '', $value, true ) ) { throw new \InvalidArgumentException( 'Remove empty list items.' ); }
		if ( 'json' === $kind ) {
			$value = json_decode( $text, true, 32, JSON_THROW_ON_ERROR );
			if ( ! is_array( $value ) || ! $value ) { throw new \InvalidArgumentException( 'Expected a nonempty JSON array or object.' ); }
		}
		if ( 'boolean' === $kind ) {
			$value = filter_var( $text, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null === $value ) { throw new \InvalidArgumentException( 'Use yes or no.' ); }
		}
		if ( in_array( $kind, array( 'relationship', 'relationship_list' ), true ) ) { return $value; }
		if ( in_array( $kind, array( 'media', 'media_list' ), true ) ) {
			$images = array();
			foreach ( (array) $value as $item ) {
				if ( ctype_digit( $item ) && wp_attachment_is_image( (int) $item ) ) {
					$images[] = Media::sanitize( array( 'site_id' => get_current_blog_id(), 'attachment_id' => (int) $item ) );
				} elseif ( str_starts_with( $item, 'https://' ) && filter_var( $item, FILTER_VALIDATE_URL ) && MediaImport::allowed() ) {
					$images[] = $item;
				} else {
					throw new \InvalidArgumentException( 'Use a local image attachment ID or a direct public HTTPS image URL.' );
				}
			}
			return $many ? $images : $images[0];
		}
		$clean = Schema::values( $type, array( $key => $value ) )[ $key ];
		if ( '' === $clean || array() === $clean ) { throw new \InvalidArgumentException( 'No usable value after validation.' ); }
		return $clean;
	}
}
