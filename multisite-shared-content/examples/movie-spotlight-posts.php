<?php
/** Publish the ComingSoon sample posts used to exercise movie coverage and Topic Spotlight. */
use MSC\{ArticleMentions, Database, EditorialCoverage, TopicSpotlight};

if ( 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
	WP_CLI::error( 'Run this example as a network administrator on a local installation.' );
}

$sites = get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0, 'fields' => 'ids', 'deleted' => 0, 'archived' => 0, 'spam' => 0 ) );
$sites = array_values( array_filter( $sites, static fn( $id ): bool => 'a' === get_blog_option( (int) $id, 'msc_site_identity' ) ) );
if ( 1 !== count( $sites ) ) { WP_CLI::error( 'Set up one ComingSoon site before importing these posts.' ); }

switch_to_blog( (int) $sites[0] );
try {
	Database::lock( 'movie-spotlight-posts:' . get_current_blog_id(), static function (): void {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$groups = json_decode( file_get_contents( __DIR__ . '/movie-spotlight-posts.json' ), true, 24, JSON_THROW_ON_ERROR );
		$films = array();
		foreach ( $groups as $key => $group ) {
			$post = get_page_by_path( $key, OBJECT, 'msc_movie' );
			$film = $post ? TopicSpotlight::title( $post->ID ) : null;
			if ( ! $film ) {
				// Exact title matches support edited slugs and the previously seeded Doomsday preview.
				$matches = get_posts( array( 'post_type' => 'msc_movie', 'post_status' => 'publish', 'has_password' => false,
					'title' => $group['title'], 'numberposts' => 5, 'orderby' => 'ID', 'order' => 'ASC',
				) );
				foreach ( $matches as $match ) {
					$candidate = TopicSpotlight::title( $match->ID );
					if ( ! $candidate ) { continue; }
					$film = $candidate;
					if ( 'avengers-doomsday-takeover-preview' !== $match->post_name ) { break; }
				}
			}
			if ( ! $film ) { throw new RuntimeException( 'Publish ' . $group['title'] . ' on ComingSoon first.' ); }
			$films[ $key ] = $film;
		}

		$wide_thumbnail = static function ( array $film ): int {
			$data = $film['data'];
			$fields = array_merge( array( $data['featured_image'] ?? array(), $data['poster'] ?? array() ), (array) ( $data['promotional_images'] ?? array() ) );
			foreach ( $fields as $ref ) {
				if ( ! is_array( $ref ) || (int) ( $ref['site_id'] ?? 0 ) !== get_current_blog_id() ) { continue; }
				$id = (int) ( $ref['attachment_id'] ?? 0 );
				$size = wp_get_attachment_metadata( $id );
				if ( ! empty( $size['height'] ) && (int) ( $size['width'] ?? 0 ) >= 600 && abs( $size['width'] * 9 - $size['height'] * 16 ) <= 8 && 'publish' === get_post_status( $id ) ) {
					return $id;
				}
			}
			return 0;
		};
		$check = static function ( $value ) {
			if ( is_wp_error( $value ) ) { throw new RuntimeException( $value->get_error_message() ); }
			return $value;
		};
		$artwork_key = '_msc_movie_spotlight_art';
		$install_artwork = static function ( array $article ) use ( $artwork_key, $check ): int {
			$slug = $article['slug'];
			$ids = get_posts( array(
				'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'numberposts' => -1,
				'meta_key' => $artwork_key, 'meta_value' => $slug, 'orderby' => 'ID', 'order' => 'ASC',
			) );
			foreach ( $ids as $id ) {
				$path = get_attached_file( $id );
				if ( ! $path || ! is_readable( $path ) || ! wp_attachment_is_image( $id ) ) { continue; }
				if ( ! wp_get_attachment_metadata( $id ) ) {
					wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $path ) );
				}
				return (int) $id;
			}

			$file = __DIR__ . '/movie-spotlight-art/' . $slug . '.webp';
			$size = is_readable( $file ) ? wp_getimagesize( $file ) : false;
			if ( ! $size || 'image/webp' !== $size['mime'] || $size[0] * 9 !== $size[1] * 16 ) {
				throw new RuntimeException( 'Missing or invalid widescreen artwork for ' . $slug . '.' );
			}
			$temp = wp_tempnam( $file );
			try {
				if ( ! $temp || ! copy( $file, $temp ) ) { throw new RuntimeException( 'Could not read the artwork for ' . $slug . '.' ); }
				$id = $check( media_handle_sideload( array( 'name' => basename( $file ), 'tmp_name' => $temp ), 0, $article['title'] . ' — editorial illustration', array(
					'meta_input' => array( $artwork_key => $slug ),
				) ) );
				if ( ! $id ) { throw new RuntimeException( 'Could not save the artwork for ' . $slug . '.' ); }
				return (int) $id;
			} finally {
				if ( $temp && is_file( $temp ) ) { wp_delete_file( $temp ); }
			}
		};
		$featured_artwork = static function ( int $post_id, array $article, string $film_key, int $legacy_art, bool $unedited ) use ( $install_artwork, $artwork_key ): bool {
			$current = (int) get_post_thumbnail_id( $post_id );
			if ( $current && wp_attachment_is_image( $current ) ) {
				$is_seeded_art = $article['slug'] === get_post_meta( $current, $artwork_key, true );
				$legacy_demo = match ( $film_key ) {
					'iron-man' => 'Iron Man editorial preview workshop concept' === get_post_field( 'post_title', $current ) &&
						(bool) preg_match( '/^iron-man-workshop-concept(?:-[0-9]+)*\.png$/D', wp_basename( (string) get_attached_file( $current ) ) ),
					'avengers-doomsday' => 'doomsday-wallpaper.webp' === get_post_meta( $current, '_sat_demo_asset', true ),
					default => false,
				};
				// Identify the original shared artwork by its demo metadata. On customized installs,
				// only use the old catalog-image fallback to identify otherwise untouched samples.
				$needs_refresh = $is_seeded_art
					? ! is_readable( get_attached_file( $current ) ?: '' ) || ! wp_get_attachment_metadata( $current )
					: $legacy_demo || ( $unedited && $current === $legacy_art );
				if ( ! $needs_refresh ) { return false; }
			}
			$id = $install_artwork( $article );
			wp_cache_delete( $post_id, 'post_meta' );
			if ( $current !== (int) get_post_thumbnail_id( $post_id ) ) { return false; }
			if ( ! set_post_thumbnail( $post_id, $id ) && $id !== (int) get_post_thumbnail_id( $post_id ) ) {
				throw new RuntimeException( 'Could not set the featured image for ' . $article['slug'] . '.' );
			}
			return true;
		};
		$find = static function ( string $field, string $slug ): int {
			$posts = get_posts( array( 'post_type' => 'post', 'post_status' => array_keys( get_post_stati() ), 'numberposts' => 1,
				'fields' => 'ids', 'meta_key' => $field, 'meta_value' => $slug, 'cache_results' => false, 'msc_cs_d_include_samples' => true,
			) );
			return (int) ( $posts[0] ?? 0 );
		};
		$finish = static function ( int $post_id, string $slug ): void {
			if ( ! update_post_meta( $post_id, '_msc_movie_spotlight_example', $slug ) ) {
				throw new RuntimeException( 'Could not record the completed sample ' . $slug . '.' );
			}
			delete_post_meta( $post_id, '_msc_movie_spotlight_pending' );
		};
		foreach ( $groups as $key => $group ) {
			$film = $films[ $key ];
			$legacy_art = $wide_thumbnail( $film );
			$added = 0;
			$illustrated = 0;
			foreach ( $group['articles'] as $article ) {
				$slug = $article['slug'];
				$content = wpautop( implode( "\n\n", array_map( 'esc_html', $article['paragraphs'] ) ) );
				$complete = $find( '_msc_movie_spotlight_example', $slug );
				if ( $complete ) {
					$existing = get_post( $complete );
					if ( ! $existing || 'trash' === $existing->post_status ) { continue; }
					$unedited = ! get_post_meta( $complete, '_edit_last', true ) && $article['title'] === $existing->post_title &&
						$article['excerpt'] === $existing->post_excerpt && $content === $existing->post_content;
					if ( $featured_artwork( $complete, $article, $key, $legacy_art, $unedited ) ) { ++$illustrated; }
					continue;
				}
				$post_id = $find( '_msc_movie_spotlight_pending', $slug );
				if ( $post_id ) {
					$draft = get_post( $post_id );
					if ( 'draft' !== $draft->post_status || get_post_meta( $post_id, '_edit_last', true ) ||
						get_post_meta( $post_id, '_msc_article_titles_configured', true ) || $article['title'] !== $draft->post_title ||
						$article['excerpt'] !== $draft->post_excerpt || $content !== $draft->post_content ) {
						// A previous run published it, or an editor took over the sample.
						$finish( $post_id, $slug );
						continue;
					}
				}

				if ( ! $post_id ) {
					$topic = 'Features' === $article['category'] ? 'Movies' : $article['category'];
					$category = term_exists( $topic, 'category' ) ?: $check( wp_insert_term( $topic, 'category' ) );
					$sources = array_map( static fn( string $url ): array => array( 'attribution' => 'Marvel', 'url' => $url ), $article['sources'] ?? array( $group['source'] ) );
					$post_id = $check( wp_insert_post( wp_slash( array(
						'post_type' => 'post', 'post_status' => 'draft', 'post_name' => $slug,
						'post_title' => $article['title'], 'post_excerpt' => $article['excerpt'],
						'post_content' => $content,
						'post_category' => array( (int) $category['term_id'] ),
						'meta_input' => array( '_evolve_demo_content' => '1', '_msc_movie_spotlight_pending' => $slug, EditorialCoverage::ARCHIVE_SOURCES => $sources ),
					) ), true ) );
					if ( ! $post_id ) { throw new RuntimeException( 'Could not create ' . $article['title'] . '.' ); }
				}

				// An interrupted run can resume this draft in place before assigning its completed marker.
				$check( wp_set_object_terms( $post_id, array( $film['uuid'] ), ArticleMentions::TAXONOMY ) );
				$check( wp_set_post_tags( $post_id, array( $group['title'] ) ) );
				if ( $featured_artwork( $post_id, $article, $key, $legacy_art, true ) ) { ++$illustrated; }
				if ( ! $check( wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ), true ) ) ) {
					throw new RuntimeException( 'Could not publish ' . $article['title'] . '.' );
				}
				$finish( $post_id, $slug );
				++$added;
			}
			WP_CLI::log( sprintf( '%s articles added (%d), featured images set (%d).', $group['title'], $added, $illustrated ) );
		}
	} );
} finally {
	restore_current_blog();
}
WP_CLI::success( 'ComingSoon movie spotlight samples are ready.' );
