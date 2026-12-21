<?php
namespace Evolve\Syndication;

/** Serves the current site's outbound feeds for partner crawlers. */
final class Feed {
	// Limit expensive validation after the database has excluded known ineligible rows.
	private const MAX_CANDIDATES = 1000;
	private const QUERY = 'evolve_syndication';
	private const CONTENT = 'http://purl.org/rss/1.0/modules/content/';
	private const MEDIA = array(
		'yahoo' => 'http://search.yahoo.com/rss',
		'aol' => 'https://search.aol.com/rss',
		'newsbreak' => 'http://search.yahoo.com/mrss/',
		'smartnews' => 'http://search.yahoo.com/mrss/',
	);

	public static function boot(): void {
		add_filter( 'query_vars', static fn( array $vars ): array => array( ...$vars, self::QUERY ) );
		add_action( 'template_redirect', array( self::class, 'serve' ), 0 );
	}

	public static function serve(): void {
		$slug = get_query_var( self::QUERY, null );
		if ( null === $slug ) { return; }

		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		header( 'X-Content-Type-Options: nosniff' );

		if ( ! is_string( $slug ) || ! preg_match( '/^[a-z0-9][a-z0-9-]{0,79}$/D', $slug ) ) {
			self::stop( 404 );
		}
		foreach ( array_keys( Settings::PARTNERS ) as $partner ) {
			$config = Settings::get( $partner );
			if ( $slug === $config['feed_slug'] ) {
				self::respond( $partner, $config );
			}
		}
		self::stop( 404 );
	}

	private static function stop( int $status ): never {
		status_header( $status );
		exit;
	}

	private static function respond( string $partner, array $config ): never {
		if ( ! $config['enabled'] ) { self::stop( 404 ); }
		$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			header( 'Allow: GET, HEAD' );
			self::stop( 405 );
		}
		if ( ! Settings::authorize( $config ) ) {
			if ( is_ssl() && 'basic' === $config['auth_mode'] ) {
				header( 'WWW-Authenticate: Basic realm="Evolve Syndication"' );
			}
			self::stop( 401 );
		}

		$logo = self::url( $config['logo_url'] );
		if ( 'smartnews' === $partner && '' === $logo ) { self::stop( 503 ); }

		$json = 'json' === $config['format'] && in_array( $partner, array( 'yahoo', 'aol' ), true );
		header( 'Content-Type: ' . ( $json ? 'application/json' : 'application/rss+xml' ) . '; charset=UTF-8' );

