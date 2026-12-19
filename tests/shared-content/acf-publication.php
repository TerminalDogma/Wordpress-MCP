<?php
use MSC\{Acf,Plugin,Queue,Schema,NetworkSites,Publication};
if ( ! defined( 'WP_CLI' ) || 'local' !== wp_get_environment_type() || ! function_exists( 'acf_form' ) ) { throw new RuntimeException( 'Disposable local ACF network required.' ); }
function pub_check( $ok, string $message ): void { if ( ! $ok ) { throw new RuntimeException( 'FAIL: ' . $message ); } ++$GLOBALS['pub_checks']; WP_CLI::log( 'PASS: ' . $message ); }
function pub_at( int $site, callable $fn ) { switch_to_blog( $site ); try { Plugin::register_posts(); return $fn(); } finally { restore_current_blog(); } }
function pub_form( array $r, string $scope, string $publication, array $fields = array(), array $overrides = array() ): array { return array( 'post_id' => $r['mapping']['post_id'], 'nonce' => wp_create_nonce( 'msc_acf_' . $r['mapping']['post_id'] ), 'scope' => $scope, 'publication' => $publication, 'version' => $r['version'], 'local_version' => $r['mapping']['local_version'], 'acf' => $fields, 'override' => $overrides ); }
function pub_reject( callable $fn, string $message ): void { try { $fn(); } catch ( Throwable $e ) { pub_check( true, $message ); return; } throw new RuntimeException( 'FAIL: expected publication rejection: ' . $message ); }
$GLOBALS['pub_checks'] = 0; wp_set_current_user( 1 ); $sites = array(); $saved = array();
foreach ( get_sites( array( 'number' => 0 ) ) as $site ) { $key = NetworkSites::key( $site->path ); if ( ! $key ) { continue; } $id = (int) $site->blog_id; $sites[ $key ] = $id; $saved[ $id ] = array( 'types' => get_blog_option( $id, 'msc_types', array() ), 'policy' => MSC\GamePolicy::mode( $id ), 'children' => get_blog_option( $id, 'msc_episodes_as_children', false ) ); }
$store = Plugin::store();
try {
    require __DIR__ . '/network-profiles.php'; Acf::register();
    pub_at( $sites['a'], static function () use ( $store, $sites ) {
        $make = static function () use ( $store, $sites ) { $r = $store->create( 'msc_movie', array( 'title' => 'ACF publication ' . wp_generate_uuid4(), 'runtime' => 90, 'release_date' => '2099-06-01' ) ); foreach ( array( 'a', 'b' ) as $key ) { Plugin::materializer()->sync( (int) $r['id'], $sites[ $key ] ); } return $store->resolved( $r['id'] ); };
        // Simulate a previously saved series link whose host is no longer resolvable.
        $offline = 'https://series.invalid/show/';
        $fixture = static function ( $schemas ) {
            $schemas['msc_show']['fields']['official_website']['format'] = 'movie_editorial_link';
            return $schemas;
        };
        add_filter( 'site_option_msc_schemas', $fixture );
        try { $show = $store->create( 'msc_show', array( 'title' => 'Offline series ' . wp_generate_uuid4(), 'official_website' => $offline ) ); }
        finally { remove_filter( 'site_option_msc_schemas', $fixture ); }
        Plugin::materializer()->sync( (int) $show['id'], $sites['a'] );
        $updated = $store->update( $show['id'], array( 'official_website' => $offline, 'runtime' => 44 ), (int) $show['version'] );
        pub_check( 44 === $updated['data']['runtime'] && $offline === $updated['data']['official_website'], 'Saving a show preserves an unchanged offline website' );
        $fields = array( Acf::key( 'msc_show', 'official_website' ) => $offline, Acf::key( 'msc_show', 'runtime' ) => 45 );
        $updated = Acf::save( pub_form( $store->resolved( $show['id'] ), 'global', '', $fields ) );
        pub_check( 45 === $updated['data']['runtime'] && $offline === $updated['data']['official_website'], 'ACF preserves an unchanged offline website' );
        pub_reject( static fn() => $store->update( $show['id'], array( 'official_website' => 'invalid' ), (int) $updated['version'] ), 'Changing the series website still requires a valid URL' );
        $local = $make();
        $local_post = (int) $local['mapping']['post_id'];
        $form = pub_form( $local, 'local', '', array( Acf::key( 'msc_movie', 'runtime' ) => 222 ), array( 'runtime' => 1 ) );
        $reject_local = static function ( array $data, array $post ) use ( $local_post ): array {
            if ( $local_post === (int) ( $post['ID'] ?? 0 ) ) { throw new RuntimeException( 'Injected local projection failure.' ); }
            return $data;
        };
        $pending = Queue::status();
        add_filter( 'wp_insert_post_data', $reject_local, 99, 2 );
        try { pub_reject( static fn() => Acf::save( $form ), 'A native projection failure rejects an ordinary local save.' ); }
        finally { remove_filter( 'wp_insert_post_data', $reject_local, 99 ); }
        pub_check( $local === $store->resolved( $local['id'] ) && '90' === get_post_meta( $local_post, 'msc_runtime', true ) && $pending === Queue::status(),
            'A rejected local save preserves the original override, version, native fields, and queue state.' );
        pub_check( 222 === Acf::save( $form )['data']['runtime'], 'The same form can be retried after a rejected local save.' );
        $r = $make(); $form = pub_form( $r, 'global', 'site', array( Acf::key( 'msc_movie', 'runtime' ) => 101 ) ); $result = Acf::save( $form );
        pub_check( array( $sites['a'] ) === $result['publication']['sites'] && 101 === $store->get( $r['id'] )['data']['runtime'], 'ACF saves global fields and publishes only the current site' );
        pub_check( 'publish' === $store->mapping( (int) $r['id'], $sites['a'] )['status'] && 'draft' === $store->mapping( (int) $r['id'], $sites['b'] )['status'], 'Local publication leaves other sites as drafts' );
        $r = $make(); pub_at( $sites['b'], static function () use ( $r, $store ) { $m = $store->mapping( (int) $r['id'] ); $store->local( $r['id'], array( 'runtime' => 222 ), array(), (int) $m['local_version'] ); } );
        $result = Acf::save( pub_form( $store->resolved( $r['id'] ), 'global', 'global', array( Acf::key( 'msc_movie', 'runtime' ) => 102 ) ) );
        pub_check( array( $sites['a'], $sites['b'] ) === $result['publication']['sites'], 'Global publication targets enabled Movie sites only' );
        pub_check( 'publish' === $store->mapping( (int) $r['id'], $sites['b'] )['status'] && 222 === $store->resolved( $r['id'], $sites['b'] )['data']['runtime'], 'Global publication preserves the destination’s field overrides' );
        $r = $make(); pub_at( $sites['b'], static function () use ( $r, $store ) { $m = $store->mapping( (int) $r['id'] ); $store->local( $r['id'], array(), array(), (int) $m['local_version'], 'removed' ); } );
        $result = Acf::save( pub_form( $store->resolved( $r['id'] ), 'global', 'global' ) ); pub_check( array( $sites['a'] ) === $result['publication']['sites'] && $store->mapping( (int) $r['id'], $sites['b'] )['suppressed'], 'Global publication retains explicit local removals' );
        $r = $store->create( 'msc_movie', array( 'title' => 'Missing projection ' . wp_generate_uuid4() ) ); Plugin::materializer()->sync( (int) $r['id'], $sites['a'] );
        Acf::save( pub_form( $store->resolved( $r['id'] ), 'global', 'global' ) ); pub_check( 'publish' === $store->mapping( (int) $r['id'], $sites['b'] )['status'], 'Global publication creates and publishes a missing eligible projection' );
        $r = $make(); $form = pub_form( $r, 'global', 'global', array( Acf::key( 'msc_movie', 'runtime' ) => 999 ) );
        $m = $store->mapping( (int) $r['id'] ); $store->local( $r['id'], array(), array(), (int) $m['local_version'], 'draft' ); $before = $store->get( $r['id'] );
        pub_reject( static fn() => Acf::save( $form ), 'A stale local publication token rejects a global publish' );
        pub_check( $before === $store->get( $r['id'] ) && 'draft' === $store->mapping( (int) $r['id'], $sites['b'] )['status'], 'Rejected publication rolls back global field changes and other-site status changes' );
        $r = $make(); $before = $store->get( $r['id'] ); $fail = static function ( $data ) use ( $sites ) { if ( get_current_blog_id() === $sites['b'] && 'msc_movie' === $data['post_type'] && 'publish' === $data['post_status'] ) { throw new RuntimeException( 'Injected publication failure.' ); } return $data; };
        $transitions = array(); $saved_posts = array();
        $observe = static function ( string $status, string $before, WP_Post $post ) use ( &$transitions, $store, $r, $sites ): void {
            if ( 'publish' === $status && 'publish' !== $before && $post->ID === msc_local_post_id( $r['id'] ) ) {
                $transitions[ get_current_blog_id() ][] = $store->mapping( (int) $r['id'], $sites['b'] )['status'];
            }
        };
        $observe_save = static function ( int $id, WP_Post $post ) use ( &$saved_posts, $r ): void {
            if ( 'publish' === $post->post_status && $id === msc_local_post_id( $r['id'] ) ) { $saved_posts[] = get_current_blog_id(); }
        };
        add_action( 'transition_post_status', $observe, 10, 3 );
        add_action( 'save_post_msc_movie', $observe_save, 10, 2 );
        try {
            add_filter( 'wp_insert_post_data', $fail, 99 );
            try { pub_reject( static fn() => Acf::save( pub_form( $r, 'global', 'global', array( Acf::key( 'msc_movie', 'runtime' ) => 555 ) ) ), 'A destination failure rejects the combined save/publish action' ); }
            finally { remove_filter( 'wp_insert_post_data', $fail, 99 ); }
            pub_check( ! $transitions && ! $saved_posts, 'A rolled-back global publish emits no publication or published-save callbacks.' );
            pub_check( $before === $store->get( $r['id'] ) && 'draft' === get_post_status( (int) $r['mapping']['post_id'] )
                && 'draft' === $store->mapping( (int) $r['id'], $sites['b'] )['status'], 'The rejected publication leaves both drafts and the source fields intact.' );
            Acf::save( pub_form( $r, 'global', 'global' ) );
            pub_check( array( $sites['a'] => array( 'publish' ), $sites['b'] => array( 'publish' ) ) === $transitions
                && array( $sites['a'], $sites['b'] ) === $saved_posts, 'A successful retry emits each site’s hooks once after both publications are visible.' );
        } finally {
            remove_action( 'transition_post_status', $observe, 10 );
            remove_action( 'save_post_msc_movie', $observe_save, 10 );
        }
        $r = $make();
        $post_id = (int) $r['mapping']['post_id'];
        $events = array( 'late' => 0, 'all' => 0, 'materialized' => 0, 'draft' => 0 );
        $draft_save = static function ( int $id, WP_Post $post ) use ( $post_id, $sites, &$events ): void {
            if ( $post_id === $id && 'draft' === $post->post_status && $sites['a'] === get_current_blog_id() ) {
                ++$events['draft'];
            }
        };
        $late = static function ( int $id ) use ( $post_id, $sites, &$events ): void {
            if ( $post_id === $id && $sites['a'] === get_current_blog_id() ) { ++$events['late']; }
        };
        $all = static function ( string $hook, $id = null ) use ( $post_id, $sites, &$events ): void {
            if ( 'publish_msc_movie' === $hook && $post_id === $id && $sites['a'] === get_current_blog_id() ) { ++$events['all']; }
        };
        $materialized = static function ( string $uuid ) use ( $r, &$events ): void {
            if ( $r['uuid'] === $uuid ) { ++$events['materialized']; }
        };
        $fail_local = static function ( array $data, array $post ) use ( $post_id, $sites, $late ): array {
            if ( 'msc_movie' !== $data['post_type'] || 'publish' !== $data['post_status'] ) { return $data; }
            if ( $sites['a'] === get_current_blog_id() && $post_id === (int) $post['ID'] ) { add_action( 'publish_msc_movie', $late ); }
            if ( $sites['b'] === get_current_blog_id() ) {
                pub_at( $sites['a'], static fn() => get_post_status( $post_id ) );
                throw new RuntimeException( 'Injected local-override publication failure.' );
            }
            return $data;
        };
        add_action( 'all', $all );
        add_action( 'msc_materialized', $materialized );
        add_action( 'save_post_msc_movie', $draft_save, 10, 2 );
        try {
            add_filter( 'wp_insert_post_data', $fail_local, 99, 2 );
            try {
                $field = Acf::key( 'msc_movie', 'runtime' );
                pub_reject( static fn() => Acf::save( pub_form( $r, 'local', 'global', array( $field => 555 ), array( 'runtime' => 1 ) ) ), 'A destination failure rolls back a combined local override and global publish.' );
            } finally { remove_filter( 'wp_insert_post_data', $fail_local, 99 ); }
            pub_check( ! array_filter( $events ) && has_action( 'publish_msc_movie', $late ), 'Rollback suppresses draft-save, late, all, and materialized callbacks and preserves hook registrations.' );
            pub_check( 'draft' === get_post_status( $post_id ) && ! $store->overrides( (int) $r['id'] ), 'Rollback clears native caches and restores the original local overrides.' );
            $saved = Acf::save( pub_form( $r, 'local', '', array( $field => 222 ), array( 'runtime' => 1 ) ) );
            pub_check( 222 === $saved['data']['runtime'] && 222 === $store->resolved( $r['id'] )['data']['runtime'], 'A retry reads the committed override for the reused version.' );
            pub_check( 1 === $events['draft'], 'A successful draft save delivers its notification.' );
            Acf::save( pub_form( $saved, 'local', 'global' ) );
            pub_check( 1 === $events['late'] && 1 === $events['all'] && $events['materialized'] > 0, 'The successful retry delivers all observers after commit.' );
        } finally {
            remove_action( 'publish_msc_movie', $late );
            remove_action( 'all', $all );
            remove_action( 'msc_materialized', $materialized );
            remove_action( 'save_post_msc_movie', $draft_save, 10 );
        }
        $r = $make(); $before = $store->get( $r['id'] ); $form = pub_form( $r, 'global', 'global' ); $form['nonce'] = 'invalid'; pub_reject( static fn() => Acf::save( $form ), 'Publication requires the ACF action nonce' ); pub_check( $before === $store->get( $r['id'] ), 'Invalid nonce preserves shared content' );
        $r = $make(); $inactive = $store->update( $r['id'], array(), (int) $r['version'], 'archived' ); pub_reject( static fn() => Acf::save( pub_form( $store->resolved( $inactive['id'] ), 'global', 'site' ) ), 'Archived records cannot be published from ACF' );
        $r = $make(); $editor = get_user_by( 'login', 'msc-acf-publisher-editor' ); $uid = $editor ? $editor->ID : wp_insert_user( array( 'user_login' => 'msc-acf-publisher-editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) ); add_user_to_blog( get_current_blog_id(), (int) $uid, 'editor' ); wp_set_current_user( (int) $uid );
        $form = pub_form( $r, 'local', 'global', array( Acf::key( 'msc_movie', 'runtime' ) => 333 ), array( 'runtime' => 1 ) ); pub_reject( static fn() => Acf::save( $form ), 'Local editors cannot forge global publication' );
        pub_check( ! Publication::global_allowed() && ! $store->overrides( (int) $r['id'] ), 'Denied global publication does not save local field changes' );
        $form['publication'] = 'site'; Acf::save( $form ); pub_check( 'publish' === $store->mapping( (int) $r['id'] )['status'] && 333 === $store->resolved( $r['id'] )['data']['runtime'] && 90 === $store->get( $r['id'] )['data']['runtime'], 'A local editor can save an override and publish on this site' );
        wp_set_current_user( 1 );
    } );
    pub_at( $sites['c'], static function () use ( $store, $sites ) {
        $r = $store->create( 'msc_game', array( 'title' => 'PC publication ' . wp_generate_uuid4(), 'platforms' => array( 'PC (Microsoft Windows)' ), 'platform_ids' => array( 6 ) ) ); Plugin::materializer()->sync( (int) $r['id'], $sites['c'] );
        $result = Acf::save( pub_form( $store->resolved( $r['id'] ), 'global', 'global' ) ); pub_check( array( $sites['c'] ) === $result['publication']['sites'] && ! $store->mapping( (int) $r['id'], $sites['d'] ), 'Global game publication excludes a PC-only title from Site D' );
        $r = $store->create( 'msc_game', array( 'title' => 'Sony publication ' . wp_generate_uuid4(), 'platforms' => array( 'PlayStation 5' ), 'platform_ids' => array( 167 ) ) ); Plugin::materializer()->sync( (int) $r['id'], $sites['c'] );
        $result = Acf::save( pub_form( $store->resolved( $r['id'] ), 'global', 'global' ) ); pub_check( array( $sites['c'], $sites['d'] ) === $result['publication']['sites'] && 'publish' === $store->mapping( (int) $r['id'], $sites['d'] )['status'], 'A Sony game publishes on both eligible game sites' );
    } );
} finally { wp_set_current_user( 1 ); NetworkSites::apply( $saved ); for ( $i = 0; $i < 200 && Queue::status()['pending']; ++$i ) { $r = Queue::run( 1000 ); if ( $r['errors'] || ! $r['processed'] ) { throw new RuntimeException( 'Publication fixture cleanup queue failed.' ); } } }
WP_CLI::success( $GLOBALS['pub_checks'] . ' ACF local/global publication, permission, policy and rollback checks passed.' );
