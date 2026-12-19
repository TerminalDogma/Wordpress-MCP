<?php
namespace MSC;

/** Movie and series editorial data for the public pages, release calendar and metadata. */
final class MovieEditorial {
    public const CREW = array( 'cinematographers' => 'Cinematography', 'film_editors' => 'Edited by', 'composers' => 'Music by' );
    public const RETIRED = array( 'film_tagline', 'spoiler_synopsis' );

    public static function fields(): array {
        $fields = array();
        foreach ( array( 'film_logline' => 'Original one-line logline', 'film_tagline' => 'Official tagline', 'rating_reason' => 'Content rating reason', 'franchise_context' => 'Where the film fits in its franchise', 'box_office_currency' => 'Box office currency (e.g. USD)' ) as $key => $label ) {
            $fields[ $key ] = array( 'type' => 'text', 'label' => $label );
        }
        foreach ( array( 'editorial_synopsis' => 'Original spoiler-free synopsis', 'spoiler_synopsis' => 'Synopsis with spoilers' ) as $key => $label ) {
            $fields[ $key ] = array( 'type' => 'richtext', 'label' => $label );
        }
        foreach ( self::RETIRED as $key ) { $fields[ $key ]['hidden'] = true; }
        foreach ( self::CREW as $key => $label ) {
            $fields[ $key ] = array( 'type' => 'relationship_list', 'target' => 'msc_person', 'label' => $label );
        }
        foreach ( array( 'post_credits_count' => 'Post-credits scenes (0 for none)', 'film_budget' => 'Production budget', 'domestic_opening' => 'Domestic opening weekend', 'worldwide_gross' => 'Worldwide box office', 'rotten_tomatoes_review_count' => 'Tomatometer review count', 'rotten_tomatoes_audience_count' => 'Popcornmeter rating count or lower bound', 'metacritic_review_count' => 'Metacritic critic review count', 'metacritic_positive_count' => 'Metacritic positive reviews', 'metacritic_mixed_count' => 'Metacritic mixed reviews' ) as $key => $label ) {
            $fields[ $key ] = array( 'type' => 'integer', 'min' => 0, 'label' => $label );
        }
        $fields['rotten_tomatoes_audience_count_plus'] = array( 'type' => 'boolean', 'label' => 'Popcornmeter count is a lower bound' );
        $fields['rotten_tomatoes_audience_score'] = array( 'type' => 'number', 'min' => 0, 'max' => 100, 'label' => 'Popcornmeter score (%)' );
        $fields['film_budget_url'] = array( 'type' => 'url', 'format' => 'movie_editorial_link', 'label' => 'Production budget source URL', 'instructions' => 'Link to the page that reports the production budget.' );
        $fields['box_office_url'] = array( 'type' => 'url', 'format' => 'movie_editorial_link', 'label' => 'Box office source URL' );
        $fields['trailer_source_url'] = array( 'type' => 'url', 'format' => 'movie_editorial_link', 'label' => 'Official trailer page (fallback when no video is embedded)' );
        $fields['movie_faq'] = array( 'type' => 'json', 'label' => 'Editorial questions and answers', 'instructions' => 'List of objects with question and answer.' );
        $fields['watch_options'] = array( 'type' => 'json', 'label' => 'Where to watch', 'instructions' => 'List of objects with service, url, region, kind and optional checked (YYYY-MM-DD). Link to verified offers or a provider’s availability page.' );
        $fields['release_history'] = array( 'type' => 'json', 'label' => 'Release history', 'instructions' => 'List of objects with date (YYYY-MM-DD), label and optional region and source URL (url).' );
        return $fields;
    }

    public static function rows( array $data, string $field ): array {
        $value = $data[ $field ] ?? array();
        return is_array( $value ) ? array_values( array_filter( $value, 'is_array' ) ) : array();
    }

