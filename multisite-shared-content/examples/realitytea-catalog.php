<?php
/** Import the reviewed IMDb snapshot and publish through the network catalog workflow. */
use MSC\{Database, NetworkSites, OpenImport, PersonIdentity, Plugin, Publication, Schema};

if ( 'local' !== wp_get_environment_type() || ! Publication::global_allowed() ) {
    WP_CLI::error( 'Run this import as a network administrator on the local prototype.' );
}
$site = get_sites( array( 'network_id' => get_current_network_id(), 'path' => '/site-f/', 'number' => 1, 'fields' => 'ids' ) );
$site_id = (int) ( $site[0] ?? 0 );
if ( ! $site_id || 'f' !== get_blog_option( $site_id, 'msc_site_identity' ) ) { WP_CLI::error( 'Set up the Reality Tea prototype first.' ); }

$fixture = json_decode( file_get_contents( __DIR__ . '/realitytea-imdb-2026-12-03.json' ), true, 16, JSON_THROW_ON_ERROR );
$placements = array( 'people' => 'msc_person', 'shows' => 'msc_show' );
foreach ( $placements as $list => $type ) {
    $rows = $fixture[ $list ];
    $prefix = 'people' === $list ? 'nm' : 'tt';
    if ( range( 1, 20 ) !== array_column( $rows, 'rank' ) || 20 !== count( array_unique( array_column( $rows, 'imdb' ) ) ) || ! Schema::enabled( $type, $site_id ) ) {
        WP_CLI::error( 'The snapshot needs 20 unique entries per list and both content types enabled on Reality Tea.' );
    }
    foreach ( $rows as $row ) {
        if ( ! preg_match( '/^' . $prefix . '[0-9]+$/D', $row['imdb'] ) || empty( $row['title'] ) || empty( $row['overview'] ) ) {
            WP_CLI::error( 'The snapshot contains an incomplete entry.' );
        }
    }
}

