<?php
use SiteTakeovers\{Admin,Plugin,Schedule};

$check = static function ( bool $pass, string $message ): void {
    if ( ! $pass ) { throw new RuntimeException( $message ); }
    WP_CLI::log( 'PASS: ' . $message );
};
$timezone = static fn(): string => 'America/New_York';
add_filter( 'pre_option_timezone_string', $timezone );
try {
    $window = Schedule::from_input( array( 'start' => '2027-02-12T00:00', 'end' => '2027-02-22T00:00' ) );
    $check( strtotime( '2027-02-12 05:00:00 UTC' ) === $window['start'] && '2027-02-12T00:00' === Schedule::format( $window['start'] ), 'Editor times convert from the site timezone and round-trip.' );
    $check( 'Scheduled' === Schedule::state( $window, $window['start'] - 1 ) && 'Running' === Schedule::state( $window, $window['start'] ), 'An ad starts at the exact scheduled time.' );
    $check( 'Running' === Schedule::state( $window, $window['end'] - 1 ) && 'Ended' === Schedule::state( $window, $window['end'] ), 'An ad stops at the exact scheduled end.' );
    $check( 'Running' === Schedule::state( array(), time() ) && 'Running' === Schedule::state( Schedule::from_input( array() ), time() ), 'Existing and new undated ads can run immediately.' );
    $check( 'Running' === Schedule::state( array( 'start' => $window['start'] ), $window['end'] ) && 'Running' === Schedule::state( array( 'end' => $window['end'] ), $window['start'] - 1 ), 'Either end of the publishing period can be left open.' );
    $invalid = array(
        array( 'start' => '2027-02-30T00:00' ),
        array( 'start' => '2027-03-14T02:30' ),
        array( 'start' => '2027-11-07T01:30' ),
        array( 'start' => "2027-02-12T00:00\0" ),
        array( 'start' => '2027-02-22T00:00', 'end' => '2027-02-12T00:00' ),
        array( 'start' => '2027-02-22T00:00', 'end' => '2027-02-22T00:00' ),
    );
    foreach ( $invalid as $input ) {
        try {
            Schedule::from_input( $input );
            throw new RuntimeException( 'An invalid window was accepted.' );
        } catch ( InvalidArgumentException $error ) {
            $check( true, 'Invalid dates, clock-change times and reversed or empty periods are rejected.' );
        }
    }
} finally {
    remove_filter( 'pre_option_timezone_string', $timezone );
}

require_once WP_PLUGIN_DIR . '/site-takeovers/includes/admin.php';
Admin::boot();
wp_set_current_user( 1 );
$id = wp_insert_post( array( 'post_type' => Plugin::TYPE, 'post_status' => 'draft', 'post_title' => 'Campaign schedule validation' ), true );
if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
Plugin::save( $id, array( 'scope' => 'site' ) );
$settings = Plugin::read( $id );
$new_campaign = 0;
try {
    $_POST['sat_nonce'] = wp_create_nonce( 'sat_save' );
    $_POST['sat'] = array( 'scope' => 'off', 'window' => array( 'start' => '2027-02-22T00:00', 'end' => '2027-02-12T00:00' ) );
    wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
    $check( 'draft' === get_post_status( $id ) && $settings === Plugin::read( $id ), 'An invalid publishing period keeps a previously configured campaign in draft.' );
    $_POST['sat']['window'] = array();
    $reject_settings = static fn( $check, $post, $key ) => $post === $id && Plugin::META === $key ? false : $check;
    add_filter( 'update_post_metadata', $reject_settings, 10, 3 );
    try { wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true ); }
    finally { remove_filter( 'update_post_metadata', $reject_settings, 10 ); }
    $check( 'draft' === get_post_status( $id ) && $settings === Plugin::read( $id ), 'A failed settings write keeps the old creative from going live.' );
    wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
    $check( 'publish' === get_post_status( $id ) && 'off' === Plugin::read( $id )['scope'], 'A valid submission publishes the campaign with the new settings.' );
    $new_campaign = wp_insert_post( array( 'post_type' => Plugin::TYPE, 'post_status' => 'publish', 'post_title' => 'New campaign settings' ), true );
    $check( ! is_wp_error( $new_campaign ) && 'publish' === get_post_status( $new_campaign ) && 'off' === Plugin::read( $new_campaign )['scope'],
        'A new campaign without an existing post ID publishes after its settings are stored.' );
    add_filter( 'pre_option_timezone_string', $timezone );
    try {
        $legacy = Plugin::read( $id );
        $start = strtotime( '2027-11-07T06:30:00Z' );
        $legacy['window'] = array( 'start' => $start, 'end' => null );
        update_post_meta( $id, Plugin::META, $legacy );
        $_POST['sat']['window'] = array( 'start' => Schedule::format( $start ), 'end' => '' );
        $_POST['sat']['headline'] = 'Replacement creative';
        wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
        $saved = Plugin::read( $id );
        $check( $legacy['window'] === $saved['window'] && 'Replacement creative' === $saved['headline'], 'A legacy repeated local time retains its exact timestamp during a creative update.' );
    } finally { remove_filter( 'pre_option_timezone_string', $timezone ); }
} finally {
    unset( $_POST['sat_nonce'], $_POST['sat'] );
    wp_delete_post( $id, true );
    if ( is_int( $new_campaign ) && $new_campaign ) { wp_delete_post( $new_campaign, true ); }
}