    public static function combined_release_editor( string $type, array $schema, bool $global ): bool {
        if ( ! in_array( $type, array( 'msc_movie', 'msc_show' ), true ) ) { return false; }
        foreach ( array( 'release_history', 'additional_release_dates' ) as $key ) {
            $field = $schema['fields'][ $key ] ?? array();
            if ( 'json' !== ( $field['type'] ?? '' ) || ! empty( $field['hidden'] ) || ( ! $global && false === ( $field['override'] ?? true ) ) ) {
                return false;
            }
        }
        return true;
    }

    public static function release_history( array $data ): array {
        return array_merge( self::rows( $data, 'release_history' ), self::rows( $data, 'additional_release_dates' ) );
    }

    public static function release_sources( array $data ): array {
        return array_merge(
            array_fill( 0, count( self::rows( $data, 'release_history' ) ), 'release_history' ),
            array_fill( 0, count( self::rows( $data, 'additional_release_dates' ) ), 'additional_release_dates' )
        );
    }

    public static function split_release_history( array $dates, array $sources ): array {
        $fields = array( 'release_history' => array(), 'additional_release_dates' => array() );
        if ( ! array_is_list( $dates ) || ! array_is_list( $sources ) || count( $dates ) !== count( $sources ) ) {
            throw new \InvalidArgumentException( 'Invalid release history.' );
        }
        foreach ( $dates as $index => $date ) {
            $source = $sources[ $index ];
            if ( ! is_string( $source ) || ! array_key_exists( $source, $fields ) || ! is_array( $date ) ) { throw new \InvalidArgumentException( 'Invalid release history entry.' ); }
            $fields[ $source ][] = $date;
        }
        return $fields;
    }

    public static function watch( array $data ): array {
        $rows = array();
        foreach ( self::rows( $data, 'watch_options' ) as $row ) {
            $url = self::link( $row['url'] ?? '' );
            if ( ! $url || empty( $row['service'] ) || ! is_string( $row['service'] ) ) { continue; }
            $rows[] = array(
                'service' => $row['service'], 'url' => $url,
                'region' => is_string( $row['region'] ?? null ) ? $row['region'] : '',
                'kind' => is_string( $row['kind'] ?? null ) ? $row['kind'] : '',
                'checked' => ReleaseCalendar::date( $row['checked'] ?? '' ),
            );
        }
        return $rows;
    }

    private static function release_field( string $label ): string {
        $label = strtolower( $label );
        if ( str_contains( $label, 'premiere' ) ) { return 'release_history'; }
        if ( preg_match( '/\b(?:theatrical|cinema|wide release)\b/', $label ) ) { return 'release_date'; }
        if ( preg_match( '/stream|svod/', $label ) ) { return 'streaming_release_date'; }
        if ( preg_match( '/digital|video on demand|\btvod\b/', $label ) ) { return 'digital_release_date'; }
        if ( preg_match( '/physical|\bdvd\b|blu.ray|\bdisc\b/', $label ) ) { return 'physical_release_date'; }
        return 'release_history';
    }

