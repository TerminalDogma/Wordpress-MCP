<?php
use MSC\{ArticleTypes, CatalogArticles, DemoSections, TestSitePermalinks, TestSiteSections};

if ( '1' !== getenv( 'MSC_DISPOSABLE_TESTS' ) || ! is_super_admin() || 'a' !== TestSitePermalinks::site() ) {
	throw new RuntimeException( 'Use ComingSoon on the disposable test network.' );
}

$live = require dirname( MSC_FILE ) . '/data/editorial-categories.php';
$expected = array( 'a' => 14, 'b' => 9, 'c' => 5, 'd' => 15, 'e' => 18, 'f' => 6 );
if ( $expected !== array_map( 'count', $live ) || isset( $live['e']['dog-blog'] ) || isset( $live['c']['originals'] ) ) {
	throw new RuntimeException( 'Review the editorial selection before changing which categories get installed.' );
}
foreach ( $live as $site => $paths ) {
	foreach ( $paths as $path => $name ) {
		if ( str_contains( $path, '/' ) && ! isset( $paths[ dirname( $path ) ] ) ) {
			throw new RuntimeException( 'Missing parent for ' . $path );
		}
	}
}

$tag = 'Section regression ' . wp_generate_uuid4();
$ids = array();
try {
	// The original demo cycled through the navigation. Story 1 was a TV announcement assigned Movies.
	foreach ( array( 'legacy' => 'movies', 'edited' => 'books', 'feature' => 'movies' ) as $key => $section ) {
		$term = get_term_by( 'slug', $section, 'category' );
		$post = wp_insert_post( array(
			'post_status' => 'publish', 'post_title' => $tag . ' ' . $key, 'post_category' => array( $term->term_id ),
			'tags_input' => array( $tag ), 'meta_input' => array( '_msc_network_demo_slug' => 'network-a-' . ( 'feature' === $key ? 0 : 1 ) ),
		), true );
		if ( is_wp_error( $post ) ) { throw new RuntimeException( $post->get_error_message() ); }
		$ids[ $key ] = $post;
	}
	DemoSections::upgrade();
	if ( ! has_category( 'tv', $ids['legacy'] ) || ! has_category( 'books', $ids['edited'] ) ||
		'news' !== ArticleTypes::assigned( $ids['legacy'] ) || 'features' !== ArticleTypes::assigned( $ids['feature'] ) ) {
		throw new RuntimeException( 'The migration must classify only unchanged demo assignments.' );
	}
	$record = array( 'type' => 'msc_movie', 'data' => array( 'title' => $tag ) );
	foreach ( array( 'features' => 'feature', 'news' => 'legacy' ) as $type => $key ) {
		$posts = wp_list_pluck( CatalogArticles::query( $record, 1, $type )->posts, 'ID' );
		$other = 'features' === $type ? 'legacy' : 'feature';
		if ( ! in_array( $ids[ $key ], $posts, true ) || in_array( $ids[ $other ], $posts, true ) ) {
			throw new RuntimeException( 'Wrong catalog coverage in ' . $type );
		}
	}
	wp_set_post_categories( $ids['legacy'], array( get_term_by( 'slug', 'movies', 'category' )->term_id ) );
	delete_option( 'msc_demo_sections' );
	DemoSections::upgrade();
	if ( ! has_category( 'movies', $ids['legacy'] ) ) { throw new RuntimeException( 'A rerun undid an editorial choice.' ); }
	$article = get_post( $ids['feature'] );
	$section = TestSiteSections::primary( $article );
	foreach ( array( 'news' => 'Movie News', 'features' => 'Movie Feature', 'reviews' => 'Movie Review',
		'guides' => 'Movie Guide', 'trailers' => null, '' => null ) as $type => $expected_label ) {
		if ( $type ) { ArticleTypes::set( $article->ID, $type ); }
		else { wp_set_object_terms( $article->ID, array(), ArticleTypes::TAXONOMY ); }
		if ( $expected_label !== ArticleTypes::headline_label( $article, $section ) ) {
			throw new RuntimeException( 'Wrong movie label for ' . $type );
		}
		if ( 'guides' === $type ) {
			foreach ( array( 'guides', 'news', 'features', 'reviews' ) as $kind ) {
				$results = CatalogArticles::query( $record, 1, $kind )->posts;
				if ( ( 'guides' === $kind ) !== in_array( $article->ID, wp_list_pluck( $results, 'ID' ), true ) ) {
					throw new RuntimeException( 'Wrong guide coverage for ' . $kind );
				}
			}
			$module = \MSC\HomepageModules::read( 'guides', \MSC\HomepageModules::available( 'a' )['guides'] );
			if ( ! in_array( get_permalink( $article ), wp_list_pluck( $module['items'], 'url' ), true ) || home_url( '/guides' ) !== $module['url'] ) {
				throw new RuntimeException( 'The Guides module missed a typed guide.' );
			}
		}
	}
	foreach ( array( 'movie' => 'movies', 'tv' => 'tv', 'video-game' => 'games' ) as $hub => $topic ) {
		$slug = $hub . '-guides';
		if ( 'guides' !== ArticleTypes::infer( array( $slug ) ) ||
			$slug !== ( TestSiteSections::related_hubs( get_term_by( 'slug', $topic, 'category' ) )['Guides']->slug ?? null ) ) {
			throw new RuntimeException( 'Missing guides hub for ' . $topic );
		}
	}
	WP_CLI::success( 'Curated sections, repeatable upgrades, preserved editor choices and separate catalog coverage.' );
} finally {
	foreach ( $ids as $id ) { wp_delete_post( $id, true ); }
	$term = get_term_by( 'slug', sanitize_title( $tag ), 'post_tag' );
	if ( $term ) { wp_delete_term( $term->term_id, 'post_tag' ); }
}

