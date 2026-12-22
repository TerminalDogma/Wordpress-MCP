<?php
namespace MSC;

final class SidebarContent {
	public static function sections( array $modules, array $choices ): array {
		static $cache = array();
		$key = get_current_blog_id() . ':' . get_queried_object_id() . ':' . wp_json_encode( $modules );
		if ( isset( $cache[ $key ] ) ) { return $cache[ $key ]; }
		$sections = array();
		$seen = array( get_queried_object_id() );
		foreach ( $modules as $row ) {
			$type = $row['type'];
			if ( ! isset( $choices[ $type ] ) ) { continue; }
			if ( str_starts_with( $type, 'rail_' ) ) {
				if ( AdPlacements::enabled( $type ) ) { $sections[] = array( 'ad' => $type ); }
				continue;
			}
			$heading = $choices[ $type ];
			$items = self::items( $row, $seen, $heading );
			if ( ! $items ) { continue; }
			$sections[] = array( 'items' => $items, 'title' => $row['heading'] ?: $heading, 'style' => $row['style'], 'type' => $type );
			foreach ( $items as $item ) {
				$seen[] = (int) ( $item['post']->ID ?? $item['record']['mapping']['post_id'] );
			}
		}
		return $cache[ $key ] = $sections;
	}

	private static function items( array $row, array $seen, string &$heading ): array {
		$type = $row['type'];
		$query = array(
			'post_type' => 'post', 'post_status' => 'publish', 'has_password' => false, 'post__not_in' => $seen,
			'numberposts' => $row['limit'], 'orderby' => array( 'date' => 'DESC', 'ID' => 'DESC' ),
			'suppress_filters' => false, 'msc_cs_d_include_samples' => true,
		);
		if ( 'featured' === $type ) {
			$posts = msc_cs_d_posts( array_diff( msc_cs_d_featured_ids(), $seen ), array( 'post' ), $row['limit'] );
		} elseif ( 'related' === $type ) {
			$categories = wp_get_post_categories( get_queried_object_id() );
			if ( is_wp_error( $categories ) || ! $categories ) { return array(); }
			$posts = get_posts( $query + array( 'category__in' => $categories ) );
		} elseif ( 'movies' === $type ) {
			$filter = taxonomy_exists( ArticleTypes::TAXONOMY ) ? array( 'tax_query' => TestSiteSections::hub_filter( 'movie-news' ) )
				: array( 'category_name' => 'movies' );
			$posts = get_posts( $query + $filter );
		} elseif ( 'category' === $type ) {
			$term = get_term( $row['category'], 'category' );
			if ( ! $term || is_wp_error( $term ) ) { return array(); }
			$heading = $term->name;
			$filter = taxonomy_exists( ArticleTypes::TAXONOMY ) && ( 'guides' === $term->slug || TestSiteSections::hub( $term->slug ) )
				? array( 'tax_query' => TestSiteSections::hub_filter( $term->slug ) ) : array( 'cat' => $term->term_id );
			$posts = get_posts( $query + $filter );
		} elseif ( 'latest' === $type ) {
			$posts = get_posts( $query );
		} else {
			$module = HomepageModules::available( get_option( 'msc_site_identity', '' ) )[ $type ];
			$items = HomepageModules::read( $type, $module )['items'];
			$items = array_filter( $items, static fn( $item ) => ! in_array( (int) ( $item['post']->ID ?? $item['record']['mapping']['post_id'] ), $seen, true ) );
			return array_slice( $items, 0, $row['limit'] );
		}
		return array_map( static fn( $post ) => array(
			'post' => $post, 'url' => get_permalink( $post ), 'title' => get_the_title( $post ),
			'date' => get_the_date( 'Y-m-d', $post ), 'detail' => '',
		), $posts );
	}

	public static function render( array $section ): void {
		require dirname( MSC_FILE ) . '/views/sidebar-feed.php';
	}
}