		$limit = min( (int) $config['item_limit'], self::number( 'n', 100, 1, 100 ) );
		$start = $json && 'aol' === $partner ? self::number( 'start', 0, 0, 199 ) : 0;
		$yahoo_json = $json && 'yahoo' === $partner;
		$cursor = null;
		$seen = array();
		if ( $yahoo_json ) {
			$timestamp = self::number( 'start', null, max( PHP_INT_MIN, -30610224000 ), time() );
			$before_id = self::number( 'before_id', 0, 0, PHP_INT_MAX );
			if ( null !== $timestamp && ( $timestamp || $before_id ) ) {
				$cursor = array( gmdate( 'Y-m-d H:i:s', $timestamp ), $before_id );
			}
			if ( isset( $_GET['continuation'] ) ) {
				$token = $_GET['continuation'];
				if ( ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) { self::stop( 400 ); }
				$previous = get_transient( 'evolve_yahoo_page_' . $token );
				if ( ! is_array( $previous ) || $cursor !== $previous['cursor'] || $config['feed_slug'] !== $previous['slug'] ) { self::stop( 410 ); }
				$seen = $previous['seen'];
			}
		}
		if ( 'HEAD' === $method ) { self::stop( 200 ); }
		$size = $json && 'aol' === $partner ? 200 : $limit + (int) $yahoo_json;
		$scanned_cursor = null;
		$rows = self::articles( $partner, $config, $size, $yahoo_json, $cursor, $seen, $scanned_cursor );
		if ( $json ) {
			$page = array_slice( $rows, $start, $limit );
			if ( $yahoo_json && count( $rows ) > $limit ) {
				$last = end( $page );
				$scanned_cursor = array( $last['date_gmt'], (int) $last['id'] );
			}
			if ( $yahoo_json && $scanned_cursor ) {
				foreach ( $page as $row ) {
					$seen[ hash( 'sha256', $row['guid'] ) ] = $seen[ hash( 'sha256', $row['url'] ) ] = true;
				}
				// A link issued anywhere in this window gets a full 30 minutes. Repeated crawls can reuse the same entry.
				$now = time();
				$window = 5 * MINUTE_IN_SECONDS;
				$expires = $now - $now % $window + $window + 30 * MINUTE_IN_SECONDS;
				$state = array( 'cursor' => $scanned_cursor, 'slug' => $config['feed_slug'], 'seen' => $seen, 'expires' => $expires );
				$token = hash_hmac( 'sha256', wp_json_encode( $state ), wp_salt( 'nonce' ) );
				$key = 'evolve_yahoo_page_' . $token;
				if ( false === get_transient( $key ) && ! set_transient( $key, $state, $expires - $now )
					&& false === get_transient( $key ) ) { self::stop( 503 ); }
				$next = add_query_arg( array( 'start' => strtotime( $scanned_cursor[0] . ' UTC' ), 'before_id' => $scanned_cursor[1], 'n' => $limit,
					'continuation' => $token ), Settings::feed_url( $partner, $config ) );
				header( 'Link: <' . esc_url_raw( $next ) . '>; rel="next"', false );
			}
			status_header( 200 );
			echo wp_json_encode( self::json( $partner, $config, $page, $start, count( $rows ) ), JSON_UNESCAPED_SLASHES );
		} else {
			status_header( 200 );
			echo self::rss( $partner, $config, $rows, $logo );
		}
		exit;
	}

	private static function number( string $key, ?int $default, int $min, int $max ): ?int {
		$raw = $_GET[ $key ] ?? '';
		$value = is_string( $raw ) ? filter_var( $raw, FILTER_VALIDATE_INT ) : false;
		return false === $value ? $default : max( $min, min( $max, $value ) );
	}

	private static function articles( string $partner, array $config, int $limit, bool $by_publication, ?array $cursor, array $seen = array(), ?array &$scanned_cursor = null ): array {
		$types = array_values( array_intersect( $config['post_types'], array_keys( Settings::types() ) ) );
		if ( ! $config['allow_affiliate'] ) { $types = array_values( array_diff( $types, array( 'msc_item_list' ) ) ); }
		if ( ! $types || $limit < 1 ) { return array(); }
		$args = array(
			'post_type' => $types, 'post_status' => 'publish', 'has_password' => false,
			'posts_per_page' => min( 100, max( 30, $limit ) ),
			'orderby' => array( 'modified' => 'DESC', 'ID' => 'DESC' ),
			'ignore_sticky_posts' => true, 'no_found_rows' => true, 'update_post_term_cache' => false,
		);
		foreach ( $config['excluded_terms'] as $taxonomy => $terms ) {
			if ( ! $terms ) { continue; }
			// Filter before the candidate limit, so excluded posts never displace eligible stories.
			$args['tax_query'][] = array(
				'taxonomy' => $taxonomy, 'terms' => $terms, 'operator' => 'NOT IN', 'include_children' => false,
			);
			$args['update_post_term_cache'] = true;
		}
		if ( ! $config['default_include'] ) {
			$args['meta_key'] = Editorial::selection_key( $partner );
			$args['meta_value'] = 'include';
		}
		$rows = array();
		$selections_indexed = Editorial::upgrade_selections();
		$candidates = self::candidates( $args, $by_publication ? 'post_date_gmt' : 'post_modified', $partner, $selections_indexed, $cursor );
		foreach ( $candidates as $post ) {
			if ( ! Editorial::eligible( $post, $partner, $config ) ) { continue; }
			$row = self::article( $post, $partner, $config );
			if ( ! $row ) { continue; }
			$guid = hash( 'sha256', $row['guid'] );
			$url = hash( 'sha256', $row['url'] );
			if ( isset( $seen[ $guid ] ) || isset( $seen[ $url ] ) ) { continue; }
			$rows[] = $row + array( 'id' => $post->ID, 'date_gmt' => $post->post_date_gmt );
			$seen[ $guid ] = $seen[ $url ] = true;
			if ( count( $rows ) >= $limit ) { break; }
		}
		// A page may use its entire scan budget without finding a full page of unique eligible articles.
		if ( ! $candidates->valid() ) { $scanned_cursor = $candidates->getReturn(); }
		return $rows;
	}

	/** Page through candidates in the same stable order used by the feed. */
	private static function candidates( array $args, string $column, string $partner, bool $selections_indexed, ?array $after = null ): \Generator {
		global $wpdb;
		$query = new \WP_Query();
		$remaining = self::MAX_CANDIDATES;
		$batch_size = $args['posts_per_page'];
		// Visibility can change before WordPress invalidates the native post query cache.
		$args['cache_results'] = false;
		$eligibility = Editorial::candidate_filter( $partner );
		$where = static function ( string $sql, \WP_Query $active ) use ( $query, &$after, $column, $wpdb, $eligibility, $partner ): string {
			if ( $active !== $query ) { return $sql; }
			$sql = apply_filters( 'evolve_syndication_candidates_where', $sql );
			$sql .= $eligibility . " AND {$wpdb->posts}.post_content<>''";
			if ( in_array( $partner, array( 'yahoo', 'smartnews' ), true ) ) {
				$thumbnail = "EXISTS (SELECT 1 FROM {$wpdb->postmeta} photo WHERE photo.post_id={$wpdb->posts}.ID
					AND photo.meta_key='_thumbnail_id' AND photo.meta_value NOT IN ('','0'))";
				$sql .= ' AND (' . apply_filters( 'evolve_syndication_thumbnail_condition', $thumbnail ) . ')';
			}
			if ( ! $after ) { return $sql; }
			return $sql . $wpdb->prepare(
				" AND ({$wpdb->posts}.$column < %s OR ({$wpdb->posts}.$column = %s AND {$wpdb->posts}.ID < %d))",
				$after[0], $after[0], $after[1]
			);
		};
		$orderby = static function ( string $sql, \WP_Query $active ) use ( $query, $column, $wpdb ): string {
			return $active === $query && 'post_date_gmt' === $column ? "{$wpdb->posts}.post_date_gmt DESC, {$wpdb->posts}.ID DESC" : $sql;
		};
		do {
			$args['posts_per_page'] = $selections_indexed ? min( $batch_size, $remaining ) : $batch_size;
			add_filter( 'posts_where', $where, 10, 2 );
			add_filter( 'posts_orderby', $orderby, 10, 2 );
			try { $posts = $query->query( $args ); }
			finally {
				remove_filter( 'posts_where', $where, 10 );
				remove_filter( 'posts_orderby', $orderby, 10 );
			}
			update_meta_cache( 'post', wp_list_pluck( $posts, 'ID' ) );
			foreach ( $posts as $post ) {
				if ( ! $selections_indexed && 'exclude' === Editorial::selection( $post->ID, $partner ) ) { continue; }
				--$remaining;
				yield $post;
				if ( ! $remaining ) { return array( $post->$column, (int) $post->ID ); }
			}
			$last = end( $posts );
			$after = $last ? array( $last->$column, $last->ID ) : null;
			$count = count( $posts );
		} while ( $remaining > 0 && $count === $args['posts_per_page'] );
	}

	private static function url( $value ): string {
		if ( ! is_string( $value ) ) { return ''; }
		$url = esc_url_raw( $value, array( 'https', 'http' ) );
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) { return ''; }
		$local = in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
		return 'https' === $parts['scheme'] || $local ? $url : '';
	}

	private static function affiliate_url( string $url, string $rel ): bool {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		return preg_match( '/\bsponsored\b/i', $rel ) || preg_match( '/(^|\.)(amzn\.to|linksynergy\.com|awin1\.com)$/i', $host )
			|| ( preg_match( '/(^|\.)amazon\.[a-z.]+$/i', $host ) && preg_match( '/(?:^|&)tag=/i', $query ) );
	}

	/** Remove the entire saved subtree, including any fallback HTML, before inspecting links. */
	private static function editorial_markup( string $content ): string {
		if ( has_block( 'msc/affiliate-items', $content ) ) {
			$content = self::saved_markup( parse_blocks( $content ) );
		}
		// The standalone feed plugin can run without the shortcode registration.
		if ( str_contains( $content, '[affiliate_item' ) ) {
			$content = preg_replace( '/' . get_shortcode_regex( array( 'affiliate_item' ) ) . '/s', '', $content ) ?? '';
		}
		return $content;
	}

	private static function saved_markup( array $blocks ): string {
		$html = '';
		foreach ( $blocks as $block ) {
			if ( 'msc/affiliate-items' === $block['blockName'] ) { continue; }
			$index = 0;
			foreach ( $block['innerContent'] as $part ) {
				$html .= $part ?? self::saved_markup( array( $block['innerBlocks'][ $index++ ] ) );
			}
		}
		return $html;
	}

	/** Inspect referenced content without executing dynamic blocks or shortcodes. */
	private static function pattern_commerce( array $blocks, array &$seen, int $depth = 0 ): bool {
		foreach ( $blocks as $block ) {
			if ( 'msc/affiliate-items' === $block['blockName'] ) { continue; }
			if ( 'core/block' === $block['blockName'] ) {
				$id = absint( $block['attrs']['ref'] ?? 0 );
				if ( ! $id || isset( $seen[ $id ] ) ) { continue; }
				if ( $depth >= 15 || count( $seen ) >= 100 ) { return true; }
				$seen[ $id ] = true;
				$pattern = get_post( $id );
				if ( ! $pattern || 'wp_block' !== $pattern->post_type || 'publish' !== $pattern->post_status || $pattern->post_password ) { continue; }
				$html = new \WP_HTML_Tag_Processor( self::editorial_markup( $pattern->post_content ) );
				while ( $html->next_tag( 'A' ) ) {
					if ( self::affiliate_url( (string) $html->get_attribute( 'href' ), (string) $html->get_attribute( 'rel' ) ) ) { return true; }
				}
				if ( self::pattern_commerce( parse_blocks( $pattern->post_content ), $seen, $depth + 1 ) ) { return true; }
			}
			if ( $block['innerBlocks'] && self::pattern_commerce( $block['innerBlocks'], $seen, $depth ) ) { return true; }
		}
		return false;
	}

	/** Keep editorial markup, without executing blocks, shortcodes, or theme content filters. */
	private static function body( \WP_Post $post, string $url ): array {
		$affiliate = Editorial::affiliate( $post->ID ) || 'msc_item_list' === $post->post_type;
		$html = preg_replace( '#<(script|style|iframe|object|form)\b[^>]*>.*?</\1\s*>#is', '', self::editorial_markup( $post->post_content ) ) ?? '';
		$html = preg_replace( '/<!--.*?-->/s', '', $html ) ?? '';
		$allowed = array_fill_keys(
			array( 'p', 'div', 'span', 'br', 'hr', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 's', 'ul', 'ol', 'li', 'dl', 'dt', 'dd', 'blockquote', 'cite', 'figure', 'figcaption', 'table', 'caption', 'thead', 'tbody', 'tr', 'th', 'td' ),
			array()
		);
		$allowed['a'] = array_fill_keys( array( 'href', 'title', 'rel' ), true );
		$allowed['img'] = array_fill_keys( array( 'src', 'alt', 'width', 'height', 'data-credit' ), true );
		$html = wp_kses( wpautop( strip_shortcodes( $html ) ), $allowed, array( 'http', 'https' ) );

		$processor = new \WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();
			$attribute = 'A' === $tag ? 'href' : ( 'IMG' === $tag ? 'src' : '' );
			if ( '' === $attribute ) { continue; }
			$href = $processor->get_attribute( $attribute );
			if ( ! is_string( $href ) || '' === $href ) { continue; }
			$absolute = self::url( \WP_Http::make_absolute_url( $href, $url ) );
			if ( '' === $absolute ) {
				$processor->remove_attribute( $attribute );
				continue;
			}
			$processor->set_attribute( $attribute, $absolute );
			if ( 'A' === $tag && self::affiliate_url( $absolute, (string) $processor->get_attribute( 'rel' ) ) ) {
				$affiliate = true;
			}
		}
		return array( trim( $processor->get_updated_html() ), $affiliate );
	}

	private static function article( \WP_Post $post, string $partner, array $config ): ?array {
		$url = self::url( get_permalink( $post ) );
		$title = self::plain( $post->post_title );
		if ( '' === $url || '' === $title ) { return null; }
		if ( ! $config['allow_affiliate'] && has_block( 'core/block', $post ) ) {
			$seen = array();
			if ( self::pattern_commerce( parse_blocks( $post->post_content ), $seen ) ) { return null; }
		}
		list( $body, $affiliate ) = self::body( $post, $url );
		$text = self::plain( $body );
		if ( '' === $text || ( $affiliate && ! $config['allow_affiliate'] ) ) { return null; }

		$summary = self::plain( self::editorial_markup( $post->post_excerpt ) ) ?: wp_trim_words( $text, 35, '' );
		$thumbnail = self::thumbnail( $post, $partner );
		$authors = self::plain( get_the_author_meta( 'display_name', (int) $post->post_author ) );
		if ( 'yahoo' === $partner && ( self::words( $title ) < 2 || self::words( $summary ) < 4
			|| self::words( $text ) < 151 || strlen( $body ) >= 1020000 || ! $thumbnail ) ) { return null; }
		if ( 'aol' === $partner && ( self::words( $summary ) < 3 || self::words( $text ) < 150 ) ) { return null; }
		if ( 'smartnews' === $partner && ( ! $thumbnail || '' === $authors ) ) { return null; }

		// Lead artwork is provided separately as a thumbnail and in the article HTML.
		if ( $thumbnail && ( in_array( $partner, array( 'yahoo', 'smartnews' ), true )
			|| ! str_contains( $body, esc_attr( $thumbnail['url'] ) ) ) ) {
			$body = '<figure><img src="' . esc_url( $thumbnail['url'] ) . '" alt="' . esc_attr( $thumbnail['alt'] ) . '"'
				. ( $thumbnail['credit'] ? ' data-credit="' . esc_attr( $thumbnail['credit'] ) . '"' : '' ) . '>'
				. ( $thumbnail['caption'] ? '<figcaption>' . esc_html( $thumbnail['caption'] ) . '</figcaption>' : '' ) . '</figure>' . $body;
		}
		if ( 'yahoo' === $partner && strlen( $body ) >= 1048576 ) { return null; }

		$guid = Editorial::identifier( $post->ID, $partner );
		if ( '' === $guid && '' !== $config['legacy_id_meta'] ) {
			$legacy = get_post_meta( $post->ID, $config['legacy_id_meta'], true );
			if ( is_scalar( $legacy ) && strlen( (string) $legacy ) <= 512 && ! preg_match( '/[\x00-\x1f\x7f]/', (string) $legacy ) ) { $guid = (string) $legacy; }
		}
		if ( '' === $guid ) { $guid = $post->guid ?: $url; }

		$category = $config['category'];
		if ( '' === $category ) {
			$terms = get_the_category( $post->ID );
			$category = $terms[0]->name ?? ( 'yahoo' === $partner ? 'News' : '' );
		}
		return array(
			'guid' => $guid, 'url' => $url, 'title' => $title, 'summary' => $summary, 'body' => $body,
			'author' => $authors, 'thumbnail' => $thumbnail, 'category' => self::plain( $category ),
			'published' => (int) get_post_time( 'U', true, $post ),
			'updated' => (int) get_post_modified_time( 'U', true, $post ),
		);
	}

	private static function thumbnail( \WP_Post $post, string $partner ): ?array {
		$current = get_current_blog_id();
		$ref = apply_filters( 'evolve_syndication_thumbnail_reference', array( 'site_id' => $current, 'attachment_id' => get_post_thumbnail_id( $post ) ), $post );
		$id = (int) ( $ref['attachment_id'] ?? 0 );
		$owner = (int) ( $ref['site_id'] ?? 0 );
		if ( ! $id || ! $owner ) { return null; }
		if ( $owner === $current ) { return self::attachment_thumbnail( $id, $partner ); }
		$site = is_multisite() ? get_site( $owner ) : null;
		if ( ! $site || (int) $site->network_id !== get_current_network_id() || $site->archived || $site->spam || $site->deleted ) { return null; }
		switch_to_blog( $owner );
		try { return self::attachment_thumbnail( $id, $partner ); }
		finally { restore_current_blog(); }
	}

	private static function attachment_thumbnail( int $id, string $partner ): ?array {
		$art = $id ? wp_get_attachment_image_src( $id, 'full' ) : false;
		$url = $art ? self::url( $art[0] ) : '';
		if ( '' === $url ) { return null; }
		if ( 'yahoo' === $partner && ( $art[1] < 1280 || $art[2] < 720 || ! in_array(
			get_post_mime_type( $id ), array( 'image/jpeg', 'image/png', 'image/gif' ), true
		) ) ) { return null; }
		if ( 'newsbreak' === $partner && ( $art[1] < 201 || $art[2] < 201 ) ) { return null; }
		$credit = self::plain( get_post_meta( $id, 'image_credit', true ) );
		if ( '' === $credit ) {
			$manual = get_post_meta( $id, '_msc_manual_image_source', true );
			$open = get_post_meta( $id, '_msc_open_source', true );
			$credit = self::plain( $manual['credit'] ?? '' ) ?: self::plain( $open['attribution'] ?? '' );
		}
		return array(
			'url' => $url, 'width' => (int) $art[1], 'height' => (int) $art[2],
			'alt' => self::plain( get_post_meta( $id, '_wp_attachment_image_alt', true ) ),
			'caption' => self::plain( wp_get_attachment_caption( $id ) ),
			'credit' => $credit,
		);
	}

	private static function plain( $value ): string {
		return is_string( $value ) ? trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
	}

	private static function words( string $value ): int {
		return (int) preg_match_all( '/[\p{L}\p{N}]+/u', $value );
	}

	private static function valid_xml( string $value ): string {
		return preg_replace( '/[^\x09\x0a\x0d\x20-\x{d7ff}\x{e000}-\x{fffd}\x{10000}-\x{10ffff}]/u', '', $value ) ?? '';
	}

	private static function xml( string $value ): string {
		return htmlspecialchars( self::valid_xml( $value ), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	private static function tag( string $key, string $value ): string {
		return '<' . $key . '>' . self::xml( $value ) . '</' . $key . '>';
	}

	private static function rss( string $partner, array $config, array $rows, string $logo ): string {
		$smart = 'smartnews' === $partner;
		$feed = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<rss version="2.0" xmlns:content="' . self::CONTENT . '" xmlns:dc="http://purl.org/dc/elements/1.1/"'
			. ' xmlns:media="' . self::MEDIA[ $partner ] . '"'
			. ( $smart ? ' xmlns:snf="http://www.smartnews.be/snf"' : '' ) . '><channel>';
		$feed .= self::tag( 'title', self::plain( get_bloginfo( 'name' ) ) ) . self::tag( 'link', home_url( '/' ) );
		$description = self::plain( get_bloginfo( 'description' ) ) ?: self::plain( get_bloginfo( 'name' ) );
		$feed .= self::tag( 'description', $smart ? wp_html_excerpt( $description, 30 ) : $description );
		$feed .= self::tag( 'language', get_bloginfo( 'language' ) );
		$feed .= self::tag( 'pubDate', gmdate( DATE_RSS, $rows[0]['updated'] ?? time() ) );
		if ( $smart ) {
			$feed .= self::tag( 'ttl', (string) $config['ttl'] ) . '<snf:logo>' . self::tag( 'url', $logo ) . '</snf:logo>';
		}
		foreach ( $rows as $row ) {
			$item = self::rss_item( $partner, $row );
			if ( $smart && strlen( $feed ) + strlen( $item ) + 16 > 1000000 ) { continue; }
			$feed .= "\n" . $item;
		}
		return $feed . "\n</channel></rss>";
	}

	private static function rss_item( string $partner, array $row ): string {
		$item = '<item>' . self::tag( 'title', $row['title'] ) . self::tag( 'link', $row['url'] )
			. '<guid isPermaLink="false">' . self::xml( $row['guid'] ) . '</guid>'
			. self::tag( 'description', $row['summary'] )
			. self::tag( 'pubDate', gmdate( DATE_RSS, 'smartnews' === $partner ? max( $row['updated'], $row['published'] ) : $row['published'] ) );
		if ( in_array( $partner, array( 'yahoo', 'aol' ), true ) && $row['updated'] > $row['published'] ) {
			$item .= self::tag( 'updated', gmdate( DATE_RSS, $row['updated'] ) );
		}
		if ( '' !== $row['author'] ) { $item .= self::tag( 'dc:creator', $row['author'] ); }
		if ( '' !== $row['category'] ) { $item .= self::tag( 'category', $row['category'] ); }
		if ( $row['thumbnail'] ) {
			$image = $row['thumbnail'];
			$item .= '<media:thumbnail url="' . self::xml( $image['url'] ) . '" width="' . $image['width'] . '" height="' . $image['height'] . '" />';
		}
		return $item . '<content:encoded><![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', self::valid_xml( $row['body'] ) )
			. ']]></content:encoded></item>';
	}

	private static function json( string $partner, array $config, array $rows, int $start, int $total ): array {
		$yahoo = 'yahoo' === $partner;
		$date = $yahoo && 'rfc822' === $config['json_date_format'] ? DATE_RSS : DATE_ATOM;
		$items = array();
		foreach ( $rows as $row ) {
			$item = array(
				'guid' => $row['guid'], 'link' => $row['url'], 'title' => $row['title'],
				'summary' => $row['summary'], 'content' => $row['body'],
				'author' => $yahoo ? array( 'name' => $row['author'] ) : $row['author'],
				'published' => gmdate( $date, $row['published'] ), 'updated' => gmdate( $date, $row['updated'] ),
				'categories' => '' === $row['category'] ? array() : array( $row['category'] ),
			);
			if ( $yahoo && $row['thumbnail'] ) {
				$image = $row['thumbnail'];
				$item['media'] = array( array(
					'type' => 'image', 'url' => $image['url'], 'description' => $image['caption'],
					'credit' => $image['credit'], 'width' => $image['width'], 'height' => $image['height'],
				) );
			}
			$items[] = $item;
		}
		if ( $yahoo ) {
			return array(
				'schema_version' => '1.0', 'title' => self::plain( get_bloginfo( 'name' ) ),
				'description' => self::plain( get_bloginfo( 'description' ) ), 'url' => Settings::feed_url( $partner, $config ),
				'items' => $items,
			);
		}
		return array( 'items' => $items, 'pagination' => array( 'start' => $start, 'n' => count( $items ), 'total' => $total ) );
	}
}
