<?php
/** Hold the queue lock from a separate connection while WP-Cron runs. */
use MSC\{Database, Queue};
if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() || '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) ) {
    throw new RuntimeException( 'Requires a disposable test network.' );
}
$other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
$key = 'msc:' . md5( DB_NAME . ':' . Database::table( 'worker' ) );
if ( '1' !== (string) $other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 5)', $key ) ) ) {
    WP_CLI::error( 'Could not start competing worker.' );
}
try {
    $continued = false;
    add_action( 'msc_tick', static function () use ( &$continued ) { $continued = true; }, 20 );
    do_action( 'msc_tick' );
    if ( ! $continued ) { throw new RuntimeException( 'Worker contention interrupted cron.' ); }
    $busy = Queue::run( 1, true );
    if ( empty( $busy['busy'] ) || $busy['processed'] || $busy['errors'] ) {
        throw new RuntimeException( 'Background worker did not yield to the existing worker.' );
    }
} finally {
    $other->get_var( $other->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
    $other->close();
}
if ( ! empty( Queue::run( 0, true )['busy'] ) ) { WP_CLI::error( 'Worker did not resume after release.' ); }
WP_CLI::success( 'Cron and background polling survive contention and resume after release.' );
