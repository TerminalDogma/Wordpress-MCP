<?php
/** Seed the local editorial homepage examples and the Reality Tea catalog. */
use MSC\{ArticleMentions, Database, NetworkSites, Plugin, ReleaseCalendar, Schema};

if ( 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
    WP_CLI::error( 'Run the homepage examples as a network administrator on a local installation.' );
}

$reality = get_sites( array( 'network_id' => get_current_network_id(), 'path__in' => array( '/realitytea/', '/site-f/' ), 'number' => 1, 'fields' => 'ids' ) );
if ( ! $reality ) { WP_CLI::error( 'Create Site F before running the homepage examples.' ); }
$site_id = (int) $reality[0];
NetworkSites::setup_realitytea( $site_id );

Database::lock( 'network-homepage-examples', static function () use ( $site_id ): void {
    $selected = array( 'b' => array( 3, 1, 7, 0, 4, 6 ), 'c' => array( 0, 4, 1, 6, 10, 8 ), 'd' => array( 0, 2, 5, 9, 8, 13 ) );
    foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0 ) ) as $site ) {
        $brand = get_blog_option( (int) $site->blog_id, 'msc_site_identity', '' );
        if ( ! isset( $selected[ $brand ] ) ) { continue; }
        switch_to_blog( (int) $site->blog_id );
        try {
            $posts = get_posts( array(
                'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 6,
                'meta_query' => array( array( 'key' => '_msc_network_demo_slug', 'value' => array_map( static fn( $i ) => "network-$brand-$i", $selected[ $brand ] ), 'compare' => 'IN' ) ),
            ) );
            $choices = array();
            foreach ( $posts as $post ) { $choices[ (int) $post->menu_order ] = $post->ID; }
            $ids = array_values( array_filter( array_map( static fn( $i ) => $choices[ $i ] ?? 0, $selected[ $brand ] ) ) );
            if ( $ids ) { add_option( 'msc_cs_d_featured_posts', $ids, '', false ); }
        } finally { restore_current_blog(); }
    }

    switch_to_blog( $site_id );
    try {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        Plugin::register_posts();
        $asset_dir = wp_get_theme( 'msc-screening-room' )->get_stylesheet_directory() . '/assets/realitytea';
        $check = static function ( $result ) {
            if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
            return $result;
        };
        $find = static function ( string $type, string $key ): int {
            $posts = get_posts( array(
                'post_type' => $type, 'post_status' => array_keys( get_post_stati() ), 'fields' => 'ids',
                'meta_key' => '_msc_realitytea_example', 'meta_value' => $key, 'numberposts' => 1,
            ) );
            return (int) ( $posts[0] ?? 0 );
        };
        $media = static function ( string $name, string $title ) use ( $site_id, $asset_dir, $check, $find ): array {
            $id = $find( 'attachment', $name );
            if ( ! $id ) {
                $file = $asset_dir . '/' . $name . '.webp';
                $temp = wp_tempnam( $file );
                try {
                    if ( ! $temp || ! copy( $file, $temp ) ) { throw new RuntimeException( 'Could not read the sample image ' . $name ); }
                    $id = $check( media_handle_sideload( array( 'name' => 'reality-tea-' . $name . '.webp', 'tmp_name' => $temp ), 0, $title,
                        array( 'meta_input' => array( '_msc_realitytea_example' => $name, '_wp_attachment_image_alt' => $title ) ) ) );
                } finally { if ( $temp && is_file( $temp ) ) { wp_delete_file( $temp ); } }
            }
            return array( 'site_id' => $site_id, 'attachment_id' => (int) $id );
        };
        $saved = get_option( 'msc_realitytea_demo_catalog', array() );
        $store = Plugin::store();
        $catalog = static function ( string $type, array $data ) use ( $site_id, $store, &$saved ): string {
            $slug = $data['slug'];
            $sample = $saved[ $slug ] ?? array();
            if ( ! Schema::enabled( $type ) || ! empty( $sample['ready'] ) ) { return $sample['uuid'] ?? ''; }
            $record = $store->get( $sample['uuid'] ?? '' );
            if ( ! $record ) {
                $record = $store->create( $type, $data );
                $saved[ $slug ] = array( 'uuid' => $record['uuid'], 'ready' => false );
                update_option( 'msc_realitytea_demo_catalog', $saved, false );
            }
            Plugin::materializer()->sync( (int) $record['id'], $site_id );
            $mapping = $store->mapping( (int) $record['id'] );
            if ( 'draft' === $mapping['status'] && 1 === (int) $mapping['local_version'] ) {
                $store->local( $record['uuid'], array(), array(), (int) $mapping['local_version'], 'publish' );
            }
            $saved[ $slug ]['ready'] = true;
            update_option( 'msc_realitytea_demo_catalog', $saved, false );
            return $record['uuid'];
        };

        $nina = $catalog( 'msc_person', array(
            'slug' => 'nina-brooks', 'title' => 'Nina Brooks', 'professions' => array( 'Television Personality' ),
            'content' => '<p>Nina Brooks is the supper club owner at the center of the fictional series After the Supper Club. She brings the cast together for a rotating dinner service at the start of each episode.</p>',
            'headshot' => $media( 'nina-brooks-poster', 'Portrait of fictional cast member Nina Brooks' ),
        ) );
        $alex = $catalog( 'msc_person', array(
            'slug' => 'alex-cho', 'title' => 'Alex Cho', 'professions' => array( 'Television Host' ),
            'content' => '<p>Alex Cho hosts the fictional competition Weekend Bakeoff. Their demonstrations explain the challenge before the bakers begin each timed round.</p>',
            'headshot' => $media( 'alex-cho-poster', 'Portrait of fictional host Alex Cho' ),
        ) );
        $shows = array(
            'supper-club' => array( 'After the Supper Club', 'Supper club friends host a different dinner each week. As they share the work of running the service, their friendships become part of the story.', '-1 day', $nina ),
            'weekend-bakeoff' => array( 'Weekend Bakeoff', 'Home bakers compete in a weekend series of practical challenges hosted by Alex Cho. Each episode focuses on one technique and gives competitors a chance to adapt a familiar recipe.', 'today', $alex ),
            'second-route' => array( 'The Second Route', 'Two-person teams follow an alternate route through a new landscape each week, completing challenges inspired by the history and geography of the area.', '+12 days', '' ),
        );
        $titles = array();
        $original = array();
        $poster_art = array();
        $portrait_art = array();
        $prepare_poster = static function ( string $key, string $title, string $legacy_key, string $portrait_key ) use ( $site_id, $find, $media, &$original, &$poster_art, &$portrait_art ): void {
            // Upgrade the seed artwork without overwriting a poster an editor chose.
            $legacy_id = $find( 'attachment', $legacy_key );
            if ( $legacy_id ) {
                $original[ $key ]['poster'] = array( 'site_id' => $site_id, 'attachment_id' => $legacy_id );
            }
            $poster_art[ $key ] = $media( $key . '-landscape-poster', $title . ' poster' );
            $portrait_art[ $key ] = $media( $portrait_key, $title . ' portrait poster' );
        };
        foreach ( $shows as $key => list( $title, $synopsis, $day, $person ) ) {
            $original[ $key ] = array( 'excerpt' => $synopsis, 'content' => '<p>' . esc_html( $synopsis ) . '</p>' );
            $prepare_poster( $key, $title, $key . '-poster', $key . '-poster' );
            $titles[ $key ] = $catalog( 'msc_show', array(
                'slug' => sanitize_title( $title ), 'title' => $title,
                'genres' => array( 'Reality TV' ), 'premiere_date' => current_datetime()->modify( $day )->format( 'Y-m-d' ),
                'actors' => $person ? array( $person ) : array(), 'number_of_seasons' => 1,
                'poster' => $poster_art[ $key ], 'featured_image' => $media( $key, $title . ' publicity still' ),
                'promotional_images' => array( $portrait_art[ $key ] ),
            ) + $original[ $key ] );
        }

        $today = current_datetime();
        $week = ReleaseCalendar::range( $today->format( 'Y-m' ), 'week', $today->format( 'Y-m-d' ) );
        $last = ( new DateTimeImmutable( $week['end'], wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' );
        $weekly = array(
            array( 'Reunion Room', 'Hosts and cast members revisit the decisions that changed the season, from the first shared dinner to the final service.', 'reunion', 'reunion-poster', 'reunion-poster', '20:00', 'network', 'Studio Eight' ),
            array( 'The Final Plate', 'Returning bakers get one last chance to revise a signature dish with the same pantry and a shorter clock.', 'alex-cho', 'alex-cho-poster', 'the-final-plate-portrait-poster', '19:30', 'streaming_service', 'Hulu' ),
            array( 'The Route Reset', 'Former teams take on a fresh course and choose which earlier challenge to attempt again.', 'second-route', 'second-route-poster', 'the-route-reset-portrait-poster', '21:00', 'network', 'Fieldhouse TV' ),
        );
        foreach ( $weekly as $offset => list( $title, $synopsis, $picture, $legacy_poster, $portrait_poster, $airtime, $outlet, $channel ) ) {
            $key = sanitize_title( $title );
            $original[ $key ] = array(
                'content' => '<p><em>Fictional series and schedule for the network prototype.</em></p><p>' . esc_html( $synopsis ) . '</p>',
                'excerpt' => $synopsis,
            );
            $prepare_poster( $key, $title, $legacy_poster, $portrait_poster );
            $titles[ $key ] = $catalog( 'msc_show', array(
                'slug' => $key, 'title' => $title, 'genres' => array( 'Reality TV' ),
                'premiere_date' => min( $last, $today->modify( '+' . $offset . ' days' )->format( 'Y-m-d' ) ),
                'air_time' => $airtime, 'time_zone' => 'America/New_York', $outlet => $channel,
                'poster' => $poster_art[ $key ], 'featured_image' => $media( $picture, $title . ' publicity still' ),
                'promotional_images' => array( $portrait_art[ $key ] ),
            ) + $original[ $key ] );
        }

        $fixture = require __DIR__ . '/realitytea-demo.php';
        $people = array( 'nina' => $nina, 'alex' => $alex );
        $paragraphs = static fn( array $copy ): string => implode( '', array_map( static fn( string $p ): string => '<p>' . esc_html( $p ) . '</p>', $copy ) );
        foreach ( $fixture['shows'] as $key => $show ) {
            if ( empty( $titles[ $key ] ) ) { continue; }
            $record = $store->get( $titles[ $key ] );
            if ( ! $record || 'active' !== $record['state'] || empty( $record['data']['premiere_date'] ) ) { continue; }
            $data = $record['data'];
            $premiere = new DateTimeImmutable( $data['premiere_date'], wp_timezone() );
            $cast = array_values( array_filter( array_map( static fn( string $person ): string => $people[ $person ], $show['cast'] ) ) );
            $fields = $show['schedule'] + array(
                'content' => $paragraphs( $show['overview'] ) . '<p><em>Fictional series and schedule for the network prototype.</em></p>',
                'excerpt' => $show['overview'][0],
                'poster' => $poster_art[ $key ],
                'country' => 'United States', 'language' => 'English', 'time_zone' => 'America/New_York',
                'status' => $premiere > $today ? 'Upcoming' : 'Returning Series',
                'actors' => $cast, 'number_of_seasons' => max( array_column( $show['episodes'], 0 ) ),
                'number_of_episodes' => count( $show['episodes'] ),
            );
            if ( 'supper-club' === $key ) { $original[ $key ]['number_of_seasons'] = 1; }
            $changes = array();
            foreach ( $fields as $field => $value ) {
                if ( empty( $data[ $field ] ) || ( $original[ $key ][ $field ] ?? null ) === $data[ $field ] ) {
                    if ( ( $data[ $field ] ?? null ) !== $value && array() !== $value ) { $changes[ $field ] = $value; }
                }
            }
            // Existing editorial galleries take precedence over the new portrait variant.
            if ( empty( $data['promotional_images'] ) ) {
                $changes['promotional_images'] = array( $portrait_art[ $key ] );
            }
            if ( $changes ) { $record = $store->update( $record['uuid'], $changes, (int) $record['version'] ); }
            $mapping = $store->mapping( (int) $record['id'] );
            if ( (int) ( $mapping['version'] ?? 0 ) !== (int) $record['version'] ) {
                Plugin::materializer()->sync( (int) $record['id'], $site_id );
            }
            $data = $record['data'];
            foreach ( $show['episodes'] as $index => list( $season, $number, $days, $runtime, $title, $synopsis ) ) {
                $slug = sprintf( '%s-s%02de%02d', $key, $season, $number );
                $catalog( 'msc_episode', array(
                    'slug' => $slug, 'title' => $title, 'parent_show' => $record['uuid'],
                    'season_number' => $season, 'episode_number' => $number, 'overall_episode_number' => $index + 1,
                    'release_date' => $premiere->modify( '+' . $days . ' days' )->format( 'Y-m-d' ), 'runtime' => $runtime,
                    'excerpt' => $synopsis, 'content' => $paragraphs( array( $synopsis ) ),
                    'episode_image' => $data['featured_image'], 'actors' => $cast,
                ) + array_intersect_key( $data, array_flip( array( 'network', 'streaming_service', 'air_time', 'time_zone' ) ) ) );
            }
        }

        $stories = array(
            array( 'Recaps', 'After the Supper Club Premiere Recap: A New Host Takes the Table', 'supper-club', 'supper-club', 'Nina puts the dinner service in the hands of a different cast member. A small change to the seating plan shifts the conversation before the first course is served.' ),
            array( 'News', 'Weekend Bakeoff Sets Its First Challenge', 'weekend-bakeoff', 'weekend-bakeoff', 'Alex Cho opens the season with a challenge that asks the bakers to balance flavor and structure in a dessert they can finish in one afternoon.' ),
            array( 'Features', 'The Second Route Explains How Its Teams Choose a Trail', 'second-route', 'second-route', 'Teams can take the scenic trail or choose a faster route with an extra task. The decision matters more than the distance once daylight starts to run out.' ),
            array( 'Features', 'Meet Nina Brooks, the Host of After the Supper Club', 'nina-brooks', 'supper-club', 'Nina brings restaurant experience to the series. An early episode follows her through the choices that go into hosting dinner for a group of friends.' ),
            array( 'Features', 'How Alex Cho Teaches a Signature Bake in One Afternoon', 'alex-cho', 'weekend-bakeoff', 'Alex divides the demonstration into small steps and checks the result of each one. The same method helps viewers see where different approaches begin to diverge.' ),
            array( 'News', 'After the Supper Club Plans a Reunion', 'reunion', 'supper-club', 'The reunion puts the cast back together to discuss the season. The sample lineup includes time for each host to explain one decision from their dinner episode.' ),
            array( 'Recaps', 'Weekend Bakeoff Recap: Three Ways to Finish the Same Dessert', 'weekend-bakeoff', 'weekend-bakeoff', 'Three competitors choose different finishes for the judges. Serving order matters as much as decoration once one of the desserts begins to soften.' ),
            array( 'Features', 'How The Second Route Films Its Checkpoints', 'second-route', 'second-route', 'The checkpoint crews use wide shots to show the territory before they cut in on each task. The edit lets viewers understand the choices teams make at a turnoff.' ),
        ) + $fixture['stories'];
        $featured = array();
        $added = 0;
        foreach ( $stories as $index => list( $category, $title, $image, $show, $body ) ) {
            $key = 'network-f-' . $index;
            $id = $find( 'post', $key );
            if ( ! $id ) {
                if ( 'News' === $category ) { $category = 'Reality News'; }
                $term = term_exists( $category, 'category' ) ?: $check( wp_insert_term( $category, 'category' ) );
                $thumbnail = $media( $image, $title )['attachment_id'];
                $original_story = is_int( $index );
                $id = $check( wp_insert_post( wp_slash( array(
                    'post_title' => $title, 'post_status' => 'publish', 'post_type' => 'post', 'menu_order' => $original_story ? $index : 0,
                    'post_date' => $today->modify( '-' . ( $original_story ? 20 + $index : count( $fixture['stories'] ) - $added ) . ' minutes' )->format( 'Y-m-d H:i:s' ),
                    'post_content' => '<p><em>Fictional story for the network prototype.</em></p>' . $paragraphs( (array) $body ),
                    'post_category' => array( (int) $term['term_id'] ),
                    'tax_input' => array( ArticleMentions::TAXONOMY => array_filter( array( $titles[ $show ] ) ) ),
                    'meta_input' => array( '_evolve_demo_content' => '1', '_msc_realitytea_example' => $key, '_msc_network_demo_slug' => $key, '_thumbnail_id' => $thumbnail ),
                ) ), true ) );
            }
            if ( is_int( $index ) && $index < 6 ) { $featured[] = $id; }
            if ( is_string( $index ) ) { ++$added; }
        }
        add_option( 'msc_cs_d_featured_posts', $featured, '', false );

        $starter = get_page_by_path( 'hello-world', OBJECT, 'post' );
        // Multisite inserts the network name into the stock welcome sentence.
        $starter_text = '/\AWelcome to [^\r\n]+\. This is your first post\. Edit or delete it, then start writing!\z/';
        if ( $starter && 'trash' !== $starter->post_status && 'Hello world!' === $starter->post_title
            && preg_match( $starter_text, trim( wp_strip_all_tags( $starter->post_content ) ) ) && ! wp_trash_post( $starter->ID ) ) {
            throw new RuntimeException( 'Could not move the default Hello world! post to the Trash.' );
        }
    } finally { restore_current_blog(); }
} );

WP_CLI::success( 'Network homepage examples are ready. Reality Tea: ' . get_home_url( $site_id, '/' ) );
