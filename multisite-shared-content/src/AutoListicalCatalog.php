<?php
namespace MSC;

/** Rank only public records in this site's projected catalog, using one score scale at a time. */
final class AutoListicalCatalog {
	public const TYPES = array( 'msc_movie' => 'Movies', 'msc_show' => 'TV Shows', 'msc_game' => 'Games' );
	public const ROLES = array(
		'actors' => 'Actor', 'directors' => 'Director', 'screenwriters' => 'Writer',
		'producers' => 'Producer', 'creators' => 'Creator',
	) + MovieEditorial::CREW;
	public const WINDOWS = array(
		'all' => 'All dates', '7' => 'Past 7 days', '30' => 'Past 30 days',
		'90' => 'Past 90 days', '365' => 'Past year', 'custom' => 'Choose dates',
	);
	private const FIELDS = array(
		'title', 'listical_blurb', 'poster', 'promotional_images', 'featured_image', 'genres', 'content_rating',
		'runtime', 'number_of_seasons', 'release_date', 'premiere_date', 'streaming_release_date',
		'release_history', 'additional_release_dates', 'streaming_service', 'streaming_service_records',
		'network', 'tv_network_records', 'watch_options', 'cast', 'director', 'writers',
		'platforms', 'platform_ids', 'console_records', 'release_dates', 'additional_metadata', 'external_ids',
		'rotten_tomatoes_score', 'rotten_tomatoes_url', 'metacritic_score', 'metacritic_url',
		'metacritic_data_source', 'metacritic_platform', 'score_imdb_id', 'imdb_score',
	);

	public static function types(): array {
		$types = array_filter( self::TYPES, static fn( $type ) => Schema::enabled( $type ), ARRAY_FILTER_USE_KEY );
		if ( isset( $types['msc_movie'], $types['msc_show'] ) ) { $types['screen'] = 'Movies & TV Shows'; }
		return $types;
	}

	public static function sources( string $type ): array {
		$names = Reviews::enabled() ? array( 'editorial' => 'Internal reviews' ) : array();
		$names['metacritic'] = 'Metacritic';
		if ( 'msc_game' !== $type ) {
			$names['rotten_tomatoes'] = 'Rotten Tomatoes';
			$names['imdb'] = 'IMDb';
		}
		return $names;
	}

