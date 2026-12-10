<?php
namespace MSC;

/** A published card shows a short, ordered set of facts for its product category. */
final class AffiliateCardProfiles {
	public const TYPES = array(
		'general' => array( 'Product', array( 'model', 'size', 'color', 'quantity', 'warranty' ) ),
		'headphones' => array( 'Headphones & earbuds', array( 'fit', 'noise', 'battery', 'connection', 'weight' ) ),
		'display' => array( 'TVs & monitors', array( 'screen', 'resolution', 'panel', 'refresh', 'ports', 'model' ) ),
		'game' => array( 'Video games', array( 'platform', 'edition', 'format', 'rating', 'players', 'released' ) ),
		'gaming' => array( 'Consoles & gaming gear', array( 'platform', 'storage', 'connection', 'compatibility', 'model', 'warranty' ) ),
		'video' => array( 'Movie & TV editions', array( 'format', 'edition', 'rating', 'runtime', 'director', 'languages' ) ),
		'book' => array( 'Books & comics', array( 'author', 'format', 'edition', 'pages', 'released', 'languages' ) ),
		'collectible' => array( 'Collectibles', array( 'series', 'scale', 'size', 'material', 'quantity' ) ),
		'tech' => array( 'Computing & accessories', array( 'storage', 'speed', 'connection', 'compatibility', 'model', 'warranty' ) ),
		'home' => array( 'Home & kitchen', array( 'capacity', 'dimensions', 'material', 'power', 'weight', 'warranty' ) ),
		'pet' => array( 'Pet supplies', array( 'size', 'material', 'dimensions', 'weight', 'quantity' ) ),
	);

	public const LABELS = array(
		'author' => 'Author', 'battery' => 'Battery life', 'capacity' => 'Capacity', 'color' => 'Color',
		'compatibility' => 'Compatibility', 'connection' => 'Connectivity', 'dimensions' => 'Dimensions (L × W × H)',
		'director' => 'Director', 'edition' => 'Edition', 'fit' => 'Fit', 'format' => 'Format', 'languages' => 'Languages',
		'material' => 'Material', 'model' => 'Model', 'noise' => 'Noise cancellation', 'pages' => 'Pages', 'panel' => 'Panel',
		'platform' => 'Platform', 'players' => 'Players', 'ports' => 'Ports', 'power' => 'Power', 'quantity' => 'Pack size',
		'rating' => 'Content rating', 'refresh' => 'Refresh rate', 'released' => 'Release date', 'resolution' => 'Resolution',
		'runtime' => 'Runtime', 'scale' => 'Scale', 'screen' => 'Screen size', 'series' => 'Series', 'size' => 'Size',
		'speed' => 'Transfer speed', 'storage' => 'Storage', 'warranty' => 'Warranty', 'weight' => 'Weight',
	);

	/** Use the documented itemInfo objects before trying to read specs out of listing copy. */
	public static function catalog( array $info ): array {
		$display = static fn( $item ): string => self::text( $item['displayValue'] ?? '' );
		$binding = $display( $info['classifications']['binding'] ?? null );
		$format = self::values( $info['technicalInfo']['formats']['displayValues'] ?? array() );
		$languages = array();
		foreach ( (array) ( $info['contentInfo']['languages']['displayValues'] ?? array() ) as $language ) {
			$languages[] = $display( $language );
		}
		$contributors = array();
		foreach ( (array) ( $info['byLineInfo']['contributors'] ?? array() ) as $person ) {
			$role = $person['roleType'] ?? '';
			$name = self::text( $person['name'] ?? '' );
			if ( ! $name || ! in_array( $role, array( 'author', 'director' ), true ) ) { continue; }
			$contributors[ $role ][] = $name;
		}
		$measures = array();
		$dimensions = (array) ( $info['productInfo']['itemDimensions'] ?? array() );
		foreach ( array( 'length', 'width', 'height', 'weight' ) as $measure ) {
			$value = $display( $dimensions[ $measure ] ?? null );
			$unit = self::text( $dimensions[ $measure ]['unit'] ?? '' );
			if ( $value && $unit ) { $measures[ $measure ] = $value . ' ' . $unit; }
		}
		$released = $display( $info['contentInfo']['publicationDate'] ?? $info['productInfo']['releaseDate'] ?? null );
		$pages = $display( $info['contentInfo']['pagesCount'] ?? null );
		$quantity = $display( $info['productInfo']['unitCount'] ?? null );
		return array(
			'category' => $display( $info['classifications']['productGroup'] ?? null ),
			'binding' => $binding,
			'facts' => array_filter( array(
				'author' => self::values( $contributors['author'] ?? array() ),
				'director' => self::values( $contributors['director'] ?? array() ),
				'format' => $format ?: $binding,
				'edition' => $display( $info['contentInfo']['edition'] ?? null ),
				'pages' => ctype_digit( $pages ) && (int) $pages > 0 ? $pages : '',
				'released' => preg_match( '/^\d{4}-\d{2}-\d{2}/', $released, $match ) ? $match[0] : '',
				'languages' => self::values( $languages ),
				'rating' => $display( $info['contentRating']['audienceRating'] ?? null ),
				'model' => $display( $info['manufactureInfo']['model'] ?? $info['manufactureInfo']['itemPartNumber'] ?? null ),
				'warranty' => $display( $info['manufactureInfo']['warranty'] ?? null ),
				'size' => $display( $info['productInfo']['size'] ?? null ),
				'color' => $display( $info['productInfo']['color'] ?? null ),
				'quantity' => ctype_digit( $quantity ) && (int) $quantity > 1 ? $quantity : '',
				'weight' => $measures['weight'] ?? '',
				'dimensions' => isset( $measures['length'], $measures['width'], $measures['height'] )
					? implode( ' × ', array( $measures['length'], $measures['width'], $measures['height'] ) ) : '',
			) ),
		);
	}

