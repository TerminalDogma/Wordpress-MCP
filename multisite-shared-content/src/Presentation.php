<?php
namespace MSC;

/** Public presentation helpers always enforce this site's publication state. */
final class Presentation {
	private const INITIAL_CREDITS = 10;
	private static array $records = array();

	/** Decode source text before the output context applies HTML escaping. */
	public static function text( string $value ): string { return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ); }
	public static function identities(): array {
		return NetworkSites::profiles();
	}
	public static function identity(): array {
		$key = get_option( 'msc_site_identity', 'a' ); return self::identities()[ $key ] ?? self::identities()['a'];
	}
	public static function boot(): void {
		add_action( 'template_redirect', array( self::class, 'reader_excerpts' ) );
		add_action( 'admin_bar_menu', static function ( $bar ) {
			if ( ! get_option( 'msc_site_identity' ) ) { return; }
			$i = self::identity(); $bar->add_node( array( 'id' => 'msc-identity', 'title' => esc_html( $i['label'] ), 'href' => home_url( '/' ) ) );
		}, 80 );
		$style = static function () {
			if ( ! get_option( 'msc_site_identity' ) ) { return; }
			$i = self::identity(); echo '<style>#wpadminbar #wp-admin-bar-msc-identity>.ab-item{background:' . esc_html( $i['color'] ) . ';color:' . esc_html( $i['ink'] ) . ';font-weight:700}body.wp-admin #wpadminbar{border-bottom:4px solid ' . esc_html( $i['color'] ) . '}</style>';
		};
		add_action( 'admin_head', $style ); add_action( 'wp_head', $style );
	}
	/** Suppress visible teasers without filtering the data used by feeds, editors or SEO. */
	public static function reader_excerpts(): void {
		if ( is_feed() || is_admin() || wp_is_serving_rest_request() ) { return; }
		add_filter( 'the_excerpt', '__return_empty_string', PHP_INT_MAX );
		add_filter( 'the_excerpt_embed', '__return_empty_string', PHP_INT_MAX );
		add_filter( 'pre_render_block', static function ( $html, $block ) {
			$name = $block['blockName'];
			if ( 'core/post-excerpt' === $name ) { return ''; }
			// Twenty Twenty-Five uses Post Content for the main site's listing previews.
			if ( 'core/post-content' === $name && is_main_site() && ( is_home() || is_archive() || is_search() ) ) { return ''; }
			return $html;
		}, 10, 2 );
		add_filter( 'render_block_data', static function ( $block ) {
			if ( 'core/latest-posts' === $block['blockName'] && 'excerpt' === ( $block['attrs']['displayPostContentRadio'] ?? 'excerpt' ) ) {
				$block['attrs']['displayPostContent'] = false;
			}
			if ( 'core/rss' === $block['blockName'] ) { $block['attrs']['displayExcerpt'] = false; }
			return $block;
		} );
	}
	/** Limit memoization to one anonymous page render, with separate snapshots per network and site. */
	public static function public_render_scope(): string {
		if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! did_action( 'template_redirect' ) ||
			is_admin() || is_user_logged_in() || wp_doing_ajax() || wp_doing_cron() || wp_is_serving_rest_request() ) {
			return '';
		}
		return get_current_network_id() . ':' . get_current_blog_id();
	}
	public static function record( $id ): ?array {
		$scope = self::public_render_scope();
		if ( '' === $scope || ! is_scalar( $id ) ) {
			$r = Plugin::store()->resolved( $id );
		} else {
			$key = (string) $id;
			if ( ! array_key_exists( $key, self::$records[ $scope ] ?? array() ) ) {
				$r = Plugin::store()->resolved( $id );
				self::$records[ $scope ][ $key ] = $r;
				if ( $r ) {
					self::$records[ $scope ][ $r['id'] ] = $r;
					self::$records[ $scope ][ $r['uuid'] ] = $r;
				}
			}
			$r = self::$records[ $scope ][ $key ];
		}
		return $r && self::is_public( $r ) ? GamePolicy::project( $r ) : null;
	}
	public static function is_public( array $r ): bool {
		$mapping = $r['mapping'];
		return 'active' === $r['state'] && ! empty( $mapping['post_id'] ) && empty( $mapping['suppressed'] )
			&& 'publish' === $mapping['status'] && Schema::enabled( $r['type'] ) && NetworkSites::accepts( $r )
			&& 'publish' === get_post_status( (int) $mapping['post_id'] ) && ! post_password_required( (int) $mapping['post_id'] );
	}
	public static function url( array $r ): string { return (string) get_permalink( (int) $r['mapping']['post_id'] ); }
	/** Credit names belong to the referring title; profile publication controls the link. */
	public static function credit( string $uuid, ?string $target = null ): ?array {
		$r = Plugin::store()->resolved( $uuid );
		if ( ! $r || 'active' !== $r['state'] || ( $target && $target !== $r['type'] ) || ! NetworkSites::accepts( $r ) || '' === trim( $r['data']['title'] ?? '' ) ) { return null; }
		$public = self::is_public( $r ) ? GamePolicy::project( $r ) : null;
		if ( ! $public && 'msc_person' !== $r['type'] && ! isset( EntityCatalog::definitions()[ $r['type'] ] ) ) { return null; }
		return array( 'title' => self::text( $r['data']['title'] ), 'uuid' => $r['uuid'], 'url' => $public ? self::url( $public ) : '', 'public' => $public );
	}
	/** Only published, accessible local Episodes contribute seasons or rows. */
	public static function season_page( string $show, $requested = null, $requested_page = null ): array {
		global $wpdb; $empty = array( 'seasons' => array(), 'season' => '', 'episodes' => array(), 'total' => 0, 'page' => 1, 'pages' => 1 );
		if ( ! Schema::enabled( 'msc_episode' ) || ! ( $owner = self::record( $show ) ) || 'msc_show' !== $owner['type'] ) { return $empty; }
		$records = Database::table( 'records' ); $maps = Database::table( 'maps' );
		$season = "CASE WHEN s.meta_value REGEXP '^(0|[1-9][0-9]{0,9})$' THEN s.meta_value ELSE 'unknown' END";
		$from = "$wpdb->posts p INNER JOIN $maps m ON m.post_id=p.ID AND m.site_id=" . (int) get_current_blog_id() . " INNER JOIN $records r ON r.id=m.record_id LEFT JOIN $wpdb->postmeta parent ON parent.post_id=p.ID AND parent.meta_key='msc_parent_show' LEFT JOIN $wpdb->postmeta s ON s.post_id=p.ID AND s.meta_key='msc_season_number'";
		$where = $wpdb->prepare( "p.post_type='msc_episode' AND p.post_status='publish' AND p.post_password='' AND m.status='publish' AND m.suppressed=0 AND r.state='active' AND parent.meta_value=%s", $show );
		$seasons = $wpdb->get_col( "SELECT DISTINCT $season AS season FROM $from WHERE $where ORDER BY season='unknown' ASC,CAST(season AS UNSIGNED) ASC" ); if ( ! $seasons ) { return $empty; }
		$selected = is_string( $requested ) && in_array( $requested, $seasons, true ) ? $requested : $seasons[0]; $where .= $wpdb->prepare( " AND $season=%s", $selected );
		$total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT p.ID) FROM $from WHERE $where" ); $pages = max( 1, (int) ceil( $total / 50 ) );
		$page = is_scalar( $requested_page ) && preg_match( '/^[1-9][0-9]{0,6}$/D', (string) $requested_page ) ? min( $pages, (int) $requested_page ) : 1;
		$from .= " LEFT JOIN $wpdb->postmeta n ON n.post_id=p.ID AND n.meta_key='msc_episode_number'"; $number = "CASE WHEN n.meta_value REGEXP '^[0-9]+$' THEN CAST(n.meta_value AS UNSIGNED) ELSE NULL END";
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT r.id,$number AS number_value FROM $from WHERE $where ORDER BY number_value IS NULL ASC,number_value ASC,r.id ASC LIMIT 50 OFFSET %d", ( $page - 1 ) * 50 ) );
		return array( 'seasons' => $seasons, 'season' => $selected, 'episodes' => array_values( array_filter( array_map( array( self::class, 'record' ), $ids ) ) ), 'total' => $total, 'page' => $page, 'pages' => $pages );
	}
	/** Prefer the editor's portrait poster, then portrait promotional or featured art. */
	public static function portrait( array $record, string $size = 'medium_large' ): array {
		$data = $record['data'];
		$references = array_merge( array( $data['poster'] ?? array() ), (array) ( $data['promotional_images'] ?? array() ), array( $data['featured_image'] ?? array() ) );
		foreach ( $references as $reference ) {
			if ( empty( $reference['site_id'] ) || empty( $reference['attachment_id'] ) || ! ( $url = Media::url( $reference, $size ) ) ) { continue; }
			switch_to_blog( (int) $reference['site_id'] );
			try {
				$metadata = wp_get_attachment_metadata( (int) $reference['attachment_id'] );
			} finally {
				restore_current_blog();
			}
			if ( ! empty( $metadata['width'] ) && $metadata['width'] < ( $metadata['height'] ?? 0 ) ) {
				return array( 'reference' => $reference, 'url' => $url );
			}
		}
		return array();
	}

	/** Select detail-page artwork on a copy, keeping the stored media and local overrides intact. */
	public static function show_art( array $record ): array {
		$data = &$record['data'];
		$portrait = self::portrait( $record )['reference'] ?? array();
		$original = $data['poster'] ?? array();
		$gallery = array();
		foreach ( (array) ( $data['promotional_images'] ?? array() ) as $ref ) {
			if ( $ref && $ref != $portrait ) { $gallery[] = $ref; }
		}
		// Keep widescreen key art available at its original aspect ratio.
		$wide = $original ?: ( $portrait ? array() : ( $data['featured_image'] ?? array() ) );
		if ( $wide && $wide != $portrait && ! in_array( $wide, $gallery ) ) { array_unshift( $gallery, $wide ); }
		$data['promotional_images'] = $gallery;
		$data['poster'] = $portrait;
		// Prevent the generic artwork fallback from putting a still in an empty poster slot.
		unset( $data['featured_image'] );
		return $record;
	}

	/** Resolve the catalog art type and fall back to the featured image. */
	public static function artwork( array $r, string $size = 'large', array $preferred = array() ): array {
		$d = $r['data']; $keys = array( 'msc_movie' => 'poster', 'msc_show' => 'poster', 'msc_episode' => 'episode_image', 'msc_person' => 'headshot', 'msc_game' => 'poster', 'msc_franchise' => 'poster', 'msc_comic' => 'poster', 'msc_comic_issue' => 'poster', 'msc_comic_arc' => 'poster' );
		$field = $keys[ $r['type'] ] ?? ( isset( EntityCatalog::definitions()[ $r['type'] ] ) ? 'logo' : 'featured_image' );
		foreach ( array( $preferred, $d[ $field ] ?? array(), $d['featured_image'] ?? array() ) as $reference ) {
			if ( ! $reference ) { continue; }
			$url = Media::url( (array) $reference, $size );
			if ( $url ) { return array( 'reference' => $reference, 'url' => $url ); }
		}
		return array();
	}
	public static function image( array $r, string $class = '', string $size = 'large', ?string $alt = null, string $hero_sizes = '' ): string {
		$d = $r['data'];
		$art = self::artwork( $r, $size );
		$url = $art['url'] ?? Media::url( array(), $size );
		$image_alt = $alt ?? $d['title'] ?? '';
		if ( $hero_sizes && ! empty( $art['reference'] ) ) {
			$html = Media::image_markup( (array) $art['reference'], $size, array(
				'class' => $class, 'alt' => $image_alt, 'sizes' => $hero_sizes,
				'loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async',
			) );
			if ( $html ) { return $html; }
		}
		$loading = $hero_sizes ? 'loading="eager" fetchpriority="high"' : 'loading="lazy"';
		if ( $url ) { return '<img class="' . esc_attr( $class ) . '" src="' . esc_url( $url ) . '" alt="' . esc_attr( $image_alt ) . '" ' . $loading . ' decoding="async">'; }
		$accessibility = '' === $alt ? 'aria-hidden="true"' : 'aria-label="No image available"';
		return '<div class="art-placeholder ' . esc_attr( $class ) . '" ' . $accessibility . '><span>' . esc_html( mb_substr( $d['title'] ?? '?', 0, 1 ) ) . '</span></div>';
	}
	public static function card( array $r, bool $filmography = false ): void {
		$label = array( 'msc_movie' => 'Movie', 'msc_show' => 'TV Show', 'msc_episode' => 'Episode', 'msc_person' => 'Person', 'msc_game' => 'Video Game' )[ $r['type'] ] ?? ( EntityCatalog::definitions()[ $r['type'] ][1] ?? ( Comics::singular( $r['type'] ) ?: 'Content' ) );
		echo '<article class="catalog-card type-' . esc_attr( $r['type'] ) . ( $filmography ? ' filmography-card' : '' ) . '"><a href="' . esc_url( self::url( $r ) ) . '">';
		echo '<span class="catalog-card-media">' . self::image( $r, 'card-art', $filmography ? 'medium' : 'medium_large' ) . ReviewScores::badge( $r ) . '</span>';
		echo '<div class="card-copy"><span class="eyebrow">' . esc_html( $label ) . '</span><h3>' . esc_html( $r['data']['title'] ?? '' ) . '</h3>';
		if ( $filmography ) {
			if ( ! empty( $r['credit_character'] ) ) {
				echo '<p class="credit-character">' . esc_html( $r['credit_character'] ) . '</p>';
			}
			echo '<p class="credit-roles">' . esc_html( implode( ' · ', $r['credit_roles'] ) ) . '</p>';
		}
		echo '</div></a>' . Attribution::collect( $r, array( 'title' ) ) . Attribution::collect_image( $r ) . '</article>';
	}
	/** Include imported names when the originating site does not publish Person records. */
	public static function people( array $record, string $field ): array {
		$people = array();
		$seen = array();
		foreach ( (array) ( $record['data'][ $field ] ?? array() ) as $uuid ) {
			$person = is_string( $uuid ) ? self::credit( $uuid, 'msc_person' ) : null;
			if ( $person ) {
				$people[] = $person;
				$seen[ PersonIdentity::name( $person['title'] ) ] = true;
			}
		}
		if ( array_key_exists( $field, $record['overrides'] ?? array() ) ) { return $people; }
		foreach ( (array) ( $record['data']['additional_metadata']['credit_names'][ $field ] ?? array() ) as $name ) {
			if ( ! is_string( $name ) || '' === trim( $name ) ) { continue; }
			$key = PersonIdentity::name( $name );
			if ( isset( $seen[ $key ] ) ) { continue; }
			$seen[ $key ] = true;
			$person = EntityCatalog::named( 'msc_person', $name );
			$people[] = array( 'title' => self::text( $name ), 'uuid' => $person['uuid'] ?? '', 'url' => $person ? self::url( $person ) : '', 'public' => $person );
		}
		return $people;
	}

	public static function credits( array $r, bool $compact = false, bool $crew_cards = false ): void {
		$crew = array();
		$characters = CastRoles::by_actor( $r['data']['cast_roles'] ?? '' );
		$groups = array( 'actors' => 'Cast', 'directors' => 'Directors', 'screenwriters' => 'Writers', 'producers' => 'Producers', 'creators' => 'Creators' );
		if ( $crew_cards ) { $groups += MovieEditorial::CREW; }
		foreach ( $groups as $key => $label ) {
			$people = self::people( $r, $key );
			if ( ! $people ) { continue; }
			if ( $crew_cards && 'directors' === $key && 1 === count( $people ) ) { $label = 'Director'; }
			if ( $compact && 'actors' !== $key ) {
				$crew[ $label ] = $people;
				continue;
			}
			$heading = $compact ? 'h3' : 'h2';
			$roles = 'actors' === $key ? $characters : array();
			echo '<section class="credit-section"' . ( 'actors' === $key ? ' id="cast"' : '' ) . '><' . $heading . '>' . esc_html( $label ) . '</' . $heading . '>';
			self::credit_cards( array_slice( $people, 0, self::INITIAL_CREDITS ), $roles );
			$more = array_slice( $people, self::INITIAL_CREDITS );
			if ( $more ) {
				self::credit_overflow( strtolower( $label ), static fn() => self::credit_cards( $more, $roles ) );
			}
			echo '</section>';
		}
		if ( $crew ) {
			echo '<div class="title-crew"><h3>Crew</h3>';
			if ( $crew_cards ) {
				self::credit_groups( $crew, 'crew', static function ( array $groups ): void {
					foreach ( $groups as $label => $people ) {
						echo '<div class="movie-crew-group"><h4>' . esc_html( $label ) . '</h4>';
						self::credit_cards( $people, array() );
						echo '</div>';
					}
				} );
			} else { self::credit_names( $crew, 'crew' ); }
			echo '</div>';
		}
	}
	private static function credit_cards( array $people, array $roles ): void {
		echo '<div class="people-grid">';
		foreach ( $people as $person ) {
			echo '<div class="person-credit">';
			$character = $roles[ PersonIdentity::name( $person['title'] ) ] ?? '';
			$name = '<span class="person-card-name">' . esc_html( $person['title'] ) . '</span>';
			if ( $character ) { $name .= '<span class="person-card-character">' . esc_html( $character ) . '</span>'; }
			if ( $person['public'] ) { echo '<a class="person-card" href="' . esc_url( $person['url'] ) . '">' . self::image( $person['public'], '', 'medium', '' ) . $name . '</a>' . Attribution::collect( $person['public'], array( 'title' ) ) . Attribution::collect_image( $person['public'] ); }
			else { echo '<span class="person-card person-credit-name">' . $name . '</span>'; }
			echo '</div>';
		}
		echo '</div>';
	}
	/** Compact grouped credits. Each entry has a title and an optional profile URL. */
	public static function credit_names( array $groups, string $label, string $class = '' ): void {
		self::credit_groups( $groups, $label, static fn( array $rows ) => self::credit_rows( $rows, $class ) );
	}

	private static function credit_groups( array $groups, string $label, callable $render ): void {
		$remaining = self::INITIAL_CREDITS;
		$first = $more = array();
		foreach ( $groups as $role => $people ) {
			$first[ $role ] = array_slice( $people, 0, $remaining );
			$more[ $role ] = array_slice( $people, $remaining );
			$remaining -= count( $first[ $role ] );
		}
		$render( array_filter( $first ) );
		$more = array_filter( $more );
		if ( $more ) {
			self::credit_overflow( $label, static fn() => $render( $more ) );
		}
	}
	private static function credit_rows( array $groups, string $class ): void {
		echo '<dl class="' . esc_attr( $class ) . '">';
		foreach ( $groups as $label => $people ) {
			$names = array_map( array( self::class, 'credit_link' ), $people );
			echo '<div><dt>' . esc_html( $label ) . '</dt><dd>' . implode( ', ', $names ) . '</dd></div>';
		}
		echo '</dl>';
	}
	private static function credit_overflow( string $label, callable $render ): void {
		echo '<details class="credit-overflow"><summary><span class="credit-show-more">' . esc_html( 'Show more ' . $label ) . '</span><span class="credit-show-less">' . esc_html( 'Show less ' . $label ) . '</span></summary>';
		$render();
		echo '</details>';
	}
	private static function credit_link( array $person ): string {
		$name = esc_html( $person['title'] );
		return ! empty( $person['url'] ) ? '<a href="' . esc_url( $person['url'] ) . '">' . $name . '</a>' : $name;
	}
	/** Scan native candidates in stable batches. Callers decide which effective links qualify. */
	public static function relationship_candidates( array $args ): \Generator {
		$defaults = array(
			'post_status' => 'publish', 'has_password' => false,
			'fields' => 'ids', 'posts_per_page' => 50, 'orderby' => array( 'title' => 'ASC', 'ID' => 'ASC' ),
		);
		$page = 1;
		do {
			$posts = get_posts( $args + $defaults + array( 'paged' => $page++ ) );
			$ids = Plugin::store()->record_ids_for_posts( $posts );
			foreach ( $posts as $post ) {
				$record = isset( $ids[ $post ] ) ? self::record( (int) $ids[ $post ] ) : null;
				if ( $record && NetworkSites::show_in_catalog( $record ) ) { yield $record; }
			}
		} while ( count( $posts ) === $defaults['posts_per_page'] );
	}

	public static function filmography( string $person, int $offset = 0, ?int $limit = null ): array {
		$credit_roles = array(
			'actors' => 'Actor', 'directors' => 'Director', 'screenwriters' => 'Writer', 'producers' => 'Producer', 'creators' => 'Creator',
			'cinematographers' => 'Cinematographer', 'film_editors' => 'Editor', 'composers' => 'Composer',
		);
		$meta = array( 'relation' => 'OR' );
		foreach ( array_keys( $credit_roles ) as $field ) { $meta[] = array( 'key' => 'msc_' . $field, 'value' => '"' . $person . '"', 'compare' => 'LIKE' ); }
		$profile = Plugin::store()->resolved( $person );
		foreach ( array_unique( array_filter( array( $profile['data']['title'] ?? '', $profile['global']['title'] ?? '' ) ) ) as $name ) {
			$meta[] = array( 'key' => 'msc_additional_metadata', 'value' => '"' . $name . '"', 'compare' => 'LIKE' );
		}
		$posts = self::relationship_candidates( array( 'post_type' => array( 'msc_movie', 'msc_show', 'msc_episode' ), 'meta_query' => $meta ) );
		$names = array_unique( array_map( array( PersonIdentity::class, 'name' ), array( $profile['data']['title'] ?? '', $profile['global']['title'] ?? '' ) ) );
		$result = array();
		foreach ( $posts as $r ) {
			$roles = array();
			foreach ( $credit_roles as $field => $label ) {
				if ( in_array( $person, array_column( self::people( $r, $field ), 'uuid' ), true ) ) { $roles[] = $label; }
			}
			if ( ! $roles ) { continue; }
			if ( $offset > 0 ) { --$offset; continue; }
			$r['credit_roles'] = $roles;
			if ( in_array( 'Actor', $roles, true ) && ! empty( $r['data']['cast_roles'] ) ) {
				$characters = CastRoles::by_actor( $r['data']['cast_roles'] );
				foreach ( $names as $name ) {
					if ( isset( $characters[ $name ] ) ) {
						$r['credit_character'] = $characters[ $name ];
						break;
					}
				}
			}
			$result[] = $r;
			if ( null !== $limit && count( $result ) >= $limit ) { break; }
		}
		return $result;
	}
}
