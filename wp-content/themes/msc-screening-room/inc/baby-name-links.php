<?php
use MSC\BabyNames;

add_action( 'rest_api_init', static function () {
    if ( ! post_type_exists( BabyNames::TYPE ) || ! in_array( msc_network_homepage_identity(), BabyNames::SITES, true ) ) { return; }
    register_rest_route( 'msc/v1', '/baby-names/lists', array(
        'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'msc_names_lists',
    ) );
} );

/** The list storage endpoint never needs the private link secret. */
function msc_names_lists( WP_REST_Request $request ) {
    $data = (array) $request->get_json_params();
    // New lists must go through the email endpoint.
    if ( 'create' === ( $data['action'] ?? '' ) ) {
        return new WP_Error( 'email_required', 'Email required.', array( 'status' => 400 ) );
    }
    return msc_names_list_action( $data );
}

function msc_names_list_action( array $data ) {
    global $wpdb;
    $action = $data['action'] ?? '';
    $valid = static fn( $v ) => is_string( $v ) && preg_match( '/^[a-f0-9]{64}$/D', $v );
    $error = static fn( $code ) => new WP_Error( 'list_unavailable', 'List unavailable.', array( 'status' => $code ) );
    $reply = static fn( $value ) => new WP_REST_Response( $value, 200, array( 'Cache-Control' => 'private, no-store' ) );
    if ( ! $valid( $data['id'] ?? null ) || ! $valid( $data['key'] ?? null )
        || ! in_array( $action, array( 'create', 'read', 'save', 'delete', 'state', 'rotate' ), true ) ) {
        return $error( 400 );
    }
    $digest = hash( 'sha256', $data['key'] );
    $name = 'msc_name_pair_' . $data['id'];
    $items = $data['items'] ?? null;
    if ( in_array( $action, array( 'create', 'save' ), true ) ) {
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
    // Use a non-autoloaded row. All access bypasses the option cache
    // so a conditional write can reject stale edits.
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
    // Older rows can hold independent edit keys under one ID, even after a
    // disconnect. Preserve every owner's list, never surface another editor's data,
    // and omit obsolete connection metadata on the next authorized write.
    $lists = $row['lists'] ?? array();
    foreach ( $row['groups'] ?? array() as $group ) {
        $lists = array_merge( $lists, $group['lists'] );
    }
    $revoked = $row['revoked'] ?? array();
    if ( ! $lists || isset( $revoked[ $digest ] ) ) { return $error( 410 ); }
    $index = array_search( $digest, array_column( $lists, 'digest' ), true );
    if ( false === $index ) { return $error( 404 ); }
    $list = $lists[ $index ];
    if ( 'read' === $action || 'state' === $action ) {
        $state = array( 'version' => $list['version'] );
        if ( 'read' === $action ) { $state['items'] = $list['items']; }
        return $reply( $state );
    }
    if ( 'rotate' === $action ) {
        if ( ! $valid( $data['replacement'] ?? null ) ) { return $error( 400 ); }
        $replacement = hash( 'sha256', $data['replacement'] );
        if ( isset( $revoked[ $replacement ] ) || in_array( $replacement, array_column( $lists, 'digest' ), true ) ) {
            return $error( 409 );
        }
        $lists[ $index ]['digest'] = $replacement;
        $revoked[ $digest ] = true;
        $result = array( 'rotated' => true );
    } else {
        if ( ( $data['version'] ?? null ) !== $list['version'] ) { return $error( 409 ); }
        if ( 'delete' === $action ) {
            if ( true !== ( $data['confirm'] ?? false ) ) { return $error( 400 ); }
            unset( $lists[ $index ] );
            $revoked[ $digest ] = true;
            $result = array( 'deleted' => true );
        } else {
            $entry['version'] = $list['version'] + 1;
            $lists[ $index ] = $entry;
            $result = array( 'version' => $entry['version'] );
        }
    }
    $record = array( 'lists' => array_values( $lists ) );
    if ( $lists && $revoked ) { $record['revoked'] = $revoked; }
    $changed = $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",
        wp_json_encode( $record ), $name, $raw
    ) );
    return 1 === $changed ? $reply( $result ) : $error( 409 );
}
