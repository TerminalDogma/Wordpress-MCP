<?php
/** Resolve an editorial import against network records before any media or posts are written. */
use MSC\{Database, OpenImport, Plugin, TrainingCatalog};

final class MSC_Editorial_Catalog_Records {
    private static function describe( array $records ): string {
        return implode( ', ', array_map( static fn( $r ) => '#' . $r['id'] . ' (' . $r['state'] . ')', $records ) );
    }

    /** A name and year are only a fallback. Never pick between two credible identities by row order. */
    public static function find( string $type, array $fields, ?int $confirmed = null ): ?array {
        global $wpdb;
        $table = Database::table( 'records' );
        $clause = array( $wpdb->prepare( "JSON_UNQUOTE(JSON_EXTRACT(data,'$.title')) = %s", $fields['title'] ) );
        $keys = array_intersect_key( $fields['external_ids'], array_flip( array( 'imdb', 'tmdb', 'tvmaze' ) ) );
        foreach ( $keys as $key => $value ) {
            $clause[] = $wpdb->prepare( "JSON_UNQUOTE(JSON_EXTRACT(data,'$.external_ids.$key')) = %s", $value );
        }
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $table WHERE type=%s AND (", $type ) . implode( ' OR ', $clause ) . ') ORDER BY id' );
        Database::check( '' === $wpdb->last_error );
        $date = 'msc_movie' === $type ? 'release_date' : 'premiere_date';
        $active = $inactive = $conflicts = $by_year = $undated = array();
        foreach ( $ids as $id ) {
            $r = Plugin::store()->get( (int) $id );
            if ( ! $r ) { throw new RuntimeException( 'Record changed during catalog lookup. Retry the import.' ); }
            $old = $r['data'];
            $known = array_intersect_key( array_filter( (array) ( $old['external_ids'] ?? array() ) ), $keys );
            $same = array_intersect_assoc( $known, $keys );
            if ( ! $same ) {
                if ( $known ) { continue; } // Another adaptation with its own source ID.
                $year = substr( $old[ $date ] ?? '', 0, 4 );
                if ( ! $year ) { $undated[] = $r; }
                elseif ( $year === substr( $fields[ $date ] ?? '', 0, 4 ) ) { $by_year[] = $r; }
            } elseif ( 'active' !== $r['state'] ) {
                $inactive[] = $r;
            } elseif ( $same !== $known ) {
                $conflicts[] = $r;
            } else {
                $active[] = $r;
            }
        }

        if ( null !== $confirmed ) {
            // An explicit match can supply a missing year. It cannot override another identity.
            foreach ( array_merge( $active, $inactive, $conflicts ) as $owner ) {
                if ( (int) $owner['id'] !== $confirmed ) {
                    throw new DomainException( "Another record #{$owner['id']} already uses a source ID for {$fields['title']}." );
                }
            }
            foreach ( array_merge( $active, $by_year, $undated ) as $candidate ) {
                if ( (int) $candidate['id'] !== $confirmed || 'active' !== $candidate['state'] ) { continue; }
                $data = $candidate['data'];
                if ( mb_strtolower( trim( $data['title'] ?? '' ) ) !== mb_strtolower( trim( $fields['title'] ) ) ) { break; }
                if ( ! empty( $data[ $date ] ) && substr( $data[ $date ], 0, 4 ) !== substr( $fields[ $date ], 0, 4 ) ) { break; }
                foreach ( array( $data['score_imdb_id'] ?? '', $data['additional_metadata']['omdb']['imdbID'] ?? '' ) as $imdb ) {
                    if ( $imdb && $imdb !== $keys['imdb'] ) { throw new DomainException( "Record #$confirmed references a different IMDb title." ); }
                }
                return $candidate;
            }
            throw new DomainException( "Record #$confirmed is missing, inactive or incompatible with {$fields['title']}. No changes made." );
        }

        if ( $conflicts ) { throw new DomainException( 'Conflicting source IDs on shared records ' . self::describe( $conflicts ) ); }
        if ( count( $active ) > 1 ) { throw new DomainException( 'Multiple active source matches ' . self::describe( $active ) ); }
        if ( $active ) { return $active[0]; }
        if ( $inactive ) {
            if ( 1 === count( $inactive ) && ! $by_year && ! $undated && self::can_rebuild( $inactive[0], $keys ) ) {
                return $inactive[0];
            }
            throw new DomainException( 'Inactive source match needs review ' . self::describe( array_merge( $inactive, $by_year, $undated ) ) );
        }
        if ( $undated || count( $by_year ) > 1 ) {
            throw new DomainException( 'Confirm the release year and source IDs on shared records ' . self::describe( array_merge( $by_year, $undated ) ) );
        }
        if ( $by_year && 'active' !== $by_year[0]['state'] ) {
            throw new DomainException( 'Inactive title and year match ' . self::describe( $by_year ) );
        }
        return $by_year[0] ?? null;
    }

    /** Replace supplied shared values, retaining unrelated identifiers, metadata and omitted fields. */
    public static function changes( array $fields, array $old ): array {
        // A distinct wide featured image is independent of the poster.
        if ( empty( $old['featured_image'] ) || $old['featured_image'] === ( $old['poster'] ?? null ) ) {
            $fields['featured_image'] = $fields['poster'];
        }
        $fields['external_ids'] = array_replace( (array) ( $old['external_ids'] ?? array() ), $fields['external_ids'] );
        $meta = (array) ( $old['additional_metadata'] ?? array() );
        foreach ( $fields['additional_metadata'] as $key => $value ) {
            $meta[ $key ] = array_replace( (array) ( $meta[ $key ] ?? array() ), $value );
        }
        $info = $fields['additional_metadata']['editorial_catalog'];
        $sources = array(
            'genres' => array( 'url' => $info['tmdb'], 'attribution' => 'TMDB' ),
            'imdb_score' => array( 'url' => $info['imdb'], 'attribution' => 'IMDb' ),
            'rotten_tomatoes_score' => array( 'url' => $fields['rotten_tomatoes_url'] ?? '', 'attribution' => 'Rotten Tomatoes' ),
            'number_of_seasons' => array( 'url' => $info['tvmaze'] ?? '', 'attribution' => 'Season information adapted from TVmaze',
                'license' => 'CC BY-SA', 'license_url' => 'https://www.tvmaze.com/api#licensing' ),
        );
        unset( $fields['additional_metadata'] );
        $changes = array();
        foreach ( $fields as $key => $value ) {
            $hash = OpenImport::hash( $value );
            if ( isset( $old[ $key ] ) && OpenImport::hash( $old[ $key ] ) === $hash ) { continue; }
            $changes[ $key ] = $value;
            // A replaced field no longer belongs to the previous data provider.
            if ( ! empty( $sources[ $key ]['url'] ) ) {
                $meta['open_import']['fields'][ $key ] = array( 'source' => $sources[ $key ], 'hash' => $hash );
            } else {
                unset( $meta['open_import']['fields'][ $key ] );
            }
        }
        if ( $meta !== ( $old['additional_metadata'] ?? array() ) ) { $changes['additional_metadata'] = $meta; }
        return $changes;
    }

    private static function can_rebuild( array $r, array $keys ): bool {
        $ids = $r['data']['external_ids'] ?? array();
        return 'archived' === $r['state'] && ! empty( $r['data']['additional_metadata']['training_catalog']['retired_for_rebuild'] )
            && ( $ids['imdb'] ?? '' ) === $keys['imdb'] && ! array_diff_assoc( array_intersect_key( $ids, $keys ), $keys )
            && TrainingCatalog::replaceable( $r );
    }

    /** Recheck edits and local overrides under the same record lock used by editors. */
    public static function rebuild( array $record, array $patch ): array {
        $id = (int) $record['id'];
        return Database::record( $id, static function () use ( $id, $record, $patch ) {
            $store = Plugin::store();
            $current = $store->get( $id );
            if ( ! $current || $current['version'] !== $record['version'] || ! self::can_rebuild( $current, $patch['external_ids'] ) ) {
                throw new RuntimeException( "Training record #$id changed. Retry the import." );
            }
            $patch['external_ids'] += $current['data']['external_ids'];
            $patch['additional_metadata']['editorial_catalog']['rebuilt_version'] = (int) $current['version'] + 1;
            return $store->update( $id, $patch, (int) $current['version'], 'active' );
        } );
    }
}
