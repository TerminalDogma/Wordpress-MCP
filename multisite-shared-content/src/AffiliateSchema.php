<?php
namespace MSC;

/** Schema for visible affiliate cards and editorial hardware reviews. */
final class AffiliateSchema {
	private static function product( \WP_Post $item, string $layout ): array {
		$card = AffiliateLists::editor_card( $item );
		$ref = AffiliateLists::product( $item->ID );
		$node = array( '@type' => 'Product', '@id' => home_url( '/#affiliate-item-' . $item->ID ), 'name' => $card['title'] );
		if ( $card['image'] ) { $node['image'] = $card['image']; }
		if ( $card['brand'] ) { $node['brand'] = array( '@type' => 'Brand', 'name' => $card['brand'] ); }
		if ( ! empty( $ref['asin'] ) ) {
			$node['asin'] = $ref['asin'];
			$node['sameAs'] = 'https://www.' . $ref['market'] . '/dp/' . $ref['asin'];
		}
		if ( 'compact' !== $layout && $card['description'] ) { $node['description'] = $card['description']; }
		if ( 'expanded' === $layout ) {
			foreach ( $card['specs'] as $spec ) {
				$node['additionalProperty'][] = array( '@type' => 'PropertyValue', 'name' => $spec['label'], 'value' => $spec['value'] );
			}
		}
		return $node;
	}