	/** Values are unslashed once by the request handler. Validate again for saved recipes. */
	public static function criteria( array $input ): array {
		$types = self::types();
		if ( ! $types ) { throw new \InvalidArgumentException( 'This site has no supported catalog.' ); }
		$type = $input['type'] ?? array_key_first( $types );
		if ( ! is_string( $type ) || ! isset( $types[ $type ] ) ) { throw new \InvalidArgumentException( 'Choose an enabled catalog.' ); }
		$sources = self::sources( $type );
		$defaults = array(
			'type' => $type, 'source' => array_key_first( $sources ), 'genre' => '', 'person' => '', 'role' => '',
			'service' => '', 'platform' => '', 'year' => '', 'decade' => '', 'release' => 'original',
			'window' => 'all', 'start' => '', 'end' => '', 'limit' => '10', 'minimum' => '', 'maximum' => '',
			'ranking' => 'best', 'order' => 'best',
		);
		$c = array();
		foreach ( $defaults as $key => $default ) {
			$value = $input[ $key ] ?? $default;
			if ( ! is_scalar( $value ) ) { throw new \InvalidArgumentException( 'Invalid filter.' ); }
			$c[ $key ] = mb_substr( trim( sanitize_text_field( (string) $value ) ), 0, 180 );
		}
		if ( ! isset( $sources[ $c['source'] ], self::WINDOWS[ $c['window'] ] )
			|| ! in_array( $c['ranking'], array( 'best', 'worst' ), true )
			|| ! in_array( $c['order'], array( 'best', 'countdown' ), true )
			|| ! in_array( $c['release'], array( 'original', 'streaming' ), true )
			|| ( $c['role'] && ! isset( self::ROLES[ $c['role'] ] ) ) ) {
			throw new \InvalidArgumentException( 'Choose a valid score source, credit, release and display order for this catalog.' );
		}
		if ( 'msc_game' === $type && ( $c['person'] || $c['service'] || $c['role'] || 'streaming' === $c['release'] )
			|| 'msc_game' !== $type && $c['platform'] ) {
			throw new \InvalidArgumentException( 'Use the filters available for the selected title type.' );
		}
		if ( ! ctype_digit( $c['limit'] ) || (int) $c['limit'] < 1 || (int) $c['limit'] > 50 ) {
			throw new \InvalidArgumentException( 'Choose between 1 and 50 entries.' );
		}
		$max = in_array( $c['source'], array( 'imdb', 'editorial' ), true ) ? 10 : 100;
		foreach ( array( 'minimum', 'maximum' ) as $bound ) {
			if ( '' !== $c[ $bound ] && ( ! is_numeric( $c[ $bound ] ) || $c[ $bound ] < 0 || $c[ $bound ] > $max ) ) {
				throw new \InvalidArgumentException( "Enter a $bound score between 0 and $max." );
			}
		}
		if ( '' !== $c['minimum'] && '' !== $c['maximum'] && $c['minimum'] > $c['maximum'] ) {
			throw new \InvalidArgumentException( 'The minimum score cannot exceed the maximum.' );
		}
		if ( ( $c['year'] && ! preg_match( '/^[12]\d{3}$/D', $c['year'] ) )
			|| ( $c['decade'] && ! preg_match( '/^[12]\d{2}0$/D', $c['decade'] ) ) || ( $c['year'] && $c['decade'] ) ) {
			throw new \InvalidArgumentException( 'Choose either a four-digit year or the first year of a decade.' );
		}
		if ( 'custom' === $c['window'] ) {
			if ( ! ReleaseCalendar::date( $c['start'] ) || ! ReleaseCalendar::date( $c['end'] ) || $c['end'] < $c['start'] ) {
				throw new \InvalidArgumentException( 'Enter a valid start and end date in chronological order.' );
			}
		} else {
			$c['start'] = $c['end'] = '';
		}
		return $c;
	}

	private static function score( array $r, string $source ): ?array {
		if ( 'editorial' === $source ) { return Reviews::own( $r ); }
		if ( 'imdb' === $source ) {
			$d = $r['data'];
			$omdb = (array) ( $d['additional_metadata']['omdb'] ?? array() );
			$explicit = '' !== ( $d['imdb_score'] ?? '' ) || array_key_exists( 'imdb_score', $r['overrides'] );
			$rating = ReviewScores::imdb( $explicit ? array( 'imdbRating' => $d['imdb_score'] ) : $omdb );
			if ( null === $rating ) { return null; }
			$id = ( $explicit ? ( $d['score_imdb_id'] ?? '' ) : '' ) ?: ( $omdb['imdbID'] ?? $d['external_ids']['imdb'] ?? '' );
			$url = is_string( $id ) && preg_match( '/^tt[0-9]+$/D', $id ) ? 'https://www.imdb.com/title/' . $id . '/' : '';
			return array( 'provider' => 'imdb', 'name' => 'IMDb', 'score' => $rating, 'max' => 10, 'url' => $url );
		}
		foreach ( ReviewScores::rows( $r, false ) as $row ) {
			if ( $source === $row['provider'] ) { return $row; }
		}
		return null;
	}

	/** Match whole credited names, including imported names without a local profile. */
	private static function credit( array $r, array $c ): string {
		$name = PersonIdentity::name( $c['person'] );
		$roles = $c['role'] ? array( $c['role'] => self::ROLES[ $c['role'] ] ) : self::ROLES;
		foreach ( $roles as $field => $role ) {
			$names = array_column( Presentation::people( $r, $field ), 'title' );
			$legacy = array( 'actors' => 'cast', 'directors' => 'director', 'screenwriters' => 'writers' )[ $field ] ?? '';
			if ( ! $names && $legacy && ! array_key_exists( $field, $r['overrides'] ) ) {
				$text = preg_replace( '~</p>|<br\s*/?>~i', "\n", (string) ( $r['data'][ $legacy ] ?? '' ) );
				$names = preg_split( '/[,;\r\n]+/', Presentation::text( wp_strip_all_tags( $text ) ) );
			}
			foreach ( $names as $candidate ) {
				$candidate = trim( preg_replace( '/\s+as\s+.+$/i', '', $candidate ) );
				if ( $candidate && ( ! $name || PersonIdentity::name( $candidate ) === $name ) ) { return $role . ' · ' . $candidate; }
			}
		}
		return '';
	}

