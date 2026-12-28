<?php
namespace MSC;

/** Presentation identities and an editable network content-type matrix. */
final class NetworkSites {
    /** Preserve routing parameters that browsers replace on a native GET form submission. */
    public static function form_route_inputs( string $url, array $filters = array() ): string {
        parse_str( wp_parse_url( $url, PHP_URL_QUERY ) ?: '', $route );
        $html = '';
        foreach ( array_diff_key( $route, array_fill_keys( $filters, true ) ) as $name => $value ) {
            if ( is_string( $value ) ) {
                $html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
            }
        }
        return $html;
    }
    public static function profiles(): array {
        $profiles = array(
            'a' => array( 'name' => 'ComingSoon.net', 'label' => 'ComingSoon', 'source' => 'https://www.comingsoon.net/', 'color' => '#187DAF', 'ink' => '#ffffff', 'header' => '#122E39', 'highlight' => '#DFE000', 'font' => 'Archivo', 'body_font' => 'Open Sans', 'tagline' => 'Movie, TV and streaming news', 'types' => array( 'msc_movie', 'msc_show', 'msc_episode', 'msc_person', 'msc_franchise', Timelines::TYPE ), 'policy' => 'all', 'sections' => array( 'Top Stories', 'Must Read', 'Breaking News' ), 'nav' => array( 'Streaming', 'Movies', 'TV', 'Games', 'Trailers' ) ),
            'b' => array( 'name' => 'SuperHeroHype', 'label' => 'SuperHeroHype', 'source' => 'https://www.superherohype.com/', 'color' => '#C30912', 'ink' => '#ffffff', 'header' => '#87060C', 'highlight' => '#F6C223', 'font' => 'Roboto', 'body_font' => 'Rubik', 'tagline' => 'Superhero movie and TV news', 'types' => array( 'msc_movie', 'msc_show', 'msc_episode', 'msc_person', 'msc_franchise', Timelines::TYPE, 'msc_comic', 'msc_comic_issue', 'msc_comic_arc' ), 'policy' => 'all', 'sections' => array( 'Top Stories', 'Breaking News', 'Latest News' ), 'nav' => array( 'Movies', 'TV', 'Comics', 'News', 'Geek Culture', 'Features' ) ),
            'c' => array( 'name' => 'GameRevolution', 'label' => 'GameRevolution', 'source' => 'https://www.gamerevolution.com/', 'color' => '#DF1362', 'ink' => '#ffffff', 'header' => '#ffffff', 'highlight' => '#DF1362', 'font' => 'Play', 'body_font' => 'Rubik', 'tagline' => 'Video game news, reviews and guides', 'types' => array( 'msc_game' ), 'policy' => 'all', 'sections' => array( 'Featured Reviews', 'Gaming Culture', 'Gaming News' ), 'nav' => array( 'Home', 'News', 'Reviews', 'Guides', 'Games', 'Videos', 'Best Products' ) ),
            'd' => array( 'name' => 'PlayStation LifeStyle', 'label' => 'PlayStation LifeStyle', 'source' => 'https://www.playstationlifestyle.net/', 'color' => '#0072BB', 'ink' => '#ffffff', 'header' => '#030C1B', 'highlight' => '#2BA1CB', 'font' => 'Inter', 'body_font' => 'Inter', 'tagline' => 'PlayStation news, reviews and features', 'types' => array( 'msc_game' ), 'policy' => 'sony_all', 'sections' => array( 'Featured Stories', 'More Stories', 'Trending' ), 'nav' => array( 'News', 'PS5', 'PS4', 'PSVR', 'Features', 'Reviews' ) ),
            'e' => array( 'name' => 'DogTime', 'label' => 'DogTime', 'source' => 'https://dogtime.com/', 'color' => '#a61c20', 'ink' => '#ffffff', 'header' => '#f5f6f7', 'highlight' => '#bc549b', 'font' => 'Baloo', 'body_font' => 'Quicksand', 'tagline' => 'Dog breeds, news and health guides', 'types' => array( DogBreeds::TYPE ), 'policy' => 'all', 'sections' => array( 'Dog News', 'Health Guides' ), 'nav' => array( 'Dog Breeds', 'Dog News', 'Health Guides' ) ),
            'f' => array( 'name' => 'Reality Tea', 'label' => 'Reality Tea', 'source' => 'https://www.realitytea.com/', 'color' => '#a82c75', 'ink' => '#ffffff', 'header' => '#ffffff', 'highlight' => '#a82c75', 'font' => 'Unna', 'body_font' => 'Rubik', 'tagline' => 'Reality television news and recaps', 'types' => array( 'msc_show', 'msc_episode', 'msc_person' ), 'policy' => 'all', 'sections' => array( 'Top Stories', 'Latest News', 'Features' ), 'nav' => array( 'News', 'Features', 'Recaps', 'Shows' ) ),
        );
        foreach ( $profiles as $key => &$profile ) { if ( 'f' !== $key ) { $profile['types'] = array_merge( $profile['types'], EntityCatalog::types_for( $profile['types'] ) ); } } unset( $profile ); return $profiles + Publications::profiles();
    }
    public static function key( string $path ): string {
        $slug = trim( $path, '/' );
        if ( preg_match( '/^site-([a-f])$/D', $slug, $match ) ) { return $match[1]; }
        if ( Publications::has( $slug ) ) { return $slug; }
        return array_search( $slug, Publications::ORIGINAL, true ) ?: '';
    }
    public static function identity(): array { $key = get_option( 'msc_site_identity', 'a' ); return self::profiles()[ $key ] ?? self::profiles()['a']; }
    public static function reality_filter( string $type, ?int $site = null ): bool {
        return in_array( $type, array( 'msc_show', 'msc_episode' ), true )
            && 'f' === get_blog_option( $site ?? get_current_blog_id(), 'msc_site_identity', '' );
    }

