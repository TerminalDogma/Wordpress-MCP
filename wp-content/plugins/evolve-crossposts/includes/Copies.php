<?php
namespace Evolve\Crossposts;

/** Keep each destination post independent after the first successful delivery. */
final class Copies {
	public const ORIGIN = '_evolve_crosspost_origin';
	public const MARKED = '_evolve_crosspost_enabled';
	public const DESTINATIONS = '_evolve_crosspost_destinations';
	public const CATEGORY = 'crossposts';
	public const REVIEW_NOTES = '_evolve_crosspost_review_notes';
	private const YOAST_CANONICAL = '_yoast_wpseo_canonical';
	private const SYNCED_CANONICAL = '_evolve_crosspost_yoast_canonical';
	private const MAX_DESTINATIONS = 20;

	public static function can_edit( int $id ): bool {
		return 'post' === get_post_type( $id ) && current_user_can( 'edit_others_posts' ) && current_user_can( 'edit_post', $id );
	}

	private static function can_receive( int $site ): bool {
		return current_user_can_for_site( $site, 'edit_others_posts' ) && current_user_can_for_site( $site, 'edit_posts' );
	}

	public static function destinations(): array {
		$sites = get_sites( array(
			'network_id' => get_current_network_id(), 'site__not_in' => array( get_current_blog_id() ),
			'archived' => 0, 'spam' => 0, 'deleted' => 0, 'number' => 0,
		) );
		$destinations = array();
		foreach ( $sites as $site ) {
			$id = (int) $site->blog_id;
			if ( self::can_receive( $id ) ) {
				$destinations[ $id ] = (string) get_blog_option( $id, 'blogname', $site->domain . $site->path );
			}
		}
		asort( $destinations, SORT_NATURAL | SORT_FLAG_CASE );
		return $destinations;
	}

	private static function origin( int $source ): string {
		return get_current_blog_id() . ':' . $source;
	}

	private static function existing( string $origin ): \WP_Post|\WP_Error|null {
		global $wpdb;
		$matches = get_posts( array(
			'post_type' => 'post', 'post_status' => array( 'draft', 'pending', 'future', 'private', 'publish', 'trash' ),
			'numberposts' => 1, 'orderby' => 'ID', 'order' => 'ASC', 'cache_results' => false,
			'update_post_meta_cache' => false, 'update_post_term_cache' => false,
			'meta_key' => self::ORIGIN, 'meta_value' => $origin,
		) );
		if ( $wpdb->last_error ) { return new \WP_Error( 'crossposts_lookup', 'Could not check for an existing draft. Try again shortly.' ); }
		return $matches[0] ?? null;
	}

	public static function category(): int|\WP_Error {
		$term = get_term_by( 'slug', self::CATEGORY, 'category' );
		if ( $term ) { return (int) $term->term_id; }
		$created = wp_insert_term( 'Crossposts', 'category', array( 'slug' => self::CATEGORY ) );
		if ( ! is_wp_error( $created ) ) { return (int) $created['term_id']; }
		// Another delivery may have created the category while this one was running.
		$term = get_term_by( 'slug', self::CATEGORY, 'category' );
		return $term ? (int) $term->term_id : $created;
	}

	public static function save_settings( int $id, bool $enabled, array $sites ): array {
		$selected = array_values( array_intersect( wp_parse_id_list( $sites ), array_keys( self::destinations() ) ) );
		$selected = array_slice( $selected, 0, self::MAX_DESTINATIONS );
		update_post_meta( $id, self::MARKED, $enabled ? '1' : '0' );
		update_post_meta( $id, self::DESTINATIONS, $selected );
		return $selected;
	}

	public static function copies( int $source, array $sites ): array {
		$origin = self::origin( $source );
		$result = array();
		foreach ( $sites as $id ) {
			switch_to_blog( $id );
			try {
				$copy = self::existing( $origin );
				if ( $copy instanceof \WP_Post ) { $result[ $id ] = self::delivery( $copy ); }
			} finally {
				restore_current_blog();
			}
		}
		return $result;
	}

	private static function delivery( \WP_Post $post ): array {
		return array(
			'id' => $post->ID, 'status' => $post->post_status,
			'url' => get_edit_post_link( $post->ID, 'raw' ) ?: '',
		);
	}

