<?php
/** Attach the IMDb snapshot's portrait and poster files on the local prototype. */
use MSC\{Database, Media, MediaImport, OpenImport, Plugin, Schema};

if ( 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) || ! MediaImport::allowed() ) {
    WP_CLI::error( 'Run this as a network administrator on the local test network.' );
}
$sites = get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'archived' => 0, 'spam' => 0, 'deleted' => 0, 'fields' => 'ids' ) );
$site_id = 0;
foreach ( $sites as $id ) {
    if ( 'f' === get_blog_option( $id, 'msc_site_identity' ) ) { $site_id = (int) $id; break; }
}
if ( ! $site_id ) { WP_CLI::error( 'Install the Reality Tea catalog first.' ); }

$snapshot = json_decode( file_get_contents( __DIR__ . '/realitytea-imdb-2026-12-03.json' ), true, 16, JSON_THROW_ON_ERROR );
$images = json_decode( file_get_contents( __DIR__ . '/realitytea-imdb-artwork.json' ), true, 4, JSON_THROW_ON_ERROR );
$offline = in_array( 'offline', $args ?? array(), true );
$folder = $offline ? '/msc-realitytea-artwork' : '/msc-releases/realitytea-artwork';
if ( $offline ) {
    foreach ( array_keys( $images ) as $imdb ) {
        if ( ! is_readable( $folder . '/' . $imdb . '.jpg' ) ) {
            WP_CLI::error( 'WordPress could not read the staged artwork. Run the import with the complete ZIP.' );
        }
    }
}
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

