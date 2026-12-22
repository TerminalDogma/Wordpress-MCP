<?php
namespace MSC;

/** The editor groups legacy prose fields, but only full descriptions are public. */
final class Overview {
	public static function keys( string $type ): array {
		return in_array( $type, array( 'msc_movie', 'msc_show' ), true ) ? array( 'editorial_synopsis', 'content', 'excerpt' ) : array( 'content', 'excerpt' );
	}

	public static function source( string $type, array $data ): string {
		if ( in_array( $type, array( 'msc_movie', 'msc_show' ), true ) && '' !== trim( $data['editorial_synopsis'] ?? '' ) ) { return 'editorial_synopsis'; }
		return 'content';
	}

	public static function summary( array $record, int $words ): string {
		$data = $record['data'];
		$key = self::source( $record['type'], $data );
		$text = preg_replace( '~</(?:p|div|h[1-6]|li)>|<br\b[^>]*>~i', '$0 ', $data[ $key ] ?? '' );
		return wp_trim_words( Presentation::text( wp_strip_all_tags( strip_shortcodes( $text ) ) ), $words, '…' );
	}
}
