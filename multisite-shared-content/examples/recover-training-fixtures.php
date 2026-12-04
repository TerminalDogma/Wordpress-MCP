<?php
/** Review or recover synthetic training data on a local network. */
if ( ! isset( $args ) || ! in_array( $args, array( array(), array( 'apply' ) ), true ) ) {
	WP_CLI::error( 'Use recover-training-fixtures.php with no arguments for a dry run, or with apply to save changes.' );
}
$apply = array( 'apply' ) === $args;
$changed = 0;
$review = 0;
foreach ( \MSC\TrainingFixtureRecovery::run( $apply ) as $row ) {
	if ( $row['fields'] ) { ++$changed; }
	if ( $row['review'] ) { ++$review; }
	WP_CLI::log( sprintf( '%d %s | %s | %s', $row['id'], sanitize_text_field( $row['title'] ), implode( ', ', $row['fields'] ), implode( ', ', $row['review'] ) ) );
}
WP_CLI::success( sprintf( '%d records %s. %d records need manual review.', $changed, $apply ? 'updated' : 'eligible for recovery', $review ) );