switch_to_blog( $site_id );
try {
    Database::lock( 'realitytea-artwork', static function () use ( $snapshot, $images, $folder, $offline, $site_id, $sites ): void {
        $store = Plugin::store();
        $updated = array( 'msc_show' => 0, 'msc_person' => 0 );
        $repaired = 0;
        $errors = array();
        $ready = static function ( array $reference ): bool {
            static $checked = array();
            $attachment = (int) ( $reference['attachment_id'] ?? 0 );
            $owner_id = (int) ( $reference['site_id'] ?? 0 );
            $owner = $owner_id ? get_site( $owner_id ) : null;
            if ( ! $attachment || ! $owner || $owner->deleted || $owner->archived || (int) $owner->network_id !== get_current_network_id() ) { return false; }
            $key = $owner->blog_id . ':' . $attachment;
            if ( isset( $checked[ $key ] ) ) { return $checked[ $key ]; }

            switch_to_blog( (int) $owner->blog_id );
            try {
                $file = get_attached_file( $attachment );
                if ( ! $file || ! is_readable( $file ) || ! wp_attachment_is_image( $attachment ) ) { return false; }
                $metadata = wp_get_attachment_metadata( $attachment );
                foreach ( $metadata['sizes'] ?? array() as $size ) {
                    if ( ! isset( $size['file'] ) || is_readable( dirname( $file ) . '/' . wp_basename( $size['file'] ) ) ) { continue; }
                    // Restoring an uploads folder can leave valid originals with missing image sizes.
                    wp_update_attachment_metadata( $attachment, wp_generate_attachment_metadata( $attachment, $file ) );
                    break;
                }
            } finally { restore_current_blog(); }
            return $checked[ $key ] = (bool) Media::url( $reference );
        };

        foreach ( array( 'shows' => 'msc_show', 'people' => 'msc_person' ) as $list => $type ) {
            foreach ( $snapshot[ $list ] as $item ) {
                $imdb = $item['imdb'];
                try {
                    $source = $images[ $imdb ] ?? '';
                    if ( ! preg_match( '#^https://m\.media-amazon\.com/images/M/[A-Za-z0-9_@-]+\._V1_QL90_UX900_\.jpg$#D', $source ) ) {
                        throw new RuntimeException( 'The IMDb snapshot is missing a direct image URL.' );
                    }
                    $records = OpenImport::matches( $type, array( 'imdb' => $imdb ) );
                    if ( 1 !== count( $records ) || 'active' !== $records[0]['state'] ) {
                        throw new RuntimeException( 'Expected one active shared record. Run the Reality Tea catalog import first.' );
                    }
                    $record = $records[0];
                    $id = (int) $record['id'];
                    $fields = 'msc_show' === $type ? array( 'poster', 'featured_image' ) : array( 'headshot' );
                    $needed = array_filter( $fields, static fn( $field ) => ! $ready( (array) ( $record['data'][ $field ] ?? array() ) ) );

                    if ( $needed ) {
                        $filename = $imdb . '.jpg';
                        $cached = $folder . '/' . $filename;
                        $source_page = 'https://www.imdb.com/' . ( 'msc_show' === $type ? 'title/' : 'name/' ) . $imdb . '/';
                        $attachments = get_posts( array(
                            'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'numberposts' => -1,
                            'meta_key' => '_msc_realitytea_artwork', 'meta_value' => $imdb,
                        ) );
                        $reference = array();
                        foreach ( $attachments as $attachment ) {
                            $candidate = array( 'site_id' => $site_id, 'attachment_id' => (int) $attachment );
                            if ( $ready( $candidate ) ) { $reference = $candidate; break; }
                        }
                        if ( ! $reference ) {
                            $label = $record['data']['title'] . ( 'msc_show' === $type ? ' poster' : ' portrait' );
                            if ( is_file( $cached ) ) {
                                $dimensions = wp_getimagesize( $cached );
                                if ( ! $dimensions || 'image/jpeg' !== $dimensions['mime'] || filesize( $cached ) > MediaImport::MAX_BYTES
                                    || min( $dimensions[0], $dimensions[1] ) < 300 || $dimensions[0] * $dimensions[1] > 20000000 ) {
                                    throw new RuntimeException( 'The cached file is not a supported JPEG of usable size.' );
                                }
                                $temp = wp_tempnam( $filename );
                                try {
                                    if ( ! $temp || ! copy( $cached, $temp ) ) { throw new RuntimeException( 'The cached image could not be read.' ); }
                                    $attachment = media_handle_sideload( array( 'name' => $filename, 'tmp_name' => $temp ), 0, $label );
                                    if ( is_wp_error( $attachment ) ) { throw new RuntimeException( $attachment->get_error_message() ); }
                                    update_post_meta( $attachment, '_wp_attachment_image_alt', $record['data']['title'] );
                                    update_post_meta( $attachment, '_msc_manual_image_source', array( 'image_url' => $source, 'source_page' => $source_page, 'credit' => 'IMDb' ) );
                                    $reference = array( 'site_id' => $site_id, 'attachment_id' => (int) $attachment );
                                } finally { if ( $temp && is_file( $temp ) ) { wp_delete_file( $temp ); } }
                            } elseif ( ! $offline ) {
                                $reference = MediaImport::import( $source, $label, $source_page, 'IMDb' );
                            } else {
                                throw new RuntimeException( 'The staged image is unavailable.' );
                            }
                            update_post_meta( $reference['attachment_id'], '_msc_realitytea_artwork', $imdb );
                        }
                        if ( ! $ready( $reference ) ) { throw new RuntimeException( 'WordPress could not read the imported image.' ); }
                        $record = $store->update( $id, array_fill_keys( $needed, $reference ), (int) $record['version'] );
                        ++$updated[ $type ];
                    }

                    // Keep usable local artwork and repair missing overrides on published copies.
                    foreach ( $sites as $destination ) {
                        if ( ! Schema::enabled( $type, $destination ) ) { continue; }
                        $mapping = $store->mapping( $id, $destination );
                        if ( ! $mapping || ! empty( $mapping['suppressed'] ) ) { continue; }
                        $overrides = $store->overrides( $id, $destination );
                        $reset = 'publish' === $mapping['status'] ? array_values( array_filter( $fields, static fn( $field ) =>
                            array_key_exists( $field, $overrides ) && ! $ready( (array) $overrides[ $field ] )
                        ) ) : array();
                        if ( $reset ) {
                            switch_to_blog( $destination );
                            try { $store->local( $id, array(), $reset, (int) $mapping['local_version'] ); }
                            finally { restore_current_blog(); }
                            ++$repaired;
                        } elseif ( (int) $mapping['version'] !== (int) $record['version'] ) {
                            Plugin::materializer()->sync( $id, $destination );
                        }
                    }
                } catch ( Throwable $error ) {
                    $errors[] = $item['title'];
                    WP_CLI::warning( $item['title'] . ' — ' . $error->getMessage() );
                }
            }
        }
        WP_CLI::log( sprintf( 'Updated artwork on %d shows and %d People profiles. Restored shared images on %d local copies.', $updated['msc_show'], $updated['msc_person'], $repaired ) );
        if ( $errors ) { WP_CLI::error( 'Artwork still needs attention on ' . implode( ', ', $errors ) . '.' ); }
    } );
} finally { restore_current_blog(); }

WP_CLI::success( 'Readable image files verified for all 40 Reality Tea test records.' );
