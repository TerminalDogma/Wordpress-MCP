<?php
use MSC\BabyNames;

add_action( 'rest_api_init', static function () {
    if ( ! post_type_exists( BabyNames::TYPE ) || ! in_array( msc_network_homepage_identity(), BabyNames::SITES, true ) ) { return; }
    register_rest_route( 'msc/v1', '/baby-names/lists', array(
        'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'msc_names_lists',
    ) );
} );

/** List storage never needs the link secret. Each row holds two independently editable rankings. */
function msc_names_lists( WP_REST_Request $request ) {
    $data = (array) $request->get_json_params();
    // New lists must go through the email endpoint, including a partner's first save.
    if ( in_array( $data['action'] ?? '', array( 'create', 'join' ), true ) ) {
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
    if ( ! $valid( $data['id'] ?? null ) || ! in_array( $action, array( 'create', 'read', 'save', 'invite', 'cancel_invite', 'join', 'matches', 'compare', 'share_list', 'disconnect', 'delete', 'state', 'rotate', 'rotate_live' ), true ) ) {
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
    // Older records contain a single pair whose live link has no connection code.
    // Split that pair in one conditional write so neither private edit link changes.
    $groups = $row['groups'] ?? array( 'original' => $row );
    // Reserve retired links without retaining their names, ranks or invitations.
    $revoked = $row['revoked'] ?? array();
    if ( ! $groups || isset( $revoked[ $digest ] ) ) { return $error( 410 ); }
    $connection = $data['connection'] ?? 'original';
    if ( 'original' !== $connection && ! $valid( $connection ) ) { return $error( 400 ); }
    $group = null;
    $index = null;
    if ( 'matches' === $action ) {
        $group = $connection;
        if ( ! isset( $groups[ $group ]['lists'][1] ) ) { return $error( 410 ); }
    } elseif ( 'join' === $action ) {
        if ( ! $valid( $data['invite'] ?? null ) ) { return $error( 400 ); }
        $invite = hash( 'sha256', $data['invite'] );
        foreach ( $groups as $code => $candidate ) {
            if ( hash_equals( $candidate['invite'] ?? '', $invite ) ) { $group = $code; }
            if ( in_array( $digest, array_column( $candidate['lists'], 'digest' ), true ) ) { return $error( 410 ); }
        }
        if ( null === $group ) { return $error( 410 ); }
    } else {
        foreach ( $groups as $code => $candidate ) {
            $index = array_search( $digest, array_column( $candidate['lists'], 'digest' ), true );
            if ( false !== $index ) {
                $group = $code;
                break;
            }
        }
        if ( null === $group ) { return $error( 404 ); }
    }
    $row = $groups[ $group ];
    $paired = isset( $row['lists'][1] );
    $live = 'original' === $group ? '' : $group;
    // Only a private editor can request both lists. Consent belongs to this pair,
    // not the individual list, so splitting the pair always discards it.
    if ( in_array( $action, array( 'compare', 'share_list' ), true ) ) {
        if ( ! $paired || $group !== $connection ) { return $error( 409 ); }
        $choice = $row['sharing'][ $index ] ?? array();
        $revision = $choice['revision'] ?? 0;
        if ( 'share_list' === $action ) {
            if ( ! is_bool( $data['allow'] ?? null ) ) { return $error( 400 ); }
            if ( ( $data['revision'] ?? null ) !== $revision ) { return $error( 409 ); }
            $row['sharing'][ $index ] = array(
                'allow' => $data['allow'], 'revision' => $revision + 1,
                'changed' => time(), 'notice' => 1,
            );
            $result = array( 'allowed' => $data['allow'] );
        } else {
            $mine = ! empty( $choice['allow'] );
            $both = $mine && ! empty( $row['sharing'][ 1 - $index ]['allow'] );
            $comparison = array( 'allowed' => $mine, 'revision' => $revision, 'both' => $both );
            if ( $both ) {
                return $reply( $comparison + array(
                    'lists' => array( $row['lists'][ $index ]['items'], $row['lists'][ 1 - $index ]['items'] ),
                ) );
            }
        }
    }
    if ( 'matches' === $action || 'compare' === $action ) {
        $positions = array();
        foreach ( $row['lists'][0]['items'] as $i => $item ) {
            $positions[ substr( $item, 0, 64 ) ] = $i;
        }
        $ties = array();
        foreach ( $row['lists'][1]['items'] as $i => $item ) {
            $token = substr( $item, 0, 64 );
            if ( isset( $positions[ $token ] ) ) { $ties[ $i + $positions[ $token ] ][] = $item; }
        }
        ksort( $ties, SORT_NUMERIC );
        $matches = array_values( $ties );
        return $reply( 'matches' === $action ? $matches : $comparison + array( 'matches' => $matches ) );
    }
    if ( 'join' === $action ) {
        if ( $paired || time() >= ( $row['expires'] ?? 0 ) ) { return $error( 410 ); }
        $row['lists'][] = $entry;
        unset( $row['invite'], $row['expires'] );
        $result = array( 'version' => 1, 'connection' => $live );
    } elseif ( 'share_list' !== $action ) {
        $list = $row['lists'][ $index ];
        if ( 'read' === $action || 'state' === $action ) {
            $state = array(
                'version' => $list['version'], 'paired' => $paired,
                'connection' => $paired ? $live : '', 'waiting' => time() < ( $row['expires'] ?? 0 ),
            );
            if ( $state['waiting'] ) {
                $state['pending'] = $row['invite'];
                $state['expires'] = $row['expires'];
            }
            if ( 'read' === $action ) { $state['items'] = $list['items']; }
            return $reply( $state );
        }
        if ( 'rotate_live' === $action ) {
            // Retire the exact live link the editor saw, leaving both list records untouched.
            if ( ! $paired || $connection !== $group ) { return $error( 409 ); }
            $new_code = bin2hex( random_bytes( 32 ) );
            unset( $groups[ $group ] );
            $groups[ $new_code ] = $row;
            $result = array( 'paired' => true, 'waiting' => false, 'connection' => $new_code );
        } elseif ( 'rotate' === $action ) {
            if ( ! $valid( $data['replacement'] ?? null ) ) { return $error( 400 ); }
            $replacement = hash( 'sha256', $data['replacement'] );
            if ( isset( $revoked[ $replacement ] ) ) { return $error( 409 ); }
            foreach ( $groups as $candidate ) {
                if ( in_array( $replacement, array_column( $candidate['lists'], 'digest' ), true ) ) {
                    return $error( 409 );
                }
            }
            // Change only edit access. Keep the ranking, version, pending invite and live link intact.
            $row['lists'][ $index ]['digest'] = $replacement;
            $revoked[ $digest ] = true;
            $result = array( 'rotated' => true );
        } elseif ( 'disconnect' === $action || 'delete' === $action ) {
            if ( 'delete' === $action ) {
                if ( true !== ( $data['confirm'] ?? false ) ) { return $error( 400 ); }
                if ( ( $data['version'] ?? null ) !== $list['version'] ) { return $error( 409 ); }
                unset( $row['lists'][ $index ] );
                $revoked[ $digest ] = true;
            } elseif ( ! $paired || $connection !== $group ) {
                // A stale tab must never disconnect a subsequent partner.
                return $error( 409 );
            }
            unset( $groups[ $group ] );
            foreach ( $row['lists'] as $saved ) {
                $groups[ bin2hex( random_bytes( 32 ) ) ] = array( 'lists' => array( $saved ) );
            }
            $result = array( 'paired' => false );
        } elseif ( 'cancel_invite' === $action ) {
            // An older tab must not cancel a newer invitation or undo an accepted one.
            if ( $paired || time() >= ( $row['expires'] ?? 0 ) || ! $valid( $data['pending'] ?? null )
                || ! hash_equals( $row['invite'], $data['pending'] ) ) { return $error( 409 ); }
            unset( $row['invite'], $row['expires'] );
            $result = array( 'waiting' => false, 'paired' => false, 'connection' => '' );
        } elseif ( 'invite' === $action ) {
            if ( $paired || ! $valid( $data['invite'] ?? null ) ) { return $error( 409 ); }
            $row['invite'] = hash( 'sha256', $data['invite'] );
            $row['expires'] = time() + WEEK_IN_SECONDS;
            $result = array( 'expires' => $row['expires'], 'pending' => $row['invite'] );
        } else {
            if ( ( $data['version'] ?? null ) !== $list['version'] ) { return $error( 409 ); }
            $entry['version'] = $list['version'] + 1;
            $row['lists'][ $index ] = $entry;
            $result = array( 'version' => $entry['version'], 'paired' => $paired, 'connection' => $paired ? $live : '' );
        }
    }
    if ( isset( $groups[ $group ] ) ) { $groups[ $group ] = $row; }
    $record = array( 'groups' => $groups );
    if ( $groups && $revoked ) { $record['revoked'] = $revoked; }
    $changed = $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s",
        wp_json_encode( $record ), $name, $raw
    ) );
    return 1 === $changed ? $reply( $result ) : $error( 409 );
}
