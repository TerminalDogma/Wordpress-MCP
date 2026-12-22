<?php
namespace MSC;

/** Correct the original rotating or missing section on marked demo articles only. */
final class DemoSections {
	private const OPTION = 'msc_demo_sections';
	private const MARKERS = array( '_msc_network_demo_slug', '_msc_mcu_article', '_msc_cs_d_sample_slug', '_msc_movie_preview', '_msc_movie_spotlight_example', '_msc_editorial_coverage_demo' );
	public const SECTIONS = array(
		'a' => array( 'movies', 'tv', 'movies', 'movies', 'tv', 'tv', 'tv', 'movies', 'tv', 'movies', 'movies', 'movies', 'tv', 'movies' ),
		'b' => array( 'features', 'news', 'tv', 'features', 'features', 'news', 'features', 'news', 'features', 'tv', 'features', 'features', 'news', 'features' ),
		'c' => array( 'reviews', 'reviews', 'reviews', 'reviews', 'games', 'guides', 'games', 'guides', 'guides', 'games', 'news', 'news', 'news', 'games' ),
		'd' => array( 'news', 'news', 'news', 'features', 'features', 'news', 'news', 'features', 'news', 'features', 'features', 'features', 'news', 'features' ),
	);
	private const TYPES = array( 'features', 'news', 'trailers', 'features', 'features', 'news', 'news', 'news', 'features', 'news', 'features', 'features', 'features', 'features' );
	private const SAMPLES = array(
		'meridian-effects' => 'movies features', 'harbor-nine' => 'tv news', 'projectionist-streaming' => 'movies news',
		'hollis-house-teaser' => 'tv trailers', 'last-light-release' => 'movies news', 'road-comedy' => 'movies news',
		'projectionist-criticism' => 'movies features', 'harbor-nine-the-mooring-line' => 'tv reviews',
		'long-way-home-review' => 'movies reviews', 'avery-voss-interview' => 'movies features',
		'low-water-first-look' => 'movies features', 'hollis-house-review' => 'tv reviews',
		'red-mesa-review' => 'movies reviews', 'second-signal-trailer' => 'movies trailers',
		'last-meridian' => 'movies features', 'hollis-house-room-service' => 'tv features',
	);

	/** Network seed scripts switch blogs before the destination's taxonomies are registered. */
	public static function seeded( $meta_id, $id, $key ): void {
		if ( in_array( $key, self::MARKERS, true ) && TestSitePermalinks::site() ) { delete_option( self::OPTION ); }
	}

	/** Return the original category, corrected category and ComingSoon type. */
	private static function match_demo( int $id, string $site ): array {
		$key = get_post_meta( $id, '_msc_network_demo_slug', true );
		if ( preg_match( '/^network-' . $site . '-(\d+)$/', $key, $matches ) ) {
			$index = (int) $matches[1];
			if ( isset( self::SECTIONS[ $site ][ $index ] ) ) {
				// Older ComingSoon demos rotated through six categories, including Genres.
				$original = 'a' === $site ? array( 'Streaming', 'Movies', 'TV', 'Games', 'Trailers', 'Genres' )
					: array_values( array_diff( NetworkSites::profiles()[ $site ]['nav'], array( 'Home' ) ) );
				return array( sanitize_title( $original[ $index % count( $original ) ] ), self::SECTIONS[ $site ][ $index ], self::TYPES[ $index ] );
			}
		}
		$slug = get_post_meta( $id, '_msc_mcu_article', true );
		if ( $slug && in_array( $site, array( 'a', 'b' ), true ) && 'demo-' . $slug === get_post_field( 'post_name', $id ) ) {
			$tv = in_array( $slug, array( 'loki-branch-timelines', 'wandavision-sitcoms', 'ms-marvel-animation', 'moon-knight-identity' ), true );
			return array( 'uncategorized', 'b' === $site ? 'features' : ( $tv ? 'tv' : 'movies' ), 'features' );
		}
		if ( 'f' === $site ) {
			$show = str_starts_with( $key, 'network-f-' ) && get_post_meta( $id, '_msc_realitytea_example', true ) === $key;
			$coverage = (string) get_post_meta( $id, '_msc_editorial_coverage_demo', true );
			if ( $show || str_starts_with( $coverage, 'jen-shah-telemarketing-fraud-' ) ) {
				return array( 'news', 'reality-news', '' );
			}
		}
		if ( 'a' === $site ) {
			if ( get_post_meta( $id, '_msc_movie_spotlight_example', true ) ) {
				$guides = has_category( 'guides', $id );
				return $guides ? array( 'guides', 'guides', 'features' ) : array( 'features', 'movies', 'features' );
			}
			$sample = get_post_meta( $id, '_msc_cs_d_sample_slug', true );
			if ( isset( self::SAMPLES[ $sample ] ) ) { return array_merge( array( 'uncategorized' ), explode( ' ', self::SAMPLES[ $sample ] ) ); }
			$preview = get_post_meta( $id, '_msc_movie_preview', true );
			if ( in_array( $preview, array( 'iron-man-features', 'iron-man-interviews', 'iron-man-news' ), true ) ) {
				return array( 'uncategorized', 'movies', ArticleTypes::infer( array( $preview ) ) );
			}
		}
		return array();
	}

	public static function pending( int $id ): bool {
		return ! get_option( self::OPTION ) && (bool) self::match_demo( $id, TestSitePermalinks::site() );
	}

	public static function upgrade(): void {
		$site = TestSitePermalinks::site();
		if ( ! $site || 'e' === $site || get_option( self::OPTION ) || ! get_option( 'msc_editorial_sections' ) ) { return; }
		$conditions = array( 'relation' => 'OR' );
		foreach ( self::MARKERS as $key ) { $conditions[] = array( 'key' => $key, 'compare' => 'EXISTS' ); }
		$posts = get_posts( array(
			'post_type' => 'post', 'numberposts' => -1, 'msc_cs_d_include_samples' => true,
			'meta_query' => array( $conditions, array( 'key' => '_msc_demo_section_checked', 'compare' => 'NOT EXISTS' ) ),
		) );
		foreach ( $posts as $post ) {
			$id = $post->ID;
			$change = self::match_demo( $id, $site );
			if ( ! $change || get_post_meta( $id, '_edit_last', true ) || get_post_meta( $id, '_yoast_wpseo_primary_category', true ) ) { continue; }
			list( $old, $new, $type ) = $change;
			$current = get_the_category( $id );
			if ( count( $current ) === 1 && in_array( $current[0]->slug, array( $old, $new ), true ) && ( 'a' !== $site || ! ArticleTypes::assigned( $id ) ) ) {
				if ( $current[0]->slug !== $new ) {
					$category = get_term_by( 'slug', $new, 'category' );
					if ( ! $category || is_wp_error( wp_set_post_categories( $id, array( $category->term_id ) ) ) ) { continue; }
				}
				if ( 'a' === $site ) { ArticleTypes::set( $id, $type ); }
			}
			update_post_meta( $id, '_msc_demo_section_checked', 1 );
		}
		update_option( self::OPTION, 1 );
	}
}