	private static function text( $value ): string {
		return is_string( $value ) || is_int( $value ) || is_float( $value )
			? mb_substr( sanitize_text_field( (string) $value ), 0, 120 ) : '';
	}

	private static function values( $values ): string {
		$clean = array_filter( array_map( array( self::class, 'text' ), (array) $values ) );
		return self::text( implode( ', ', array_slice( array_unique( $clean ), 0, 3 ) ) );
	}

	public static function detect( array $data ): string {
		$name = implode( ' ', array( $data['title'] ?? '', $data['category'] ?? '', $data['binding'] ?? '' ) );
		$patterns = array(
			'headphones' => '/\b(?:headphones?|earbuds?|headsets?|airpods)\b/i',
			'collectible' => '/\b(?:action figure|collectible|funko pop|scale figure|statue)\b/i',
			'display' => '/\b(?:monitors?|television|smart tv|oled tv|qled tv)\b/i',
			'gaming' => '/\b(?:gaming console|game console|video game console|handheld console|(?:ps5|playstation [45]|xbox|nintendo switch(?: 2)?) console|gaming controller|wireless controller|dualSense|joy-con|gaming mouse|gaming keyboard)\b/i',
			'video' => '/\b(?:blu[ -]?ray|dvd|video on demand|uhd disc)\b/i',
			'book' => '/\b(?:books?|comic books?|graphic novels?|paperback|hardcover|kindle edition)\b/i',
			'tech' => '/\b(?:pc accessories|computer|laptop|ssd|hard drive|docking station|usb hub|power bank|charger|memory card)\b/i',
			'game' => '/\b(?:video games?|digital game|game download|playstation [45]|ps[45]|xbox|nintendo switch)\b/i',
			'pet' => '/\b(?:pet supplies|dog food|dog harness|dog leash|dog bed|cat litter|cat food|pet carriers?)\b/i',
			'home' => '/\b(?:home & kitchen|kitchen|cookware|air fryer|blender|coffee maker|vacuum cleaner|toaster)\b/i',
		);
		foreach ( $patterns as $type => $pattern ) {
			if ( preg_match( $pattern, $name ) ) { return $type; }
		}
		if ( ! empty( $data['facts']['pages'] ) ) { return 'book'; }
		return preg_match( '/\belectronics\b/i', $name ) ? 'tech' : 'general';
	}