	public static function send( int $id, array $sites ): array|\WP_Error {
		if ( ! self::can_edit( $id ) ) {
			return new \WP_Error( 'crossposts_forbidden', 'You cannot send this post.', array( 'status' => 403 ) );
		}
		$source = get_post( $id );
		if ( get_post_meta( $id, self::ORIGIN, true ) ) {
			return new \WP_Error( 'crossposts_already_copy', 'Send drafts from the original post.', array( 'status' => 409 ) );
		}
		if ( ! in_array( $source->post_status, array( 'draft', 'pending', 'future', 'publish' ), true )
			|| '' === trim( $source->post_title ) || $source->post_password ) {
			return new \WP_Error( 'crossposts_save_first', 'Save the source post with a title before sending it. Password-protected posts stay on the source site.', array( 'status' => 400 ) );
		}

		$names = self::destinations();
		$sites = wp_parse_id_list( $sites );
		if ( ! $sites || count( $sites ) > self::MAX_DESTINATIONS || array_diff( $sites, array_keys( $names ) ) ) {
			return new \WP_Error( 'crossposts_sites', 'Choose up to 20 sites where you can edit posts.', array( 'status' => 400 ) );
		}
		self::save_settings( $id, true, $sites );
		$origin = self::origin( $id );
		$notes = array();
		$content = Article::unlink( $source->post_content, $notes, $source->ID );
		$excerpt = Article::unlink( $source->post_excerpt, $notes, $source->ID );
		$meta = array( self::ORIGIN => $origin, self::REVIEW_NOTES => array_values( $notes ) );
		if ( apply_filters( 'evolve_crosspost_demo_content', (bool) get_post_meta( $id, '_evolve_demo_content', true ), $id ) ) {
			$meta['_evolve_demo_content'] = '1';
		}
		$copy = wp_slash( array(
			'post_type' => 'post', 'post_status' => 'draft', 'post_author' => $source->post_author,
			'post_title' => $source->post_title, 'post_name' => $source->post_name,
			'post_content' => $content, 'post_excerpt' => $excerpt,
			'meta_input' => $meta,
		) );
		$image = null;
		$has_photo = (bool) get_post_thumbnail_id( $id );
		$deliveries = array();
		try {
			foreach ( $sites as $site ) {
				// Image preparation is on the origin site, once per batch.
				if ( $has_photo && null === $image ) { $image = Article::featured_image( $id ); }
				$result = self::create( $site, $origin, $copy, $image ?? array() );
				$deliveries[] = array( 'site' => $site, 'name' => $names[ $site ] ) + (
					is_wp_error( $result ) ? array( 'error' => $result->get_error_message() ) : $result
				);
			}
		} finally {
			if ( is_array( $image ) && ! empty( $image['temporary'] ) ) { wp_delete_file( $image['path'] ); }
		}
		return $deliveries;
	}

