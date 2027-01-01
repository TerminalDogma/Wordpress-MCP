<?php
/** Check installed fields on a fresh local demo, with a rolled-back override test. */
use MSC\{BabyNames, Database, Schema};
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! is_super_admin() ) {
    throw new RuntimeException( 'Run on a local demo as a network administrator.' );
}
global $wpdb;
$check = static function ( bool $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
};
$bundle = BabyNames::research();
$fields = array_flip( BabyNames::DETAILS );
$sources = get_network_option( get_current_network_id(), BabyNames::SOURCES, array() );
$translations = json_decode( file_get_contents( WP_CONTENT_DIR . '/themes/msc-screening-room/inc/baby-names-es.json' ), true, 8, JSON_THROW_ON_ERROR );
$check( count( $bundle ) === 5655, 'The reference set must cover the entire imported snapshot.' );
$check( array( 'origin' => 'Greek, Spanish', 'nicknames' => 'Sofi, Chofi' ) ===
    BabyNames::missing_details( array( 'meaning' => 'Editorial', 'pronunciation' => 'Manual' ), $bundle['Sofía'] ),
    'A missing field update would overwrite a manual value.' );
$check( ! BabyNames::missing_details( array(), array( 'meaning' => 'Unsourced' ) ), 'Unsourced value accepted.' );
$check( 'Basque' === $bundle['Eider']['origin'] && 'Beautiful' === $bundle['Eider']['meaning']
    && 'Literal meaning uncertain' === $bundle['Kaj']['meaning'] && 'Sea in Hawaiian' === $bundle['Kai']['meaning']
    && 'Hebrew, English' === $bundle['Ann']['origin'], 'Unrelated derivations were mixed.' );
$expected = array();
$counts = array_fill_keys( BabyNames::DETAILS, 0 );
foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT data FROM ' . Database::table( 'records' ) . " WHERE type=%s AND state='active'", BabyNames::TYPE ) ) as $json ) {
    $row = json_decode( $json, true, 32, JSON_THROW_ON_ERROR );
    $title = $row['title'];
    if ( empty( $row['name_key'] ) ) { continue; }
    $entry = $bundle[ $title ] ?? array();
    $values = array_intersect_key( $entry, $fields );
    $history = BabyNames::history( $title, $values );
    $check( ! empty( $history['en'] ) && ! empty( $history['es'] ) && ! empty( $history['refs'] ), "Missing bilingual history for $title." );
    $check( ! isset( $expected[ $title ] ) && mb_strtolower( $title ) === $row['name_key'], "Duplicate or changed name $title." );
    $expected[ $title ] = $values;
    $check( ! BabyNames::missing_details( $row, $entry ), "Rerunning would change $title." );
    foreach ( $entry['refs'] + array( 'history' => $history['refs'] ) as $refs ) {
        foreach ( $refs as $ref ) {
            if ( str_starts_with( $ref, 'a:' ) ) {
                $key = substr( $ref, 2 );
                $check( isset( $sources[ $key ] ) && in_array( $key, $row['name_lists'], true ), "Unrelated article source for $title." );
            }
            $link = msc_names_reference( $ref, $sources );
            $check( ! empty( $link[0] ) && str_starts_with( $link[1], 'https://' ), "Unknown ref $ref for $title." );
        }
    }
    foreach ( $values as $field => $value ) {
        $check( $value === ( $row[ $field ] ?? null ) && ! empty( $entry['refs'][ $field ] ), "Missing $field or source on $title." );
        ++$counts[ $field ];
    }
    if ( isset( $values['meaning'] ) ) { $check( ! empty( $translations['meanings'][ $values['meaning'] ] ), "Missing translation for $title." ); }
    if ( isset( $values['origin'] ) ) {
        foreach ( explode( ', ', $values['origin'] ) as $origin ) {
            $check( ! empty( $translations['origins'][ $origin ] ), "Missing origin label for $title." );
        }
    }
}
$check( ! array_diff_key( $bundle, $expected ) && ! array_diff_key( $expected, $bundle ), 'Unmatched spellings.' );
$check( count( $expected ) === $counts['meaning'] && count( $expected ) === $counts['origin'], 'Incomplete coverage.' );
WP_CLI::log( 'Shared values, attribution, translations and repeat import verified. ' . wp_json_encode( $counts ) );
foreach ( BabyNames::SITES as $brand ) {
    $site = get_site_by_path( get_network()->domain, "/$brand/" );
    $check( $site && Schema::enabled( BabyNames::TYPE, (int) $site->blog_id ), "Missing site $brand." );
    switch_to_blog( (int) $site->blog_id );
    try {
        $actual = array();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT p.post_title, m.meta_key, m.meta_value FROM {$wpdb->posts} p
             LEFT JOIN {$wpdb->postmeta} m ON m.post_id=p.ID AND m.meta_key IN ('msc_meaning','msc_origin','msc_nicknames','msc_pronunciation')
             WHERE p.post_type=%s AND p.post_status='publish' AND p.post_password=''", BabyNames::TYPE
        ) );
        foreach ( $rows as $row ) {
            $actual[ $row->post_title ] ??= array();
            if ( '' !== (string) $row->meta_value ) {
                $actual[ $row->post_title ][ substr( $row->meta_key, 4 ) ] = $row->meta_value;
            }
        }
        foreach ( $expected as $title => $values ) {
            $check( isset( $actual[ $title ] ) && $values == $actual[ $title ], "$brand has different fields for $title." );
        }
        $directory = msc_names_find( array(), 1, count( $expected ) );
        $grouped = array();
        foreach ( $directory['groups'] as $group ) {
            $key = BabyNames::accent_key( $group[0]->post_title );
            $check( ! isset( $grouped[ $key ] ), "Split group on $brand for $key." );
            foreach ( $group as $item ) {
                $check( BabyNames::accent_key( $item->post_title ) === $key, "Mixed spelling group on $brand." );
                $grouped[ $key ][] = $item->post_title;
            }
        }
        $check( 5579 === $directory['total'] && 5655 === count( $directory['rows'] )
            && array( 'Bjorn', 'Bjørn' ) === $grouped['bjorn']
            && array( 'Sofia', 'Sofía' ) === $grouped['sofia'], "Incorrect spelling groups on $brand." );
        unset( $directory, $grouped );
        WP_CLI::log( "PASS $brand. Checked " . count( $expected ) . ' public profiles with meanings and origins.' );
    } finally { restore_current_blog(); }
}

