<?php
/** Publish six fictional developing stories on the local Reality Tea demo. */
use MSC\{Database, EditorialCoverage, HomepageLayout};

if ( 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_network_options' ) ) {
	WP_CLI::error( 'Run the coverage example as a network administrator on the local installation.' );
}
$sites = get_sites( array( 'network_id' => get_current_network_id(), 'path' => '/site-f/', 'number' => 1, 'fields' => 'ids' ) );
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
				'meta_input' => array( '_msc_editorial_coverage_demo' => $key ),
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
		$hubs = array();
		foreach ( $fixture as $slug => $story ) {
			$cover = $attach( $slug, $story['title'] . ' — fictional illustration' );
			$update_art = $attach( $slug . '-update', $story['title'] . ' — follow-up illustration' );
			$hub = $find( EditorialCoverage::TYPE, $slug );
			if ( ! $hub ) {
				$hub = $post( array(
					'post_type' => EditorialCoverage::TYPE, 'post_status' => 'draft', 'post_name' => $slug,
					'post_title' => $story['title'], 'post_excerpt' => $story['deck'],
					'post_content' => '<p><em>Fictional sample coverage for the Reality Tea demo.</em></p>' . wpautop( implode( "\n\n", array_map( 'esc_html', $story['overview'] ) ) ),
					'meta_input' => array( '_msc_editorial_coverage_demo' => $slug, '_thumbnail_id' => $cover ),
				) );
			}
			$tag = term_exists( $slug, 'post_tag' ) ?: wp_insert_term( $story['title'], 'post_tag', array( 'slug' => $slug ) );
			if ( is_wp_error( $tag ) ) {
				throw new RuntimeException( $tag->get_error_message() );
			}
			$tag_id = (int) $tag['term_id'];
			$hub_url = get_post_permalink( $hub, false, true );
			$milestones = array();
			$article_count = count( $story['articles'] );
			foreach ( $story['articles'] as $index => list( $key, $milestone, $title, $lead, $detail ) ) {
				$article_key = $slug . '-' . $key;
				$id = $find( 'post', $article_key );
				if ( ! $id ) {
					$days_ago = ( $article_count - $index - 1 ) * 2;
					$date = current_datetime()->modify( '-' . $days_ago . ' days' )->modify( '-1 hour' );
					$content = '<p><em>Fictional news article for the Reality Tea demo.</em></p>' . wpautop( esc_html( $lead ) . "\n\n" . esc_html( $detail ) );
					$content .= '<p><a href="' . esc_url( $hub_url ) . '">Read the full coverage.</a></p>';
					if ( 0 === $index ) {
						$content .= "\n<!-- wp:msc/coverage-timeline " . wp_json_encode( array( 'id' => $hub ) ) . " /-->";
					}
					$id = $post( array(
						'post_type' => 'post', 'post_status' => 'publish', 'post_name' => $article_key,
						'post_title' => $title, 'post_excerpt' => $lead, 'post_content' => $content,
						'post_date' => $date->format( 'Y-m-d H:i:s' ), 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $date->getTimestamp() ),
						'post_category' => array( (int) $news['term_id'] ),
						'meta_input' => array( '_msc_editorial_coverage_demo' => $article_key, '_thumbnail_id' => $index >= $article_count - 2 ? $update_art : $cover ),
					) );
					$tagged = wp_set_post_tags( $id, array( $tag_id ) );
					if ( is_wp_error( $tagged ) ) {
						throw new RuntimeException( $tagged->get_error_message() );
					}
				}
				if ( $milestone ) {
					$milestones[] = $id;
				}
			}

			// Set editorial fields once. Future runs keep editors' choices, including drafts and removals.
			if ( ! get_post_meta( $hub, '_msc_editorial_demo_seeded', true ) && 'draft' === get_post_status( $hub ) ) {
				update_post_meta( $hub, EditorialCoverage::STORIES, $milestones );
				update_post_meta( $hub, EditorialCoverage::STORY_TAG, $tag_id );
				update_post_meta( $hub, EditorialCoverage::PROMO_TITLE, $story['headline'] );
				update_post_meta( $hub, EditorialCoverage::TOPIC_KIND, $story['kind'] );
				update_post_meta( $hub, EditorialCoverage::TOPIC_STATUS, $story['status'] );
				$result = wp_update_post( array( 'ID' => $hub, 'post_status' => 'publish' ), true );
				if ( is_wp_error( $result ) ) {
					throw new RuntimeException( $result->get_error_message() );
				}
				update_post_meta( $hub, '_msc_editorial_demo_seeded', 1 );
			}
			$hubs[] = $hub;
			WP_CLI::log( get_permalink( $hub ) );
		}

		// Upgrade the old two-card sample and keep any selection that includes a custom hub.
		$old_baking = $find( EditorialCoverage::TYPE, 'alex-cho-baking-school' );
		$old_finale = $find( EditorialCoverage::TYPE, 'weekend-bakeoff-finale-format' );
		$saved = get_option( EditorialCoverage::TEA_OPTION, false );
		$selected = array_filter( array_map( 'absint', (array) $saved ) );
		if ( false === $saved || ( $selected && ! array_diff( $selected, array( $old_baking, $old_finale ) ) ) ) {
			update_option( EditorialCoverage::TEA_OPTION, $hubs, false );
			add_option( EditorialCoverage::TEA_HEADING, 'Developing Stories', '', false );
		}

		// The earlier demo put the baking school timeline directly above the cards.
		$default = HomepageLayout::settings( 'f', array() );
		$old_layout = HomepageLayout::settings( 'f', array( 'spotlight' => $old_baking ) );
		if ( $old_baking && $old_layout !== $default && HomepageLayout::settings( 'f' ) === $old_layout ) {
			update_option( HomepageLayout::OPTION, $default, false );
		}
		WP_CLI::success( 'Six Reality Tea coverage hubs and 48 fictional news articles are ready.' );
	} );
} finally {
	restore_current_blog();
}
