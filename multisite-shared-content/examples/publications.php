<?php
/** Import the reviewed article snapshot on a local subdirectory network only. */
use MSC\{BabyNames, Database, NetworkSites, Publications, Schema};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'local' !== wp_get_environment_type() || ! is_multisite()
	|| is_subdomain_install() || '/' !== get_network()->path || ! is_main_site() || ! current_user_can( 'manage_network_options' ) ) {
	throw new RuntimeException( 'Run on the local network root as a network administrator.' );
}

final class LocalPublicationImport {
	private ZipArchive $archive;
	private array $articles = array();
	private bool $baby_names = false;
	private ?LocalNameCollection $collection = null;
	private bool $supplement = false;
	private array $existing = array();
	private array $moves = array();

	public function __construct( string $file ) {
		$this->archive = new ZipArchive();
		if ( true !== $this->archive->open( $file, ZipArchive::RDONLY ) ) {
			throw new RuntimeException( 'Provide the publication snapshot ZIP.' );
		}
	}

	private function read( string $file ): string {
		$stat = $this->archive->statName( $file );
		if ( ! $stat || $stat['size'] > 8 * MB_IN_BYTES || ! $stat['size'] ) {
			throw new RuntimeException( "Missing or oversized snapshot file: $file" );
		}
		return $this->archive->getFromName( $file );
	}

	private function profiles(): array {
		$profiles = Publications::profiles();
		return $this->baby_names ? array_intersect_key( $profiles, array_flip( BabyNames::SITES ) ) : $profiles;
	}

