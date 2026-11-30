<?php
namespace MSC;

final class AmazonAffiliate {
	public const TYPES = array(
		'msc_movie', 'msc_show', 'msc_episode', 'msc_game', 'msc_console',
		'msc_comic', 'msc_comic_issue', 'msc_comic_arc', 'msc_franchise',
	);

	private const HOSTS = array(
		'amazon.com', 'amazon.ca', 'amazon.com.mx', 'amazon.com.br',
		'amazon.co.uk', 'amazon.de', 'amazon.fr', 'amazon.it', 'amazon.es',
		'amazon.nl', 'amazon.se', 'amazon.pl', 'amazon.com.be', 'amazon.ie',
		'amazon.co.jp', 'amazon.in', 'amazon.com.au', 'amazon.sg',
		'amazon.ae', 'amazon.sa', 'amazon.eg', 'amazon.com.tr', 'amazon.co.za',
		'primevideo.com', 'amzn.to', 'a.co', 'amzn.eu',
	);

	public static function url( $value ): string {
		$url = is_string( $value ) ? trim( $value ) : '';
		$parts = wp_parse_url( $url );
		if ( 'https' !== strtolower( $parts['scheme'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) {
			return '';
		}
		$host = preg_replace( '/^www\./', '', strtolower( $parts['host'] ?? '' ) );
		return in_array( $host, self::HOSTS, true ) ? esc_url_raw( $url, array( 'https' ) ) : '';
	}
}