    public static function releases( array $data, string $type = 'msc_movie' ): array {
        $show = 'msc_show' === $type;
        $releases = array();
        $date_types = array();
        foreach ( self::release_history( $data ) as $row ) {
            $date = ReleaseCalendar::date( $row['date'] ?? '' );
            if ( ! $date ) { continue; }
            $label = is_string( $row['label'] ?? null ) && trim( $row['label'] ) ? trim( $row['label'] ) : 'Release';
            $region = is_string( $row['region'] ?? null ) ? trim( $row['region'] ) : '';
            $field = self::release_field( $label );
            if ( $show ) {
                if ( preg_match( '/^(?:tv |series )?premiere$/i', $label ) ) { $field = 'premiere_date'; }
                if ( preg_match( '/^(?:tv |series )?finale$/i', $label ) ) { $field = 'finale_date'; }
                if ( 'release_date' === $field ) { $field = 'release_history'; }
            }
            $key = $date . '|' . $field . '|' . strtolower( $region );
            if ( 'release_history' === $field ) { $key .= '|' . strtolower( $label ); }
            $event = array( 'date' => $date, 'label' => $label, 'field' => $field, 'region' => $region, 'url' => self::link( $row['url'] ?? '' ) );
            if ( ! isset( $releases[ $key ] ) || ( ! $releases[ $key ]['url'] && $event['url'] ) ) { $releases[ $key ] = $event; }
            $date_types[ $field ][ $date ] = true;
        }
        foreach ( ReleaseCalendar::FIELDS[ $type ] as $key => $kind ) {
            $date = ReleaseCalendar::date( $data[ $key ] ?? '' );
            if ( ! $date || isset( $date_types[ $key ][ $date ] ) ) { continue; }
            $source = $data['additional_metadata']['open_import']['fields'][ $key ] ?? array();
            // Earlier Wikidata imports stored an unqualified P577 date in the theatrical field.
            $unqualified = 'release_date' === $key && 'wikidata' === ( $source['source']['provider'] ?? '' )
                && OpenImport::hash( $date ) === ( $source['hash'] ?? '' );
            if ( $unqualified && isset( $date_types['release_history'][ $date ] ) ) { continue; }
            $releases[] = array(
                'date' => $date, 'label' => $unqualified ? 'Release' : ( in_array( $key, array( 'premiere_date', 'finale_date' ), true ) ? $kind : $kind . ' release' ),
                'field' => $unqualified ? 'release_history' : $key, 'region' => '', 'url' => '',
            );
        }
        $releases = array_values( $releases );
        usort( $releases, static fn( $a, $b ) => $a['date'] <=> $b['date'] );
        return $releases;
    }

    public static function theatrical_release( array $data ): array {
        $first_theatrical = $first_release = '';
        foreach ( self::releases( $data ) as $event ) {
            if ( 'Release' === $event['label'] && ! $first_release ) { $first_release = $event['date']; }
            if ( 'release_date' !== $event['field'] ) { continue; }
            $first_theatrical = $first_theatrical ?: $event['date'];
            $region = strtolower( preg_replace( '/[^a-z]/i', '', $event['region'] ) );
            if ( in_array( $region, array( 'us', 'usa', 'unitedstates', 'unitedstatesofamerica' ), true ) ) {
                return array( 'date' => $event['date'], 'label' => 'U.S. theatrical release' );
            }
        }
        return array( 'date' => $first_theatrical ?: $first_release, 'label' => $first_theatrical ? 'Theatrical release' : 'Release' );
    }