    /** Delivery uses effective metadata, even before a parent has a native post. */
    public static function accepts( array $record, ?int $site = null ): bool {
        if ( ! self::reality_filter( $record['type'], $site ) ) { return GamePolicy::accepts( $record, $site ); }
        if ( 'msc_episode' === $record['type'] ) {
            $parent = $record['data']['parent_show'] ?? '';
            $record = $parent ? Plugin::store()->resolved( $parent, $site ) : null;
            if ( ! $record || 'msc_show' !== $record['type'] || 'active' !== $record['state'] || ! empty( $record['mapping']['suppressed'] ) || ! Schema::enabled( 'msc_show', $site ) ) { return false; }
        }
        foreach ( (array) ( $record['data']['genres'] ?? array() ) as $genre ) {
            if ( is_string( $genre ) && 'reality-tv' === sanitize_title( $genre ) ) { return true; }
        }
        return false;
    }

    public static function show_in_catalog( array $record ): bool {
        if ( ! self::reality_filter( $record['type'] ) ) { return true; }
        if ( 'msc_episode' === $record['type'] && ! Presentation::record( $record['data']['parent_show'] ?? '' ) ) { return false; }
        return self::accepts( $record );
    }

    /** Restrict shared editor lists to shows and episodes delivered to this site, including drafts. */
    public static function tv_list_condition( string $type ): string {
        if ( ! self::reality_filter( $type ) ) { return ''; }
        global $wpdb;
        $maps = Database::table( 'maps' );
        return $wpdb->prepare( " AND EXISTS (SELECT 1 FROM $maps tv_map JOIN $wpdb->posts tv_post ON tv_post.ID=tv_map.post_id
            WHERE tv_map.site_id=%d AND tv_map.record_id=r.id AND tv_map.suppressed=0 AND tv_post.post_status NOT IN ('msc_excluded','trash','auto-draft'))", get_current_blog_id() );
    }

