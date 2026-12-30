<?php
/** WP-CLI on a local parenting site. Intercept all mail and roll back the fixtures. */
use MSC\Database;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! is_super_admin() || ! function_exists( 'msc_names_email' ) ) {
    throw new RuntimeException( 'Run as a network administrator on the local CafeMom site.' );
}

$rollback = new RuntimeException( 'Undo fixtures.' );
$accept = false;
$sent = 0;
$transport = static function () use ( &$accept, &$sent ) {
    ++$sent;
    return $accept;
};
$check = static function ( $ok, $message ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    WP_CLI::log( 'PASS ' . $message );
};
add_filter( 'pre_wp_mail', $transport, PHP_INT_MAX );
try {
    Database::transaction( static function () use ( &$accept, &$sent, $check, $rollback ) {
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
        msc_names_list_action( array( 'action' => 'invite', 'id' => $id, 'key' => $owner, 'invite' => $invite ) );
        $accept = false;
        $check( 503 === $send( 'join', $partner, $email ) && $state()->get_data()['waiting'], 'A failed send leaves the invitation pending.' );
        $accept = true;
        $check( 200 === $send( 'join', $partner, $email ) && $state()->get_data()['paired'], 'The original invitation still works.' );
        $check( 410 === $send( 'join', $token(), $email ) && 4 === $sent, 'Used invitations cannot send another email.' );
        $raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name=%s", 'msc_name_pair_' . $id ) );
        $check( $raw && ! str_contains( $raw, $email ) && ! str_contains( $raw, $secret ) && ! str_contains( $raw, $owner )
            && ! str_contains( $raw, $partner ), 'The list stores no email address or private edit credentials.' );
        throw $rollback;
    } );
} catch ( RuntimeException $error ) {
    if ( $rollback !== $error ) { throw $error; }
} finally {
    remove_filter( 'pre_wp_mail', $transport, PHP_INT_MAX );
}
