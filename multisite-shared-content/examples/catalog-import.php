<?php
/** Local editorial catalog. The private ZIP is piped to WP-CLI, never placed in the web root. */
use MSC\{Database, MediaImport, NetworkSites, Plugin, Presentation, Schema};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! is_multisite()
    || ! current_user_can( 'manage_network_options' ) || ! current_user_can( 'upload_files' )
    || 'a' !== NetworkSites::key( get_site()->path ) ) {
    throw new RuntimeException( 'Run this import on the local ComingSoon site as a network administrator.' );
}

require_once __DIR__ . '/catalog-records.php';

final class MSC_Editorial_Catalog {
    private const TYPES = array( 'msc_movie', 'msc_show' );
    private array $sites = array();
    private ZipArchive $zip;

    public function __construct( ZipArchive $zip ) {
        $this->zip = $zip;
        foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'archived' => 0, 'deleted' => 0, 'spam' => 0 ) ) as $site ) {
            $key = NetworkSites::key( $site->path );
            if ( ! in_array( $key, array( 'a', 'b' ), true ) ) { continue; }
            $id = (int) $site->blog_id;
            if ( isset( $this->sites[ $key ] ) || $key !== get_blog_option( $id, 'msc_site_identity' ) ) {
                throw new RuntimeException( 'Check the site profiles before importing.' );
            }
            foreach ( self::TYPES as $type ) {
                if ( ! Schema::enabled( $type, $id ) ) { throw new RuntimeException( "Missing $type on site $key." ); }
            }
            $this->sites[ $key ] = $id;
        }
        if ( count( $this->sites ) !== 2 ) { throw new RuntimeException( 'ComingSoon and SuperHeroHype are required.' ); }
    }

    private function read( string $file, int $limit ): string {
        $stat = $this->zip->statName( $file );
        if ( ! $stat || $stat['size'] < 1 || $stat['size'] > $limit ) { throw new RuntimeException( "Missing or oversized $file." ); }
        $bytes = $this->zip->getFromName( $file, $limit );
        if ( false === $bytes || strlen( $bytes ) !== $stat['size'] ) { throw new RuntimeException( "Cannot read $file." ); }
        return $bytes;
    }

    private function image( string $imdb ): string {
        return $this->read( "posters/$imdb.jpg", MediaImport::MAX_BYTES );
    }

    /** Some image servers recompress the same poster. Compare the 8x8 RGB averages if bytes differ. */
    private static function reviewed_poster( string $bytes, array $reference ): bool {
        if ( hash( 'sha256', $bytes ) === $reference['sha256'] ) { return true; }
        $size = getimagesizefromstring( $bytes );
        if ( ! $size || 'image/jpeg' !== $size['mime'] || 600 !== $size[0] || $reference['height'] !== $size[1] ) { return false; }
        $image = imagecreatefromstring( $bytes );
        $rgb = base64_decode( $reference['rgb8'], true );
        if ( ! $image || ! $rgb || 192 !== strlen( $rgb ) ) { return false; }
        $grid = imagecreatetruecolor( 8, 8 );
        imagecopyresampled( $grid, $image, 0, 0, 0, 0, 8, 8, $size[0], $size[1] );
        for ( $i = 0; $i < 64; ++$i ) {
            $color = imagecolorat( $grid, $i % 8, intdiv( $i, 8 ) );
            for ( $channel = 0; $channel < 3; ++$channel ) {
                $value = ( $color >> ( 16 - 8 * $channel ) ) & 255;
                if ( abs( $value - ord( $rgb[ 3 * $i + $channel ] ) ) > 3 ) { return false; }
            }
        }
        return true;
    }

    private function attach( string $imdb, string $title, array $source ): array {
        $key = '_msc_catalog_poster_sha256';
        $ids = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids',
            'meta_key' => $key, 'meta_value' => $source['sha256'], 'numberposts' => -1 ) );
        foreach ( $ids as $id ) {
            $path = get_attached_file( $id );
            if ( $path && is_file( $path ) && wp_get_attachment_metadata( $id ) && filesize( $path ) <= MediaImport::MAX_BYTES
                && self::reviewed_poster( (string) file_get_contents( $path ), $source ) ) {
                return array( 'site_id' => get_current_blog_id(), 'attachment_id' => (int) $id );
            }
        }
        $name = sanitize_title( $title ) . "-$imdb.jpg";
        $tmp = wp_tempnam( $name );
        try {
            if ( ! $tmp || ! file_put_contents( $tmp, $this->image( $imdb ) ) ) { throw new RuntimeException( "Cannot stage $title." ); }
            $label = $title . ' poster';
            $id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), 0, $label );
            if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
            update_post_meta( $id, $key, $source['sha256'] );
            update_post_meta( $id, '_wp_attachment_image_alt', $label );
            update_post_meta( $id, '_msc_manual_image_source', array(
                'image_url' => esc_url_raw( $source['source'] ), 'source_page' => esc_url_raw( $source['page'] ), 'credit' => 'Promotional artwork via IMDb',
            ) );
            return array( 'site_id' => get_current_blog_id(), 'attachment_id' => (int) $id );
        } finally {
            if ( $tmp && is_file( $tmp ) ) { wp_delete_file( $tmp ); }
        }
    }

    public function run( bool $check, bool $offline_mode, string $target ): void {
        $records = json_decode( file_get_contents( __DIR__ . '/catalog-data.json' ), true, 32, JSON_THROW_ON_ERROR );
        $copy = json_decode( $this->read( 'blurbs.json', 2 * MB_IN_BYTES ), true, 8, JSON_THROW_ON_ERROR );
        $confirmed = null;
        if ( 'all' !== $target ) {
            if ( ! preg_match( '/^(tt[0-9]{7,10}):([1-9][0-9]{0,17})$/D', $target, $parts ) ) {
                throw new RuntimeException( 'Use --match=IMDB:RECORD for a single confirmed match.' );
            }
            $confirmed = (int) $parts[2];
            $records = array_filter( $records, static fn( $entry ) => $entry['fields']['external_ids']['imdb'] === $parts[1] );
            if ( 1 !== count( $records ) ) { throw new RuntimeException( 'Unknown or duplicate IMDb ID in the catalog.' ); }
            // Accept either a single-title package or the original complete ZIP.
            $copy = array_intersect_key( (array) $copy, array( $parts[1] => true ) );
        }
        if ( ! is_array( $copy ) || count( $copy ) !== count( $records ) ) { throw new RuntimeException( 'Incomplete catalog package.' ); }
        $plan = array();
        $blurbs = $skipped = 0;
        $offline = 0;
        foreach ( $records as $entry ) {
            $type = $entry['type'];
            $imdb = $entry['fields']['external_ids']['imdb'];
            $paragraphs = $copy[ $imdb ] ?? null;
            if ( ! is_array( $paragraphs ) || ! array_is_list( $paragraphs ) || array_filter( $paragraphs, 'is_string' ) !== $paragraphs ) {
                throw new RuntimeException( "Invalid editorial copy for $imdb." );
            }
            if ( $paragraphs ) {
                $entry['fields']['listical_blurb'] = implode( "\n", array_map( static fn( $p ) => '<p>' . htmlspecialchars( $p, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '</p>', $paragraphs ) );
            }
            // Preserve the website for offline installs without weakening WordPress URL validation.
            $url = $entry['fields']['official_website'] ?? '';
            if ( $url && ( $offline_mode || ! wp_http_validate_url( $url ) ) ) {
                $entry['fields']['additional_metadata']['editorial_catalog']['official_website'] = esc_url_raw( $url );
                unset( $entry['fields']['official_website'] );
                ++$offline;
            }
            $fields = Schema::values( $type, $entry['fields'] );
            if ( isset( $plan[ $imdb ] ) || ! self::reviewed_poster( $this->image( $imdb ), $entry['poster'] ) ) {
                throw new RuntimeException( "Check the identity and poster for $imdb." );
            }
            try {
                $r = MSC_Editorial_Catalog_Records::find( $type, $fields, $confirmed );
            } catch ( DomainException $error ) {
                if ( null !== $confirmed ) { throw $error; }
                WP_CLI::warning( "Skipped {$fields['title']} ($imdb). " . $error->getMessage() );
                ++$skipped;
                continue;
            }
            if ( null !== $confirmed ) { WP_CLI::log( "Confirmed {$fields['title']} ($imdb) on shared record #$confirmed." ); }
            $rebuild = $r && 'archived' === $r['state'];
            if ( $rebuild ) { WP_CLI::log( "Matched {$fields['title']} to retired training record #{$r['id']} for rebuild." ); }
            $plan[ $imdb ] = array( $type, $fields, $r, $entry['poster'] );
            if ( ! empty( $fields['listical_blurb'] ) ) { ++$blurbs; }
        }
        $existing = count( array_filter( array_column( $plan, 2 ) ) );
        if ( $offline ) { WP_CLI::warning( "Official website URLs kept in metadata without WordPress validation ($offline)." ); }
        if ( null === $confirmed ) {
            WP_CLI::log( sprintf( '%d titles ready, %d matching records, %d supplied blurbs, %d portrait posters, %d skipped.', count( $plan ), $existing, $blurbs, count( $plan ), $skipped ) );
        }
        if ( $check ) { WP_CLI::success( 'Preflight complete. No catalog changes made.' ); return; }
        // The queue projects the same native posts. Hold its lock only while writing.
        Database::lock( 'worker', fn() => $this->apply( $plan, null !== $confirmed ) );
    }

    private function apply( array $plan, bool $targeted ): void {
        $store = Plugin::store();
        $created = $updated = 0;
        $records = array();
        foreach ( $plan as $imdb => [ $type, $fields, $r, $poster ] ) {
            $old = $r['data'] ?? array();
            // Only new imports and verified training rebuilds may resume initial publication.
            $rebuild = $r && 'archived' === $r['state'];
            $origin = $old['additional_metadata']['editorial_catalog'] ?? array();
            $initial = ! $targeted && ( ! $r || $rebuild || ( $origin && (int) ( $origin['rebuilt_version'] ?? 1 ) === (int) $r['version'] ) );
            $fields['poster'] = $this->attach( $imdb, $fields['title'], $poster );
            $patch = MSC_Editorial_Catalog_Records::changes( $fields, $rebuild ? array() : $old );
            if ( ! $r ) {
                $r = $store->create( $type, $patch );
                ++$created;
            } elseif ( $rebuild ) {
                $r = MSC_Editorial_Catalog_Records::rebuild( $r, $patch );
                ++$updated;
            } elseif ( $patch ) {
                $r = $store->update( $r['id'], $patch, (int) $r['version'] );
                ++$updated;
            }
            $records[] = array( $r, $initial );
        }

        foreach ( $this->sites as $site ) {
            switch_to_blog( $site );
            try {
                Plugin::register_posts();
                foreach ( $records as [ $record, $initial ] ) {
                    $id = (int) $record['id'];
                    $map = $store->mapping( $id );
                    // Existing editorial status and local overrides belong to each site.
                    if ( ! empty( $map['suppressed'] ) ) { continue; }
                    if ( empty( $map['post_id'] ) || (int) $map['version'] !== (int) $record['version'] ) {
                        Plugin::materializer()->sync( $id, $site );
                        $map = $store->mapping( $id );
                    }
                    if ( ! $map ) { throw new RuntimeException( 'Missing site mapping for ' . $record['data']['title'] ); }
                    if ( $initial && 1 === (int) $map['local_version'] && 'draft' === $map['status'] && ! $map['suppressed'] ) {
                        $post = get_post( (int) $map['post_id'] );
                        if ( ! $post || 'draft' !== $post->post_status || '' !== $post->post_password ) { continue; }
                        $store->local( $id, array(), array(), (int) $map['local_version'], 'publish' );
                        if ( ! Presentation::record( $id ) ) {
                            throw new RuntimeException( 'Could not publish ' . $record['data']['title'] . ' on ' . home_url() );
                        }
                    }
                }
                WP_CLI::log( admin_url( 'admin.php?page=msc-auto-listicals' ) );
            } finally { restore_current_blog(); }
        }
        WP_CLI::success( sprintf( 'Created %d, updated %d, left %d unchanged.', $created, $updated, count( $records ) - $created - $updated ) );
    }
}