	private static function services( array $r, array $directory ): array {
		$names = array_column( StreamingServices::for_record( $r, $directory ), 'title' );
		// A site may use text-only services without publishing a service directory.
		if ( ! $names && ( ! array_key_exists( 'streaming_service_records', $r['overrides'] ) || ! empty( $r['overrides']['streaming_service'] ) ) ) {
			$names = array_filter( (array) ( $r['data']['streaming_service'] ?? array() ), 'is_string' );
		}
		foreach ( MovieEditorial::watch( $r['data'] ) as $watch ) {
			if ( preg_match( '/stream|subscription|svod|free/i', $watch['kind'] ) ) { $names[] = $watch['service']; }
		}
		return array_values( array_unique( array_filter( $names ) ) );
	}

	private static function dates( array $r, array $services, string $service ): array {
		$d = $r['data'];
		$type = $r['type'];
		$original = CatalogArchive::release_date( $type, $d, 'msc_show' === $type ? 'premiere_date' : 'release_date' );
		$streaming = $specific = array();
		$has_streaming = false;
		if ( 'msc_game' !== $type ) {
			foreach ( MovieEditorial::releases( $d, $type ) as $event ) {
				if ( 'streaming_release_date' === $event['field'] ) {
					$has_streaming = true;
					// A label such as "Streaming on Hulu" only dates that service.
					$named = $service ? array_filter( $services, static fn( $name ) =>
						preg_match( '~(?<![\p{L}\p{N}])' . preg_quote( $name, '~' ) . '(?![\p{L}\p{N}])~iu', $event['label'] )
					) : array();
					if ( ! $named ) { $streaming[] = $event['date']; }
					elseif ( self::contains( $named, $service ) ) { $specific[] = $event['date']; }
				}
				if ( ! $original && 'premiere_date' === $event['field'] ) { $original = $event['date']; }
			}
			if ( ! $has_streaming && $original && 'msc_show' === $type && $services ) { $streaming[] = $original; }
		}
		return array( $original, $specific ?: $streaming );
	}

	private static function contains( array $values, string $filter ): bool {
		return '' === $filter || in_array( StreamingServices::name( $filter ), array_map( array( StreamingServices::class, 'name' ), $values ), true );
	}

	public static function blurb( string $html ): string {
		$html = wp_kses( $html, array(
			'p' => array(), 'br' => array(), 'strong' => array(), 'b' => array(), 'em' => array(),
			'i' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(), 'blockquote' => array(),
			'a' => array( 'href' => true, 'title' => true, 'rel' => true ), 's' => array(), 'u' => array(),
		) );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return preg_match( '/[^\s\p{Z}\p{Cf}]/u', $text ) ? wpautop( $html ) : '';
	}

