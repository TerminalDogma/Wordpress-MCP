<?php
namespace Evolve\Crossposts;

/** Prepare reusable content and a validated image on the source site. */
final class Article {
	private const MAX_IMAGE_BYTES = 25 * MB_IN_BYTES;

	public static function unlink( string $content, array &$notes = array(), int $post_id = 0 ): string {
		return serialize_blocks( self::portable_blocks( parse_blocks( $content ), array(), $notes, $post_id ) );
	}

	private static function portable_blocks( array $blocks, array $patterns, array &$notes, int $post_id, array $overrides = array() ): array {
		foreach ( $blocks as &$block ) {
			$block = self::unlink_block( $block, $patterns, $notes, $post_id, $overrides );
		}
		unset( $block );
		return $blocks;
	}

	private static function group( array $blocks ): array {
		return array(
			'blockName' => 'core/group', 'attrs' => array(), 'innerBlocks' => $blocks, 'innerHTML' => '',
			'innerContent' => array( '<div class="wp-block-group">', ...array_fill( 0, count( $blocks ), null ), '</div>' ),
		);
	}

	/** Match the two override attribute formats supported by WordPress's synced patterns. */
	private static function override_values( array $attributes ): array {
		$values = (array) ( $attributes['content'] ?? $attributes['overrides'] ?? array() );
		foreach ( $values as &$value ) {
			if ( is_array( $value['values'] ?? null ) && ! array_is_list( $value['values'] ) ) {
				$value = $value['values'];
			}
		}
		unset( $value );
		return $values;
	}