	/** Validate all paths, identities, articles and images before the first change. */
	private function check(): void {
		foreach ( get_sites( array( 'network_id' => get_current_network_id(), 'number' => 0 ) ) as $site ) {
			$key = NetworkSites::key( $site->path );
			if ( ! $key ) { continue; }
			$id = (int) $site->blog_id;
			if ( isset( $this->existing[ $key ] ) || $site->domain !== get_network()->domain || $site->deleted || $site->archived || $site->spam
				|| $key !== get_blog_option( $id, 'msc_site_identity' )
				|| ( Publications::has( $key ) && ! get_blog_option( $id, 'msc_snapshot_site' ) ) ) {
				throw new RuntimeException( "Check the site already at {$site->path}. No changes made." );
			}
			$this->existing[ $key ] = $id;
			if ( isset( Publications::ORIGINAL[ $key ] ) && "/site-$key/" === $site->path ) {
				$this->moves[ $id ] = '/' . Publications::ORIGINAL[ $key ] . '/';
			}
		}
		if ( array_diff_key( Publications::ORIGINAL, $this->existing ) ) {
			throw new RuntimeException( 'Complete the original seven-site setup first.' );
		}
		if ( false !== $this->archive->locateName( 'collection.json' ) ) {
			$manifest = json_decode( $this->read( 'collection.json' ), true, 16, JSON_THROW_ON_ERROR );
			$this->baby_names = 'baby-names-v1' === ( $manifest['collection'] ?? null );
			if ( ! $this->baby_names && 'features-guides-v1' !== ( $manifest['collection'] ?? null ) ) {
				throw new RuntimeException( 'Unrecognized publication collection.' );
			}
			$this->supplement = true;
			if ( $this->moves || array_diff_key( $this->profiles(), $this->existing ) ) {
				throw new RuntimeException( 'Import wordpress-publications.zip first. This collection extends the ten existing publications.' );
			}
		}
		$count = $this->supplement ? 12 : 40;
		foreach ( $this->profiles() as $key => $profile ) {
			if ( $this->baby_names ) { $count = 'mamaslatinas' === $key ? 13 : 12; }
			$rows = json_decode( $this->read( "$key/articles.json" ), true, 64, JSON_THROW_ON_ERROR );
			if ( ! is_array( $rows ) || $count !== count( $rows ) || $count !== count( array_unique( array_column( $rows, 'id' ) ) )
				|| $count !== count( array_unique( array_column( $rows, 'slug' ) ) ) ) {
				throw new RuntimeException( "Expected $count distinct posts for $key." );
			}
			if ( $this->supplement && ! $this->baby_names ) {
				$types = array_count_values( array_column( $rows, 'format' ) );
				if ( 6 !== ( $types['features'] ?? 0 ) || 6 !== ( $types['guides'] ?? 0 ) ) {
					throw new RuntimeException( "Expected six features and six guides for $key." );
				}
			}
			foreach ( $rows as $row ) {
				$id = (int) $row['id'];
				$section = trim( dirname( wp_parse_url( $row['url'], PHP_URL_PATH ) ), '/' );
				$path = strtr( $profile['structure'], array( '%post_id%' => (string) $id, '%postname%' => $row['slug'], '%category%' => $section ) );
				if ( $id <= 3 || ! preg_match( '~^[a-z0-9_-]+(?:/[a-z0-9_-]+)?$~D', $section ) || ! preg_match( '/^[a-z0-9_-]+$/D', $row['slug'] )
					|| ! $row['title'] || ! trim( wp_strip_all_tags( $row['content'] ) ) || ! strtotime( $row['date'] ) || ! strtotime( $row['utc'] )
					|| $row['url'] !== untrailingslashit( $profile['source'] ) . $path || ! in_array( $row['ext'], array( 'jpg', 'png', 'webp' ), true ) ) {
					throw new RuntimeException( "Invalid article or source URL for $key #$id." );
				}
				$bytes = $this->read( "$key/$id.{$row['ext']}" );
				$image = getimagesizefromstring( $bytes );
				if ( ! $image || $image[0] * $image[1] > 24000000 || $image['mime'] !== wp_check_filetype( "image.{$row['ext']}" )['type']
					|| ! hash_equals( $row['sha256'], hash( 'sha256', $bytes ) ) ) {
					throw new RuntimeException( "Invalid featured image for $key #$id." );
				}
				if ( $this->supplement ) {
					$topics = array_column( array_filter( $row['terms'], static fn( $term ) => 'category' === $term['taxonomy'] ), 'path', 'slug' );
					if ( ! in_array( $topics[ basename( $section ) ] ?? '', array( $section, 'category/' . $section ), true ) ) {
						throw new RuntimeException( "Missing source category for $key #$id." );
					}
					switch_to_blog( $this->existing[ $key ] );
					try {
						$existing = get_post( $id );
						$same_slug = get_page_by_path( $row['slug'], OBJECT, 'post' );
						if ( ( $existing && get_post_meta( $id, '_msc_original_url', true ) !== $row['url'] )
							|| ( $same_slug && $same_slug->ID !== $id ) ) {
							throw new RuntimeException( "An existing record conflicts with $key #$id. No changes made." );
						}
					} finally { restore_current_blog(); }
				}
				$row['section'] = basename( $section );
				$this->articles[ $key ][ $id ] = $row;
			}
		}
		if ( $this->baby_names ) {
			require_once dirname( MSC_FILE ) . '/examples/baby-names.php';
			$this->collection = new LocalNameCollection( json_decode( $this->read( 'names.json' ), true, 32, JSON_THROW_ON_ERROR ), $this->articles );
		}
	}

	private function create( string $key, array $profile ): int {
		$id = wpmu_create_blog( get_network()->domain, "/$key/", $profile['name'], get_current_user_id(), array( 'public' => 0 ), get_current_network_id() );
		if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
		switch_to_blog( $id );
		try {
			update_option( 'msc_site_identity', $key );
			update_option( 'msc_snapshot_site', 1 );
			update_option( 'blogdescription', $profile['tagline'] );
			update_option( 'timezone_string', $profile['timezone'] );
			update_option( 'permalink_structure', $profile['structure'] );
			update_option( 'msc_reviews_enabled', 0 );
			update_option( 'default_pingback_flag', 0 );
			update_option( 'blog_public', 0 );
			update_option( 'show_on_front', 'posts' );
			switch_theme( 'msc-screening-room' );
			// Only the new site's WordPress starter content is disposable.
			foreach ( array( 'hello-world' => 'post', 'sample-page' => 'page' ) as $slug => $type ) {
				$starter = get_page_by_path( $slug, OBJECT, $type );
				if ( $starter ) { wp_delete_post( $starter->ID, true ); }
			}
		} finally { restore_current_blog(); }
		Schema::participate( $id, $profile['types'] );
		return $id;
	}

