<?php
namespace MSC;

/** Additional retailer links belong to the reusable item, never to a post block. */
final class AffiliateRetailers {
	private const META = '_msc_affiliate_retailers';

	public static function saved( int $id ): array {
		$rows = get_post_meta( $id, self::META, true );
		return is_array( $rows ) ? $rows : array();
	}

	public static function save( int $id, $rows ): bool {
		if ( ! is_array( $rows ) || AffiliateLists::ITEM !== get_post_type( $id ) ) { return false; }
		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_string( $row['name'] ?? null ) || ! is_string( $row['url'] ?? null )
				|| ! ( is_int( $row['logo'] ?? null ) || is_string( $row['logo'] ?? null ) )
				|| ! ctype_digit( (string) $row['logo'] ) ) { return false; }
			$name = sanitize_text_field( $row['name'] );
			$url = trim( $row['url'] );
			$logo = (int) $row['logo'];
			if ( '' === $name && '' === $url && ! $logo ) { continue; }
			$parts = wp_parse_url( $url );
			if ( '' === $name || mb_strlen( $name ) > 80 || ! filter_var( $url, FILTER_VALIDATE_URL )
				|| 'https' !== ( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] )
				|| $url !== esc_url_raw( $url, array( 'https' ) ) || ( $logo && ! wp_attachment_is_image( $logo ) ) ) {
				return false;
			}
			$clean[] = compact( 'name', 'url', 'logo' );
		}
		if ( $clean ) {
			update_post_meta( $id, self::META, wp_slash( $clean ) );
		} else {
			delete_post_meta( $id, self::META );
		}
		return self::saved( $id ) === $clean;
	}

	public static function amazon_logo(): string {
		return plugins_url( 'assets/retailers/available-at-amazon.png', MSC_FILE );
	}

	public static function links( int $id, string $amazon ): array {
		$links = array();
		if ( $amazon ) {
			$links[] = array(
				'name' => 'Amazon', 'url' => $amazon, 'amazon' => true,
				'logo' => self::amazon_logo(),
			);
		}
		foreach ( self::saved( $id ) as $row ) {
			$links[] = array(
				'name' => $row['name'], 'url' => $row['url'], 'amazon' => false,
				'logo' => $row['logo'] ? ( wp_get_attachment_image_url( $row['logo'], 'medium' ) ?: '' ) : '',
			);
		}
		return $links;
	}
}
