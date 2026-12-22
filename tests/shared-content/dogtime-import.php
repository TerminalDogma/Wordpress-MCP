<?php
/** Offline staged directory and real media uploads. Only used on the disposable test site. */
use MSC\Plugin;

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() || 'e' !== get_option( 'msc_site_identity' ) ) {
    throw new RuntimeException( 'Use the disposable DogTime network.' );
}
$check = static function ( $ok, $message ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
    WP_CLI::log( 'PASS: ' . $message );
};
$find = static fn( $slug ) => get_page_by_path( $slug, OBJECT, 'msc_dog_breed' );
$store = Plugin::store();
$toy = $find( 'toy-poodle' );
$seed = $store->by_post( $toy->ID );
// Model a previous full import, where the general Poodle had a second record.
$copy = $store->create( 'msc_dog_breed', array( 'title' => 'Poodle', 'slug' => 'poodle' ) );
Plugin::materializer()->sync( $copy['id'], get_current_blog_id() );
$store->local( $copy['id'], array(), array(), (int) $store->mapping( $copy['id'] )['local_version'], 'publish' );
$extra = $find( 'poodle' );
update_post_meta( $extra->ID, '_dogtime_import_url', 'https://dogtime.com/dog-breeds/poodle' );
$original = $find( 'beagle' );
$prior = $store->by_post( $original->ID );
$store->local( $prior['id'], array( 'origin' => 'Keep local' ), array(), (int) $store->mapping( $prior['id'] )['local_version'] );
$import = static function ( $args ) { require '/msc-examples/dogtime-breeds.php'; };
$import( $args );
$beagle = $find( 'beagle' );
$new = $find( 'fixture-dog' );
$current = $store->resolved( $prior['id'] );
$check( $beagle->ID === $original->ID && (int) $current['version'] === (int) $prior['version'] + 1
    && 'Keep local' === $current['data']['origin'] && 'Example' === $current['global']['origin'], 'Seed ID, revision and local overrides survive.' );
$check( $new && 'publish' === $new->post_status && str_contains( $new->post_content, home_url( '/dog-breeds/beagle' ) ), 'New record is published with local breed links.' );
$photo = get_post_thumbnail_id( $new );
$check( $photo && get_post_thumbnail_id( $beagle ) === $photo && is_file( get_attached_file( $photo ) )
    && 'Photo credit' === wp_get_attachment_caption( $photo ) && 'Lead' === get_post_meta( $photo, '_wp_attachment_image_alt', true )
    && str_contains( $current['data']['breed_before_ratings'], '/wp-content/uploads/' ), 'Media, credits and gallery are stored locally and shared photos are reused.' );
$import( $args );
$check( $store->by_post( $beagle->ID )['version'] === $current['version'] && $find( 'fixture-dog' )->ID === $new->ID, 'Repeat import is a no-op.' );
$poodle = $find( 'poodle' );
$converted = $store->by_post( $poodle->ID );
$check( ! $find( 'toy-poodle' ) && $toy->ID === $poodle->ID && 'Poodle' === $poodle->post_title
    && 'publish' === $poodle->post_status && $converted['id'] === $seed['id']
    && (int) $converted['version'] === (int) $seed['version'] + 1 && '' === $converted['data']['size']
    && 'archived' === $store->get( $copy['id'] )['state'] && 'draft' === get_post_status( $extra->ID ),
    'Poodle keeps the original Toy Poodle post and shared record, with one revision and no second live copy.' );
$matches = static function () {
    return array_column( msc_dogtime_matches( array( 'kid_friendliness' => array( 'Kids', 1 ), 'shedding' => array( 'Shedding', -1 ) ), 'Small' ), 'hits', 'id' );
};
$check( 2 === $matches()[ $beagle->ID ] && ! isset( $matches()[ $new->ID ] ), 'High and low preferences match in the correct direction.' );
$override = static function ( $fields, $status = null ) use ( $store, $prior ) {
    $store->local( $prior['id'], $fields, array(), (int) $store->mapping( $prior['id'] )['local_version'], $status );
};
$override( array( 'shedding' => 5 ) );
$check( 1 === $matches()[ $beagle->ID ], 'Editor changes affect the comparison.' );
$override( array(), 'draft' );
$check( ! isset( $matches()[ $beagle->ID ] ), 'Draft breeds are excluded.' );
$override( array(), 'publish' );

$import( array( $args[0], 'snapshot' ) );
$recovered = $find( 'snapshot-dog' );
$check( $recovered && 'publish' === $recovered->post_status && get_post_meta( $recovered->ID, '_dogtime_linked_photo', true )['url'],
    'Snapshot profiles publish with their source photo links.' );
$check( 'Beagle' === $find( 'beagle' )->post_title && get_post_thumbnail_id( $beagle ) === $photo && get_post_thumbnail_id( $poodle ) === $photo,
    'An older snapshot cannot overwrite an imported profile or drop its local photos.' );
$snapshot_version = $store->by_post( $recovered->ID )['version'];
$import( array( $args[0], 'snapshot' ) );
$check( $find( 'snapshot-dog' )->ID === $recovered->ID && $snapshot_version === $store->by_post( $recovered->ID )['version'],
    'Repeating offline recovery keeps the same post and revision.' );
$edited = $store->by_post( $find( 'edited-dog' )->ID );
$store->update( $edited['id'], array( 'origin' => 'Edited after recovery' ), (int) $edited['version'] );
$import( array( $args[0], 'snapshot-photos' ) );
$check( get_post_thumbnail_id( $recovered ) === $photo && ! get_post_meta( $recovered->ID, '_dogtime_linked_photo', true )
    && 'Beagle' === $find( 'beagle' )->post_title, 'Previously linked photos can be imported later without replacing newer records.' );
$check( 'Edited after recovery' === $store->get( $edited['id'] )['data']['origin'],
    'Retrying photos preserves shared edits made since the offline import.' );