    public static function link( $url ): string {
        $parts = is_string( $url ) ? wp_parse_url( $url ) : false;
        return $parts && in_array( strtolower( $parts['scheme'] ?? '' ), array( 'https', 'http' ), true ) && ! empty( $parts['host'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) ? esc_url_raw( $url, array( 'https', 'http' ) ) : '';
    }

    /** Show the sequence this site exposes, with the published timeline’s phase and story date. */
    public static function franchise_orders( array $record, array $franchise, array $timelines ): array {
        $uuid = $record['uuid'];
        $orders = array();
        $release = Franchises::members( $franchise );
        foreach ( $release as $position => $item ) {
            if ( $item['uuid'] === $uuid ) {
                $orders['Release order'] = array( 'position' => $position + 1, 'prev' => $release[ $position - 1 ] ?? null, 'next' => $release[ $position + 1 ] ?? null );
                break;
            }
        }
        foreach ( $timelines as $timeline ) {
            if ( ( $timeline['data']['franchise'] ?? '' ) !== $franchise['uuid'] ) { continue; }
            $model = Timelines::model( $timeline['data']['chronology'] ?? array() );
            $ids = array();
            $match = null;
            foreach ( $model['entries'] ?? array() as $index => $entry ) {
                $id = $entry['item'] ?? '';
                if ( ! $id || isset( $ids[ $id ] ) ) { continue; }
                $ids[ $id ] = $index;
                if ( $id === $uuid ) { $match = $entry; }
            }
            if ( ! $match ) { continue; }
            $members = array_column( $release, null, 'uuid' );
            $story = array_keys( array_intersect_key( $ids, $members ) );
            $position = array_search( $uuid, $story, true );
            if ( false === $position ) { continue; }
            $eras = array_column( $model['eras'] ?? array(), 'label', 'id' );
            $orders['Story order'] = array(
                'position' => $position + 1, 'prev' => $members[ $story[ $position - 1 ] ?? '' ] ?? null,
                'next' => $members[ $story[ $position + 1 ] ?? '' ] ?? null,
                'phase' => $eras[ $match['era'] ?? '' ] ?? '', 'date' => $match['date'] ?? '',
                'timeline' => Presentation::url( $timeline ) . '#timeline-entry-' . ( $ids[ $uuid ] + 1 ),
            );
            break;
        }
        return $orders;
    }

    public static function schema( array $record, array $credits, ?array $review ): array {
        $d = $record['data'];
        $url = Presentation::url( $record );
        $show = 'msc_show' === $record['type'];
        $node = array(
            '@type' => $show ? 'TVSeries' : 'Movie', '@id' => $url . ( $show ? '#tvseries' : '#movie' ),
            'url' => $url, 'name' => $d['title'],
        );
        $description = trim( wp_strip_all_tags( $d['film_logline'] ?? '' ) ) ?: Overview::summary( $record, 55 );
        if ( $description ) { $node['description'] = $description; }
        if ( $show ) {
            if ( $date = ReleaseCalendar::date( $d['premiere_date'] ?? '' ) ) {
                $node['startDate'] = $node['datePublished'] = $date;
            }
            if ( $date = ReleaseCalendar::date( $d['finale_date'] ?? '' ) ) { $node['endDate'] = $date; }
            foreach ( array( 'number_of_seasons' => 'numberOfSeasons', 'number_of_episodes' => 'numberOfEpisodes' ) as $key => $property ) {
                if ( isset( $d[ $key ] ) && is_numeric( $d[ $key ] ) ) { $node[ $property ] = (int) $d[ $key ]; }
            }
        } else {
            if ( $date = ReleaseCalendar::date( $d['release_date'] ?? '' ) ) { $node['datePublished'] = $date; }
            if ( ! empty( $d['runtime'] ) ) { $node['duration'] = 'PT' . (int) $d['runtime'] . 'M'; }
        }
        foreach ( array( 'content_rating' => 'contentRating', 'genres' => 'genre', 'language' => 'inLanguage' ) as $key => $property ) {
            if ( ! empty( $d[ $key ] ) ) { $node[ $property ] = $d[ $key ]; }
        }
        $art = $show ? Presentation::portrait( $record, 'large' ) : Presentation::artwork( $record );
        if ( ! empty( $art['url'] ) ) { $node['image'] = $art['url']; }
        foreach ( array( 'actors' => 'actor', 'directors' => 'director', 'composers' => 'musicBy', 'creators' => 'creator' ) as $key => $property ) {
            foreach ( $credits[ $key ]['items'] ?? array() as $credit ) {
                $person = array( '@type' => 'Person', 'name' => $credit['title'] );
                if ( $credit['url'] ) { $person['url'] = $credit['url']; }
                $node[ $property ][] = $person;
            }
        }
        if ( ! empty( $review['review_id'] ) && ( $post = get_post( $review['review_id'] ) ) && ! empty( $review['url'] ) ) {
            $review_data = array(
                '@type' => 'Review', 'url' => $review['url'], 'name' => get_the_title( $post ),
                'datePublished' => get_the_date( DATE_W3C, $post ),
                'reviewRating' => array( '@type' => 'Rating', 'ratingValue' => $review['score'], 'bestRating' => 10, 'worstRating' => 1 ),
                'publisher' => array( '@type' => 'Organization', 'name' => $review['name'] ),
            );
            if ( $author = get_the_author_meta( 'display_name', (int) $post->post_author ) ) { $review_data['author'] = array( '@type' => 'Person', 'name' => $author ); }
            $node['review'] = $review_data;
        }
        return $node;
    }

    public static function structured_data( array $record, array $credits, ?array $review ): string {
        $node = array( '@context' => 'https://schema.org' ) + self::schema( $record, $credits, $review );
        return '<script type="application/ld+json">' . wp_json_encode( $node, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
    }
}
