<?php
/** Import a staged DogTime directory on Site E only. Run through bin/shared-content.sh. */
use MSC\Database;
use MSC\DogBreeds;
use MSC\NetworkSites;
use MSC\Plugin;
use MSC\Schema;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { return; }
$site = get_current_blog_id();
NetworkSites::setup_dogtime( $site );
if ( ! Schema::enabled( DogBreeds::TYPE ) ) { WP_CLI::error( 'Enable Dog Breeds on Site E first.' ); }
Plugin::register_posts();
$directory = $args[0] ?? '/msc-releases/dogtime';
$mode = $args[1] ?? 'live';
if ( ! in_array( $mode, array( 'live', 'linked', 'snapshot', 'snapshot-photos' ), true ) ) {
    WP_CLI::error( 'Unknown DogTime import mode.' );
}
$snapshot = in_array( $mode, array( 'snapshot', 'snapshot-photos' ), true );
$linked = in_array( $mode, array( 'linked', 'snapshot' ), true );
$profiles = $snapshot ? "$directory/snapshot" : $directory;
$read = static function ( string $key ) use ( $profiles ): array {
    if ( ! preg_match( '/^[a-z0-9-]+$/D', $key ) || ! is_readable( "$profiles/$key.json" ) ) {
        throw new RuntimeException( "Missing or invalid staged profile $key." );
    }
    return json_decode( file_get_contents( "$profiles/$key.json" ), true, 32, JSON_THROW_ON_ERROR );
};
$slugs = $read( 'directory' );
if ( ! $slugs || count( array_unique( $slugs ) ) !== count( $slugs ) ) { WP_CLI::error( 'Check directory for missing or duplicate breeds.' ); }
$catalog = array_fill_keys( $slugs, true );
$ratings = array_column( DogBreeds::rating_fields(), 'label' );
$rating_keys = array_combine( $ratings, array_keys( DogBreeds::rating_fields() ) );
$archive = untrailingslashit( get_post_type_archive_link( DogBreeds::TYPE ) );

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

// Keep the source, a card image and a small thumbnail. Galleries can contain thousands of images.
add_filter( 'intermediate_image_sizes_advanced', static fn( $sizes ) => array_intersect_key( $sizes, array_flip( array( 'medium_large', 'thumbnail' ) ) ) );
$attach = static function ( array $photo, string $slug ) use ( $directory ): int {
    global $wpdb;
    $key = hash( 'sha256', $photo['url'] );
    $id = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT p.ID FROM $wpdb->posts p INNER JOIN $wpdb->postmeta m ON p.ID=m.post_id
         WHERE p.post_type='attachment' AND p.post_status='inherit' AND m.meta_key='_dogtime_photo_key' AND m.meta_value=%s ORDER BY p.ID DESC LIMIT 1",
        $key
    ) );
    if ( $id && is_file( (string) get_attached_file( $id ) ) ) { return $id; }
    $file = "$directory/$key";
    $extensions = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif' );
    $ext = is_readable( $file ) ? ( $extensions[ wp_get_image_mime( $file ) ] ?? '' ) : '';
    if ( ! $ext || ! wp_getimagesize( $file ) ) { throw new RuntimeException( 'Missing or invalid image ' . $photo['url'] ); }
    $name = 'dogtime-' . $slug . '-' . substr( $key, 0, 12 ) . '.' . $ext;
    $tmp = wp_tempnam( $name );
    try {
        if ( ! $tmp || ! copy( $file, $tmp ) ) { throw new RuntimeException( "Cannot stage $name." ); }
        $id = media_handle_sideload(
            array( 'name' => $name, 'tmp_name' => $tmp ), 0, sanitize_text_field( $photo['alt'] ) ?: $slug,
            array(
                'post_excerpt' => sanitize_text_field( $photo['credit'] ),
                'meta_input' => array(
                    '_dogtime_photo_key' => $key, '_source_url' => esc_url_raw( $photo['url'] ),
                    '_wp_attachment_image_alt' => sanitize_text_field( $photo['alt'] ),
                ),
            )
        );
        if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
        return (int) $id;
    } finally {
        if ( $tmp && is_file( $tmp ) ) { wp_delete_file( $tmp ); }
    }
};

