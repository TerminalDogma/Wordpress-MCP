<?php
/** Populate the local ComingSoon calendar with original demo series and episodes. */
use MSC\{Database, Plugin, Presentation, Relationships, ReleaseCalendar, Schema};

if ( 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
    WP_CLI::error( 'Run the weekly demo as a network administrator on a local installation.' );
}
$site_id = 0;
foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'fields' => 'ids' ) ) as $id ) {
    if ( 'a' === get_blog_option( (int) $id, 'msc_site_identity', '' ) ) {
        $site_id = (int) $id;
        break;
    }
}
if ( ! $site_id || ! Schema::enabled( 'msc_show', $site_id ) || ! Schema::enabled( 'msc_episode', $site_id ) ) {
    WP_CLI::error( 'Set up ComingSoon with TV Shows and Episodes enabled first.' );
}

switch_to_blog( $site_id );
try {
    Database::lock( 'comingsoon-weekly-demo', static function () use ( $site_id ): void {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        Plugin::register_posts();
        $assets = wp_get_theme( 'msc-screening-room' )->get_stylesheet_directory() . '/assets/comingsoon/posters';
        $fixture = require __DIR__ . '/comingsoon-weekly-shows.php';
        $today = current_datetime();
        $range = ReleaseCalendar::range( $today->format( 'Y-m' ), 'week', $today->format( 'Y-m-d' ) );
        $start = new DateTimeImmutable( $range['start'], wp_timezone() );
        $option = 'msc_comingsoon_weekly_demo';
        $saved = get_option( $option, array() );
        $store = Plugin::store();

        $poster = static function ( string $slug, string $title ) use ( $site_id, $assets ): array {
            $ids = get_posts( array(
                'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'numberposts' => -1,
                'meta_key' => '_msc_weekly_demo_poster', 'meta_value' => $slug,
            ) );
            foreach ( $ids as $id ) {
                if ( is_readable( get_attached_file( $id ) ?: '' ) ) {
                    return array( 'site_id' => $site_id, 'attachment_id' => (int) $id );
                }
            }
            $file = $assets . '/' . $slug . '.webp';
            $temp = wp_tempnam( $file );
            try {
                if ( ! $temp || ! copy( $file, $temp ) ) { throw new RuntimeException( 'Could not read the poster for ' . $title ); }
                $id = media_handle_sideload( array( 'name' => $slug . '-demo-poster.webp', 'tmp_name' => $temp ), 0, $title . ' poster', array(
                    'meta_input' => array( '_msc_weekly_demo_poster' => $slug, '_wp_attachment_image_alt' => $title . ' fictional series poster' ),
                ) );
                if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
                return array( 'site_id' => $site_id, 'attachment_id' => (int) $id );
            } finally {
                if ( $temp && is_file( $temp ) ) { wp_delete_file( $temp ); }
            }
        };

        // Own the dates on records created here and preserve any dates subsequently edited in WordPress.
        $seed = static function ( string $type, array $data, string $date_field ) use ( $store, $site_id, $option, &$saved ): ?array {
            $slug = $data['slug'];
            $sample = $saved[ $slug ] ?? array();
            $date = $data[ $date_field ];
            $record = empty( $sample ) ? null : $store->get( $sample['uuid'] );
            if ( ! $record ) {
                $record = Database::transaction( static function () use ( $store, $type, $data, &$saved, $slug, $date, $option ): array {
                    $created = $store->create( $type, $data );
                    $saved[ $slug ] = array( 'uuid' => $created['uuid'], 'date' => $date );
                    update_option( $option, $saved, false );
                    return $created;
                } );
                $sample = $saved[ $slug ];
            }
            if ( 'active' !== $record['state'] ) { return null; }

            $map = $store->mapping( (int) $record['id'] );
            if ( ! $map ) {
                Plugin::materializer()->sync( (int) $record['id'], $site_id );
                $map = $store->mapping( (int) $record['id'] );
            }
            $resolved = $store->resolved( $record['uuid'] );
            $current = $resolved['data'][ $date_field ] ?? '';
            $publish = 'draft' === $map['status'] && 1 === (int) $map['local_version'];
            $patch = $current === $sample['date'] && $current !== $date ? array( $date_field => $date ) : array();
            if ( $publish || $patch ) {
                $resolved = $store->local( $record['uuid'], $patch, array(), (int) $map['local_version'], $publish ? 'publish' : null );
            }
            if ( $date === ( $resolved['data'][ $date_field ] ?? '' ) && $date !== $sample['date'] ) {
                $saved[ $slug ]['date'] = $date;
                update_option( $option, $saved, false );
            }
            return Presentation::record( $record['uuid'] );
        };

        $placeholder = (int) ( get_option( 'msc_demo_art', array() )['show'] ?? 0 );
        $day = $series_count = $episode_count = 0;
        foreach ( $fixture as $slug => $sample ) {
            $first_date = $start->modify( '+' . $day++ . ' days' );
            $title = $sample['title'];
            $known = get_page_by_path( $slug, OBJECT, 'msc_show' );
            $existing = $known ? $store->by_post( $known->ID ) : null;
            $uses_existing = $existing && empty( $saved[ $slug ] );
            if ( $known && empty( $saved[ $slug ] ) && ( ! $existing || ! in_array( $slug, array( 'harbor-nine', 'northstar-station' ), true ) ) ) {
                WP_CLI::warning( 'An existing record already uses the slug ' . $slug . '. Skipped this fixture.' );
                continue;
            }

            $schedule = $sample['schedule'] + array( 'time_zone' => 'America/New_York' );
            $art = $poster( $slug, $title );
            $show = $uses_existing ? Presentation::record( $existing['uuid'] ) : $seed( 'msc_show', $schedule + array(
                'title' => $title, 'slug' => $slug, 'genres' => $sample['genres'], 'poster' => $art, 'premiere_date' => $first_date->format( 'Y-m-d' ),
                'status' => 'Returning Series', 'number_of_seasons' => 1, 'number_of_episodes' => count( $sample['episodes'] ),
                'country' => 'United States', 'language' => 'English', 'excerpt' => $sample['overview'],
                'content' => '<p>' . esc_html( $sample['overview'] ) . '</p><p><em>Fictional series and release schedule for the ComingSoon demo.</em></p>',
            ), 'premiere_date' );
            if ( ! $show ) { continue; }

            $show_id = $show['uuid'];
            $season = min( $sample['season'], max( 1, (int) ( $show['data']['number_of_seasons'] ?? 1 ) ) );
            $groups = Relationships::seasons( $show_id );
            $existing_episodes = array_column( $groups[ $season ] ?? array(), 'data' );
            $existing_titles = array_column( $existing_episodes, 'title' );
            $next = max( array( 0, ...array_column( $existing_episodes, 'episode_number' ) ) ) + 1;
            foreach ( $sample['episodes'] as $offset => list( $episode_title, $runtime, $overview ) ) {
                $episode_slug = $slug . '-' . sanitize_title( $episode_title );
                $is_new = empty( $saved[ $episode_slug ] );
                if ( $is_new && in_array( $episode_title, $existing_titles, true ) ) { continue; }
                $episode = $seed( 'msc_episode', $schedule + array(
                    'title' => $episode_title, 'slug' => $episode_slug, 'parent_show' => $show_id, 'season_number' => $season,
                    'episode_number' => $next, 'runtime' => $runtime,
                    'release_date' => $first_date->modify( '+' . $offset . ' weeks' )->format( 'Y-m-d' ),
                    'excerpt' => $overview, 'content' => '<p>' . esc_html( $overview ) . '</p>',
                ), 'release_date' );
                if ( $is_new ) { ++$next; }
                if ( $episode ) { ++$episode_count; }
            }

            $previous_art = $show['data']['poster'] ?? array();
            $art_id = (int) ( $previous_art['attachment_id'] ?? 0 );
            $art_is_sample = (int) ( $previous_art['site_id'] ?? 0 ) === $site_id
                && ( $art_id === $placeholder || $slug === get_post_meta( $art_id, '_msc_weekly_demo_poster', true ) );
            $patch = array();
            if ( $art !== $previous_art && ( ! $previous_art || $art_is_sample ) ) { $patch['poster'] = $art; }
            $count = count( Relationships::episodes( $show_id, null, $site_id, 500 ) );
            if ( $count > (int) ( $show['data']['number_of_episodes'] ?? 0 ) ) { $patch['number_of_episodes'] = $count; }
            if ( $patch ) { $store->local( $show_id, $patch, array(), (int) $show['mapping']['local_version'] ); }
            ++$series_count;
        }
        WP_CLI::success( sprintf( 'ComingSoon weekly demo has %d shows and %d episodes. Week of %s.', $series_count, $episode_count, $range['start'] ) );
    } );
} finally {
    restore_current_blog();
}