switch_to_blog( $site_id );
try {
    Database::lock( 'realitytea-imdb-2026-12-03', static function () use ( $fixture, $placements, $site_id ): void {
        Plugin::register_posts();
        $store = Plugin::store();
        $sites = get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'archived' => 0, 'spam' => 0, 'deleted' => 0, 'fields' => 'ids' ) );
        $featured = array();
        $find = static function ( string $type, array $row ): ?array {
            $id = array( 'imdb' => $row['imdb'] );
            $matches = OpenImport::matches( $type, $id );
            if ( count( $matches ) > 1 ) { throw new RuntimeException( 'More than one shared record matches ' . $row['title'] . '.' ); }
            if ( $matches ) {
                OpenImport::compatible( $matches[0], $id );
                return $matches[0];
            }
            if ( 'msc_person' === $type ) {
                $match = PersonIdentity::assess( $row['title'], $id );
                if ( $match['possible'] ) { throw new RuntimeException( 'Check the source identity of the existing profile for ' . $row['title'] . '.' ); }
                return null;
            }

            global $wpdb;
            $candidates = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Database::table( 'records' ) . " WHERE type=%s AND JSON_UNQUOTE(JSON_EXTRACT(data,'$.title'))=%s", $type, $row['title'] ) );
            $possible = array();
            foreach ( $candidates as $candidate ) {
                $r = Plugin::store()->get( (int) $candidate );
                $year = (int) substr( $r['data']['premiere_date'] ?? '', 0, 4 );
                if ( ! empty( $r['data']['external_ids']['imdb'] ) || $year && $row['year'] !== $year ) { continue; }
                if ( ! $year ) { throw new RuntimeException( 'Check the existing same-title TV record for ' . $row['title'] . '.' ); }
                $possible[] = $r;
            }
            if ( count( $possible ) > 1 ) { throw new RuntimeException( 'More than one same-title TV record matches ' . $row['title'] . '.' ); }
            if ( $possible ) { OpenImport::compatible( $possible[0], $id ); }
            return $possible[0] ?? null;
        };
        $jobs = array();
        // Check every identity before changing the shared catalog.
        foreach ( $placements as $list => $type ) {
            foreach ( $fixture[ $list ] as $row ) { $jobs[ $list ][] = array( $row, $find( $type, $row ) ); }
        }

        foreach ( $placements as $list => $type ) {
            $is_person = 'msc_person' === $type;
            $path = $is_person ? 'name' : 'title';
            foreach ( $jobs[ $list ] as list( $row, $existing ) ) {
                $prior = $existing['data'] ?? array();
                $fields = array( 'title' => $row['title'], 'content' => '<p>' . esc_html( $row['overview'] ) . '</p>' );
                if ( $is_person ) {
                    $fields['professions'] = array( 'Reality TV Personality' );
                } else {
                    $fields['excerpt'] = $row['overview'];
                    $fields += array_intersect_key( $row, array_flip( array( 'premiere_date', 'network', 'streaming_service' ) ) );
                }
                $fields = array_filter( $fields, static fn( $key ) => empty( $prior[ $key ] ), ARRAY_FILTER_USE_KEY );
                if ( ! $is_person ) {
                    $genres = (array) ( $prior['genres'] ?? array() );
                    if ( ! NetworkSites::show_in_catalog( array( 'type' => $type, 'data' => array( 'genres' => $genres ) ) ) ) {
                        $fields['genres'] = array_merge( $genres, array( 'Reality TV' ) );
                    }
                }
                $external = ( $prior['external_ids'] ?? array() ) + array( 'imdb' => $row['imdb'] );
                if ( $external !== ( $prior['external_ids'] ?? array() ) ) { $fields['external_ids'] = $external; }
                $fields = Schema::values( $type, $fields );
                $ranking = array(
                    'position' => $row['rank'], 'method' => $fixture[ $list . '_order' ],
                    'source' => $fixture[ $list . '_source' ], 'captured' => $fixture['captured'],
                );
                if ( isset( $row['year'] ) ) { $ranking['first_year'] = $row['year']; }
                $metadata = $prior['additional_metadata'] ?? array();
                if ( $fields ) {
                    $metadata = OpenImport::provenance( $prior, $fields, array(
                        'provider' => 'imdb', 'id' => $row['imdb'],
                        'source' => array( 'provider' => 'IMDb', 'url' => 'https://www.imdb.com/' . $path . '/' . $row['imdb'] . '/', 'attribution' => 'IMDb' ),
                    ) );
                }
                $metadata['realitytea_imdb_snapshot'] = $ranking;
                if ( $metadata !== ( $prior['additional_metadata'] ?? array() ) ) { $fields['additional_metadata'] = $metadata; }
                if ( ! $existing ) { $record = $store->create( $type, $fields ); }
                elseif ( $fields ) { $record = $store->update( (int) $existing['id'], $fields, (int) $existing['version'] ); }
                else { $record = $existing; }

                $id = (int) $record['id'];
                foreach ( $sites as $destination ) {
                    if ( ! Schema::enabled( $type, $destination ) ) { continue; }
                    $mapping = $store->mapping( $id, $destination );
                    if ( ! empty( $mapping['suppressed'] ) ) { continue; }
                    $post = ! empty( $mapping['post_id'] ) ? get_blog_post( $destination, (int) $mapping['post_id'] ) : null;
                    if ( $post && 'publish' === $post->post_status && 'publish' === $mapping['status'] && (int) $mapping['version'] === (int) $record['version'] ) { continue; }
                    Plugin::materializer()->sync( $id, $site_id );
                    $local = $store->mapping( $id, $site_id );
                    Publication::publish( $id, 'global', (int) $local['local_version'], (int) $record['version'] );
                    break;
                }
                if ( $is_person && $row['rank'] <= 6 && ( $person = \MSC\Presentation::record( $id ) ) ) {
                    $featured[] = (int) $person['mapping']['post_id'];
                }
            }
            WP_CLI::log( 'Processed the 20 ' . ( $is_person ? 'People profiles.' : 'TV shows.' ) );
        }
        add_option( 'msc_rt_get_the_tea', $featured, '', false );
    } );
} finally { restore_current_blog(); }

WP_CLI::success( 'The Reality Tea snapshot is published on participating sites.' );