Database::lock( 'dogtime-demo-' . $site, static function () use ( $site, $read, $catalog, $linked, $snapshot, $attach, $archive, $rating_keys ) {
    global $wpdb;
    $store = Plugin::store();
    $existing = array();
    $records = Database::table( 'records' );
    foreach ( $wpdb->get_results( $wpdb->prepare(
        "SELECT id, JSON_UNQUOTE(JSON_EXTRACT(data, '$.slug')) AS slug FROM $records WHERE type=%s", DogBreeds::TYPE
    ) ) as $row ) {
        $existing[ $row->slug ][] = (int) $row->id;
    }
    Database::check( '' === $wpdb->last_error );
    $failures = $created = $updated = $unchanged = $missing = 0;
    foreach ( array_keys( $catalog ) as $index => $slug ) {
        try {
            $item = $read( $slug );
            $fields = $item['fields'];
            $url = 'https://dogtime.com/dog-breeds/' . $slug;
            if ( $slug !== $fields['slug'] || $url !== $fields['breed_reference'] || empty( $fields['title'] ) || empty( $fields['content'] ) ) {
                throw new RuntimeException( 'Incomplete or mismatched profile.' );
            }
            $native = get_page_by_path( $slug, OBJECT, DogBreeds::TYPE );
            $record = $native ? $store->by_post( $native->ID ) : null;
            $ids = $existing[ $slug ] ?? array();
            if ( $native || $ids ) {
                if ( ! $record || 'active' !== $record['state'] || $ids !== array( (int) $record['id'] )
                    || 'trash' === $native->post_status
                    || ( $slug !== get_post_meta( $native->ID, '_dogtime_seed_breed', true )
                        && $url !== get_post_meta( $native->ID, '_dogtime_import_url', true ) ) ) {
                    throw new RuntimeException( 'Review conflicting, inactive or independently edited records.' );
                }
            }
            // The Toy Poodle demo used the general Poodle page as its source.
            $duplicate = null;
            $convert_seed = false;
            if ( 'poodle' === $slug && isset( $existing['toy-poodle'] ) ) {
                $seed = get_page_by_path( 'toy-poodle', OBJECT, DogBreeds::TYPE );
                if ( $seed && 'toy-poodle' === get_post_meta( $seed->ID, '_dogtime_seed_breed', true ) ) {
                    $original = $store->by_post( $seed->ID );
                    if ( ! $original || 'active' !== $original['state'] || 'trash' === $seed->post_status
                        || $existing['toy-poodle'] !== array( (int) $original['id'] )
                        || array_intersect_key( $store->overrides( $original['id'] ), array_flip( array( 'slug', 'title' ) ) ) ) {
                        throw new RuntimeException( 'Review the original Toy Poodle record and its local title and slug.' );
                    }
                    if ( $record ) {
                        if ( $url !== get_post_meta( $native->ID, '_dogtime_import_url', true ) || 1 !== (int) $record['version']
                            || 'publish' !== $native->post_status || $native->post_password || $store->overrides( $record['id'] )
                            || 2 !== (int) $store->mapping( $record['id'] )['local_version'] ) {
                            throw new RuntimeException( 'Review the separate Poodle record before combining it with the demo.' );
                        }
                        $duplicate = $record;
                    }
                    $native = $seed;
                    $record = $original;
                    $convert_seed = true;
                    // Do not describe all three varieties using the toy-only size and training notes.
                    $fields += array( 'size' => '', 'training' => '', 'breed_ratings' => array() );
                }
            }
            $digest = hash( 'sha256', wp_json_encode( array( $item, $linked, $archive ) ) );
            $prior = $native ? get_post_meta( $native->ID, '_dogtime_import_hash', true ) : '';
            if ( $prior === $digest ) {
                ++$unchanged;
                continue;
            }
            // Only retry photos for the same, still unedited snapshot. Never downgrade a live import.
            if ( $native && ! $convert_seed && ( $linked || $snapshot ) && get_post_meta( $native->ID, '_dogtime_import_url', true ) ) {
                $pending = get_post_meta( $native->ID, '_dogtime_pending_photos', true );
                if ( $linked || $pending !== $digest . ':' . $record['version'] ) {
                    ++$unchanged;
                    continue;
                }
            }
            foreach ( $item['ratings'] as $label => $score ) {
                if ( ! isset( $rating_keys[ $label ] ) ) { throw new RuntimeException( "Unknown rating $label." ); }
                $fields[ $rating_keys[ $label ] ] = $score;
            }
            $photos = array();
            $incomplete = false;
            foreach ( $item['media'] as $photo ) {
                if ( ! str_starts_with( $photo['url'], 'https://dogtime.com/wp-content/uploads/' ) ) { throw new RuntimeException( 'Unexpected image source.' ); }
                try {
                    $photos[ $photo['url'] ] = $linked ? 0 : $attach( $photo, $slug );
                } catch ( RuntimeException $e ) {
                    ++$missing;
                    $incomplete = true;
                    $photos[ $photo['url'] ] = 0;
                    WP_CLI::warning( $slug . ': ' . $e->getMessage() . ' Keeping the source link.' );
                }
            }
            $retry = $snapshot && ( $linked || $incomplete ) ? hash( 'sha256', wp_json_encode( array( $item, false, $archive ) ) ) : '';
            if ( $incomplete ) { $digest = ''; }
            $lead = $item['lead'];
            if ( ! isset( $photos[ $lead['url'] ] ) ) { throw new RuntimeException( 'Missing featured photo.' ); }
            $fields['featured_image'] = empty( $photos[ $lead['url'] ] ) ? array() : array( 'attachment_id' => $photos[ $lead['url'] ], 'site_id' => $site );
            foreach ( Schema::get( DogBreeds::TYPE )['fields'] as $key => $field ) {
                if ( 'richtext' !== $field['type'] || empty( $fields[ $key ] ) ) { continue; }
                $html = new WP_HTML_Tag_Processor( $fields[ $key ] );
                while ( $html->next_tag() ) {
                    if ( 'IMG' === $html->get_tag() && ! $linked ) {
                        $source = $html->get_attribute( 'src' );
                        if ( ! isset( $photos[ $source ] ) ) { throw new RuntimeException( "Unmapped image $source." ); }
                        if ( ! $photos[ $source ] ) { continue; }
                        $html->set_attribute( 'src', wp_get_attachment_url( $photos[ $source ] ) );
                        $html->add_class( 'wp-image-' . $photos[ $source ] );
                    }
                    if ( 'A' === $html->get_tag() && preg_match( '~^https://dogtime\.com/dog-breeds/([a-z0-9-]+)/?(?:\#/slide/\d+)?$~', (string) $html->get_attribute( 'href' ), $match ) && isset( $catalog[ $match[1] ] ) ) {
                        $html->set_attribute( 'href', $archive . '/' . $match[1] );
                    }
                }
                $fields[ $key ] = $html->get_updated_html();
            }
            Database::transaction( static function () use ( $store, $site, $record, $fields, $native, $digest, $retry, $lead, $url, $duplicate, $convert_seed ) {
                if ( $duplicate ) {
                    $other = (int) $duplicate['id'];
                    Database::lock_records( array( $other, (int) $record['id'] ) );
                    $map = $store->mapping( $other, $site, true );
                    if ( 2 !== (int) $map['local_version'] ) { throw new RuntimeException( 'Poodle changed during import.' ); }
                    $store->update( $other, array( 'slug' => 'poodle-archived-' . $other ), (int) $duplicate['version'], 'archived' );
                    Plugin::materializer()->sync( $other, $site );
                }
                $saved = $record ? $store->update( (int) $record['id'], $fields, (int) $record['version'] ) : $store->create( DogBreeds::TYPE, $fields );
                $id = (int) $saved['id'];
                Plugin::materializer()->sync( $id, $site );
                $mapping = $store->mapping( $id, $site );
                $post = (int) ( $mapping['post_id'] ?? 0 );
                if ( ! $post || ( $native && $post !== $native->ID ) ) { throw new RuntimeException( 'Failed to map original post.' ); }
                if ( $convert_seed && ( 'poodle' !== get_post_field( 'post_name', $post, 'raw' ) || $fields['title'] !== get_post_field( 'post_title', $post, 'raw' ) ) ) {
                    throw new RuntimeException( 'Could not assign the Poodle title and slug to the original post.' );
                }
                if ( ! $record ) { $store->local( $id, array(), array(), (int) $mapping['local_version'], 'publish' ); }
                update_post_meta( $post, '_dogtime_import_url', $url );
                update_post_meta( $post, '_dogtime_import_hash', $digest );
                if ( $retry ) { update_post_meta( $post, '_dogtime_pending_photos', $retry . ':' . $saved['version'] ); }
                else { delete_post_meta( $post, '_dogtime_pending_photos' ); }
                if ( ! $fields['featured_image'] ) { update_post_meta( $post, '_dogtime_linked_photo', wp_slash( $lead ) ); }
                else { delete_post_meta( $post, '_dogtime_linked_photo' ); }
            } );
            if ( $record ) { ++$updated; } else { ++$created; }
        } catch ( Throwable $e ) {
            ++$failures;
            WP_CLI::warning( $slug . ': ' . $e->getMessage() );
        } finally {
            if ( 0 === ( $index + 1 ) % 25 ) {
                wp_cache_flush_runtime();
                WP_CLI::log( sprintf( 'Checked %d of %d profiles.', $index + 1, count( $catalog ) ) );
            }
        }
    }
    $message = "DogTime breeds: $created published, $updated refreshed, $unchanged unchanged, $failures failed.";
    if ( $linked ) { $message .= ' Imported photos use DogTime URLs. No image downloads are required for the breed finder.'; }
    if ( $missing ) { $message .= " $missing images still use source links. Rerun to retry."; }
    if ( $failures || $missing ) { WP_CLI::error( $message ); }
    WP_CLI::success( $message );
} );
