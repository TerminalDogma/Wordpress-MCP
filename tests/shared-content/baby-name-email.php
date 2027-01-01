<?php
/** WP-CLI on a local parenting site. Intercept all mail and roll back the fixtures. */
use MSC\Database;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! is_super_admin() || ! function_exists( 'msc_names_email' ) ) {
    throw new RuntimeException( 'Run as a network administrator on the local CafeMom site.' );
}

$rollback = new RuntimeException( 'Undo fixtures.' );
$accept = false;
$sent = 0;
$last_mail = array();
$transport = static function ( $pre, $mail ) use ( &$accept, &$sent, &$last_mail ) {
    $last_mail = $mail;
    ++$sent;
    return $accept;
};
$check = static function ( $ok, $message ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    WP_CLI::log( 'PASS ' . $message );
};
add_filter( 'pre_wp_mail', $transport, PHP_INT_MAX, 2 );
try {
    Database::transaction( static function () use ( &$accept, &$sent, &$last_mail, $check, $rollback ) {
        global $wpdb;
        $token = static fn() => bin2hex( random_bytes( 32 ) );
        $secret = $token();
        $id = hash( 'sha256', 'pair:' . $secret );
        $owner = $token();
        $partner = $token();
        $invite = $token();
        $email = wp_generate_uuid4() . '@example.test';
        $send = static function ( string $action, string $key, string $recipient ) use ( $secret, $invite, $token ) {
            $request = new WP_REST_Request( 'POST', '/msc/v1/baby-names/email' );
            preg_match( '~^https?://[^/]+~', home_url(), $origin );
            $request->set_header( 'origin', $origin[0] );
            $request->set_header( 'content-type', 'application/json' );
            $request->set_body( wp_json_encode( array(
                'start' => $action, 'email' => $recipient, 'fragment' => "#edit=$secret.$key",
                'items' => array( $token() . ':' . $token() ), 'invite' => $invite,
            ) ) );
            return msc_names_email( $request )->get_status();
        };
        $state = static fn() => msc_names_list_action( array( 'action' => 'state', 'id' => $id, 'key' => $owner ) );
        $check( 400 === $send( 'create', $owner, '' ) && ! $sent, 'No list or mail without an address.' );
        $check( 503 === $send( 'create', $owner, $email ) && is_wp_error( $state() ), 'Rejected mail leaves no saved list.' );
        $accept = true;
        $check( 200 === $send( 'create', $owner, $email ), 'The same selection can be retried.' );
        $name = 'msc_name_pair_' . $id;
        $read = static fn() => $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", $name ) );
        $raw = $read();
        $check( $raw && ! str_contains( $raw, $email ) && ! str_contains( $raw, $secret ) && ! str_contains( $raw, $owner ),
            'No email address or private edit credentials in list storage.' );
        $check( 400 === $send( 'join', $partner, $email ) && 2 === $sent, 'A retired invitation cannot create a second list or send mail.' );
        $check( ! msc_names_mail_link_valid( "#join=$secret.$invite" ) && ! msc_names_mail_link_valid( "#live=$secret" )
            && ! msc_names_mail_link_valid( '#combined=emma' ), 'Old sharing formats cannot be emailed.' );
        $check( msc_names_mail_link_valid( "#edit=$secret.$owner" ) && msc_names_mail_link_valid( '#ranked=emma,sofia' )
            && msc_names_mail_link_valid( '#alpha=emma,sofia' ) && ! msc_names_mail_link_valid( '#alpha=emma,emma' ),
            'Only valid private links and distinct public names can be sent.' );
        $check( ! str_contains( $last_mail['message'], 'partner invitation' ), 'Private mail has no invitation instructions.' );
        $act = static fn( $key, $action, $extras = array() ) => msc_names_list_action( compact( 'key', 'action' ) + array( 'id' => $id ) + $extras );
        $mine = json_decode( $raw, true )['lists'][0];
        $other = array( 'items' => array( $token() . ':' . $token() ), 'version' => 5, 'digest' => hash( 'sha256', $partner ) );
        $old = array(
            'lists' => array( $mine, $other ), 'invite' => hash( 'sha256', $invite ), 'expires' => time() + WEEK_IN_SECONDS,
            'sharing' => array( array( 'allow' => true ), array( 'allow' => true ) ),
        );
        $third = $token();
        $another = array( 'lists' => array( array( 'digest' => hash( 'sha256', $third ), 'version' => 2, 'items' => array() ) ) );
        $fixtures = array( $old, array( 'groups' => array( 'original' => $old, $token() => $another ) ) );
        foreach ( $fixtures as $fixture ) {
            $wpdb->update( $wpdb->options, array( 'option_value' => wp_json_encode( $fixture ) ), array( 'option_name' => $name ) );
            $check( $act( $owner, 'read' )->get_data() === array( 'version' => 1, 'items' => $mine['items'] )
                && $act( $partner, 'read' )->get_data() === array( 'version' => 5, 'items' => $other['items'] ),
                'Each former partner still opens only their own list.' );
            foreach ( array( 'invite', 'join', 'share_list', 'compare', 'matches', 'disconnect', 'cancel_invite', 'rotate_live' ) as $action ) {
                if ( ! is_wp_error( $act( $owner, $action ) ) ) { throw new RuntimeException( "Old action available: $action" ); }
            }
            $check( is_wp_error( $act( '', 'matches' ) ) && is_wp_error( $act( $token(), 'read' ) ),
                'Previous live links and unrecognized private keys cannot expose names.' );
            $saved = $act( $owner, 'save', array( 'version' => 1, 'items' => array() ) );
            $check( 2 === $saved->get_data()['version'] && ! str_contains( $read(), 'sharing' ) && ! str_contains( $read(), 'invite' )
                && $act( $partner, 'read' )->get_data()['items'] === $other['items'], 'Writing one list leaves other rankings intact.' );
            $check( is_wp_error( $act( $owner, 'delete', array( 'version' => 2 ) ) ) &&
                is_wp_error( $act( $owner, 'delete', array( 'version' => 1, 'confirm' => true ) ) ),
                'Deletion needs confirmation and the current version.' );
            $act( $owner, 'delete', array( 'version' => 2, 'confirm' => true ) );
            $check( is_wp_error( $state() ) && $act( $partner, 'read' )->get_data()['items'] === $other['items']
                && is_wp_error( $act( $partner, 'rotate', array( 'replacement' => $owner ) ) ),
                'Deleting one list revokes only its edit key and prevents reuse.' );
            if ( isset( $fixture['groups'] ) ) {
                $check( 2 === $act( $third, 'read' )->get_data()['version'], 'Previously disconnected lists retain their own versions.' );
            }
        }
        throw $rollback;
    } );
} catch ( RuntimeException $error ) {
    if ( $rollback !== $error ) { throw $error; }
} finally {
    remove_filter( 'pre_wp_mail', $transport, PHP_INT_MAX );
}