	private function term( string $tax, string $slug, string $name, int $parent = 0 ): int {
		$term = get_term_by( 'slug', $slug, $tax );
		if ( $term ) { return (int) $term->term_id; }
		$result = wp_insert_term( wp_strip_all_tags( $name ), $tax, compact( 'slug', 'parent' ) );
		if ( is_wp_error( $result ) ) { throw new RuntimeException( "$tax $slug: " . $result->get_error_message() ); }
		return (int) $result['term_id'];
	}

	private function article( int $id, array $row, array &$categories ): void {
		if ( get_post( $id ) ) {
			if ( $row['url'] !== get_post_meta( $id, '_msc_original_url', true ) ) {
				throw new RuntimeException( "Post ID $id already belongs to a different item." );
			}
			return;
		}
		$cats = $tags = array();
		foreach ( $row['terms'] as $term ) {
			$slug = sanitize_title( $term['slug'] );
			if ( 'category' === $term['taxonomy'] ) {
				$path = $term['path'];
				if ( ! preg_match( '~^[a-z0-9_-]+(?:/[a-z0-9_-]+)?$~D', $path ) ) { throw new RuntimeException( 'Invalid section path.' ); }
				$parent = dirname( $path );
				$pid = in_array( $parent, array( '.', 'category' ), true ) ? 0 : $this->term( 'category', $parent, ucfirst( $parent ) );
				$cats[ $slug ] = $this->term( 'category', $slug, $term['name'], $pid );
				$categories[ $slug ] = $path;
			} elseif ( 'post_tag' === $term['taxonomy'] ) {
				$tags[] = $this->term( 'post_tag', $slug, $term['name'] );
			}
		}
		$section = $row['section'];
		$cats[ $section ] ??= $this->term( 'category', $section, ucfirst( $section ) );
		$categories[ $section ] ??= $section;
		if ( $this->supplement ) {
			// Keep the source section primary even when the local format differs.
			$format = $this->baby_names ? 'guides' : $row['format'];
			$spanish = 'mamaslatinas' === get_option( 'msc_site_identity' );
			$label = 'features' === $format ? ( $spanish ? 'Especiales' : 'Features' ) : ( $spanish ? 'Guías' : 'Guides' );
			$cats[ $format ] ??= $this->term( 'category', $format, $label );
			$categories[ $format ] ??= str_starts_with( $categories[ $section ], 'category/' ) ? 'category/' . $format : $format;
		}
		// Imported HTML must not execute shortcodes or block directives.
		$body = preg_replace( '/<!--.*?-->/s', '', $row['content'] );
		$created = wp_insert_post( wp_slash( array(
			'import_id' => $id, 'post_type' => 'post', 'post_status' => 'publish', 'post_name' => $row['slug'],
			'post_title' => wp_strip_all_tags( $row['title'] ), 'post_content' => wp_kses_post( str_replace( '[', '&#91;', $body ) ),
			'post_date' => $row['date'], 'post_date_gmt' => $row['utc'], 'ping_status' => 'closed',
			'post_category' => array_values( $cats ), 'tags_input' => $tags,
			'meta_input' => array(
				'_msc_original_url' => $row['url'], '_msc_original_byline' => sanitize_text_field( $row['byline'] ),
				'_yoast_wpseo_primary_category' => $cats[ $section ],
			),
		) ), true );
		if ( is_wp_error( $created ) ) { throw new RuntimeException( $created->get_error_message() ); }
		if ( $created !== $id || get_post_field( 'post_name', $id ) !== $row['slug'] || 'publish' !== get_post_status( $id ) ) {
			throw new RuntimeException( "Check publication of #$id." );
		}
	}

