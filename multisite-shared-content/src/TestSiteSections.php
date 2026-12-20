<?php
namespace MSC;

/** Public editorial paths keyed by the local term slugs. Never rename imported terms. */
final class TestSiteSections {
	private const CATEGORIES = array(
		'a' => array(
			'movies' => 'movies', 'tv' => 'tv', 'games' => 'games', 'trailers' => 'trailers',
			'anime' => 'anime', 'toys' => 'toys', 'guides' => 'guides', 'horror' => 'horror',
			'documentaries' => 'documentaries', 'family' => 'family',
			'movie-news' => 'hub/movie-news', 'movie-features' => 'hub/movie-features',
			'movie-reviews' => 'hub/movie-reviews', 'tv-news' => 'hub/tv-news', 'tv-features' => 'hub/tv-features',
			'video-game-news' => 'hub/video-game-news', 'video-game-features' => 'hub/video-game-features',
			'video-game-reviews' => 'hub/video-game-reviews', 'sci-fi' => 'hub/sci-fi',
			'marvel-and-dc-news' => 'hub/marvel-and-dc-news',
			'netflix' => 'hub/netflix', 'apple-tv-plus' => 'hub/apple-tv-plus', 'disney-plus' => 'hub/disney-plus',
			'hulu' => 'hub/hulu', 'hbo-max' => 'hub/hbo-max', 'amazon-prime-video' => 'hub/amazon-prime-video',
			'paramount' => 'hub/paramount', 'peacock' => 'hub/peacock',
		),
		'b' => array(
			'movies' => 'movies', 'tv' => 'tv', 'comics' => 'comics', 'news' => 'news',
			'geek-culture' => 'geek-culture', 'cosplay' => 'cosplay', 'video-games' => 'video-games',
			'features' => 'features',
		),
		'c' => array(
			'news' => 'news', 'guides' => 'guides', 'videos' => 'videos', 'features' => 'originals',
			'games' => 'category/games', 'film' => 'category/film', 'tv' => 'category/tv', 'tech' => 'category/tech',
		),
		'd' => array(
			'news' => 'news', 'ps5' => 'ps5-playstation-5', 'ps4' => 'ps4-playstation-4',
			'psvr' => 'psvr', 'features' => 'features-2', 'opinion' => 'features-2/opinion', 'deals' => 'deals',
		),
		'e' => array(
			'dog-news' => 'news', 'health-guides' => 'dog-health', 'dog-training' => 'reference/dog-training',
			'dog-essentials' => 'products', 'dog-behavior' => 'dog-health/dog-behavior',
			'dog-food-dog-nutrition' => 'dog-health/dog-food-dog-nutrition',
			'dog-dental-care' => 'dog-health/dog-dental-care', 'canine-cancer' => 'dog-health/canine-cancer',
			'spay-neuter' => 'dog-health/spay-neuter', 'dog-ages-and-dog-stages' => 'dog-health/dog-ages-and-dog-stages',
			'dog-travel' => 'reference/dog-travel', 'dog-activities' => 'lifestyle/dog-activities',
			'pet-safety' => 'how-to/pet-safety', 'dog-blog' => 'dog-blog', 'puppies' => 'puppies',
			'dog-names-by-breed' => 'dog-names/dog-names-by-breed', 'dog-rescue' => 'advocacy/dog-rescue',
			'lifestyle' => 'lifestyle', 'dog-names' => 'dog-names', 'dog-parties' => 'dog-parties',
			'reference' => 'reference', 'flea-control' => 'flea-control',
		),
		'f' => array( 'news' => 'category/reality-news', 'features' => 'category/feature', 'recaps' => 'category/recaps' ),
	);

	public static function categories( string $site ): array {
		return self::CATEGORIES[ $site ] ?? array();
	}

	/** Prepend only real sections, ahead of generic page and catalog rules. */
	public static function rules( array $rules ): array {
		$site = TestSitePermalinks::site();
		$paths = self::categories( $site );
		if ( ! $paths ) { return $rules; }
		$terms = get_terms( array(
			'taxonomy' => 'category', 'slug' => array_keys( $paths ), 'fields' => 'id=>slug', 'hide_empty' => false,
		) );
		if ( is_wp_error( $terms ) ) { return $rules; }
		$sections = array();
		foreach ( $terms as $id => $slug ) {
			$path = $paths[ $slug ];
			$query = 'index.php?cat=' . (int) $id;
			$sections[ $path . '/?$' ] = $query;
			$sections[ $path . '/page/([1-9][0-9]*)/?$' ] = $query . '&paged=$matches[1]';
			$sections[ $path . '/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$' ] = $query . '&feed=$matches[1]';
		}
		return $sections + $rules;
	}

	public static function invalidate(): void {
		if ( TestSitePermalinks::site() ) { delete_option( 'msc_test_site_url_version' ); }
	}

	public static function term_link( string $url, \WP_Term $term ): string {
		$site = TestSitePermalinks::site();
		if ( ! $site ) { return $url; }
		if ( 'category' === $term->taxonomy ) {
			$path = self::categories( $site )[ $term->slug ] ?? '';
			if ( $path ) { $url = home_url( '/' . $path ); }
		} elseif ( 'c' === $site && 'msc_game_platform' === $term->taxonomy ) {
			$url = home_url( '/platform/' . ( 'pc-microsoft-windows' === $term->slug ? 'pc' : $term->slug ) );
		} elseif ( 'post_tag' !== $term->taxonomy ) {
			return $url;
		}
		return self::archive_style( $url );
	}

	public static function archive_style( string $url ): string {
		$site = TestSitePermalinks::site();
		if ( ! $site || str_contains( $url, '?' ) ) { return $url; }
		// switch_to_blog() changes home_url(), but the network root's rewrite front survives.
		if ( ms_is_switched() ) {
			$prefix = home_url( '/blog/' );
			if ( str_starts_with( $url, $prefix ) ) { $url = home_url( '/' . substr( $url, strlen( $prefix ) ) ); }
		}
		return 'f' === $site ? trailingslashit( $url ) : untrailingslashit( $url );
	}
}
