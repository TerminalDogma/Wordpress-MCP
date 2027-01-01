<?php
/** Read-only local network inventory. Run after delivery has settled. */
use MSC\{Database, NetworkSites, Plugin, Queue, Schema};
if ( ! defined( 'WP_CLI' ) || ! is_multisite() || 'local' !== wp_get_environment_type() ) {
    throw new RuntimeException( 'Run on a local Multisite installation.' );
}
require __DIR__ . '/network-sites.php';
global $wpdb, $wp_db_version;
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$report = static function ( string $key, $value ): void {
    WP_CLI::log( $key . ' ' . wp_json_encode( $value, JSON_UNESCAPED_SLASHES ) );
};
$count = static function ( string $sql ) use ( $wpdb ): int {
    $value = $wpdb->get_var( $sql );
    if ( $wpdb->last_error || null === $value ) { throw new RuntimeException( 'Inventory query failed.' ); }
    return (int) $value;
};
$sites = get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0 ) );
$report( 'runtime', array(
    'wordpress' => get_bloginfo( 'version' ), 'php' => PHP_VERSION, 'db' => $wpdb->db_version(),
    'networks' => get_networks( array( 'count' => true ) ), 'sites' => count( $sites ),
    'users' => $count( "SELECT COUNT(*) FROM $wpdb->users" ), 'super_admins' => count( get_super_admins() ),
    'db_version' => $wp_db_version, 'msc_db_version' => get_network_option( get_current_network_id(), 'msc_db_version' ),
) );
$report( 'plugins', wp_list_pluck( get_plugins(), 'Version' ) );
$report( 'network_active', array_keys( get_site_option( 'active_sitewide_plugins', array() ) ) );
$report( 'must_use', array_keys( get_mu_plugins() ) );
$report( 'dropins', array_keys( get_dropins() ) );
$issues = array();
foreach ( array(
    'advanced-custom-fields/acf.php',
    'multisite-shared-content/multisite-shared-content.php',
    'site-takeovers/site-takeovers.php',
    'evolve-syndication/evolve-syndication.php',
    'evolve-crossposts/evolve-crossposts.php',
) as $plugin ) {
    if ( ! is_plugin_active_for_network( $plugin ) || is_wp_error( validate_plugin( $plugin ) ) ) {
        $issues[] = "network plugin $plugin";
    }
}
foreach ( wp_get_themes( array( 'errors' => null ) ) as $slug => $theme ) {
    $report( 'theme', array( $slug, $theme->get( 'Version' ), (bool) $theme->errors() ) );
    if ( $theme->errors() ) { $issues[] = "theme $slug"; }
}
$tables = $wpdb->get_col( 'SHOW TABLES' );
if ( ! $tables ) { throw new RuntimeException( 'No tables found.' ); }
foreach ( $tables as $table ) {
    $check = $wpdb->get_results( $wpdb->prepare( 'CHECK TABLE %i QUICK', $table ) );
    if ( ! $check || 'OK' !== end( $check )->Msg_text ) { $issues[] = "table $table"; }
}
$report( 'tables_checked', count( $tables ) );
$totals = array();
foreach ( array( 'records', 'maps', 'revisions', 'lookup', 'overrides', 'jobs', 'bulk_publications' ) as $name ) {
    $table = Database::table( $name );
    $totals[ $name ] = $count( "SELECT COUNT(*) FROM $table" );
}
$report( 'totals', $totals );
$r = Database::table( 'records' );
$m = Database::table( 'maps' );
$v = Database::table( 'revisions' );
$o = Database::table( 'overrides' );
$l = Database::table( 'lookup' );
$errors = array(
    'invalid_json' => $count( "SELECT COUNT(*) FROM $r WHERE NOT JSON_VALID(data)" ),
    'missing_revision' => $count( "SELECT COUNT(*) FROM $r r LEFT JOIN $v v ON v.record_id=r.id AND v.version=r.version WHERE v.id IS NULL" ),
    'stale_maps' => $count( "SELECT COUNT(*) FROM $m m JOIN $r r ON r.id=m.record_id WHERE r.version<>m.version" ),
    'orphan_maps' => $count( "SELECT COUNT(*) FROM $m m LEFT JOIN $r r ON r.id=m.record_id LEFT JOIN $wpdb->blogs b ON b.blog_id=m.site_id WHERE r.id IS NULL OR b.blog_id IS NULL" ),
    'orphan_overrides' => $count( "SELECT COUNT(*) FROM $o o LEFT JOIN $m m ON m.site_id=o.site_id AND m.record_id=o.record_id WHERE m.record_id IS NULL" ),
    'orphan_lookup' => $count( "SELECT COUNT(*) FROM $l l LEFT JOIN $r r ON r.id=l.record_id WHERE r.id IS NULL" ),
);
$report( 'integrity', $errors );
if ( array_sum( $errors ) ) { $issues[] = 'network integrity'; }
$report( 'queue', Queue::status() );
if ( array_sum( Queue::status() ) ) { $issues[] = 'queue'; }
$records = $wpdb->get_col( "SELECT id FROM $r" );
foreach ( $sites as $site ) {
    $id = (int) $site->blog_id;
    switch_to_blog( $id );
    try {
        if ( ! wp_get_theme()->exists() || wp_get_theme()->errors() ) { $issues[] = "active theme at $site->path"; }
        $problems = array( 'missing_projections' => 0, 'broken_links' => 0, 'wrong_publication' => 0, 'missing_media' => 0 );
        foreach ( $records as $rid ) {
            $record = Plugin::store()->get( $rid );
            $record['data'] = array_replace( $record['data'], Plugin::store()->overrides( (int) $rid, $id ) );
            // Delivery also filters Reality Tea shows and episodes by the effective show genre.
            $eligible = Schema::enabled( $record['type'], $id ) && NetworkSites::accepts( $record, $id );
            $map = Plugin::store()->mapping( (int) $rid, $id );
            if ( ! $map ) { $problems['missing_projections'] += (int) $eligible; continue; }
            if ( $map['suppressed'] ) { continue; }
            $post = $map['post_id'] ? get_post( (int) $map['post_id'] ) : null;
            if ( ! $post || $post->post_type !== $record['type'] || get_post_meta( $post->ID, '_msc_uuid', true ) !== $record['uuid'] ) {
                ++$problems['broken_links'];
                continue;
            }
            $published = $eligible && 'active' === $record['state'] && 'publish' === $map['status'];
            if ( $published !== ( 'publish' === $post->post_status ) ) { ++$problems['wrong_publication']; }
        }
        $media = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type='attachment'" );
        $sizes = 0;
        foreach ( $media as $item ) {
            $file = get_attached_file( $item );
            if ( ! $file || ! is_readable( $file ) ) { ++$problems['missing_media']; continue; }
            $metadata = wp_get_attachment_metadata( $item );
            foreach ( $metadata['sizes'] ?? array() as $size ) {
                ++$sizes;
                if ( empty( $size['file'] ) || ! is_readable( dirname( $file ) . '/' . $size['file'] ) ) {
                    ++$problems['missing_media'];
                }
            }
        }
        $problems['orphan_postmeta'] = $count( "SELECT COUNT(*) FROM $wpdb->postmeta m LEFT JOIN $wpdb->posts p ON p.ID=m.post_id WHERE p.ID IS NULL" );
        $problems['invalid_thumbnails'] = $count( "SELECT COUNT(*) FROM $wpdb->postmeta m LEFT JOIN $wpdb->posts a ON a.ID=m.meta_value
            WHERE m.meta_key='_thumbnail_id' AND m.meta_value>0 AND (a.ID IS NULL OR a.post_type!='attachment')" );
        // WordPress may generate a default navigation menu without an author.
        $problems['missing_authors'] = $count( "SELECT COUNT(*) FROM $wpdb->posts p LEFT JOIN $wpdb->users u ON p.post_author=u.ID
            WHERE p.post_status='publish' AND u.ID IS NULL AND NOT (p.post_type='wp_navigation' AND p.post_author=0)" );
        $overdue = array();
        foreach ( _get_cron_array() as $time => $events ) {
            if ( $time < time() - HOUR_IN_SECONDS ) { $overdue = array_merge( $overdue, array_keys( $events ) ); }
        }
        if ( array_sum( $problems ) || $overdue || (int) get_option( 'db_version' ) !== (int) $wp_db_version ) {
            $issues[] = $site->path;
        }
        $report( 'site', array(
            'id' => $id, 'path' => $site->path, 'name' => get_option( 'blogname' ), 'theme' => get_stylesheet(),
            'plugins' => get_option( 'active_plugins' ), 'db_version' => get_option( 'db_version' ),
            'types' => get_option( 'msc_types', array() ), 'roles' => count_users()['avail_roles'],
            'published' => $wpdb->get_results( "SELECT post_type, COUNT(*) n FROM $wpdb->posts WHERE post_status='publish' GROUP BY post_type" ),
            'unassigned_shared_drafts' => $count( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type LIKE 'msc_%' AND post_status='draft' AND post_author=0" ),
            'media' => count( $media ), 'image_sizes' => $sizes, 'overdue_1h' => array_unique( $overdue ), 'checks' => $problems,
        ) );
    } finally { restore_current_blog(); }
}
if ( $issues ) { WP_CLI::error( 'Check ' . implode( ', ', $issues ) ); }
WP_CLI::success( 'Database and delivery checks passed.' );