	private static function review( \WP_Post $post, array $product, bool $full ): array {
		$url = get_permalink( $post );
		$node = array(
			'@type' => 'Review', '@id' => $url . '#product-review', 'url' => $url,
			'name' => Presentation::text( get_the_title( $post ) ), 'itemReviewed' => array( '@id' => $product['@id'] ),
			'datePublished' => get_the_date( DATE_W3C, $post ),
		);
		$author = get_the_author_meta( 'display_name', (int) $post->post_author );
		if ( $author ) { $node['author'] = array( '@type' => 'Person', 'name' => $author ); }
		$rating = Reviews::score( get_post_meta( $post->ID, '_msc_review_score', true ) );
		if ( null !== $rating ) {
			$node['reviewRating'] = array( '@type' => 'Rating', 'ratingValue' => $rating, 'worstRating' => 1, 'bestRating' => 10 );
		}
		if ( ! $full ) { return $node; }
		$verdict = trim( wp_strip_all_tags( get_post_meta( $post->ID, '_msc_review_verdict', true ) ) );
		$body = $verdict ?: wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 60 );
		if ( $body ) { $node['reviewBody'] = $body; }
		foreach ( array( 'pros' => 'positiveNotes', 'cons' => 'negativeNotes' ) as $field => $property ) {
			$lines = preg_split( '/\R/u', get_post_meta( $post->ID, '_msc_review_' . $field, true ) ) ?: array();
			$items = array();
			foreach ( $lines as $line ) {
				$line = trim( wp_strip_all_tags( $line ) );
				if ( '' !== $line ) { $items[] = array( '@type' => 'ListItem', 'position' => count( $items ) + 1, 'name' => $line ); }
			}
			if ( $items ) { $node[ $property ] = array( '@type' => 'ItemList', 'itemListElement' => $items ); }
		}
		return $node;
	}

	private static function review_page( \WP_Post $post ): array {
		if ( ! Reviews::public_review( $post ) ) { return array(); }
		$item = Reviews::product( $post->ID );
		if ( $item ) {
			$product = self::product( $item, 'compact' );
		} else {
			$record = Reviews::item( $post->ID );
			if ( 'msc_console' !== ( $record['type'] ?? '' ) ) { return array(); }
			$url = Presentation::url( $record );
			$product = array( '@type' => 'Product', '@id' => $url . '#product', 'url' => $url, 'name' => $record['data']['title'] );
			$art = Presentation::artwork( $record );
			if ( ! empty( $art['url'] ) ) { $product['image'] = $art['url']; }
		}
		$review = self::review( $post, $product, true );
		$product['review'] = array( '@id' => $review['@id'] );
		return array( $product, $review );
	}

	private static function embed_ids( string $content ): array {
		$tag = AffiliateLists::SHORTCODE;
		if ( ! str_contains( $content, '[' . $tag ) ) { return array(); }
		preg_match_all( '/' . get_shortcode_regex( array( $tag ) ) . '/', $content, $matches, PREG_SET_ORDER );
		$ids = array();
		foreach ( $matches as $match ) {
			if ( '[' === $match[1] && ']' === $match[6] ) { continue; }
			$attributes = shortcode_parse_atts( $match[3] );
			$id = absint( $attributes['id'] ?? 0 );
			if ( $id ) { $ids[] = $id; }
		}
		return $ids;
	}

	/** Only describe fields visible in at least one placement of each product. */
	private static function block_layouts( array $blocks, array &$layouts ): void {
		foreach ( $blocks as $block ) {
			if ( AffiliateLists::BLOCK === $block['blockName'] ) {
				$layout = AffiliateLists::post_layout( $block['attrs'] );
				foreach ( AffiliateLists::post_entries( $block['attrs'] ) as $entry ) {
					$id = $entry['id'];
					if ( ! isset( $layouts[ $id ] ) || 'compact' === $layouts[ $id ] || 'expanded' === $layout ) {
						$layouts[ $id ] = $layout;
					}
				}
			} elseif ( $block['innerBlocks'] ) {
				self::block_layouts( $block['innerBlocks'], $layouts );
			}
		}
	}

	public static function nodes( \WP_Post $post ): array {
		if ( $post->post_password || ! is_post_type_viewable( $post->post_type ) ) { return array(); }
		$nodes = 'msc_review' === $post->post_type ? self::review_page( $post ) : array();
		$list = AffiliateLists::TYPE === $post->post_type ? AffiliateLists::entries( $post->ID ) : array();
		$list_ids = array_column( $list, 'id' );
		$layouts = array_fill_keys( array_merge( $list_ids, self::embed_ids( $post->post_content ) ), 'expanded' );
		if ( 'post' === $post->post_type && has_block( AffiliateLists::BLOCK, $post ) ) {
			self::block_layouts( parse_blocks( $post->post_content ), $layouts );
		}
		if ( ! $layouts ) { return $nodes; }

		_prime_post_caches( array_keys( $layouts ), false, true );
		$positions = array();
		foreach ( $layouts as $id => $layout ) {
			$item = get_post( $id );
			if ( ! AffiliateLists::available_item( $item ) ) { continue; }
			$product = self::product( $item, $layout );
			$review = Reviews::affiliate_review( $id );
			if ( $review && ( Reviews::product( $review->ID )->ID ?? 0 ) === $id ) {
				$review_node = self::review( $review, $product, false );
				$product['review'] = array( '@id' => $review_node['@id'] );
				$nodes[] = $review_node;
			}
			$nodes[] = $product;
			if ( in_array( $id, $list_ids, true ) ) {
				$positions[] = array( '@type' => 'ListItem', 'position' => count( $positions ) + 1, 'item' => array( '@id' => $product['@id'] ) );
			}
		}
		if ( $positions ) {
			$nodes[] = array(
				'@type' => 'ItemList', '@id' => get_permalink( $post ) . '#affiliate-items',
				'name' => Presentation::text( get_the_title( $post ) ), 'numberOfItems' => count( $positions ),
				'itemListElement' => $positions,
			);
		}
		// A review may embed its own item. Retain the complete review and merge card metadata.
		$unique = array();
		foreach ( $nodes as $node ) {
			$id = $node['@id'];
			$unique[ $id ] = ( $unique[ $id ] ?? array() ) + $node;
		}
		return array_values( $unique );
	}

	public static function fallback(): void {
		if ( function_exists( 'YoastSEO' ) || ! is_singular() ) { return; }
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) { return; }
		$nodes = self::nodes( $post );
		if ( $nodes ) {
			echo '<script type="application/ld+json">' . wp_json_encode( array(
				'@context' => 'https://schema.org', '@graph' => $nodes,
			), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>';
		}
	}
}
