<?php
namespace MSC;

/** A spelling is shared, while publication and local editorial fields are site-specific. */
final class BabyNames {
	public const TYPE = 'msc_baby_name';
	public const SITES = array( 'cafemom', 'mamaslatinas', 'momtastic' );
	public const SOURCES = 'msc_baby_name_sources';

	public const DETAILS = array( 'meaning', 'origin', 'pronunciation', 'nicknames' );

	/** A display and comparison key only. Never change the saved spelling, slug or editorial identity. */
	public static function accent_key( string $name ): string {
		// Treat ø like o in the finder and partner comparisons, including Bjørn and Bjorn.
		$name = strtr( $name, array( 'ø' => 'o', 'Ø' => 'O' ) );
		if ( class_exists( \Normalizer::class ) ) {
			$decomposed = \Normalizer::normalize( $name, \Normalizer::FORM_D );
		} else {
			// WordPress also transliterates distinct letters such as æ and ł. Preserve them without intl.
			$decomposed = preg_replace_callback( '/[^\x00-\x7fÆæÞþÐðßĐđŁłŒœ]+/u', static fn( $m ) => remove_accents( $m[0], 'en_US' ), $name );
		}
		return mb_strtolower( preg_replace( '/[\x{0300}-\x{036f}]+/u', '', $decomposed ?: $name ) );
	}

	/** Static reference data, separate from the editable records and their local overrides. */
	public static function research(): array {
		static $data;
		$path = dirname( __DIR__ ) . '/data/baby-name-references/details.json';
		return $data ??= is_readable( $path ) ? json_decode( file_get_contents( $path ), true, 16, JSON_THROW_ON_ERROR ) : array();
	}

	/** Only describe the researched spelling and the exact pair of facts the note explains. */
	public static function history( string $title, array $values ): array {
		$entry = self::research()[ $title ] ?? array();
		foreach ( array( 'origin', 'meaning' ) as $field ) {
			if ( empty( $entry[ $field ] ) || $entry[ $field ] !== ( $values[ $field ] ?? null ) ) { return array(); }
		}
		static $history;
		$path = dirname( __DIR__ ) . '/data/baby-name-references/history.json';
		$history ??= is_readable( $path ) ? json_decode( file_get_contents( $path ), true, 8, JSON_THROW_ON_ERROR ) : array();
		return $history[ $title ] ?? array();
	}

	public static function missing_details( array $data, array $entry ): array {
		$changes = array();
		foreach ( self::DETAILS as $field ) {
			if ( '' === trim( $data[ $field ] ?? '' ) && ! empty( $entry[ $field ] ) && ! empty( $entry['refs'][ $field ] ) ) {
				$changes[ $field ] = $entry[ $field ];
			}
		}
		return $changes;
	}

	// These describe the lists that feature a name, not claims about its etymology.
	public const COLLECTIONS = array(
		'Girls' => 'Niñas', 'Boys' => 'Niños', 'Gender neutral' => 'Nombres neutros',
		'Bilingual' => 'Bilingües', 'Vintage' => 'Clásicos', 'Nature' => 'Naturaleza',
		'Places' => 'Lugares', 'Books and screen' => 'Libros, cine y televisión',
		'Faith' => 'Religión', 'Music' => 'Música', 'Mythology' => 'Mitología',
		'Middle names' => 'Segundos nombres', 'Spanish' => 'Españoles', 'Italian' => 'Italianos',
		'French' => 'Franceses', 'Irish' => 'Irlandeses',
	);

	public static function schema( array $common ): array {
		$fields = array_intersect_key( $common, array_flip( array( 'title', 'content', 'slug', 'seo_title', 'seo_description' ) ) );
		$fields['title']['label'] = 'Name';
		$fields['meaning'] = array( 'type' => 'text', 'label' => 'Meaning' );
		$fields['origin'] = array( 'type' => 'text', 'label' => 'Language or origin' );
		$fields['pronunciation'] = array( 'type' => 'text', 'label' => 'Pronunciation' );
		$fields['nicknames'] = array( 'type' => 'text', 'label' => 'Nicknames' );
		$fields['name_collections'] = array( 'type' => 'multiselect', 'label' => 'Name collections', 'options' => array_keys( self::COLLECTIONS ) );
		$fields['name_lists'] = array( 'type' => 'json', 'hidden' => true );
		$fields['name_notes'] = array( 'type' => 'json', 'hidden' => true );
		$fields['name_key'] = array( 'type' => 'text', 'hidden' => true, 'override' => false );
		return array(
			'label' => 'Baby Names', 'slug' => 'baby-names', 'archive' => true, 'noindex' => true,
			'default_status' => 'draft', 'fields' => $fields,
		);
	}
}
