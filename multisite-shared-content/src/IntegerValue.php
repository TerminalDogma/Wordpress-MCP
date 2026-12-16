<?php
namespace MSC;

/** Split a numeric value without rounding decimal strings through a float. */
final class IntegerValue {
	/** Return the truncated integer, the sign of any fraction, and the sign of any overflow. */
	public static function parts( int|float|string $value ): array {
		if ( is_int( $value ) ) { return array( $value, 0, 0 ); }
		if ( is_float( $value ) ) {
			if ( $value < PHP_INT_MIN ) { return array( 0, 0, -1 ); }
			if ( $value >= -(float) PHP_INT_MIN ) { return array( 0, 0, 1 ); }
			$integer = (int) $value;
			return array( $integer, $value <=> (float) $integer, 0 );
		}

		if ( 1 !== preg_match( '/^([+-]?)([0-9]*)(?:\.([0-9]*))?(?:[eE]([+-]?[0-9]+))?$/D', trim( $value, " \t\n\r\v\f" ), $matches ) ) {
			throw new \InvalidArgumentException( 'Invalid number.' );
		}
		$negative = '-' === $matches[1];
		$sign = $negative ? -1 : 1;
		$digits = $matches[2] . ( $matches[3] ?? '' );
		$significant = ltrim( $digits, '0' );
		if ( '' === $significant ) { return array( 0, 0, 0 ); }

		$length = strlen( $digits );
		$limit = $negative ? substr( (string) PHP_INT_MIN, 1 ) : (string) PHP_INT_MAX;
		// Clamp the exponent outside the range that can affect this integer.
		$bound = $length + strlen( $limit );
		$exponent = max( -$bound, min( $bound, (int) ( $matches[4] ?? 0 ) ) );
		$places = strlen( $matches[2] ) - ( $length - strlen( $significant ) ) + $exponent;
		if ( $places <= 0 ) { return array( 0, $sign, 0 ); }
		if ( $places > strlen( $limit ) ) { return array( 0, 0, $sign ); }
		$whole = str_pad( substr( $significant, 0, $places ), $places, '0' );
		if ( strlen( $whole ) === strlen( $limit ) && strcmp( $whole, $limit ) > 0 ) { return array( 0, 0, $sign ); }
		$fraction = '' !== trim( substr( $significant, $places ), '0' ) ? $sign : 0;
		return array( (int) ( $negative ? '-' . $whole : $whole ), $fraction, 0 );
	}
}