// Exercise local overrides, blank values and unpublished fields in the real finder.
$check( function_exists( 'msc_names_find' ), 'Run this check with --url set to the local CafeMom site.' );
$rollback = new RuntimeException( 'Roll back test name changes.' );
try {
    Database::transaction( static function () use ( $check, $rollback, $wpdb, $sources ) {
        $site = get_current_blog_id();
        $map = $wpdb->get_row( $wpdb->prepare(
            'SELECT m.* FROM ' . Database::table( 'maps' ) . " m INNER JOIN {$wpdb->posts} p ON m.post_id=p.ID
             WHERE m.site_id=%d AND p.post_type=%s AND p.post_title=%s", $site, BabyNames::TYPE, 'Emma'
        ) );
        $id = (int) $map->record_id;
        $post = (int) $map->post_id;
        $origin = 'Local-' . wp_generate_uuid4();
        $filters = array( 'bn_origin' => $origin, 'bn_meaning' => 'lumiere' );
        $store = MSC\Plugin::store();
        $store->local( $id, array( 'origin' => "Greek, $origin", 'meaning' => 'Lumière' ), array(), (int) $map->local_version, 'publish' );
        MSC\Plugin::materializer()->sync( $id, $site );
        $options = msc_names_origins();
        $check( isset( $options[ $origin ] ) && ! isset( $options[''] ), 'Missing override or blank origin in options.' );
        $check( array( $post ) === array_map( 'intval', array_column( msc_names_find( $filters, 1 )['rows'], 'ID' ) ), 'Local combined filter failed.' );
        ob_start();
        msc_names_details( $post, array_combine( BabyNames::DETAILS, BabyNames::DETAILS ), $sources );
        $profile = ob_get_clean();
        $check( ! str_contains( $profile, 'bn-name-history' ), 'Overridden text still has the shared explanation.' );
        $check( str_contains( $profile, 'Lumière' ) && ! str_contains( $profile, '/name/emma"' ) && str_contains( $profile, 'CMUdict' ), 'References should track unchanged fields only.' );
        foreach ( array( array( 'post_password' => 'hidden' ), array( 'post_password' => '', 'post_status' => 'draft' ) ) as $hidden ) {
            Database::check( $wpdb->update( $wpdb->posts, $hidden, array( 'ID' => $post ) ) );
            $check( ! isset( msc_names_origins()[ $origin ] ) && ! msc_names_find( $filters, 1 )['total'], 'A nonpublic name or origin leaked.' );
        }
        $pair = msc_names_find( array( 'bn_q' => 'sofia', 'bn_length' => '5' ), 1, 1 );
        $check( 1 === $pair['total'] && 1 === $pair['pages'] && 2 === count( $pair['groups'][0] ), 'Pair split across pages.' );
        [ $plain, $accent ] = $pair['groups'][0];
        foreach ( array( array( 'post_password' => 'hidden' ), array( 'post_password' => '', 'post_status' => 'draft' ) ) as $hidden ) {
            Database::check( $wpdb->update( $wpdb->posts, $hidden, array( 'ID' => $accent->ID ) ) );
            $visible = msc_names_find( array( 'bn_q' => 'sofia', 'bn_length' => '5' ), 1 );
            $check( array( 'Sofia' ) === array_column( $visible['groups'][0], 'post_title' )
                && ! msc_names_other_spellings( $plain->ID ), 'A nonpublic alternate spelling leaked.' );
        }
        throw $rollback;
    } );
} catch ( RuntimeException $e ) {
    if ( $e !== $rollback ) { throw $e; }
} finally { wp_cache_flush_runtime(); }
WP_CLI::success( 'Local overrides, changing citations and nonpublic fields verified. Test changes rolled back.' );
