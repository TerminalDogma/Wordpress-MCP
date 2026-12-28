<?php
/** Present six sourced stories at points when coverage was still developing. */
use MSC\{Database, EditorialCoverage, HomepageLayout};

if ( 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
	WP_CLI::error( 'Run the coverage example as a network administrator on the local installation.' );
}
$sites = get_sites( array( 'network_id' => get_current_network_id(), 'path__in' => array( '/realitytea/', '/site-f/' ), 'number' => 1, 'fields' => 'ids' ) );
if ( ! $sites ) {
	WP_CLI::error( 'Set up Reality Tea before adding the coverage examples.' );
}

switch_to_blog( (int) $sites[0] );
try {
	EditorialCoverage::register();
	if ( ! post_type_exists( EditorialCoverage::TYPE ) ) {
		WP_CLI::error( 'The Reality Tea homepage must be enabled first.' );
	}

	Database::lock( 'reality-tea-baking-school-coverage-demo', static function (): void {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$fixture = require __DIR__ . '/realitytea-developing-stories.php';
		$snapshots = require __DIR__ . '/realitytea-active-coverage.php';
		$artwork = wp_get_theme( 'msc-screening-room' )->get_stylesheet_directory() . '/assets/realitytea/coverage/';
		$find = static function ( string $type, string $key ): int {
			$ids = get_posts( array(
				'post_type' => $type, 'post_status' => array_values( get_post_stati() ), 'numberposts' => 1, 'fields' => 'ids',
				'meta_key' => '_msc_editorial_coverage_demo', 'meta_value' => $key, 'msc_cs_d_include_samples' => true,
			) );
			return (int) ( $ids[0] ?? 0 );
		};
		$post = static function ( array $data ): int {
			$id = wp_insert_post( wp_slash( $data ), true );
			if ( ! $id || is_wp_error( $id ) ) {
				throw new RuntimeException( is_wp_error( $id ) ? $id->get_error_message() : 'WordPress did not save the sample.' );
			}
			return $id;
		};
		$attach = static function ( string $key, string $title ) use ( $find, $artwork ): int {
			$saved = $find( 'attachment', $key );
			if ( $saved ) {
				return $saved;
			}
			$source = $artwork . $key . '.webp';
			if ( ! is_readable( $source ) ) {
				throw new RuntimeException( 'Missing coverage artwork for ' . $key . '.' );
			}
			$upload = wp_upload_bits( 'coverage-' . $key . '.webp', null, file_get_contents( $source ) );
			if ( $upload['error'] ) {
				throw new RuntimeException( $upload['error'] );
			}
			$id = wp_insert_attachment( array(
				'post_title' => $title,
				'post_mime_type' => 'image/webp',
				'meta_input' => array(
					'_msc_editorial_coverage_demo' => $key,
					'_msc_manual_image_source' => array( 'credit' => 'Editorial illustration prepared for the Reality Tea demo' ),
				),
			), $upload['file'], 0, true );
			if ( is_wp_error( $id ) || ! $id ) {
				wp_delete_file( $upload['file'] );
				throw new RuntimeException( 'WordPress did not attach the coverage artwork.' );
			}
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
			return $id;
		};

		$news = term_exists( 'news', 'category' ) ?: wp_insert_term( 'News', 'category', array( 'slug' => 'news' ) );
		if ( is_wp_error( $news ) ) {
			throw new RuntimeException( $news->get_error_message() );
		}
		$paragraphs = static fn( array $copy ): string => wpautop( implode( "\n\n", array_map( 'esc_html', $copy ) ) );
		$hubs = array();
		$migrating_archive = false;
		foreach ( $fixture as $slug => $story ) {
			$snapshot = $snapshots[ $slug ];
			$active_copy = $paragraphs( $snapshot['overview'] );
			$articles = array_merge( $story['articles'], $snapshot['articles'] );
			$active_articles = array_values( array_filter( $articles, static fn( array $article ): bool => $article[2] <= $snapshot['as_of'] ) );
			$secondary_art_keys = array_column( $snapshot['articles'], 0 );
			$sources = array_values( array_intersect_key( $story['sources'], array_flip( array_column( $active_articles, 3 ) ) ) );
			$cover_key = $snapshot['cover'] ?? $slug;
			$cover = $attach( $cover_key, $story['title'] . ' — editorial illustration' );
			$update_art = $attach( $slug . '-update', $story['title'] . ' — context illustration' );
			$hub = $find( EditorialCoverage::TYPE, $slug );
			if ( ! $hub ) {
				$hub = $post( array(
					'post_type' => EditorialCoverage::TYPE, 'post_status' => 'draft', 'post_name' => $slug,
					'post_title' => $story['title'], 'post_excerpt' => $snapshot['deck'], 'post_content' => $active_copy,
					'meta_input' => array(
						'_msc_editorial_coverage_demo' => $slug,
						'_thumbnail_id' => $cover,
						EditorialCoverage::ARCHIVE_SOURCES => $sources,
					),
				) );
			}
			$tag = term_exists( $slug, 'post_tag' ) ?: wp_insert_term( $story['title'], 'post_tag', array( 'slug' => $slug ) );
			if ( is_wp_error( $tag ) ) {
				throw new RuntimeException( $tag->get_error_message() );
			}
			$tag_id = (int) $tag['term_id'];
			$hub_url = get_post_permalink( $hub, false, true );
			$article_content = static function ( string $lead, string $detail, bool $embed ) use ( $paragraphs, $hub_url, $hub ): string {
				$content = $paragraphs( array( $lead, $detail ) ) . '<p><a href="' . esc_url( $hub_url ) . '">Read the full coverage.</a></p>';
				return $embed ? $content . "\n<!-- wp:msc/coverage-timeline " . wp_json_encode( array( 'id' => $hub ) ) . ' /-->' : $content;
			};
			$seeded = (int) get_post_meta( $hub, '_msc_editorial_demo_seeded', true );
			$migrating_archive = $migrating_archive || 1 === $seeded;
			$article_ids = $archive_milestones = $outcomes = array();
			foreach ( $articles as $index => list( $key, $was_milestone, $on, $source_key, $title, $lead, $detail ) ) {
				$article_key = $slug . '-' . $key;
				$id = $find( 'post', $article_key );
				if ( $was_milestone && $id ) {
					$archive_milestones[] = $id;
				}
				if ( $on > $snapshot['as_of'] ) {
					if ( $id && $title === get_post_field( 'post_title', $id, 'raw' ) && $lead === get_post_field( 'post_excerpt', $id, 'raw' ) ) {
						$outcomes[] = $id;
					}
					continue;
				}
				$original_content = $article_content( $lead, $detail, 0 === $index );
				$excerpt = $snapshot['updates'][ $key ]['lead'] ?? $lead;
				$body = $snapshot['updates'][ $key ]['detail'] ?? $detail;
				$content = $article_content( $excerpt, $body, 0 === $index );
				if ( ! $id ) {
					$date = new DateTimeImmutable( $on, wp_timezone() );
					// On the same date, the original reports sort ahead of the added explainers.
					$original_count = count( $story['articles'] );
					$date = $index < $original_count ? $date->setTime( 9 + $index, 0 ) : $date->setTime( 8, $index - $original_count );
					$id = $post( array(
						'post_type' => 'post', 'post_status' => 'publish', 'post_name' => $article_key,
						'post_title' => $title, 'post_excerpt' => $excerpt, 'post_content' => $content,
						'post_date' => $date->format( 'Y-m-d H:i:s' ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $date->getTimestamp() ),
						'post_category' => array( (int) $news['term_id'] ),
						'meta_input' => array(
							'_msc_editorial_coverage_demo' => $article_key,
							'_evolve_demo_content' => '1',
							'_thumbnail_id' => in_array( $key, $secondary_art_keys, true ) ? $update_art : $cover,
							EditorialCoverage::ARCHIVE_SOURCES => array( $story['sources'][ $source_key ] ),
						),
					) );
					$tagged = wp_set_post_tags( $id, array( $tag_id ) );
					if ( is_wp_error( $tagged ) ) {
						throw new RuntimeException( $tagged->get_error_message() );
					}
				} elseif ( 1 === $seeded && $content !== $original_content && $original_content === get_post_field( 'post_content', $id, 'raw' ) && $lead === get_post_field( 'post_excerpt', $id, 'raw' ) ) {
					$result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_excerpt' => $excerpt, 'post_content' => $content ) ), true );
					if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
				}
				$article_ids[ $key ] = $id;
			}
			$milestones = array_map( static fn( string $key ): int => $article_ids[ $key ], $snapshot['milestones'] );

			// Only publish newly seeded hubs. Repeat runs keep drafts, removals, and editorial choices.
			if ( ! $seeded && 'draft' === get_post_status( $hub ) ) {
				update_post_meta( $hub, EditorialCoverage::STORIES, $milestones );
				update_post_meta( $hub, EditorialCoverage::STORY_TAG, $tag_id );
				update_post_meta( $hub, EditorialCoverage::PROMO_TITLE, $snapshot['headline'] );
				update_post_meta( $hub, EditorialCoverage::TOPIC_KIND, $story['kind'] );
				update_post_meta( $hub, EditorialCoverage::TOPIC_STATUS, $snapshot['status'] );
				$result = wp_update_post( array( 'ID' => $hub, 'post_status' => 'publish' ), true );
				if ( is_wp_error( $result ) ) {
					throw new RuntimeException( $result->get_error_message() );
				}
				update_post_meta( $hub, '_msc_editorial_demo_seeded', 3 );
			} elseif ( 1 === $seeded && 'publish' === get_post_status( $hub ) ) {
				$changes = array();
				$archive_copy = '<p><em>From the archive · ' . esc_html( $story['period'] ) . '</em></p>' . $paragraphs( $story['overview'] );
				if ( $archive_copy === get_post_field( 'post_content', $hub, 'raw' ) ) { $changes['post_content'] = $active_copy; }
				if ( $story['deck'] === get_post_field( 'post_excerpt', $hub, 'raw' ) ) { $changes['post_excerpt'] = $snapshot['deck']; }
				if ( $changes ) {
					$result = wp_update_post( wp_slash( array( 'ID' => $hub ) + $changes ), true );
					if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
				}

				// Upgrade the original package as a unit, leaving a customized timeline or tag alone.
				$original_ids = array_map( 'absint', (array) get_post_meta( $hub, EditorialCoverage::STORIES, true ) );
				if ( $archive_milestones === $original_ids && $tag_id === (int) get_post_meta( $hub, EditorialCoverage::STORY_TAG, true ) ) {
					foreach ( $outcomes as $id ) {
						// Later reports retain their URLs and other tags, outside this demo's active feed.
						$result = wp_remove_object_terms( $id, array( $tag_id ), 'post_tag' );
						if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
					}
					if ( array_values( $story['sources'] ) === get_post_meta( $hub, EditorialCoverage::ARCHIVE_SOURCES, true ) ) {
						update_post_meta( $hub, EditorialCoverage::ARCHIVE_SOURCES, $sources );
					}
					update_post_meta( $hub, EditorialCoverage::STORIES, $milestones );
				}
				foreach ( array( EditorialCoverage::PROMO_TITLE => 'headline', EditorialCoverage::TOPIC_STATUS => 'status' ) as $meta => $field ) {
					if ( $story[ $field ] === get_post_meta( $hub, $meta, true ) ) {
						update_post_meta( $hub, $meta, $snapshot[ $field ] );
					}
				}
			}
			if ( in_array( $seeded, array( 1, 2 ), true ) && 'publish' === get_post_status( $hub ) ) {
				// Refresh only stock card copy and artwork. Editors may have changed either independently.
				if ( $snapshot['previous_headline'] === get_post_meta( $hub, EditorialCoverage::PROMO_TITLE, true ) ) {
					update_post_meta( $hub, EditorialCoverage::PROMO_TITLE, $snapshot['headline'] );
				}
				$previous_cover = $cover_key !== $slug ? $find( 'attachment', $slug ) : 0;
				if ( $previous_cover && $previous_cover === get_post_thumbnail_id( $hub ) ) {
					update_post_meta( $hub, '_thumbnail_id', $cover );
				}
				update_post_meta( $hub, '_msc_editorial_demo_seeded', 3 );
			}
			$hubs[] = $hub;
			WP_CLI::log( get_permalink( $hub ) );
		}

		// Keep curated boards intact and refresh the heading used by the previous sample lineup.
		$older = array_map( static fn( string $slug ): int => $find( EditorialCoverage::TYPE, $slug ), array(
			'alex-cho-baking-school', 'weekend-bakeoff-finale-format', 'amara-vale-divorce', 'last-table-walkout',
			'juno-reyes-tour-evacuation', 'house-of-glass-reunion-boycott', 'alliance-vote-leak', 'mira-sol-masters-dispute',
		) );
		$saved = get_option( EditorialCoverage::TEA_OPTION, false );
		$selected = array_filter( array_map( 'absint', (array) $saved ) );
		if ( false === $saved || ( $selected && ! array_diff( $selected, $older ) ) ) {
			update_option( EditorialCoverage::TEA_OPTION, $hubs, false );
			$selected = $hubs;
		}
		if ( $migrating_archive && 'From the Archive' === get_option( EditorialCoverage::TEA_HEADING ) && $selected && ! array_diff( $selected, $hubs ) ) {
			delete_option( EditorialCoverage::TEA_HEADING );
		}

		// The earlier demo put the baking school timeline directly above the cards.
		$old_baking = $older[0];
		$default = HomepageLayout::settings( 'f', array() );
		$old_layout = HomepageLayout::settings( 'f', array( 'spotlight' => $old_baking ) );
		if ( $old_baking && $old_layout !== $default && HomepageLayout::settings( 'f' ) === $old_layout ) {
			update_option( HomepageLayout::OPTION, $default, false );
		}
		WP_CLI::success( 'Six Reality Tea developing-story hubs and 48 sourced articles are ready.' );
	} );
} finally {
	restore_current_blog();
}
