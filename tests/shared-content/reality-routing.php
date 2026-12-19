<?php
/** Destination policy, including global publication and effective parent changes. */
use MSC\{Plugin, Queue, Publication, Presentation, NetworkSites, EpisodeAdmin};

if ( 'local' !== wp_get_environment_type() || '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) ) {
    throw new RuntimeException( 'Use a disposable local test network.' );
}
wp_set_current_user( 1 );
function routing_check( $ok, string $label ): void {
    if ( ! $ok ) { throw new RuntimeException( 'FAIL: ' . $label ); }
    WP_CLI::log( 'PASS: ' . $label );
}
function routing_drain(): void {
    for ( $i = 0; $i < 200 && Queue::status()['pending']; ++$i ) {
        $r = Queue::run( 1000 );
        if ( $r['errors'] || ! $r['processed'] ) { throw new RuntimeException( 'TV routing queue failure.' ); }
    }
    if ( array_sum( Queue::status() ) ) { throw new RuntimeException( 'TV routing queue did not finish.' ); }
}
$sites = array();
foreach ( get_sites( array( 'number' => 0 ) ) as $site ) { $sites[ NetworkSites::key( $site->path ) ] = (int) $site->blog_id; }
$f = $sites['f'];
$store = Plugin::store();
$tag = substr( wp_generate_uuid4(), 0, 8 );
$scripted = $store->create( 'msc_show', array( 'title' => 'Drama ' . $tag, 'genres' => array( 'Drama', 'Virtual Reality' ) ) );
$episode = $store->create( 'msc_episode', array( 'title' => 'Pilot ' . $tag, 'parent_show' => $scripted['uuid'], 'season_number' => 1, 'episode_number' => 1 ) );
$reality = $store->create( 'msc_show', array( 'title' => 'Contest ' . $tag, 'genres' => array( 'Comedy', 'Reality TV' ) ) );
$untagged = $store->create( 'msc_show', array( 'title' => 'Untagged ' . $tag ) );
routing_drain();
foreach ( array( $scripted, $episode, $untagged ) as $record ) {
    $id = (int) $record['id'];
    $result = Publication::publish( $id, 'global', (int) $store->mapping( $id )['local_version'] );
    routing_check( ! $store->mapping( $id, $f ) && ! in_array( $f, $result['sites'], true ) && in_array( $sites['b'], $result['sites'], true ), 'No draft or global publication on Reality Tea for ' . $record['data']['title'] );
}
$sid = (int) $reality['id'];
$eid = (int) $episode['id'];
$show = Publication::publish( $sid, 'global', (int) $store->mapping( $sid )['local_version'] );
routing_check( in_array( $f, $show['sites'], true ), 'Reality TV is eligible alongside another genre' );
$store->update( $eid, array( 'parent_show' => $reality['uuid'] ), (int) $episode['version'] );
routing_drain();
switch_to_blog( $f );
try {
    $map = $store->mapping( $eid );
    routing_check( ! empty( $map['post_id'] ), 'An episode moved to a reality show becomes eligible' );
    $store->local( $eid, array(), array(), (int) $map['local_version'], 'publish' );
    routing_check( Presentation::record( $eid ) && Presentation::record( $sid ), 'Both posts have public links' );
    $store->local( $sid, array( 'genres' => array( 'Drama' ) ), array(), (int) $store->mapping( $sid )['local_version'] );
    $visible = get_posts( array( 'post_type' => 'msc_episode', 'post__in' => array( (int) $map['post_id'] ), 'suppress_filters' => false, 'msc_public_projection' => true ) );
    routing_check( ! $visible, 'Public queries omit ineligible episodes before the worker runs' );
    routing_drain();
    routing_check( ! Presentation::record( $sid ) && ! Presentation::record( $eid ) && 'msc_excluded' === get_post_status( $map['post_id'] ), 'A genre override withdraws the parent and its episodes' );
    routing_check( ! in_array( $eid, $store->query( 'msc_episode', array(), $f, 500 ), true ) && ! in_array( $sid, $store->query( 'msc_show', array(), 0, 500, 0, true ), true ), 'Site and editor queries exclude withdrawn records' );
    $list = EpisodeAdmin::shared_rows( array( 'valid' => true, 'parent' => $reality['uuid'], 'season' => '' ) );
    routing_check( 0 === $list['total'], 'Shared episode lists omit withdrawn shows' );
    $blocked = false;
    try { Publication::publish( $eid, 'site', (int) $store->mapping( $eid )['local_version'] ); }
    catch ( InvalidArgumentException $e ) { $blocked = true; }
    routing_check( $blocked, 'An excluded episode cannot be republished locally' );
    $store->local( $sid, array(), array( 'genres' ), (int) $store->mapping( $sid )['local_version'] );
    routing_drain();
    routing_check( Presentation::record( $sid ) && Presentation::record( $eid ) && $map['post_id'] === $store->mapping( $eid )['post_id'], 'Restoring eligibility preserves the original post and publication state' );
} finally { restore_current_blog(); }
$store->update( $sid, array( 'genres' => array( 'Documentary' ) ), (int) $reality['version'] );
routing_drain();
routing_check( 'msc_excluded' === get_blog_post( $f, $map['post_id'] )->post_status && Presentation::record( $sid ) && Presentation::record( $eid ), 'Global reclassification withdraws content only on Reality Tea' );
WP_CLI::success( 'Reality Tea show and episode delivery checks passed.' );
