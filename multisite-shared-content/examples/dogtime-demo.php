<?php
/** Run with WP-CLI against /site-e/ as a network administrator. */
use MSC\Database;
use MSC\DogBreeds;
use MSC\NetworkSites;
use MSC\Plugin;
use MSC\Schema;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { return; }
$site = get_current_blog_id();
NetworkSites::setup_dogtime( $site );
if ( ! Schema::enabled( DogBreeds::TYPE ) ) {
    WP_CLI::error( 'Enable Dog Breeds on Site E in Sites and Content Types before seeding the catalog.' );
}
Plugin::register_posts();

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$seed_dir = __DIR__ . '/dogtime';
$profiles = require $seed_dir . '/breeds.php';
$reference_profiles = json_decode( file_get_contents( $seed_dir . '/reference-profiles.json' ), true, 512, JSON_THROW_ON_ERROR );
$news = require $seed_dir . '/news.php';
$guides = require $seed_dir . '/health.php';
$credits = json_decode( file_get_contents( $seed_dir . '/photos/credits.json' ), true, 512, JSON_THROW_ON_ERROR );

Database::lock( 'dogtime-demo-' . $site, static function () use ( $site, $seed_dir, $profiles, $reference_profiles, $news, $guides, $credits ) {
    $find_seed = static function ( string $type, string $key, string $value ): int {
        $posts = get_posts( array(
            'post_type' => $type,
            'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash', 'inherit' ),
            'meta_key' => $key,
            'meta_value' => $value,
            'numberposts' => 1,
            'fields' => 'ids',
        ) );
        return (int) ( $posts[0] ?? 0 );
    };
    $paragraph = static fn( string $value ): string => '<p>' . esc_html( $value ) . '</p>';
    $photos = array();
    $store = Plugin::store();

    $legacy_values = static function ( array $profile ) use ( $paragraph ): array {
        return array( 'content' => $paragraph( $profile[9] ) )
            + array_combine( array_keys( DogBreeds::FACTS ), array_slice( $profile, 1, count( DogBreeds::FACTS ) ) )
            + array_combine( array_keys( DogBreeds::TRAITS ), array_map( 'intval', str_split( $profile[8] ) ) )
            + array_combine( DogBreeds::LEGACY_SECTIONS, array_map( $paragraph, array_slice( $profile, 10 ) ) );
    };

    foreach ( $profiles as $slug => $profile ) {
        $title = $profile[0];
        $existing = $find_seed( DogBreeds::TYPE, '_dogtime_seed_breed', $slug ) ?: (int) ( get_page_by_path( $slug, OBJECT, DogBreeds::TYPE )->ID ?? 0 );
        if ( 'toy-poodle' === $slug && ! $existing ) {
            $existing = $find_seed( DogBreeds::TYPE, '_dogtime_import_url', 'https://dogtime.com/dog-breeds/poodle' );
        }
        $reference = $reference_profiles[ $slug ];
        if ( $existing && ( $record = $store->by_post( $existing ) ) && $slug === get_post_meta( $existing, '_dogtime_seed_breed', true ) && ! get_post_meta( $existing, '_dogtime_reference_version', true ) ) {
            $legacy = $legacy_values( $profile );
            $changes = array();
            foreach ( $reference as $key => $value ) {
                if ( ! array_key_exists( $key, $record['data'] ) || $record['data'][ $key ] === ( $legacy[ $key ] ?? null ) ) {
                    $changes[ $key ] = $value;
                }
            }
            if ( $changes ) {
                $store->update( (int) $record['id'], $changes, (int) $record['version'] );
                Plugin::materializer()->sync( (int) $record['id'], $site );
            }
            update_post_meta( $existing, '_dogtime_reference_version', '1' );
        }
        if ( $existing && ( $thumbnail = get_post_thumbnail_id( $existing ) ) ) {
            $photos[ $slug ] = $thumbnail;
            continue;
        }
        $attachment = $find_seed( 'attachment', '_dogtime_seed_photo', $slug );
        if ( ! $attachment ) {
            $filename = $seed_dir . '/photos/' . $slug . '.jpg';
            $temp = wp_tempnam( $filename );
            if ( ! $temp || ! copy( $filename, $temp ) ) {
                if ( $temp ) { wp_delete_file( $temp ); }
                throw new RuntimeException( "Could not prepare the $title photo." );
            }
            try {
                $attachment = media_handle_sideload(
                    array( 'name' => 'dogtime-' . $slug . '.jpg', 'tmp_name' => $temp ),
                    0,
                    $title . ' breed photo',
                    array( 'post_name' => 'dogtime-photo-' . $slug, 'meta_input' => array( '_dogtime_seed_photo' => $slug, '_dogtime_photo_credit' => $credits[ $slug ], '_wp_attachment_image_alt' => $title ) )
                );
                if ( is_wp_error( $attachment ) ) { throw new RuntimeException( $attachment->get_error_message() ); }
            } finally {
                if ( is_file( $temp ) ) { wp_delete_file( $temp ); }
            }
        }
        $photos[ $slug ] = $attachment;
        if ( $existing ) { continue; }

        $fields = array(
            'title' => $title,
            'slug' => $slug,
            'featured_image' => array( 'attachment_id' => $attachment, 'site_id' => $site ),
        ) + $reference + $legacy_values( $profile );
        Database::transaction( static function () use ( $site, $slug, $fields, $store ) {
            $record = (int) $store->create( DogBreeds::TYPE, $fields )['id'];
            Plugin::materializer()->sync( $record, $site );
            $mapping = $store->mapping( $record, $site );
            if ( ! $mapping || ! $mapping['post_id'] ) {
                throw new RuntimeException( "Could not materialize $slug." );
            }
            $store->local( $record, array(), array(), (int) $mapping['local_version'], 'publish' );
            Database::check( update_post_meta( (int) $mapping['post_id'], '_dogtime_seed_breed', $slug ) );
            Database::check( update_post_meta( (int) $mapping['post_id'], '_dogtime_reference_version', '1' ) );
        } );
    }

    $sources = array(
        'Veterinary Manual for pet owners' => 'https://www.merckvetmanual.com/dog-owners',
        'Cornell Canine Health Center' => 'https://www.vet.cornell.edu/departments-centers-and-institutes/riney-canine-health-center',
    );
    $seed_articles = static function ( array $rows, string $category, bool $is_guide ) use ( $profiles, $photos, $find_seed, $paragraph, $sources ) {
        $category_slug = sanitize_title( $category );
        $term = term_exists( $category_slug, 'category' ) ?: wp_insert_term( $category, 'category', array( 'slug' => $category_slug ) );
        if ( is_wp_error( $term ) ) { throw new RuntimeException( $term->get_error_message() ); }
        foreach ( $rows as $offset => $row ) {
            [ $tag_list, $title, $lead, $body ] = $row;
            $slug = sanitize_title( $title );
            if ( $find_seed( 'post', '_dogtime_seed_article', $slug ) || get_page_by_path( $slug, OBJECT, 'post' ) ) { continue; }
            $breed_keys = explode( ',', $tag_list );
            $tags = array_map( static fn( $key ) => $profiles[ $key ][0], $breed_keys );
            $content = $paragraph( $lead );
            if ( $is_guide ) {
                foreach ( array( 'Signs to watch for' => $body, 'What to do' => $row[4], 'Prevention and follow-up' => $row[5] ) as $heading => $copy ) {
                    $content .= '<h2>' . esc_html( $heading ) . '</h2>' . $paragraph( $copy );
                }
            } else {
                $content .= $paragraph( $body );
            }
            $posted = current_datetime()->modify( '-' . ( $is_guide ? $offset * 2 + 1 : $offset ) . ' days' );
            $id = wp_insert_post( wp_slash( array(
                'post_type' => 'post',
                'post_name' => $slug,
                'post_status' => 'publish',
                'post_title' => $title,
                'post_excerpt' => $lead,
                'post_content' => $content,
                'post_date' => $posted->format( 'Y-m-d H:i:s' ),
                'post_category' => array( (int) $term['term_id'] ),
                'tags_input' => $tags,
                'meta_input' => array(
                    '_dogtime_seed_article' => $slug,
                    '_evolve_demo_content' => '1',
                    '_dogtime_article_kind' => $is_guide ? 'guide' : 'sample-news',
                    '_dogtime_guide_sources' => $is_guide ? $sources : array(),
                    '_thumbnail_id' => $photos[ $breed_keys[0] ],
                ),
            ) ), true );
            if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
        }
    };
    $seed_articles( $news, 'Dog News', false );
    $seed_articles( $guides, 'Health Guides', true );
    delete_option( 'msc_dogtime_rail_categories' );
    \MSC\DogBreeds::upgrade_article_rails();

    $preview_slug = 'doberman-pinscher-preview';
    if ( ! $find_seed( 'page', '_dogtime_seed_preview', $preview_slug ) && ! get_page_by_path( $preview_slug ) ) {
        $breed = $find_seed( DogBreeds::TYPE, '_dogtime_seed_breed', 'doberman-pinscher' ) ?: ( get_page_by_path( 'doberman-pinscher', OBJECT, DogBreeds::TYPE )->ID ?? 0 );
        $preview = wp_insert_post( wp_slash( array(
            'post_type' => 'page',
            'post_title' => 'Doberman Pinscher',
            'post_name' => $preview_slug,
            'post_status' => 'publish',
            'post_content' => file_get_contents( $seed_dir . '/doberman-preview.html' ),
            'page_template' => 'template-dogtime-breed-preview.php',
            'meta_input' => array( '_dogtime_seed_preview' => $preview_slug, '_dogtime_preview_breed' => $breed ),
        ) ), true );
        if ( is_wp_error( $preview ) ) { throw new RuntimeException( $preview->get_error_message() ); }
    }
} );

$GLOBALS['wp_rewrite']->init();
flush_rewrite_rules( false );
delete_option( 'msc_flush_rewrite' );
WP_CLI::success( 'Site E is ready with ' . count( $profiles ) . ' breeds, ' . count( $news ) . ' sample news posts, and ' . count( $guides ) . ' health guides. ' . home_url( '/' ) );
