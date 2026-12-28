<?php
/** Check sharing and visibility on the local network after the baby name collection is installed. */
use MSC\{BabyNames, Database, Plugin, Schema};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! is_super_admin() ) {
    throw new RuntimeException( 'Run with WP-CLI on the local demo as a network administrator.' );
}
global $wpdb;
$check = static function ( bool $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    WP_CLI::log( 'PASS ' . $message );
};
$sites = array();
foreach ( get_sites( array( 'number' => 0, 'network_id' => get_current_network_id() ) ) as $blog ) {
    $id = (int) $blog->blog_id;
    if ( Schema::enabled( BabyNames::TYPE, $id ) ) { $sites[ trim( $blog->path, '/' ) ] = $id; }
}
$check( 3 === count( $sites ) && ! array_diff( BabyNames::SITES, array_keys( $sites ) ), 'Only the three parenting sites participate.' );
$records = Database::table( 'records' );
$maps = Database::table( 'maps' );
$sources = get_network_option( get_current_network_id(), BabyNames::SOURCES, array() );
$names = $links = array();
foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, data FROM $records WHERE type=%s AND state='active'", BabyNames::TYPE ) ) as $row ) {
    $data = json_decode( $row->data, true, 32, JSON_THROW_ON_ERROR );
    if ( empty( $data['name_key'] ) ) { continue; }
    $names[ $row->id ] = $data['name_key'];
    $links += array_fill_keys( $data['name_lists'], true );
}
$check( count( $names ) > 5000 && count( $names ) === count( array_unique( $names ) ), 'Each imported spelling has one active shared record.' );
$check( count( $sources ) > 650 && ! array_diff_key( $sources, $links ) && ! array_diff_key( $links, $sources ), 'All article references resolve both ways.' );
foreach ( $sites as $key => $site ) {
    switch_to_blog( $site );
    try {
        $live = $wpdb->get_col( $wpdb->prepare(
            "SELECT m.record_id FROM $maps m JOIN $records r ON r.id=m.record_id AND r.version=m.version
             JOIN {$wpdb->posts} p ON p.ID=m.post_id AND p.post_type=r.type
             JOIN {$wpdb->postmeta} u ON u.post_id=p.ID AND u.meta_key='_msc_uuid' AND u.meta_value=r.uuid
             WHERE m.site_id=%d AND r.type=%s AND m.status='publish' AND p.post_status='publish' AND p.post_password=''",
            $site, BabyNames::TYPE
        ) );
        $check( ! array_diff( array_keys( $names ), $live ), "Every imported name is current on $key." );
    } finally { restore_current_blog(); }
}

// Exercise a fresh record and roll back its global and local edits, including queued jobs.
$rollback = new RuntimeException( 'Roll back test fixture.' );
$store = Plugin::store();
$fixture = 'Spelling ' . wp_generate_uuid4();
switch_to_blog( $sites['cafemom'] );
try {
    Database::transaction( static function () use ( $store, $fixture, $sites, $check, $rollback ) {
        $record = $store->create( BabyNames::TYPE, array( 'title' => $fixture, 'meaning' => 'Global' ) );
        $id = (int) $record['id'];
        foreach ( $sites as $site ) { Plugin::materializer()->sync( $id, $site ); }
        $map = $store->mapping( $id );
        $check( 'draft' === $map['status'], 'An ordinary shared name starts as a draft.' );
        $store->local( $id, array( 'meaning' => 'Local' ), array(), (int) $map['local_version'], 'publish' );
        $store->update( $id, array( 'meaning' => 'Updated' ), (int) $record['version'] );
        foreach ( $sites as $key => $site ) {
            Plugin::materializer()->sync( $id, $site );
            $local = 'cafemom' === $key;
            $data = $store->resolved( $id, $site );
            $post = get_blog_post( $site, $data['mapping']['post_id'] );
            $check( ( $local ? 'Local' : 'Updated' ) === $data['data']['meaning']
                && ( $local ? 'publish' : 'draft' ) === $post->post_status, "Global edits respect the override and publication status on $key." );
        }
        throw $rollback;
    } );
} catch ( RuntimeException $e ) {
    if ( $e !== $rollback ) { throw $e; }
} finally { restore_current_blog(); }
$check( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $records WHERE data LIKE %s", '%' . $wpdb->esc_like( $fixture ) . '%' ) ), 'No test name was retained.' );
