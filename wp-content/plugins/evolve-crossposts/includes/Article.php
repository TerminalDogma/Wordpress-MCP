<?php
namespace Evolve\Crossposts;

/** Prepare reusable content and a validated image on the source site. */
final class Article {
	private const MAX_IMAGE_BYTES = 25 * MB_IN_BYTES;

	public static function unlink( string $content ): string {
		return serialize_blocks( array_map( array( self::class, 'unlink_block' ), parse_blocks( $content ) ) );
	}

	private static function unlink_block( array $block ): array {
		$name = $block['blockName'];
		// Providers may need fallback markup to reconstruct an embed on the destination site.
		if ( 'core/embed' === $name || 'core/code' === $name ) { return $block; }
		if ( 'core/button' === $name ) {
			$text = trim( wp_strip_all_tags( $block['innerHTML'] ) );
			$markup = '<p>' . esc_html( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) . '</p>';
			return array( 'blockName' => 'core/paragraph', 'attrs' => array(), 'innerBlocks' => array(),
				'innerHTML' => $markup, 'innerContent' => array( $markup ) );
		}
		$block['innerBlocks'] = array_map( array( self::class, 'unlink_block' ), $block['innerBlocks'] );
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
			$part = preg_replace( '~</?a(?=[\s/>])(?:[^>"\x27]+|"[^"]*"|\x27[^\x27]*\x27)*>~i', '', $part ) ?? $part;
			if ( 'core/image' === $name ) {
				$html = new \WP_HTML_Tag_Processor( $part );
				if ( $html->next_tag( 'IMG' ) ) {
					$classes = preg_split( '/\s+/', (string) $html->get_attribute( 'class' ) ) ?: array();
					foreach ( $classes as $class ) {
						if ( preg_match( '/^wp-image-\d+$/D', $class ) ) { $html->remove_class( $class ); }
					}
					$part = $html->get_updated_html();
				}
			}
		}
		unset( $part );
		return $block;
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
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		if ( ! set_post_thumbnail( $post_id, $id ) ) {
			wp_delete_attachment( $id, true );
			return new \WP_Error( 'set_thumbnail', 'WordPress could not set the destination featured image.' );
		}
		return true;
	}
}