// Use the checked-in catalog and image checksums. Only plain text and JPEG bytes come from the ZIP.
function msc_read_editorial_catalog( bool $check, bool $offline_mode, string $target ): void {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $tmp = wp_tempnam( 'editorial-catalog.zip' );
    if ( ! $tmp ) { throw new RuntimeException( 'Cannot stage the catalog archive.' ); }
    try {
        $bytes = file_get_contents( 'php://stdin', false, null, 0, 12 * MB_IN_BYTES );
        if ( ! $bytes || strlen( $bytes ) >= 12 * MB_IN_BYTES ) {
            throw new RuntimeException( 'Check the size of the catalog ZIP.' );
        }
        $zip = new ZipArchive();
        if ( ! file_put_contents( $tmp, $bytes ) || true !== $zip->open( $tmp, ZipArchive::RDONLY ) ) {
            throw new RuntimeException( 'Cannot open the catalog archive.' );
        }
        unset( $bytes );
        try {
            Database::lock( 'editorial-catalog', static fn() => ( new MSC_Editorial_Catalog( $zip ) )->run( $check, $offline_mode, $target ) );
        } finally { $zip->close(); }
    } finally { wp_delete_file( $tmp ); }
}

if ( ! in_array( $args[0] ?? '', array( 'apply', 'check' ), true ) ) { WP_CLI::error( 'Use the catalog-import command.' ); }
try { msc_read_editorial_catalog( 'check' === $args[0], 'offline' === ( $args[1] ?? '' ), $args[2] ?? 'all' ); }
catch ( Throwable $error ) { WP_CLI::error( $error->getMessage() ); }