	private function photo( string $key, int $id, array $row ): void {
		if ( get_post_meta( $id, '_msc_snapshot_complete', true ) ) { return; }
		if ( ! has_post_thumbnail( $id ) ) {
			$name = "$key-$id.{$row['ext']}";
			$upload = wp_upload_bits( $name, null, $this->read( "$key/$id.{$row['ext']}" ), $row['date'] );
			if ( $upload['error'] ) { throw new RuntimeException( $upload['error'] ); }
			$attachment = wp_insert_attachment( array(
				'post_mime_type' => $upload['type'], 'post_title' => wp_strip_all_tags( $row['title'] ),
				'post_excerpt' => sanitize_text_field( $row['credit'] ), 'post_status' => 'inherit',
			), $upload['file'], $id, true );
			if ( is_wp_error( $attachment ) ) { throw new RuntimeException( $attachment->get_error_message() ); }
			update_post_meta( $attachment, '_wp_attachment_image_alt', sanitize_text_field( $row['alt'] ) );
			wp_update_attachment_metadata( $attachment, wp_generate_attachment_metadata( $attachment, $upload['file'] ) );
			if ( ! set_post_thumbnail( $id, $attachment ) ) { throw new RuntimeException( "Could not set image for #$id." ); }
		}
		update_post_meta( $id, '_msc_snapshot_complete', 1 );
	}

	public function run(): void {
		$this->check();
		require_once ABSPATH . 'wp-admin/includes/image.php';
		WP_Theme::network_enable_theme( 'msc-screening-room' );
		remove_action( 'publish_post', '_publish_post_hook', 5 );
		// A demo clock behind the source must not turn published stories into scheduled posts.
		add_filter( 'wp_insert_post_data', static function ( $data, $post ) {
			if ( 'post' === $data['post_type'] && 'future' === $data['post_status'] && ! empty( $post['meta_input']['_msc_original_url'] ) ) {
				$data['post_status'] = 'publish';
			}
			return $data;
		}, 10, 2 );
		add_filter( 'intermediate_image_sizes_advanced', static fn( $sizes ) => array_intersect_key( $sizes, array_flip( array( 'thumbnail', 'medium', 'medium_large' ) ) ) );
		foreach ( $this->moves as $id => $path ) {
			$url = untrailingslashit( network_home_url( $path ) );
			$result = wp_update_site( $id, array( 'path' => $path ) );
			if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
			update_blog_option( $id, 'home', $url );
			update_blog_option( $id, 'siteurl', $url );
			delete_blog_option( $id, 'rewrite_rules' );
			WP_CLI::log( "Moved site $id to $url" );
		}
		foreach ( $this->profiles() as $key => $profile ) {
			$blog = $this->existing[ $key ] ?? $this->create( $key, $profile );
			switch_to_blog( $blog );
			try {
				$categories = get_option( 'msc_publication_categories', array() );
				// Reserve all live IDs before attachments consume auto-increment values.
				foreach ( $this->articles[ $key ] as $id => $row ) { $this->article( $id, $row, $categories ); }
				// Keep the network's standard Guides section available to editors.
				if ( ! isset( $categories['guides'] ) ) {
					$this->term( 'category', 'guides', 'mamaslatinas' === $key ? 'Guías' : 'Guides' );
					$categories['guides'] = in_array( $key, array( 'cafemom', 'littlethings', 'mamaslatinas' ), true ) ? 'category/guides' : 'guides';
				}
				update_option( 'msc_publication_categories', $categories );
				if ( 'musicfeeds' === $key && ! get_option( 'tag_base' ) ) { update_option( 'tag_base', 'feeds' ); }
				if ( ! $this->supplement ) {
					add_option( 'msc_cs_d_featured_posts', array_slice( array_keys( $this->articles[ $key ] ), 3, 6 ) );
				}
				foreach ( $this->articles[ $key ] as $id => $row ) { $this->photo( $key, $id, $row ); }
				delete_option( 'rewrite_rules' );
				WP_CLI::log( home_url( '/' ) . ' ' . count( $this->articles[ $key ] ) . ' articles processed' );
			} finally { restore_current_blog(); }
		}
		$this->collection?->import( array_intersect_key( $this->existing, $this->profiles() ) );
	}
}
try {
	$import = new LocalPublicationImport( $args[0] ?? '' );
	Database::lock( 'local-publications', array( $import, 'run' ) );
	WP_CLI::success( 'Publication snapshot imported.' );
} catch ( Throwable $error ) {
	WP_CLI::error( $error->getMessage() );
}