	private static function unlink_block( array $block, array $patterns, array &$notes, int $post_id, array $overrides ): array {
		$name = $block['blockName'];
		if ( 'core/block' === $name ) {
			$ref = absint( $block['attrs']['ref'] ?? 0 );
			$pattern = $ref ? get_post( $ref ) : null;
			if ( $pattern && 'wp_block' === $pattern->post_type && 'publish' === $pattern->post_status && ! $pattern->post_password
				&& count( $patterns ) < 15 && ! in_array( $ref, $patterns, true ) ) {
				return self::group( self::portable_blocks(
					parse_blocks( $pattern->post_content ), array_merge( $patterns, array( $ref ) ), $notes,
					$post_id, self::override_values( $block['attrs'] )
				) );
			}
			$notes['pattern'] = 'A synced pattern could not be included. Check the source article.';
			return self::group( array() );
		}
		if ( in_array( $name, array( 'msc/affiliate-items', 'msc/coverage-timeline' ), true ) ) {
			$notes['local_block'] = 'A site-specific block was omitted. Add a local replacement if needed.';
			return self::group( array() );
		}
		$metadata = $block['attrs']['metadata'] ?? array();
		$bindings = (array) ( $metadata['bindings'] ?? array() );
		$pattern_bindings = array_filter( $bindings, static fn( $binding ) => 'core/pattern-overrides' === ( $binding['source'] ?? '' ) );
		if ( $pattern_bindings ) {
			$key = $metadata['name'] ?? '';
			$override = is_string( $key ) ? $overrides[ $key ] ?? array() : array();
			if ( $override && in_array( $name, array( 'core/paragraph', 'core/heading', 'core/button', 'core/image' ), true ) && empty( $block['innerBlocks'] ) ) {
				// Render the supported override while the source context is still available.
				$source = $block;
				$source['attrs']['metadata']['bindings'] = $pattern_bindings;
				$instance = new \WP_Block( $source, array( 'pattern/overrides' => $overrides ) );
				$markup = wp_kses_post( $instance->render( array( 'dynamic' => false ) ) );
				$block['innerHTML'] = $markup;
				$block['innerContent'] = array( $markup );
			} elseif ( $override ) {
				$notes['override'] = 'Check the source article’s synced pattern overrides before publishing this copy.';
			}
			$block['attrs']['metadata']['bindings'] = array_diff_key( $bindings, $pattern_bindings );
			if ( ! $block['attrs']['metadata']['bindings'] ) { unset( $block['attrs']['metadata']['bindings'] ); }
		}
		// Providers may need fallback markup to reconstruct an embed on the destination site.
		if ( 'core/embed' === $name || 'core/code' === $name ) { return $block; }
		if ( 'core/button' === $name ) {
			$text = trim( wp_strip_all_tags( $block['innerHTML'] ) );
			$markup = '<p>' . esc_html( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</p>';
			return array( 'blockName' => 'core/paragraph', 'attrs' => array(), 'innerBlocks' => array(),
				'innerHTML' => $markup, 'innerContent' => array( $markup ) );
		}
		$block['innerBlocks'] = self::portable_blocks( $block['innerBlocks'], $patterns, $notes, $post_id, $overrides );
		if ( 'core/buttons' === $name ) {
			// Preserve button text in an editable group after removing the buttons' links.
			$block['blockName'] = 'core/group';
			$block['attrs'] = array();
			$block['innerContent'] = array( '<div class="wp-block-group">', ...array_fill( 0, count( $block['innerBlocks'] ), null ), '</div>' );
			return $block;
		}
		if ( 'core/image' === $name ) {
			// The original attachment ID belongs to a different site's media library.
			unset( $block['attrs']['id'], $block['attrs']['linkDestination'] );
		}
		foreach ( $block['innerContent'] as &$part ) {
			if ( ! is_string( $part ) ) { continue; }
			if ( str_contains( $part, '[affiliate_item' ) ) {
				$part = preg_replace_callback( '/' . get_shortcode_regex( array( 'affiliate_item' ) ) . '/s', static function ( array $match ) use ( &$notes ): string {
					if ( '[' === $match[1] && ']' === $match[6] ) { return $match[0]; }
					$notes['affiliate_item'] = 'Affiliate cards need to be added from the destination site’s Affiliate Items.';
					$attributes = shortcode_parse_atts( $match[3] );
					$item = ! empty( $attributes['id'] ) ? get_post( absint( $attributes['id'] ) ) : null;
					return $item && 'msc_affiliate_item' === $item->post_type && 'publish' === $item->post_status && ! $item->post_password
						? esc_html( $item->post_title ) : '';
				}, $part ) ?? '';
			}
			if ( str_contains( $part, '[gallery' ) ) {
				$part = shortcode_unautop( $part );
				$part = preg_replace_callback( '/' . get_shortcode_regex( array( 'gallery' ) ) . '/s', static function ( array $match ) use ( &$notes, $post_id ): string {
					if ( '[' === $match[1] && ']' === $match[6] ) { return $match[0]; }
					$attributes = shortcode_parse_atts( $match[3] );
					$attributes['id'] = absint( $attributes['id'] ?? $post_id );
					$attributes['link'] = 'none';
					if ( $attributes['id'] || ! empty( $attributes['ids'] ) || ! empty( $attributes['include'] ) ) {
						$gallery = wp_kses_post( gallery_shortcode( $attributes ) );
						if ( $gallery ) { return self::portable_image_markup( $gallery ); }
					}
					$notes['gallery'] = 'A gallery could not be copied. Check its images on the source article.';
					return '';
				}, $part ) ?? '';
			}
			$part = preg_replace( '~</?a(?=[\s/>])(?:[^>"\x27]+|"[^"]*"|\x27[^\x27]*\x27)*>~i', '', $part ) ?? $part;
			if ( 'core/image' === $name ) {
				$part = self::portable_image_markup( $part );
			}
		}
		unset( $part );
		return $block;
	}

	/** Remove source-site attachment classes so WordPress cannot resolve them locally. */
	private static function portable_image_markup( string $markup ): string {
		$html = new \WP_HTML_Tag_Processor( $markup );
		while ( $html->next_tag( 'IMG' ) ) {
			$classes = preg_split( '/\s+/', (string) $html->get_attribute( 'class' ) ) ?: array();
			foreach ( $classes as $class ) {
				if ( preg_match( '/^wp-image-\d+$/D', $class ) ) { $html->remove_class( $class ); }
			}
		}
		return $html->get_updated_html();
	}

	/** Get the local file or stage a bounded download of an offloaded attachment. */
	public static function featured_image( int $post_id ): array|\WP_Error {
		$id = get_post_thumbnail_id( $post_id );
		if ( ! $id ) { return array(); }
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$attachment = get_post( $id );
		if ( ! $attachment || ! wp_attachment_is_image( $id ) ) {
			return new \WP_Error( 'invalid_thumbnail', 'The original featured image is missing or invalid.' );
		}
		$file = get_attached_file( $id, true );
		$path = $file ? realpath( $file ) : false;
		$directory = realpath( wp_get_upload_dir()['basedir'] );
		$temporary = false;
		$filename = $file ? wp_basename( $file ) : '';

		if ( ! $path || ! $directory || ! str_starts_with( $path, trailingslashit( $directory ) ) || ! is_readable( $path ) ) {
			$url = wp_get_attachment_url( $id );
			$filename = wp_basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) );
			$path = $url && $filename ? wp_tempnam( $filename ) : false;
			if ( ! $path ) { return new \WP_Error( 'missing_thumbnail', 'WordPress could not locate the original featured image.' ); }
			$temporary = true;
			$response = wp_safe_remote_get( $url, array(
				'timeout' => 12, 'redirection' => 2, 'stream' => true, 'filename' => $path,
				'limit_response_size' => self::MAX_IMAGE_BYTES,
			) );
			if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
				wp_delete_file( $path );
				return new \WP_Error( 'download_thumbnail', 'The original featured image could not be downloaded.' );
			}
		}

		$size = filesize( $path );
		if ( ! $size || $size >= self::MAX_IMAGE_BYTES || ! wp_get_image_mime( $path ) ) {
			if ( $temporary ) { wp_delete_file( $path ); }
			return new \WP_Error( 'invalid_thumbnail', 'The featured image must be a readable image smaller than 25 MB.' );
		}
		return array(
			'path' => $path, 'temporary' => $temporary, 'filename' => $filename, 'size' => $size,
			'title' => $attachment->post_title, 'caption' => $attachment->post_excerpt,
			'description' => $attachment->post_content, 'alt' => get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'credit' => get_post_meta( $id, 'image_credit', true ),
			'manual_source' => get_post_meta( $id, '_msc_manual_image_source', true ),
			'open_source' => get_post_meta( $id, '_msc_open_source', true ),
		);
	}

	public static function attach_image( int $post_id, array $image ): true|\WP_Error {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$temporary = wp_tempnam( $image['filename'] );
		if ( ! $temporary || ! copy( $image['path'], $temporary ) ) {
			if ( $temporary ) { wp_delete_file( $temporary ); }
			return new \WP_Error( 'copy_thumbnail', 'WordPress could not stage the featured image.' );
		}
		$file = array(
			'name' => $image['filename'], 'tmp_name' => $temporary, 'size' => $image['size'], 'error' => UPLOAD_ERR_OK,
		);
		try {
			$upload = wp_handle_sideload( $file, array( 'test_form' => false ) );
		} finally {
			if ( is_file( $temporary ) ) { wp_delete_file( $temporary ); }
		}
		if ( isset( $upload['error'] ) ) {
			return new \WP_Error( 'upload_thumbnail', $upload['error'] );
		}
		$id = wp_insert_attachment( wp_slash( array(
			'post_mime_type' => $upload['type'], 'post_title' => $image['title'], 'post_excerpt' => $image['caption'],
			'post_content' => $image['description'], 'guid' => $upload['url'],
		) ), $upload['file'], $post_id, true );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $upload['file'] );
			return $id;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $image['alt'] ) );
		$credit = $image['credit'] ?? '';
		if ( is_string( $credit ) && '' !== $credit ) { update_post_meta( $id, 'image_credit', wp_slash( $credit ) ); }
		foreach ( array( 'manual_source' => '_msc_manual_image_source', 'open_source' => '_msc_open_source' ) as $field => $key ) {
			if ( is_array( $image[ $field ] ?? null ) && $image[ $field ] ) { update_post_meta( $id, $key, wp_slash( $image[ $field ] ) ); }
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		if ( ! set_post_thumbnail( $post_id, $id ) ) {
			wp_delete_attachment( $id, true );
			return new \WP_Error( 'set_thumbnail', 'WordPress could not set the destination featured image.' );
		}
		return true;
	}
}
