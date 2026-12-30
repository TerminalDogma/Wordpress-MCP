<?php
use MSC\BabyNames;

add_action( 'rest_api_init', static function () {
    if ( ! post_type_exists( BabyNames::TYPE ) || ! in_array( msc_network_homepage_identity(), BabyNames::SITES, true ) ) { return; }
    register_rest_route( 'msc/v1', '/baby-names/lists', array(
        'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'msc_names_lists',
    ) );
} );

/** Only the browsers have the decryption key. Each row holds two independently editable rankings. */
function msc_names_lists( WP_REST_Request $request ) {
    global $wpdb;
    $data = $request->get_json_params();
    $action = $data['action'] ?? '';
    $valid = static fn( $v ) => is_string( $v ) && preg_match( '/^[a-f0-9]{64}$/D', $v );
    $error = static fn( $code ) => new WP_Error( 'list_unavailable', 'List unavailable.', array( 'status' => $code ) );
    $reply = static fn( $value ) => new WP_REST_Response( $value, 200, array( 'Cache-Control' => 'private, no-store' ) );
    if ( ! $valid( $data['id'] ?? null ) || ! in_array( $action, array( 'create', 'read', 'save', 'invite', 'join', 'matches' ), true ) ) {
        return $error( 400 );
    }
    if ( 'matches' !== $action && ! $valid( $data['key'] ?? null ) ) { return $error( 400 ); }
    $digest = 'matches' === $action ? '' : hash( 'sha256', $data['key'] );
    $name = 'msc_name_pair_' . $data['id'];
    $items = $data['items'] ?? null;
    if ( in_array( $action, array( 'create', 'join', 'save' ), true ) ) {
        if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) > 100 || ( ! $items && 'save' !== $action ) ) { return $error( 400 ); }
        $seen = array();
        foreach ( $items as $item ) {
            if ( ! is_string( $item ) || ! preg_match( '/^([a-f0-9]{64}):[a-f0-9]{58,456}$/D', $item, $parts ) || isset( $seen[ $parts[1] ] ) ) {
                return $error( 400 );
            }
            $seen[ $parts[1] ] = true;
        }
    }
    $entry = array( 'digest' => $digest, 'items' => $items, 'version' => 1 );
    // Use a single non-autoloaded row per pair. All access bypasses the option cache
    // so a conditional write can reject simultaneous joins or stale edits.
    if ( 'create' === $action ) {
        $bucket = 'msc_bn_rate_' . wp_hash( ( $_SERVER['REMOTE_ADDR'] ?? '' ) . '|' . intdiv( time(), HOUR_IN_SECONDS ) );
        $count = (int) get_transient( $bucket );
        if ( $count >= 30 ) { return $error( 429 ); }
        set_transient( $bucket, $count + 1, HOUR_IN_SECONDS );
        $row = array( 'lists' => array( $entry ) );
        $ok = $wpdb->insert( $wpdb->options, array( 'option_name' => $name, 'option_value' => wp_json_encode( $row ), 'autoload' => 'no' ) );
        return $ok ? $reply( array( 'version' => 1 ) ) : $error( 409 );
    }
    $raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name ) );
    if ( ! $raw ) { return $error( 404 ); }
    $row = json_decode( $raw, true );
    $paired = isset( $row['lists'][1] );
    if ( 'matches' === $action ) {
        if ( ! $paired ) { return $error( 404 ); }
        $positions = array();
        foreach ( $row['lists'][0]['items'] as $i => $item ) {
            $positions[ substr( $item, 0, 64 ) ] = $i;
        }
        $groups = array();
        foreach ( $row['lists'][1]['items'] as $i => $item ) {
            $token = substr( $item, 0, 64 );
            if ( isset( $positions[ $token ] ) ) { $groups[ $i + $positions[ $token ] ][] = $item; }
        }
        ksort( $groups, SORT_NUMERIC );
        return $reply( array_values( $groups ) );
    }
    if ( 'join' === $action ) {
        if ( $paired || ! $valid( $data['invite'] ?? null ) || time() >= ( $row['expires'] ?? 0 )
            || ! hash_equals( $row['invite'], hash( 'sha256', $data['invite'] ) )
            || hash_equals( $row['lists'][0]['digest'], $digest ) ) { return $error( 410 ); }
        $row['lists'][] = $entry;
        unset( $row['invite'], $row['expires'] );
        $result = array( 'version' => 1 );
    } else {
        $index = array_search( $digest, array_column( $row['lists'], 'digest' ), true );
        if ( false === $index ) { return $error( 404 ); }
        $list = $row['lists'][ $index ];
        if ( 'read' === $action ) {
            return $reply( array( 'items' => $list['items'], 'version' => $list['version'], 'paired' => $paired, 'waiting' => time() < ( $row['expires'] ?? 0 ) ) );
        }
        if ( 'invite' === $action ) {
            if ( $paired || ! $valid( $data['invite'] ?? null ) ) { return $error( 409 ); }
            $row['invite'] = hash( 'sha256', $data['invite'] );
            $row['expires'] = time() + WEEK_IN_SECONDS;
            $result = array( 'expires' => $row['expires'] );
        } else {
            if ( ( $data['version'] ?? null ) !== $list['version'] ) { return $error( 409 ); }
            $entry['version'] = $list['version'] + 1;
            $row['lists'][ $index ] = $entry;
            $result = array( 'version' => $entry['version'], 'paired' => $paired );
        }
    }
    $changed = $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",
        wp_json_encode( $row ), $name, $raw
    ) );
    return 1 === $changed ? $reply( $result ) : $error( 409 );
}