// Other brands assign topic and format through categories. Never guess between two possible topics.
foreach ( array(
	'b' => array(
		'tv' => null, 'features' => null, 'movies,news' => 'Movie News', 'tv,features' => 'TV Feature',
		'movies,tv,features' => null, 'movies,guides' => 'Movie Guide', 'guides' => null,
	),
	'c' => array( 'games,guides' => 'Game Guide', 'tv,guides' => 'TV Guide', 'games,reviews' => 'Game Review' ),
	'd' => array( 'ps5,news' => 'PS5 News', 'ps4,features' => 'PS4 Feature', 'ps5,guides' => 'PS5 Guide' ),
	'e' => array( 'dog-training,dog-news' => 'Dog Training News', 'health-guides' => null, 'dog-training,guides' => 'Dog Training Guide' ),
	'f' => array( 'reality-news' => null, 'celebrities,features' => 'Celebrity Feature', 'celebrities,guides' => 'Celebrity Guide' ),
	'main' => array( 'guides' => null ),
) as $brand => $cases ) {
	$site = get_sites( array( 'path' => 'main' === $brand ? '/' : "/site-$brand/", 'number' => 1 ) )[0];
	switch_to_blog( $site->blog_id );
	$id = 0;
	try {
		$guides = get_term_by( 'slug', 'guides', 'category' );
		if ( ! $guides || $guides->parent || 'Guides' !== $guides->name ) {
			throw new RuntimeException( "Missing top-level Guides on $brand" );
		}
		$id = wp_insert_post( array( 'post_title' => 'Article label check', 'post_status' => 'draft' ) );
		$article = get_post( $id );
		foreach ( $cases as $slugs => $expected_label ) {
			$categories = array();
			foreach ( explode( ',', $slugs ) as $slug ) {
				$term = get_term_by( 'slug', $slug, 'category' );
				if ( ! $term ) { throw new RuntimeException( "Missing $slug on $brand" ); }
				$categories[] = $term->term_id;
			}
			wp_set_post_categories( $id, $categories );
			if ( $expected_label !== ArticleTypes::headline_label( $article, TestSiteSections::primary( $article ) ) ) {
				throw new RuntimeException( "Unexpected headline label on $brand for $slugs" );
			}
		}
	} finally {
		if ( $id ) { wp_delete_post( $id, true ); }
		restore_current_blog();
	}
}
WP_CLI::success( 'Explicit category pairs and single-category label fallbacks.' );
