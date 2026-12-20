<?php
namespace MSC;

/** Shared editing workflow for the full record form and the ACF form. */
final class EditorLayout {
	public static function overview( string $type, array $schema, array $data ): ?string {
		if ( 'post_content' !== ( $schema['fields']['content']['property'] ?? '' ) ) { return null; }
		$key = Overview::source( $type, $data );
		$field = $schema['fields'][ $key ] ?? array();
		return 'richtext' === ( $field['type'] ?? '' ) && empty( $field['hidden'] ) ? $key : null;
	}

	public static function label( string $type, string $key, array $field, ?string $overview = null ): string {
		if ( $overview === $key ) { return 'msc_person' === $type ? 'Biography' : 'Overview'; }
		return EntityCatalog::editor_label( $key, $field );
	}

	public static function sections( array $fields, string $type = '' ): array {
		$ratings = DogBreeds::TYPE === $type ? DogBreeds::rating_fields() : array();
		$sections = array(
			'Overview' => array( false, array() ),
			'Catalog details' => array( false, array() ),
			'Breed ratings' => array( false, array() ),
			'Artwork and trailers' => array( false, array() ),
			'Release history and availability' => array( false, array() ),
			'Optional editorial details' => array( true, array() ),
			'Aggregate review scores' => array( true, array() ),
			'Additional settings' => array( true, array() ),
		);
		foreach ( $fields as $key => $field ) {
			$heading = match ( true ) {
				isset( $ratings[ $key ] ) => 'Breed ratings',
				(bool) preg_match( '/^(?:rotten_tomatoes|metacritic|opencritic|imdb|score)_/', $key ) => 'Aggregate review scores',
				in_array( $key, array( 'title', 'original_title', 'content', 'excerpt', 'editorial_synopsis', 'listical_blurb' ), true ) => 'Overview',
				in_array( $field['type'], array( 'media', 'media_list' ), true ) || in_array( $key, array( 'trailers', 'trailer_source_url' ), true ) => 'Artwork and trailers',
				in_array( $key, array( 'release_history', 'additional_release_dates', 'watch_options', 'release_dates', 'amazon_affiliate_url' ), true ) => 'Release history and availability',
				in_array( $key, array( 'movie_faq', 'rating_reason', 'franchise_context', 'post_credits_count', 'film_budget', 'film_budget_url', 'domestic_opening', 'worldwide_gross', 'box_office_currency', 'box_office_url' ), true ) => 'Optional editorial details',
				in_array( $key, array( 'slug', 'external_ids', 'additional_metadata', 'platform_ids', 'film_logline', 'seo_title', 'seo_description' ), true ) => 'Additional settings',
				default => 'Catalog details',
			};
			$sections[ $heading ][1][ $key ] = $field;
		}
		return array_filter( $sections, static fn( array $section ) => (bool) $section[1] );
	}

	public static function render( array $fields, string $type, callable $render_fields ): void {
		foreach ( self::sections( $fields, $type ) as $heading => list( $collapsed, $section_fields ) ) {
			$container = self::open( $heading, $collapsed );
			if ( 'Breed ratings' === $heading ) {
				echo '<p class="description">Use whole numbers from 1 to 5. Leave a rating blank to hide its stars on the classic breed profile.</p>';
				foreach ( DogBreeds::RATING_GROUPS as $key => list( $label, $traits ) ) {
					$overall = array_intersect_key( $section_fields, array( $key => true ) );
					$subratings = array_intersect_key( $section_fields, $traits );
					if ( ! $overall && ! $subratings ) { continue; }
					echo '<div class="msc-breed-rating-group">';
					if ( $overall ) { $render_fields( $overall ); }
					if ( $subratings ) {
						echo '<details class="msc-breed-subratings" name="msc-breed-subratings"><summary>Subratings for ' . esc_html( $label ) . '</summary>';
						$render_fields( $subratings );
						echo '</details>';
					}
					echo '</div>';
				}
			} else {
				$render_fields( $section_fields );
			}
			echo '</' . $container . '>';
		}
	}

	public static function open( string $heading, bool $collapsed ): string {
		$container = $collapsed ? 'details' : 'section';
		$label = $collapsed ? 'summary' : 'h2';
		echo '<' . $container . ' class="msc-editor-section"><' . $label . '>' . esc_html( $heading ) . '</' . $label . '>';
		return $container;
	}
}