	private static function create( int $site, string $origin, array $fields, array|\WP_Error $image ): array|\WP_Error {
		global $wpdb;
		// Serialize concurrent sends for this origin and destination across PHP workers.
		$key = 'evolve-crossposts:' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->base_prefix . ':' . $origin . ':' . $site ), 0, 42 );
		$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) );
		if ( '1' !== (string) $locked ) { return new \WP_Error( 'crossposts_busy', 'A delivery to this site is already in progress. Try again shortly.' ); }

		switch_to_blog( $site );
		try {
			$existing = self::existing( $origin );
			if ( is_wp_error( $existing ) ) { return $existing; }
			if ( $existing ) { return self::delivery( $existing ) + array( 'existing' => true ); }
			if ( is_wp_error( $image ) ) { return $image; }
			if ( $image && ! current_user_can( 'upload_files' ) ) {
				return new \WP_Error( 'crossposts_upload', 'You need media upload access on this site to copy the featured image.' );
			}
			$category = self::category();
			if ( is_wp_error( $category ) ) { return $category; }
			// Keep incomplete deliveries out of the draft list and give a retry a stable way to find them.
			$slug = 'crosspost-staging-' . substr( hash( 'sha256', $origin ), 0, 32 );
			$pending = get_posts( array( 'post_type' => 'post', 'post_status' => 'auto-draft', 'name' => $slug,
				'fields' => 'ids', 'numberposts' => 1, 'cache_results' => false ) );
			if ( $wpdb->last_error ) { return new \WP_Error( 'crossposts_lookup', 'Could not check for an incomplete delivery. Try again shortly.' ); }
			$staging = array( 'post_status' => 'auto-draft', 'post_name' => $slug, 'post_category' => array( $category ) ) + $fields;
			$id = $pending ? wp_update_post( array( 'ID' => $pending[0] ) + $staging, true ) : wp_insert_post( $staging, true );
			if ( is_wp_error( $id ) ) { return $id; }
			if ( $origin !== get_post_meta( $id, self::ORIGIN, true ) ) {
				wp_delete_post( $id, true );
				return new \WP_Error( 'crossposts_origin', 'Could not link the draft to its original. Try sending it again.' );
			}
			if ( $image && ! get_post_thumbnail_id( $id ) && is_wp_error( $attached = Article::attach_image( $id, $image ) ) ) {
				wp_delete_post( $id, true );
				return $attached;
			}
			$draft = wp_update_post( array( 'ID' => $id, 'post_status' => 'draft', 'post_name' => $fields['post_name'] ), true );
			if ( is_wp_error( $draft ) ) { return $draft; }
			if ( 'draft' !== get_post_status( $id ) ) { return new \WP_Error( 'crossposts_draft', 'Could not finish the draft. Try sending it again.' ); }
			self::sync_yoast_canonical( $id );
			return self::delivery( get_post( $id ) ) + array( 'existing' => false );
		} finally {
			restore_current_blog();
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
		}
	}

	public static function source_url( int $id ): string {
		$source = get_post_meta( $id, self::ORIGIN, true );
		if ( ! is_string( $source ) || ! preg_match( '/^([1-9]\d*):([1-9]\d*)$/D', $source, $parts ) ) { return ''; }
		$site = get_site( (int) $parts[1] );
		if ( ! $site || $site->archived || $site->spam || $site->deleted
			|| (int) $site->site_id !== get_current_network_id() || (int) $site->blog_id === get_current_blog_id() ) { return ''; }

		switch_to_blog( (int) $site->blog_id );
		try {
			$post = get_post( (int) $parts[2] );
			if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status || $post->post_password ) { return ''; }
			return (string) get_permalink( $post );
		} finally {
			restore_current_blog();
		}
	}

	/** Populate Yoast's native Advanced field from the current source permalink. */
	public static function sync_yoast_canonical( int $id ): void {
		if ( ! class_exists( '\WPSEO_Meta' ) || ! get_post_meta( $id, self::ORIGIN, true ) ) { return; }
		$url = self::source_url( $id );
		$previous = get_post_meta( $id, self::SYNCED_CANONICAL, true );
		if ( $url ) {
			if ( $url !== get_post_meta( $id, self::YOAST_CANONICAL, true ) ) {
				\WPSEO_Meta::set_value( 'canonical', $url, $id );
			}
			if ( $url === get_post_meta( $id, self::YOAST_CANONICAL, true ) ) {
				update_post_meta( $id, self::SYNCED_CANONICAL, $url );
			}
		} elseif ( $previous ) {
			delete_post_meta( $id, self::YOAST_CANONICAL, $previous );
			delete_post_meta( $id, self::SYNCED_CANONICAL );
		}
	}

	public static function canonical( string $url, \WP_Post $post ): string {
		return 'post' === $post->post_type ? ( self::source_url( $post->ID ) ?: $url ) : $url;
	}

	public static function yoast_canonical( $url, $presentation = null ) {
		if ( false === $url ) { return $url; }
		$indexable = $presentation->model ?? null;
		$id = 'post' === ( $indexable->object_type ?? '' ) ? (int) $indexable->object_id
			: ( is_singular( 'post' ) ? get_queried_object_id() : 0 );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || 'post' !== $post->post_type ) { return $url; }
		$source = self::source_url( $post->ID );
		if ( $source ) { return $source; }
		// Yoast can keep a previously saved canonical in its index until this post is edited again.
		$derived = get_post_meta( $post->ID, self::SYNCED_CANONICAL, true );
		return $derived && $derived === $url ? get_permalink( $post ) : $url;
	}
}