	/** The date window is inclusive and uses the publishing site's time zone. */
	public static function rank( array $input ): array {
		$c = self::criteria( $input );
		$types = 'screen' === $c['type'] ? array( 'msc_movie', 'msc_show' ) : array( $c['type'] );
		$directory = 'msc_game' === $c['type'] ? array() : StreamingServices::directory();
		$start = $c['start'];
		$end = $c['end'];
		if ( is_numeric( $c['window'] ) ) {
			$today = current_datetime();
			$start = $today->modify( '-' . ( (int) $c['window'] - 1 ) . ' days' )->format( 'Y-m-d' );
			$end = $today->format( 'Y-m-d' );
		}
		$total = $written = $scored = $matches = 0;
		$best = array();
		$limit = (int) $c['limit'];
		$direction = 'worst' === $c['ranking'] ? 1 : -1;
		$compare = static fn( $a, $b ) => $direction * ( $a['score']['score'] <=> $b['score']['score'] )
			?: strnatcasecmp( $a['title'], $b['title'] ) ?: $a['id'] <=> $b['id'];
		foreach ( CatalogArchive::published( $types, array_merge( self::FIELDS, array_keys( self::ROLES ) ) ) as $r ) {
			++$total;
			$d = $r['data'];
			$blurb = self::blurb( (string) ( $d['listical_blurb'] ?? '' ) );
			if ( ! $blurb ) { continue; }
			++$written;
			$score = self::score( $r, $c['source'] );
			if ( ! $score ) { continue; }
			++$scored;
			$genres = (array) ( $d['genres'] ?? array() );
			$platforms = (array) ( $d['platforms'] ?? array() );
			if ( ! self::contains( $genres, $c['genre'] ) || ! self::contains( $platforms, $c['platform'] )
				|| ( '' !== $c['minimum'] && $score['score'] < (float) $c['minimum'] )
				|| ( '' !== $c['maximum'] && $score['score'] > (float) $c['maximum'] ) ) { continue; }
			$credit = '';
			if ( $c['person'] || $c['role'] ) {
				$credit = self::credit( $r, $c );
				if ( ! $credit ) { continue; }
			}
			$services = 'msc_game' === $r['type'] ? array() : self::services( $r, $directory );
			if ( ! self::contains( $services, $c['service'] ) ) { continue; }
			list( $original, $streaming ) = self::dates( $r, $services, $c['service'] );
			$year = substr( $original, 0, 4 );
			if ( ! $year && preg_match( '/^([12]\d{3})/', (string) ( $d['additional_metadata']['omdb']['Year'] ?? '' ), $m ) ) {
				$year = $m[1];
			}
			if ( $c['year'] && $year !== $c['year'] || $c['decade'] && substr( $year, 0, 3 ) !== substr( $c['decade'], 0, 3 ) ) { continue; }
			$dates = 'streaming' === $c['release'] ? $streaming : array( $original );
			if ( $start ) {
				$dates = array_filter( $dates, static fn( $day ) => $day >= $start && $day <= $end );
			}
			if ( ! $dates ) { continue; }
			$date = reset( $dates );
			++$matches;
			$best[] = array(
				'id' => $r['id'], 'uuid' => $r['uuid'], 'type' => $r['type'], 'post' => $r['mapping']['post_id'],
				'title' => Presentation::text( $d['title'] ), 'score' => $score, 'year' => $year, 'date' => $date,
				'genres' => $genres, 'platforms' => $platforms, 'services' => $services, 'credit' => $credit,
				'rating' => $d['content_rating'] ?? '', 'minutes' => (int) ( $d['runtime'] ?? 0 ),
				'seasons' => (int) ( $d['number_of_seasons'] ?? 0 ), 'blurb' => $blurb,
			);
			// Bound retained copy even when thousands of titles qualify.
			if ( count( $best ) >= 2 * $limit ) {
				usort( $best, $compare );
				$best = array_slice( $best, 0, $limit );
			}
		}
		usort( $best, $compare );
		$entries = array_slice( $best, 0, $limit );
		foreach ( $entries as $i => &$entry ) {
			$r = Presentation::record( $entry['uuid'] );
			if ( ! $r || ! empty( get_post_field( 'post_password', $entry['post'], 'raw' ) ) ) {
				throw new \RuntimeException( 'The catalog changed. Please preview the list again.' );
			}
			$entry['rank'] = 1 + $i;
			$art = 'msc_game' === $r['type'] ? Presentation::artwork( $r, 'medium' ) : Presentation::portrait( $r, 'medium' );
			$entry['art'] = $art['reference'] ?? array();
			$entry['attribution'] = Attribution::render( $r, array( 'title', 'genres', 'runtime', 'premiere_date', 'release_date', 'streaming_release_date', 'platforms' ) );
		}
		unset( $entry );
		if ( 'countdown' === $c['order'] ) { $entries = array_reverse( $entries ); }
		return compact( 'entries', 'total', 'written', 'scored', 'matches', 'start', 'end' );
	}
}