	/** Only extract explicit values. Measurements stay with their units and qualifiers. */
	public static function facts( array $data ): array {
		$facts = (array) ( $data['facts'] ?? array() );
		$title = (string) ( $data['title'] ?? '' );
		$copy = implode( "\n", array(
			$title, (string) ( $data['description'] ?? '' ),
			...array_filter( (array) ( $data['features'] ?? array() ), 'is_string' ),
		) );
		$patterns = array(
			'platform' => '/\b(PlayStation\s*[45]|PS[45]|Nintendo Switch(?: 2)?|Xbox Series [XS](?:\s*[|\/]\s*S)?|Xbox One|Windows PC)\b/i',
			'edition' => '/\b(SteelBook|Collector[’\x27]s Edition|Deluxe Edition|Limited Edition|Special Edition|Standard Edition|Anniversary Edition|Box Set)\b/iu',
			'format' => '/\b(4K Ultra HD(?: Blu[ -]?ray)?|Blu[ -]?ray|DVD|Hardcover|Paperback|Kindle Edition|Digital Download)\b/i',
			'screen' => '/\b(\d{2,3}(?:\.\d+)?\s*(?:-|\s)?(?:inch(?:es)?|″))\b(?=\W{0,2}(?:screen|display|monitor|TV)|[^.!?\n]{0,24}\b(?:monitor|display|TV)\b)/iu',
			'resolution' => '/\b(3840\s*[×x]\s*2160|2560\s*[×x]\s*1440|1920\s*[×x]\s*1080|4K UHD|4K Ultra HD|2160p|1440p|1080p|Full HD)\b/iu',
			'panel' => '/\b(QD-OLED|OLED|QLED|Mini[ -]LED|IPS|VA panel)\b/i',
			'refresh' => '/\b(\d{2,3}\s*Hz)\b[^.!?\n]{0,26}\brefresh|\brefresh rate\s*[:\-]?\s*(\d{2,3}\s*Hz)\b/i',
			'fit' => '/\b(over[ -]ear|in[ -]ear|on[ -]ear|open[ -]ear)\b/i',
			'battery' => '/\b((?:up to\s+)?\d{1,3}(?:\.\d+)?\s*(?:hours?|hrs?))\b(?:\s+of)?\s+(?:battery(?: life)?|playback|listening time)|\bbattery life\s*[:\-]?\s*((?:up to\s+)?\d{1,3}(?:\.\d+)?\s*(?:hours?|hrs?))\b/i',
			'connection' => '/\b(Bluetooth(?:\s+\d(?:\.\d){0,2})?|Wi[ -]Fi\s?[567E]?|USB[ -]C|USB[ -]A|3\.5\s*mm)\b/i',
			'ports' => '/\b(HDMI\s*2\.[01]|USB[ -]C|DisplayPort\s*1\.[24])\b/i',
			'storage' => '/\b(\d+(?:\.\d+)?\s*(?:GB|TB))\b\s+(?:of\s+)?(?:SSD|storage|hard drive|internal storage)|\b(?:SSD|storage|hard drive)\s*[:\-]?\s*(\d+(?:\.\d+)?\s*(?:GB|TB))\b/i',
			'speed' => '/\b((?:up to\s+)?[\d,]+(?:\.\d+)?\s*(?:MB\/s|GB\/s|Gbps))\b/i',
			'compatibility' => '/\bcompatible with\s+([^.!;\n]{3,90})/i',
			'rating' => '/\b(ESRB(?:\s+Rated)?\s*[:\-]?\s*(?:Everyone 10\+|Everyone|Teen|Mature 17\+|E10\+|[ETM])|PEGI\s+(?:3|7|12|16|18)|PG-13|TV-MA|TV-14)\b/i',
			'players' => '/\b((?:\d{1,2}\s*(?:[-–]|to)\s*)?\d{1,2}\s+players?)\b/iu',
			'runtime' => '/\b(?:running time|run ?time)\s*[:\-]?\s*(\d{1,3}\s*(?:minutes?|mins?))\b/i',
			'pages' => '/\b(\d{1,4})\s+pages?\b/i',
			'scale' => '/\b(1\s*[:\/]\s*\d{1,3}(?:\.\d+)?)\s+scale\b/i',
			'material' => '/\b(stainless steel|cast iron|tempered glass|solid wood|silicone|nylon)\b/i',
			'capacity' => '/\b(\d+(?:\.\d+)?\s*(?:quarts?|qt|liters?|litres?|fl\.?\s*oz|cups?))\b/i',
			'power' => '/\b(\d{2,4}\s*(?:watts?|W))\b/i',
		);
		foreach ( $patterns as $key => $pattern ) {
			if ( empty( $facts[ $key ] ) && preg_match( $pattern, $copy, $matches ) ) {
				$facts[ $key ] = self::text( ( $matches[1] ?? '' ) ?: ( $matches[2] ?? '' ) );
			}
		}
		if ( empty( $facts['noise'] ) && preg_match( '/\bactive noise cancel(?:l?)(?:ing|lation)\b/i', $copy )
			&& ! preg_match( '/\b(?:no|without|lacks?)\s+(?:active noise cancel|ANC)/i', $copy ) ) {
			$facts['noise'] = 'Active';
		}
		return $facts;
	}

	public static function view( array $data, array $reference ): array {
		$type = $reference['card_type'] ?? '';
		$type = isset( self::TYPES[ $type ] ) ? $type : self::detect( $data );
		list( $label, $keys ) = self::TYPES[ $type ];
		$facts = array_replace( self::facts( $data ), $reference['specs'] ?? array() );
		$specs = array();
		foreach ( $keys as $key ) {
			$value = self::text( $facts[ $key ] ?? '' );
			if ( '' !== $value ) { $specs[] = array( 'label' => self::LABELS[ $key ], 'value' => $value ); }
		}
		return array( 'profile' => $type, 'category' => $label, 'specs' => $specs );
	}
}
