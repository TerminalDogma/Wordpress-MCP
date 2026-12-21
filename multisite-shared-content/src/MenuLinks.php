<?php
namespace MSC;

/** Resolve destinations against the current site, including after a slug changes. */
final class MenuLinks {
	public static function types(): array {
		$types = array(
			'section' => 'Section with submenu', 'home' => 'Homepage', 'url' => 'Custom URL',
			'tax:category' => 'Category', 'tax:post_tag' => 'Tag',
		);
		if ( taxonomy_exists( ArticleTypes::TAXONOMY ) ) { $types['tax:article_type'] = 'Article Type'; }
		if ( self::anchors() ) { $types['anchor'] = 'Homepage section'; }
		if ( self::archives() ) { $types['archive'] = 'Post type archive'; }
		foreach ( self::posts() as $name => $type ) {
			$types[ 'post:' . $name ] = $type->labels->singular_name;
		}
		return $types;
	}

	private static function posts(): array {
		return array_filter( get_post_types( array( 'public' => true ), 'objects' ), static fn( $type ) =>
			'attachment' !== $type->name && is_post_type_viewable( $type ) && $type->show_in_nav_menus );
	}

	public static function archives(): array {
		$archives = array();
		foreach ( self::posts() as $name => $type ) {
			if ( $type->has_archive ) { $archives[ $name ] = $type->label; }
		}
		return $archives;
	}

	public static function anchors(): array {
		$identity = get_option( 'msc_site_identity', '' );
		if ( ! HomepageLayout::supported( $identity ) ) { return array(); }
		$labels = msc_network_homepage_sections( $identity );
		$available = array(
			'latest' => 'Latest', 'featured' => 'Featured', 'trending' => 'Trending',
			'network' => 'Across the Network', 'weekly' => $labels['week'], 'releases' => $labels['releases'],
			'tea' => 'Get the Tea',
		);
		$anchors = array();
		$optional = HomepageModules::available( $identity );
		foreach ( HomepageLayout::rows( $identity ) as $row ) {
			foreach ( $row as $key ) {
				if ( isset( $available[ $key ] ) ) { $anchors[ $key ] = $available[ $key ]; }
				elseif ( isset( $optional[ $key ] ) && ! TopicSpotlight::is_key( $key ) ) { $anchors[ $key ] = $optional[ $key ]['title']; }
			}
		}
		return $anchors;
	}

	private static function visible( ?\WP_Post $post, string $type ): bool {
		if ( ! $post || $post->post_type !== $type || 'publish' !== $post->post_status || '' !== $post->post_password ) { return false; }
		$uuid = get_post_meta( $post->ID, '_msc_uuid', true );
		if ( ! $uuid ) { return true; }
		$record = Presentation::record( $uuid );
		return $record && $post->ID === (int) $record['mapping']['post_id'] && NetworkSites::show_in_catalog( $record );
	}

	/** Null means unavailable. Only a section intentionally has an empty URL. */
	public static function resolve( string $type, string $value ): ?array {
		if ( 'section' === $type ) { return array( 'url' => '', 'name' => 'Section' ); }
		if ( 'home' === $type ) { return array( 'url' => home_url( '/' ), 'name' => 'Home' ); }
		if ( 'url' === $type ) {
			if ( ! preg_match( '~^(?:https?://[^/]|/(?!/)|#.)~i', $value ) || preg_match( '/[[:space:]]/', $value ) || str_contains( $value, chr( 92 ) ) ) { return null; }
			$url = esc_url_raw( $value, array( 'https', 'http' ) );
			if ( ! $url || ( 'h' === strtolower( $url[0] ) && ! wp_parse_url( $url, PHP_URL_HOST ) ) ) { return null; }
			return array( 'url' => $url, 'name' => $url );
		}
		if ( 'anchor' === $type ) {
			$name = self::anchors()[ $value ] ?? '';
			$id = array(
				'latest' => 'latest', 'featured' => 'featured', 'trending' => 'csd-trending-title',
				'weekly' => 'csd-week-title', 'releases' => 'csd-movies-title', 'network' => 'csd-network-title', 'tea' => 'get-the-tea',
			)[ $value ] ?? 'csd-module-' . $value;
			return $name ? array( 'url' => home_url( '/#' . $id ), 'name' => $name ) : null;
		}
		if ( 'archive' === $type ) {
			$name = self::archives()[ $value ] ?? '';
			$url = $name ? get_post_type_archive_link( $value ) : false;
			return $url ? array( 'url' => $url, 'name' => $name ) : null;
		}
		if ( ! ctype_digit( $value ) || (int) $value < 1 ) { return null; }
		if ( in_array( $type, array( 'tax:category', 'tax:post_tag', 'tax:article_type' ), true ) ) {
			$term = get_term( (int) $value, substr( $type, 4 ) );
			if ( ! $term instanceof \WP_Term ) { return null; }
			$url = get_term_link( $term );
			return is_wp_error( $url ) ? null : array( 'url' => $url, 'name' => Presentation::text( $term->name ) );
		}
		$name = substr( $type, 5 );
		if ( ! str_starts_with( $type, 'post:' ) || ! isset( self::posts()[ $name ] ) ) { return null; }
		$post = get_post( (int) $value );
		if ( ! self::visible( $post, $name ) ) { return null; }
		$url = get_permalink( $post );
		return $url ? array( 'url' => $url, 'name' => Presentation::text( get_the_title( $post ) ) ?: '(Untitled)' ) : null;
	}

	public static function search(): void {
		if ( ! current_user_can( 'edit_others_posts' ) ) { wp_send_json_error( null, 403 ); }
		check_ajax_referer( 'msc_menu_search' );
		$type = is_string( $_GET['kind'] ?? null ) ? wp_unslash( $_GET['kind'] ) : '';
		$text = is_string( $_GET['q'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$results = array();
		if ( in_array( $type, array( 'tax:category', 'tax:post_tag', 'tax:article_type' ), true ) ) {
			$terms = get_terms( array( 'taxonomy' => substr( $type, 4 ), 'search' => $text, 'number' => 30, 'hide_empty' => false ) );
			if ( is_wp_error( $terms ) ) { wp_send_json_error(); }
			foreach ( $terms as $term ) {
				$results[] = array( 'value' => (string) $term->term_id, 'name' => Presentation::text( $term->name ), 'hint' => $term->slug );
			}
		} elseif ( str_starts_with( $type, 'post:' ) && isset( self::posts()[ substr( $type, 5 ) ] ) ) {
			$name = substr( $type, 5 );
			$posts = get_posts( array(
				'post_type' => $name, 'post_status' => 'publish', 'has_password' => false, 'numberposts' => 30,
				's' => $text, 'search_columns' => array( 'post_title' ), 'suppress_filters' => false, 'msc_cs_d_include_samples' => true,
			) );
			foreach ( $posts as $post ) {
				if ( ! self::visible( $post, $name ) ) { continue; }
				$results[] = array( 'value' => (string) $post->ID, 'name' => Presentation::text( get_the_title( $post ) ) ?: '(Untitled)', 'hint' => $post->post_name );
			}
		} else { wp_send_json_error( null, 400 ); }
		wp_send_json_success( $results );
	}
}