    public static function setup(): void {
        if ( ! current_user_can( 'manage_network_options' ) ) { throw new \RuntimeException( 'Network administrator permission required.' ); }
        \WP_Theme::network_enable_theme( 'msc-screening-room' );
        foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0 ) ) as $site ) {
            $key = self::key( $site->path ); if ( ! $key || Publications::has( $key ) ) { continue; }
            if ( 'e' === $key ) { self::setup_dogtime( (int) $site->blog_id ); continue; }
            if ( 'f' === $key ) { self::setup_realitytea( (int) $site->blog_id ); continue; }
            $profile = self::profiles()[ $key ]; $id = (int) $site->blog_id;
            if ( (int) get_blog_option( $id, 'msc_network_profile_version', 0 ) < 200 ) {
                Schema::participate( $id, array_values( array_intersect( $profile['types'], array_keys( Schema::all() ) ) ) );
                update_blog_option( $id, 'msc_game_platform_policy', $profile['policy'] ); update_blog_option( $id, 'msc_episodes_as_children', true );
                update_blog_option( $id, 'msc_site_identity', $key ); update_blog_option( $id, 'blogname', $profile['name'] ); update_blog_option( $id, 'blogdescription', $profile['tagline'] );
                update_blog_option( $id, 'show_on_front', 'posts' ); update_blog_option( $id, 'timezone_string', 'America/New_York' ); update_blog_option( $id, 'msc_network_profile_version', 200 );
                switch_to_blog( $id ); try { switch_theme( 'msc-screening-room' ); } finally { restore_current_blog(); }
            }
            switch_to_blog( $id ); try { self::upgrade_current_site(); CatalogIndex::upgrade(); self::calendar_page(); UpcomingReleases::hub(); ReleasePages::upgrade(); update_option( 'msc_flush_rewrite', 1 ); } finally { restore_current_blog(); }
        }
        EntityCatalog::enroll(); Comics::enroll(); Franchises::enroll(); Timelines::enroll(); StreamingServices::seed();
    }

    /** Enable People on established SuperHeroHype sites once, preserving other choices. */
    public static function upgrade_current_site(): void {
        if ( 'b' !== get_option( 'msc_site_identity' ) || (int) get_option( 'msc_network_profile_version' ) >= 201 ) { return; }

        Database::lock( 'superherohype-people-' . get_current_blog_id(), static function () {
            wp_cache_delete( 'alloptions', 'options' );
            wp_cache_delete( 'msc_network_profile_version', 'options' );
            if ( (int) get_option( 'msc_network_profile_version' ) >= 201 ) { return; }
            $types = (array) get_option( 'msc_types', array() );
            if ( isset( Schema::all()['msc_person'] ) && ! in_array( 'msc_person', $types, true ) ) {
                $types[] = 'msc_person';
                update_option( 'msc_types', $types );
                update_option( 'msc_flush_rewrite', 1 );
            }
            if ( in_array( 'msc_person', $types, true ) ) { Queue::seed( get_current_blog_id(), 'msc_person' ); }
            update_option( 'msc_network_profile_version', 201 );
        } );
    }

    public static function setup_realitytea( int $site_id ): void {
        $site = get_site( $site_id );
        if ( ! current_user_can( 'manage_network_options' ) || ! $site || (int) $site->network_id !== get_current_network_id() || 'f' !== self::key( $site->path ) ) {
            throw new \RuntimeException( 'Network administrator permission and Site F are required.' );
        }
        $version = (int) get_blog_option( $site_id, 'msc_network_profile_version', 0 );
        if ( 'f' === get_blog_option( $site_id, 'msc_site_identity' ) && $version >= 200 ) {
            if ( $version < 201 ) {
                $types = get_blog_option( $site_id, 'msc_types', array() );
                if ( ! in_array( 'msc_episode', $types, true ) ) {
                    Schema::participate( $site_id, array_merge( $types, array( 'msc_episode' ) ) );
                }
                update_blog_option( $site_id, 'msc_episodes_as_children', true );
                update_blog_option( $site_id, 'msc_network_profile_version', 201 );
            }
            return;
        }

        $profile = self::profiles()['f'];
        \WP_Theme::network_enable_theme( 'msc-screening-room' );
        Schema::participate( $site_id, $profile['types'] );
        switch_to_blog( $site_id );
        try {
            update_option( 'msc_site_identity', 'f' );
            update_option( 'blogname', $profile['name'] );
            update_option( 'blogdescription', $profile['tagline'] );
            update_option( 'show_on_front', 'posts' );
            update_option( 'timezone_string', 'America/New_York' );
            update_option( 'permalink_structure', '/%postname%/' );
            update_option( 'msc_reviews_enabled', 0 );
            update_option( 'msc_episodes_as_children', true );
            update_option( 'msc_entity_catalog_version', 1 );
            update_option( 'msc_franchises_profile_version', 1 );
            update_option( 'msc_timeline_profile_version', 1 );
            switch_theme( 'msc-screening-room' );
            self::calendar_page();
            UpcomingReleases::hub();
            update_option( 'msc_flush_rewrite', 1 );
            update_option( 'msc_network_profile_version', 201 );
        } finally {
            restore_current_blog();
        }
    }
    public static function setup_dogtime( int $site_id ): void {
        $site = get_site( $site_id );
        if ( ! current_user_can( 'manage_network_options' ) || ! $site || (int) $site->network_id !== get_current_network_id() || 'e' !== self::key( $site->path ) ) {
            throw new \RuntimeException( 'Network administrator permission and Site E are required.' );
        }
        if ( (int) get_blog_option( $site_id, 'msc_network_profile_version', 0 ) >= 200 && 'e' === get_blog_option( $site_id, 'msc_site_identity' ) ) { return; }

        \WP_Theme::network_enable_theme( 'msc-screening-room' );
        Schema::participate( $site_id, array( DogBreeds::TYPE ) );
        switch_to_blog( $site_id );
        try {
            update_option( 'msc_site_identity', 'e' );
            update_option( 'blogname', 'DogTime' );
            update_option( 'blogdescription', self::profiles()['e']['tagline'] );
            update_option( 'show_on_front', 'posts' );
            update_option( 'timezone_string', 'America/New_York' );
            update_option( 'permalink_structure', '/%postname%/' );
            update_option( 'msc_reviews_enabled', 0 );
            switch_theme( 'msc-screening-room' );
            update_option( 'msc_network_profile_version', 200 );
        } finally {
            restore_current_blog();
        }
    }
    public static function calendar_page(): int {
        $saved = (int) get_option( 'msc_calendar_page', 0 ); $post = $saved ? get_post( $saved ) : null; if ( $post && 'trash' !== $post->post_status && 'page' === $post->post_type ) { return $saved; }
        $existing = get_page_by_path( 'release-calendar' );
        if ( $existing && str_contains( $existing->post_content, '[msc_release_calendar]' ) && 'trash' !== $existing->post_status ) { update_option( 'msc_calendar_page', $existing->ID ); return (int) $existing->ID; }
        $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Release Calendar', 'post_name' => 'release-calendar', 'post_content' => '[msc_release_calendar]', 'meta_input' => array( '_msc_release_calendar' => '1' ) ), true );
        if ( is_wp_error( $id ) ) { throw new \RuntimeException( 'Could not create the release calendar page.' ); } update_option( 'msc_calendar_page', (int) $id ); return (int) $id;
    }
    public static function calendar_url(): string { $id = (int) get_option( 'msc_calendar_page', 0 ); return $id ? (string) get_permalink( $id ) : home_url( '/release-calendar/' ); }
    public static function boot(): void {
        add_action( 'network_admin_menu', static function () { add_submenu_page( 'msc-network', 'Sites and Content Types', 'Sites and Content Types', 'manage_network_options', 'msc-sites', array( self::class, 'page' ) ); }, 20 );
        add_action( 'admin_menu', static function () { if ( current_user_can( 'manage_network_options' ) ) { add_submenu_page( 'msc', 'Site Content Types', 'Site Content Types', 'manage_network_options', 'msc-site-types', static function () { echo '<div class="wrap"><h1>Site Content Types</h1><p>Manage every site from the network matrix.</p><a class="button button-primary" href="' . esc_url( network_admin_url( 'admin.php?page=msc-sites#msc-site-' . get_current_blog_id() ) ) . '">Open sites and content types</a></div>'; } ); } }, 20 );
        add_action( 'admin_post_msc_site_types', array( self::class, 'save' ) );
    }
    public static function page(): void {
        if ( ! current_user_can( 'manage_network_options' ) ) { wp_die( 'Network administrator permission required.' ); }
        echo '<div class="wrap msc-sites"><h1>Sites and Content Types</h1><p>Choose each site’s catalog types and Video Game platform policy. Turning a type off hides its local catalog; shared records and local overrides remain available when it is enabled again.</p>';
        if ( isset( $_GET['saved'] ) ) { echo '<div class="notice notice-success inline"><p>Site settings saved. Local projections are updating through the queue.</p></div>'; }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="msc_site_types">'; wp_nonce_field( 'msc_site_types' );
        echo '<div class="msc-site-matrix-wrap" role="region" aria-label="Site content type settings" tabindex="0"><table class="widefat striped msc-site-matrix"><thead><tr><th>Site</th>'; foreach ( Schema::all() as $type => $schema ) { echo '<th>' . esc_html( $schema['label'] ) . '</th>'; } echo '<th>Reviews</th><th>Game platforms</th><th>Episode navigation</th></tr></thead><tbody>';
        foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 100, 'offset' => isset( $_GET['sites_offset'] ) && is_scalar( $_GET['sites_offset'] ) ? absint( $_GET['sites_offset'] ) : 0 ) ) as $site ) {
            $id = (int) $site->blog_id;
            $name = get_blog_option( $id, 'blogname' );
            $label = $name . ' (' . $site->path . ')';
            $enabled = get_blog_option( $id, 'msc_types', array() );
            echo '<tr id="msc-site-' . $id . '" data-site="' . $id . '"><th scope="row"><a href="' . esc_url( get_admin_url( $id ) ) . '">' . esc_html( $name ) . '</a><span class="msc-site-address">' . esc_html( $site->path ) . '</span><input type="hidden" name="sites[' . $id . '][present]" value="1"></th>';
            foreach ( Schema::all() as $type => $schema ) { echo '<td><label><input type="checkbox" name="sites[' . $id . '][types][]" value="' . esc_attr( $type ) . '" aria-label="' . esc_attr( $schema['label'] . ' on ' . $label ) . '"' . checked( in_array( $type, $enabled, true ), true, false ) . '><span class="screen-reader-text">' . esc_html( $schema['label'] ) . '</span></label></td>'; }
            echo '<td><label><input type="checkbox" name="sites[' . $id . '][reviews]" value="1" aria-label="Reviews on ' . esc_attr( $label ) . '"' . checked( Reviews::enabled( $id ), true, false ) . '> Reviews</label></td>';
            echo '<td><select name="sites[' . $id . '][policy]" aria-label="Game platform policy for ' . esc_attr( $label ) . '">'; foreach ( array( 'all' => 'All platforms', 'sony_all' => 'Sony consoles + handhelds', 'sony_home' => 'Sony home consoles only' ) as $key => $name ) { echo '<option value="' . $key . '"' . selected( GamePolicy::mode( $id ), $key, false ) . '>' . esc_html( $name ) . '</option>'; } echo '</select></td><td><label><input type="checkbox" name="sites[' . $id . '][children]" value="1"' . checked( (bool) get_blog_option( $id, 'msc_episodes_as_children', false ), true, false ) . '> Under TV Shows</label></td></tr>';
        }
        echo '</tbody></table></div>'; submit_button( 'Save site content types' ); echo '</form><p>Episodes can be enabled as TV Show child content independently of the top-level catalog menu. The Sony policy applies to game membership, console/platform pages, public platform labels, release dates and calendars.</p></div>';
    }
    public static function apply( array $sites ): void {
        if ( ! current_user_can( 'manage_network_options' ) ) { throw new \RuntimeException( 'Network administrator permission required.' ); } $valid = array();
        foreach ( $sites as $id => $row ) {
            if ( ! is_array( $row ) ) { throw new \InvalidArgumentException( 'Invalid site settings. No settings were applied.' ); }
            $site = get_site( (int) $id ); $types = $row['types'] ?? array(); $policy = $row['policy'] ?? 'all';
            if ( ! $site || (int) $site->network_id !== get_current_network_id() || ! is_array( $types ) || ! array_is_list( $types ) || array_filter( $types, static fn( $t ) => ! is_string( $t ) ) || array_diff( $types, array_keys( Schema::all() ) ) || ! in_array( $policy, array( 'all', 'sony_all', 'sony_home' ), true ) ) { throw new \InvalidArgumentException( 'Invalid site settings. No settings were applied.' ); }
            $valid[ (int) $id ] = array( 'types' => array_values( array_unique( $types ) ), 'policy' => $policy, 'children' => ! empty( $row['children'] ), 'reviews' => isset( $row['present'] ) ? ! empty( $row['reviews'] ) : Reviews::enabled( (int) $id ) );
        }
        foreach ( $valid as $id => $row ) {
            $old_types = get_blog_option( $id, 'msc_types', array() );
            $policy_changed = GamePolicy::mode( $id ) !== $row['policy'];
            if ( Reviews::enabled( $id ) !== $row['reviews'] ) {
                update_blog_option( $id, 'msc_reviews_enabled', (int) $row['reviews'] );
                update_blog_option( $id, 'msc_flush_rewrite', 1 );
            }
            if ( $policy_changed ) { update_blog_option( $id, 'msc_game_platform_policy', $row['policy'] ); }
            if ( (bool) get_blog_option( $id, 'msc_episodes_as_children', false ) !== $row['children'] ) {
                update_blog_option( $id, 'msc_episodes_as_children', $row['children'] );
            }
            if ( $old_types !== $row['types'] ) {
                Schema::participate( $id, $row['types'] );
            } elseif ( $policy_changed ) {
                foreach ( array_intersect( $row['types'], array( 'msc_game', 'msc_console' ) ) as $type ) {
                    Queue::seed( $id, $type );
                }
            }
        }
    }
    public static function save(): void {
        check_admin_referer( 'msc_site_types' ); try { $sites = $_POST['sites'] ?? array(); if ( ! is_array( $sites ) ) { throw new \InvalidArgumentException( 'Invalid site settings.' ); } self::apply( wp_unslash( $sites ) ); wp_safe_redirect( network_admin_url( 'admin.php?page=msc-sites&saved=1' ) ); exit; }
        catch ( \Throwable $e ) { wp_die( esc_html( $e->getMessage() ), 'Site Content Types', array( 'response' => current_user_can( 'manage_network_options' ) ? 400 : 403, 'back_link' => true ) ); }
    }
}
