<?php
namespace MSC;

/** Public game records, terms and media from GameRevolution's WordPress API. */
final class GameRevolutionSource {
	private const SITE = 'https://www.gamerevolution.com';
	private const PAGE_SIZE = 20;
	private const GAME_FIELDS = 'id,slug,title,excerpt,meta,featured_media,_links,_embedded';
	private const TERMS = array( 'developer' => 'developers', 'publisher' => 'publishers', 'platform' => 'platforms', 'genre' => 'genres' );

	private static function request( string $url, string $accept ) {
		return wp_safe_remote_get( $url, array(
			'timeout' => 20, 'redirection' => 0, 'limit_response_size' => 5 * MB_IN_BYTES,
			'user-agent' => 'MultisiteSharedContent/' . MSC_VERSION . ' (GameRevolution importer; https://github.com/TerminalDogma/Wordpress-MCP)',
			'headers' => array( 'Accept' => $accept ),
		) );
	}

	private static function get( string $route, array $params ): array {
		$url = add_query_arg( $params, self::SITE . '/wp-json/wp/v2/' . $route );
		$response = self::request( $url, 'application/json' );
		if ( is_wp_error( $response ) ) { throw new SourceError( 'The WordPress server could not reach the GameRevolution API. ' . $response->get_error_message(), 502 ); }
		$status = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true, 64 );
		if ( 400 === $status && 'rest_post_invalid_page_number' === ( $body['code'] ?? '' ) && isset( $params['page'] ) ) { return array( 'data' => array(), 'pages' => 0 ); }
		if ( 429 === $status || 503 === $status ) {
			$retry = sanitize_text_field( (string) wp_remote_retrieve_header( $response, 'retry-after' ) );
			throw new SourceError( 'GameRevolution is busy.' . ( $retry ? ' Retry-After: ' . $retry . '.' : ' Retry later.' ), 429 );
		}
		if ( 403 === $status ) {
			$detail = mb_substr( self::clean( $body['message'] ?? '' ), 0, 300 );
			throw new SourceError( 'GameRevolution denied access to /wp-json/wp/v2/' . $route . ' (HTTP 403).' . ( $detail ? ' ' . $detail : '' ) . ' Import a GameRevolution export with --input=- instead.', 403 );
		}
		if ( 200 !== $status || ! is_array( $body ) ) { throw new SourceError( 'GameRevolution returned HTTP ' . $status . ' for ' . $route . '.', 404 === $status ? 404 : 502 ); }
		return array( 'data' => $body, 'pages' => (int) wp_remote_retrieve_header( $response, 'x-wp-totalpages' ) );
	}

	private static function query(): array {
		return array( '_embed' => 'wp:term,wp:featuredmedia', '_fields' => self::GAME_FIELDS );
	}

	public static function page( int $page ): array {
		$result = self::get( 'game', array( 'per_page' => self::PAGE_SIZE, 'page' => $page, 'orderby' => 'id', 'order' => 'asc' ) + self::query() );
		if ( ! array_is_list( $result['data'] ) ) { throw new SourceError( 'GameRevolution returned an unexpected game list.', 502 ); }
		$more = $result['pages'] ? $page < $result['pages'] : count( $result['data'] ) === self::PAGE_SIZE;
		return array( 'games' => $result['data'], 'next' => $more ? $page + 1 : null );
	}

	public static function game( string $input ): array {
		if ( str_contains( $input, '://' ) ) {
			$url = wp_parse_url( $input );
			if ( ! in_array( $url['scheme'] ?? '', array( 'http', 'https' ), true ) || ! in_array( $url['host'] ?? '', array( 'www.gamerevolution.com', 'gamerevolution.com' ), true ) || isset( $url['user'] ) || isset( $url['port'] ) || ! preg_match( '#^/game/([^/]+)/?$#D', $url['path'] ?? '', $match ) ) {
				throw new SourceError( 'Use a GameRevolution game URL, slug, or WordPress game ID.' );
			}
			$input = $match[1];
		}
		if ( preg_match( '/^[1-9][0-9]{0,10}$/D', $input ) ) { return self::get( 'game/' . $input, self::query() )['data']; }
		if ( ! preg_match( '/^[a-z0-9%-][a-z0-9%-]{0,199}$/D', $input ) ) { throw new SourceError( 'Invalid GameRevolution game slug.' ); }
		try {
			$games = self::get( 'game', array( 'slug' => $input, 'per_page' => 1 ) + self::query() )['data'];
		} catch ( SourceError $error ) {
			if ( 403 !== $error->status || ! ( $id = self::advertised_id( $input ) ) ) { throw $error; }
			$game = self::get( 'game/' . $id, self::query() )['data'];
			if ( (string) ( $game['id'] ?? '' ) !== $id || ( $game['slug'] ?? '' ) !== $input ) { throw new SourceError( 'GameRevolution returned a different game than the one requested.', 502 ); }
			return $game;
		}
		if ( empty( $games[0] ) ) { throw new SourceError( 'GameRevolution has no published game with that slug.', 404 ); }
		return $games[0];
	}

	private static function advertised_id( string $slug ): string {
		$response = self::request( self::SITE . '/game/' . $slug, 'text/html' );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return ''; }
		$tags = new \WP_HTML_Tag_Processor( wp_remote_retrieve_body( $response ) );
		while ( $tags->next_tag( 'LINK' ) ) {
			if ( 'application/json' !== $tags->get_attribute( 'type' ) || 'alternate' !== $tags->get_attribute( 'rel' ) ) { continue; }
			$link = $tags->get_attribute( 'href' );
			if ( is_string( $link ) && preg_match( '#^https://www\.gamerevolution\.com/wp-json/wp/v2/game/([1-9][0-9]{0,10})$#D', $link, $match ) ) { return $match[1]; }
		}
		return '';
	}

	public static function read_export( string $path ): array {
		$limit = 32 * MB_IN_BYTES;
		if ( '-' === $path ) {
			$json = stream_get_contents( STDIN, $limit + 1 );
		} else {
			if ( str_contains( $path, '://' ) || ! is_file( $path ) || ! is_readable( $path ) ) { throw new SourceError( 'Use a readable JSON file or --input=- to read from standard input.' ); }
			$json = file_get_contents( $path, false, null, 0, $limit + 1 );
		}
		if ( ! is_string( $json ) || strlen( $json ) > $limit ) { throw new SourceError( 'Read failed or the file exceeds 32 MB. Export the catalog one page at a time.' ); }
		$data = json_decode( $json, true, 64 );
		if ( ! is_array( $data ) ) { throw new SourceError( 'Expected GameRevolution REST JSON or a catalog export.' ); }
		$games = $data['games'] ?? ( array_is_list( $data ) ? $data : ( isset( $data['id'] ) ? array( $data ) : null ) );
		$media = $data['media'] ?? array();
		if ( ! is_array( $games ) || ! array_is_list( $games ) || ! is_array( $media ) || ! array_is_list( $media ) || array_filter( $games, static fn( $row ) => ! is_array( $row ) ) || array_filter( $media, static fn( $row ) => ! is_array( $row ) ) ) {
			throw new SourceError( 'Expected game records and an optional list of media entries in the JSON export.' );
		}
		return array( 'games' => $games, 'media' => $media, 'next' => null );
	}

	private static function clean( $value ): string {
		return is_string( $value ) ? sanitize_text_field( Presentation::text( $value ) ) : '';
	}

	private static function timestamp( $value ): string {
		if ( ! is_numeric( $value ) || 0 === (int) $value ) { return ''; }
		$date = gmdate( 'Y-m-d', (int) $value );
		return ReleaseCalendar::date( $date ) ? $date : '';
	}

	private static function releases( array $rows ): array {
		$dates = array();
		foreach ( array_slice( $rows, 0, 1000 ) as $row ) {
			if ( ! is_array( $row ) ) { continue; }
			$display = mb_substr( self::clean( $row['human'] ?? '' ), 0, 200 );
			$date = '';
			$precision = 'tbd';
			if ( '' === $display || preg_match( '/^(?:[A-Za-z]+ \d{1,2}, \d{4}|\d{4}-\d{2}-\d{2})$/D', $display ) ) {
				$date = self::timestamp( $row['date'] ?? null );
				if ( $date ) { $precision = 'day'; }
			} elseif ( preg_match( '/^\d{4}$/D', $display ) ) { $precision = 'year'; }
			elseif ( preg_match( '/^Q[1-4] \d{4}$/Di', $display ) ) { $precision = 'quarter'; }
			elseif ( preg_match( '/^[A-Za-z]+ \d{4}$/D', $display ) ) { $precision = 'month'; }
			if ( ! $display && ! $date ) { continue; }
			// The source lists several platforms separately, but omits their association with individual dates.
			$key = $date ?: strtolower( $display );
			$dates[ $key ] ??= array( 'date' => $date, 'display' => $display ?: $date, 'precision' => $precision, 'source_id' => max( 0, (int) ( $row['id'] ?? 0 ) ) );
		}
		return array_values( $dates );
	}

	private static function image_url( $url ): string {
		$parts = is_string( $url ) ? wp_parse_url( $url ) : array();
		if ( 'https' !== ( $parts['scheme'] ?? '' ) || ! in_array( $parts['host'] ?? '', array( 'www.gamerevolution.com', 'gamerevolution.com' ), true ) || isset( $parts['user'] ) || isset( $parts['port'] ) || ! str_starts_with( $parts['path'] ?? '', '/wp-content/uploads/' ) ) { return ''; }
		return self::SITE . $parts['path'];
	}

	public static function screenshots( array $ids, ?array $media = null ): array {
		$ids = array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, 100 );
		if ( ! $ids ) { return array(); }
		$list = $media ?? self::get( 'media', array( 'include' => implode( ',', $ids ), 'per_page' => count( $ids ), '_fields' => 'id,source_url' ) )['data'];
		$urls = array_column( $list, 'source_url', 'id' );
		$ordered = array();
		foreach ( $ids as $id ) {
			$url = self::image_url( $urls[ $id ] ?? '' );
			if ( ! $url ) {
				$source = null === $media ? 'GameRevolution' : 'The export';
				throw new SourceError( $source . ' did not include an image URL for screenshot ' . $id . '.', 502 );
			}
			$ordered[] = $url;
		}
		return $ordered;
	}

	public static function normalize( array $game ): array {
		$id = (string) ( $game['id'] ?? '' );
		$slug = $game['slug'] ?? '';
		$title = self::clean( $game['title']['rendered'] ?? '' );
		if ( ! preg_match( '/^[1-9][0-9]{0,10}$/D', $id ) || ! is_string( $slug ) || ! preg_match( '/^[a-z0-9%-]{1,200}$/D', $slug ) || ! $title ) { throw new SourceError( 'GameRevolution returned an incomplete game identity.', 502 ); }
		$meta = (array) ( $game['meta'] ?? array() );
		$fields = array( 'title' => $title );
		foreach ( (array) ( $game['_embedded']['wp:term'] ?? array() ) as $group ) {
			foreach ( (array) $group as $term ) {
				$key = self::TERMS[ $term['taxonomy'] ?? '' ] ?? '';
				$name = self::clean( $term['name'] ?? '' );
				if ( $key && $name && ! in_array( $name, $fields[ $key ] ?? array(), true ) ) { $fields[ $key ][] = $name; }
			}
		}
		$summary = Presentation::text( (string) ( $meta['xe_game_summary'] ?? '' ) );
		if ( '' === trim( $summary ) ) { $summary = Presentation::text( wp_strip_all_tags( (string) ( $game['excerpt']['rendered'] ?? '' ) ) ); }
		if ( '' !== trim( $summary ) ) { $fields['content'] = wpautop( wp_kses_post( $summary ) ); }
		$rating = self::clean( $meta['xe_game_esrb_rating'] ?? '' );
		if ( $rating ) { $fields['content_rating'] = $rating; }
		$players = (int) ( $meta['xe_game_player_count'] ?? 0 );
		if ( $players > 0 ) { $fields['player_count'] = $players; }
		$rows = $meta['xe_game_release_dates'] ?? array();
		if ( is_string( $rows ) ) { $rows = json_decode( $rows, true, 32 ); }
		$dates = self::releases( (array) $rows );
		$exact = array_filter( array_column( $dates, 'date' ) );
		sort( $exact );
		$first = $exact[0] ?? ( $dates ? '' : self::timestamp( $meta['xe_game_release_date'] ?? null ) );
		if ( $first ) { $fields['release_date'] = $first; }
		if ( $dates ) { $fields['release_dates'] = $dates; }
		$ids = array( 'gamerevolution' => $id );
		$igdb = (string) ( $meta['igdb_game_id'] ?? '' );
		if ( preg_match( '/^[1-9][0-9]{0,11}$/D', $igdb ) ) { $ids['igdb'] = $igdb; }
		$url = self::SITE . '/game/' . $slug;
		return array(
			'provider' => 'gamerevolution', 'id' => $id, 'fields' => $fields, 'external_ids' => $ids,
			'source' => array( 'provider' => 'gamerevolution', 'attribution' => 'GameRevolution', 'url' => $url ),
			'field_sources' => array(), 'details' => array( 'legacy_game_rating' => $meta['xe_game_rating'] ?? null ),
			'cover' => self::image_url( $game['_embedded']['wp:featuredmedia'][0]['source_url'] ?? '' ),
			'screenshot_ids' => (array) ( $meta['xe_game_screenshot_ids'] ?? array() ),
		);
	}
}
