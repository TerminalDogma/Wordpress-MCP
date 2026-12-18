<?php
/** Requests traverse Apache and WordPress. No authorization is bypassed. */
function http_msc( string $path, array $headers = array(), string $method = 'GET', ?array $data = null, bool $form = false ): array {
	$ch = curl_init( rtrim( getenv( 'WORDPRESS_URL' ) ?: 'http://localhost:8080', '/' ) . $path );
	curl_setopt_array( $ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CONNECT_TO => array( ( wp_parse_url( getenv( 'WORDPRESS_URL' ) ?: 'http://localhost:8080', PHP_URL_HOST ) ) . ':' . ( wp_parse_url( getenv( 'WORDPRESS_URL' ) ?: 'http://localhost:8080', PHP_URL_PORT ) ?: 80 ) . ':wordpress:80' ), CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 20 ) );
	if ( $data ) {
		$headers[] = $form ? 'Content-Type: application/x-www-form-urlencoded' : 'Content-Type: application/json';
		curl_setopt( $ch, CURLOPT_POSTFIELDS, $form ? http_build_query( $data ) : wp_json_encode( $data ) );
	}
	if ( $form ) { curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, false ); }
	curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, $method ); curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
	if ( 'HEAD' === $method ) { curl_setopt( $ch, CURLOPT_NOBODY, true ); }
	$raw = curl_exec( $ch );
	if ( false === $raw ) { throw new RuntimeException( curl_error( $ch ) ); }
	$code = curl_getinfo( $ch, CURLINFO_RESPONSE_CODE ); $size = curl_getinfo( $ch, CURLINFO_HEADER_SIZE ); curl_close( $ch );
	return array( $code, substr( $raw, 0, $size ), substr( $raw, $size ) );
}
function parallel_msc( string $path, array $bodies, array $headers ): array {
	$multi = curl_multi_init(); $handles = array();
	foreach ( $bodies as $data ) {
		$ch = curl_init( rtrim( getenv( 'WORDPRESS_URL' ) ?: 'http://localhost:8080', '/' ) . $path );
		curl_setopt_array( $ch, array( CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECT_TO => array( ( wp_parse_url( getenv( 'WORDPRESS_URL' ) ?: 'http://localhost:8080', PHP_URL_HOST ) ) . ':' . ( wp_parse_url( getenv( 'WORDPRESS_URL' ) ?: 'http://localhost:8080', PHP_URL_PORT ) ?: 80 ) . ':wordpress:80' ), CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => 'POST', CURLOPT_POSTFIELDS => wp_json_encode( $data ), CURLOPT_HTTPHEADER => array_merge( $headers, array( 'Content-Type: application/json' ) ) ) );
		curl_multi_add_handle( $multi, $ch ); $handles[] = $ch;
	}
	do { $status = curl_multi_exec( $multi, $running ); if ( $running ) { curl_multi_select( $multi, 1 ); } } while ( $running && CURLM_OK === $status );
	$codes = array(); foreach ( $handles as $ch ) { $codes[] = curl_getinfo( $ch, CURLINFO_RESPONSE_CODE ); curl_multi_remove_handle( $multi, $ch ); curl_close( $ch ); }
	curl_multi_close( $multi ); sort( $codes ); return $codes;
}
// Proxy-free request targets only the local Docker bridge service, not an Internet destination.
wp_set_current_user( 1 );
switch_to_blog( 2 );
try {
	$r = \MSC\Plugin::store()->create( 'msc_show', array( 'title' => 'HTTP Smoke ' . wp_generate_uuid4(), 'excerpt' => 'Functional HTTP record', 'content' => '<p>Functional HTTP record</p>', 'seo_description' => 'MSC HTTP description' ) );
	\MSC\Plugin::materializer()->sync( (int) $r['id'], 2 ); $m = \MSC\Plugin::store()->mapping( (int) $r['id'] );
	\MSC\Plugin::store()->local( $r['id'], array(), array(), (int) $m['local_version'], 'publish' );
	$url = get_permalink( msc_local_post_id( $r['id'] ) ); $parts = wp_parse_url( $url ); $path = $parts['path'] . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	[$code,$headers,$body] = http_msc( $path );
	if ( 200 !== $code || ! str_contains( strtolower( $headers ), 'x-robots-tag: noindex' ) || ! preg_match( '/<meta[^>]+name=[\'\"]robots[\'\"][^>]+noindex/i', $body ) || ! str_contains( $body, 'Functional HTTP record' ) ) { throw new RuntimeException( 'HTTP singular smoke failed for ' . $url . ': status ' . $code . '; headers ' . $headers ); }
	WP_CLI::log( 'PASS: HTTP published native page renders with noindex header and robots meta' );
	[$code,$headers,$body] = http_msc( '/site-a/?rest_route=/msc/v1/records/' . $r['uuid'] );
	$json = json_decode( $body, true );
	if ( 200 !== $code || ( $json['uuid'] ?? '' ) !== $r['uuid'] || isset( $json['global'] ) ) { throw new RuntimeException( 'Public HTTP REST smoke failed: status ' . $code ); }
	WP_CLI::log( 'PASS: HTTP REST returns published effective data without global internals' );
	$withdraw = \MSC\Plugin::store()->create( 'msc_show', array( 'title' => 'Withdrawn audit fixture ' . wp_generate_uuid4(), 'content' => '<p>Editorial withdrawal test.</p>' ) );
	\MSC\Plugin::materializer()->sync( (int) $withdraw['id'], 2 );
	$map = \MSC\Plugin::store()->mapping( (int) $withdraw['id'] );
	\MSC\Plugin::store()->local( $withdraw['id'], array(), array(), (int) $map['local_version'], 'publish' );
	$native_id = (int) $map['post_id'];
	$path = wp_parse_url( get_permalink( $native_id ), PHP_URL_PATH );
	$feed = new ReflectionMethod( \Evolve\Syndication\Feed::class, 'candidates' );
	$feed_args = array( 'post_type' => 'msc_show', 'post_status' => 'publish', 'post__in' => array( $native_id ), 'posts_per_page' => 5 );
	$before_feed = iterator_to_array( $feed->invoke( null, $feed_args, 'post_modified', 'aol', true ) );
	[$before_page] = http_msc( $path );
	[$before_rest] = http_msc( '/site-a/?rest_route=/wp/v2/msc_show/' . $native_id );
	\MSC\Plugin::store()->update( (int) $withdraw['id'], array(), (int) $withdraw['version'], 'archived' );
	[$after_page] = http_msc( $path );
	[$after_rest] = http_msc( '/site-a/?rest_route=/wp/v2/msc_show/' . $native_id );
	[$collection_code, , $collection_body] = http_msc( '/site-a/?rest_route=/wp/v2/msc_show&include=' . $native_id );
	$after_feed = iterator_to_array( $feed->invoke( null, $feed_args, 'post_modified', 'aol', true ) );
	if ( array( 200, 200, 404, 404, 200 ) !== array( $before_page, $before_rest, $after_page, $after_rest, $collection_code )
		|| array() !== json_decode( $collection_body, true ) ) { throw new RuntimeException( 'Native public reads did not track the editorial withdrawal.' ); }
	WP_CLI::log( 'PASS: Archiving immediately withdraws the native page, REST item, and REST collection entry' );
	if ( array( $native_id ) !== array_column( $before_feed, 'ID' ) || $after_feed ) { throw new RuntimeException( 'Syndication candidates did not track the editorial withdrawal.' ); }
	WP_CLI::log( 'PASS: Syndication excludes archived shared records before applying the candidate limit' );
	$records = \MSC\Plugin::store();
	$publish_fixture = static function ( array $fields ) use ( $records ): array {
		$record = $records->create( 'msc_show', $fields );
		\MSC\Plugin::materializer()->sync( (int) $record['id'], get_current_blog_id() );
		$mapping = $records->mapping( (int) $record['id'] );
		$records->local( $record['id'], array(), array(), (int) $mapping['local_version'], 'publish' );
		return $record;
	};
	$hidden = $publish_fixture( array( 'title' => 'Password protected listing fixture' ) );
	wp_update_post( array( 'ID' => msc_local_post_id( $hidden['id'] ), 'post_password' => wp_generate_password() ), true );
	$visible = $publish_fixture( array( 'title' => 'Public listing fixture' ) );
	[$code, , $body] = http_msc( '/site-a/?rest_route=/msc/v1/records&type=msc_show&limit=1&after=' . ( (int) $hidden['id'] - 1 ) );
	if ( 200 !== $code || array( $visible['uuid'] ) !== array_column( json_decode( $body, true ) ?? array(), 'uuid' ) ) {
		throw new RuntimeException( 'The public listing did not fill its page with visible records.' );
	}
	WP_CLI::log( 'PASS: A protected record cannot consume the visible listing page' );

	$owner = (int) get_site_by_path( get_site()->domain, '/site-b/' )->blog_id;
	switch_to_blog( $owner );
	try {
		ob_start();
		imagejpeg( imagecreatetruecolor( 1600, 900 ) );
		$bits = wp_upload_bits( 'syndication-owner-art.jpg', null, ob_get_clean() );
		if ( $bits['error'] ) { throw new RuntimeException( $bits['error'] ); }
		$attachment = wp_insert_attachment( array( 'post_title' => 'Syndication artwork', 'post_mime_type' => 'image/jpeg' ), $bits['file'], 0, true );
		if ( is_wp_error( $attachment ) ) { throw new RuntimeException( $attachment->get_error_message() ); }
		wp_update_attachment_metadata( $attachment, array( 'width' => 1600, 'height' => 900 ) );
	} finally { restore_current_blog(); }
	$art_title = 'Multisite syndication artwork ' . wp_generate_uuid4();
	$featured = $publish_fixture( array( 'title' => $art_title, 'content' => '<p>' . str_repeat( 'Editor prepares a detailed story. ', 35 ) . '</p>',
		'featured_image' => array( 'site_id' => $owner, 'attachment_id' => $attachment ) ) );
	$option = \Evolve\Syndication\Settings::OPTION;
	$previous_settings = get_option( $option, array() );
	$partner_settings = array( 'enabled' => true, 'default_include' => true, 'post_types' => array( 'msc_show' ), 'logo_url' => $bits['url'] );
	update_option( $option, array( 'yahoo' => $partner_settings, 'smartnews' => $partner_settings ) );
	try {
		foreach ( array( 'yahoo', 'smartnews' ) as $partner ) {
			[$code, , $body] = http_msc( '/site-a/?evolve_syndication=evolve-' . $partner );
			if ( 200 !== $code || get_post_thumbnail_id( msc_local_post_id( $featured['id'] ) ) || ! str_contains( $body, $art_title )
				|| ! str_contains( $body, '<media:thumbnail url="' . $bits['url'] . '" width="1600" height="900"' ) ) {
				throw new RuntimeException( 'Syndication omitted the other site’s featured image for ' . $partner );
			}
		}
	} finally { update_option( $option, $previous_settings ); }
	WP_CLI::log( 'PASS: Yahoo and SmartNews use featured artwork from its owning site' );
	$previous_timezone = get_option( 'timezone_string' );
	$dated_posts = array();
	$feed_image = 0;
	try {
		update_option( 'timezone_string', 'America/New_York' );
		update_option( $option, array( 'yahoo' => array( 'enabled' => true, 'format' => 'json', 'legacy_id_meta' => 'msc_fixture_partner_id' ) ) );
		ob_start();
		imagejpeg( imagecreatetruecolor( 1600, 900 ) );
		$photo = wp_upload_bits( 'syndication-cursor.jpg', null, ob_get_clean() );
		if ( $photo['error'] ) { throw new RuntimeException( $photo['error'] ); }
		$feed_image = wp_insert_attachment( array( 'post_title' => 'Cursor fixture artwork', 'post_mime_type' => 'image/jpeg' ), $photo['file'] );
		wp_update_attachment_metadata( $feed_image, array( 'width' => 1600, 'height' => 900 ) );
		update_post_meta( $feed_image, '_msc_manual_image_source', array( 'credit' => 'Fixture Photographer' ) );
		$dates = array(
			'Before the clock change' => array( '2025-11-02 01:55:00', '2025-11-02 05:55:00' ),
			'After the clock change' => array( '2025-11-02 01:05:00', '2025-11-02 06:05:00' ),
			'Older duplicate article' => array( '2025-11-02 02:00:00', '2025-11-02 07:00:00' ),
			'First shared timestamp' => array( '2025-11-03 12:00:00', '2025-11-03 17:00:00' ),
			'Second shared timestamp' => array( '2025-11-03 12:00:00', '2025-11-03 17:00:00' ),
		);
		foreach ( $dates as $title => list( $local, $gmt ) ) {
			$id = wp_insert_post( array( 'post_title' => $title, 'post_status' => 'publish',
				'post_date' => $local, 'post_date_gmt' => $gmt,
				'post_content' => '<p>' . str_repeat( 'Editor prepares a detailed story. ', 35 ) . '</p>' ) );
			$dated_posts[] = $id;
			set_post_thumbnail( $id, $feed_image );
			if ( in_array( $title, array( 'Older duplicate article', 'Second shared timestamp' ), true ) ) {
				update_post_meta( $id, 'msc_fixture_partner_id', 'same-partner-guid' );
			}
			$selection = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
			$selection->set_param( \Evolve\Syndication\Editorial::FIELD, array( 'partners' => array( 'yahoo' => array( 'selection' => 'include' ) ) ) );
			if ( 200 !== rest_do_request( $selection )->get_status() ) { throw new RuntimeException( 'Could not opt in the Yahoo fixture.' ); }
		}
		unset( $dates['Older duplicate article'] );
		$path = '/site-a/?evolve_syndication=evolve-yahoo&n=1&start=' . strtotime( '2025-11-03 18:00:00 UTC' );
		$first_path = $path;
		foreach ( array_reverse( array_keys( $dates ) ) as $title ) {
			[$code, $headers, $body] = http_msc( $path );
			$items = json_decode( $body, true )['items'] ?? array();
			if ( 200 !== $code || array( $title ) !== array_column( $items, 'title' ) ) {
				throw new RuntimeException( 'Yahoo pagination omitted or reordered ' . $title );
			}
			if ( 'Fixture Photographer' !== ( $items[0]['media'][0]['credit'] ?? '' ) ) { throw new RuntimeException( 'Yahoo lost the imported photo credit.' ); }
			if ( preg_match( '/^Link: <([^>]+)>; rel="next"\r?$/mi', $headers, $next ) ) {
				$path = wp_parse_url( $next[1], PHP_URL_PATH ) . '?' . wp_parse_url( $next[1], PHP_URL_QUERY );
				if ( 'Second shared timestamp' === $title ) {
					parse_str( wp_parse_url( $next[1], PHP_URL_QUERY ), $query );
					$state = get_transient( 'evolve_yahoo_page_' . $query['continuation'] );
					$expires = (int) ( $state['expires'] ?? 0 );
					unset( $state['expires'] );
					$legacy = hash_hmac( 'sha256', wp_json_encode( $state ), wp_salt( 'nonce' ) );
					set_transient( 'evolve_yahoo_page_' . $legacy, $state, MINUTE_IN_SECONDS );
					[$status, $fresh_headers] = http_msc( $first_path );
					if ( 200 !== $status || ! preg_match( '/^Link: <([^>]+)>; rel="next"\r?$/mi', $fresh_headers, $fresh ) ) { throw new RuntimeException( 'Yahoo returned no fresh continuation.' ); }
					parse_str( wp_parse_url( $fresh[1], PHP_URL_QUERY ), $fresh_query );
					$fresh_state = get_transient( 'evolve_yahoo_page_' . $fresh_query['continuation'] );
					[$legacy_status] = http_msc( str_replace( $query['continuation'], $legacy, $path ) );
					delete_transient( 'evolve_yahoo_page_' . $legacy );
					if ( $legacy === $fresh_query['continuation'] || $expires <= time() + 29 * MINUTE_IN_SECONDS
						|| ( $fresh_state['expires'] ?? 0 ) <= time() + 29 * MINUTE_IN_SECONDS || 200 !== $legacy_status ) {
						throw new RuntimeException( 'Yahoo reused the expiring continuation or rejected an outstanding legacy link.' );
					}
					WP_CLI::log( 'PASS: Yahoo issues continuations with a fresh lifetime and accepts outstanding legacy links' );
					$unknown = str_replace( $query['continuation'], str_repeat( '0', 64 ), $path );
					$malformed = str_replace( $query['continuation'], 'invalid', $path );
					foreach ( array( array( $path, 200 ), array( $unknown, 410 ), array( $malformed, 400 ) ) as list( $url, $expected ) ) {
						if ( $expected !== http_msc( $url )[0] || $expected !== http_msc( $url, array(), 'HEAD' )[0] ) {
							throw new RuntimeException( 'Yahoo HEAD and GET disagreed about a continuation.' );
						}
					}
					WP_CLI::log( 'PASS: Yahoo HEAD and GET agree for valid, unknown and malformed continuations' );
				}
			} else { $path = ''; }
			if ( ( 'Before the clock change' === $title ) !== ( '' === $path ) ) { throw new RuntimeException( 'Yahoo pagination returned the wrong continuation.' ); }
		}
	} finally {
		update_option( $option, $previous_settings );
		update_option( 'timezone_string', $previous_timezone );
		foreach ( $dated_posts as $id ) { wp_delete_post( $id, true ); }
		if ( $feed_image ) { wp_delete_attachment( $feed_image, true ); }
	}
	WP_CLI::log( 'PASS: Yahoo JSON keeps UTC order and photo credit across pages and skips duplicate GUIDs' );
	[$code,,$body] = http_msc( '/site-a/?rest_route=/msc/v1/records&type%5B%5D=msc_show' );
	if ( 400 !== $code || 'rest_invalid_param' !== ( json_decode( $body, true )['code'] ?? '' ) ) { throw new RuntimeException( 'HTTP REST listing must reject a non-scalar record type.' ); }
	WP_CLI::log( 'PASS: HTTP REST rejects incorrectly typed list parameters with a JSON error' );
	[$code] = http_msc( '/site-a/?rest_route=/msc/v1/queue' );
	if ( 401 !== $code ) { throw new RuntimeException( 'Unauthenticated network queue access was not denied.' ); }
	WP_CLI::log( 'PASS: HTTP anonymous network queue access denied' );
	$m = \MSC\Plugin::store()->mapping( (int) $r['id'] ); \MSC\Plugin::store()->local( $r['id'], array(), array(), (int) $m['local_version'], 'draft' );
	[$code] = http_msc( '/site-a/?rest_route=/msc/v1/records/' . $r['uuid'] );
	if ( 401 !== $code ) { throw new RuntimeException( 'Anonymous draft REST data was not denied.' ); }
	WP_CLI::log( 'PASS: HTTP anonymous draft record access denied' );
	$token = WP_Session_Tokens::get_instance( 1 )->create( time() + 300 );
	$cookie = wp_generate_auth_cookie( 1, time() + 300, 'logged_in', $token );
	$auth = wp_generate_auth_cookie( 1, time() + 300, 'auth', $token );
	$cookie_header = 'Cookie: ' . LOGGED_IN_COOKIE . '=' . $cookie . '; ' . AUTH_COOKIE . '=' . $auth;
	$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
	$nonce = wp_create_nonce( 'wp_rest' );
	$payload = array( 'type' => 'msc_show', 'data' => array( 'title' => 'Authenticated HTTP create' ) );
	[$code] = http_msc( '/site-a/?rest_route=/msc/v1/records', array( $cookie_header ), 'POST', $payload );
	if ( 401 !== $code ) { throw new RuntimeException( 'Cookie REST write without nonce was not denied.' ); }
	WP_CLI::log( 'PASS: HTTP cookie-authenticated write without REST nonce denied' );
	[$code,,$body] = http_msc( '/site-a/?rest_route=/msc/v1/records', array( $cookie_header, 'X-WP-Nonce: ' . $nonce ), 'POST', $payload );
	if ( 200 !== $code || empty( json_decode( $body, true )['uuid'] ) ) { throw new RuntimeException( 'Valid nonce-authenticated REST create failed: ' . $code ); }
	WP_CLI::log( 'PASS: HTTP cookie and valid REST nonce authorize global creation' );
	[$code,,$body] = http_msc( '/site-a/wp-admin/admin.php?page=msc&record=' . $r['uuid'] . '&mode=global', array( $cookie_header ) );
	if ( 200 !== $code || ! str_contains( $body, 'data-scope="global"' ) || ! str_contains( $body, 'Save global record' ) || ! str_contains( $body, 'Choose image or media' ) ) { throw new RuntimeException( 'Authenticated global editor page failed: ' . $code ); }
	WP_CLI::log( 'PASS: HTTP authenticated global editor form renders' );
	[$code,,$body] = http_msc( '/wp-admin/network/admin.php?page=msc-network', array( $cookie_header ) );
	if ( 200 !== $code || ! str_contains( $body, 'Set content types by site ID' ) || ! str_contains( $body, 'Advanced type and field schemas' ) ) { throw new RuntimeException( 'Network settings page failed: ' . $code ); }
	WP_CLI::log( 'PASS: HTTP network participation, schema, and queue settings render' );
	$classic = \MSC\Plugin::store()->mapping( (int) $r['id'] );
	$classic_id = (int) $classic['post_id'];
	$form = array( 'action' => 'editpost', '_wpnonce' => wp_create_nonce( 'update-post_' . $classic_id ), 'post_ID' => $classic_id,
		'post_type' => 'msc_show', 'post_status' => 'draft', 'post_title' => 'Classic HTTP edit', 'save' => 'Save Draft',
		'msc_expected_version' => (int) $classic['local_version'] );
	[$code, $headers] = http_msc( '/site-a/wp-admin/post.php', array( $cookie_header ), 'POST', $form, true );
	if ( 302 !== $code || ! str_contains( $headers, 'message=10' ) || 'Classic HTTP edit' !== msc_get_field( $r['id'], 'title' ) ) {
		throw new RuntimeException( 'The classic WordPress form did not commit the edit and redirect with the native success message.' );
	}
	[$code, $headers] = http_msc( '/site-a/wp-admin/post.php', array( $cookie_header ), 'POST', array( 'post_title' => 'Stale classic HTTP edit' ) + $form, true );
	if ( 302 !== $code || str_contains( $headers, 'message=' ) || 'Classic HTTP edit' !== msc_get_field( $r['id'], 'title' ) ) {
		throw new RuntimeException( 'A stale classic WordPress form committed or reported success.' );
	}
	WP_CLI::log( 'PASS: A real classic WordPress form commits once and rejects stale retries.' );
	// Two actual Apache workers compete for the same native revision token.
	$m = \MSC\Plugin::store()->mapping( (int) $r['id'] );
	$bodies = array( array( 'title' => 'Concurrent editor A', 'msc_expected_version' => (int) $m['local_version'] ), array( 'title' => 'Concurrent editor B', 'msc_expected_version' => (int) $m['local_version'] ) );
	$codes = parallel_msc( '/site-a/?rest_route=/wp/v2/msc_show/' . $m['post_id'], $bodies, array( $cookie_header, 'X-WP-Nonce: ' . $nonce ) );
	if ( array( 200, 409 ) !== $codes ) { throw new RuntimeException( 'Concurrent native edits did not produce one winner and one conflict: ' . wp_json_encode( $codes ) ); }
	WP_CLI::log( 'PASS: Simultaneous HTTP native edits yield one success and one version conflict' );
	$creates = array();
	for ( $i = 1; $i <= 8; ++$i ) {
		$creates[] = array( 'type' => 'msc_show', 'data' => array( 'title' => 'Concurrent HTTP creation ' . $i, 'premiere_date' => '2095-04-11' ) );
	}
	$auth_headers = array( $cookie_header, 'X-WP-Nonce: ' . $nonce );
	$codes = parallel_msc( '/site-a/?rest_route=/msc/v1/records', $creates, $auth_headers );
	if ( array_fill( 0, 8, 200 ) !== $codes ) { throw new RuntimeException( 'Simultaneous record creation failed: ' . wp_json_encode( $codes ) ); }
	WP_CLI::log( 'PASS: Eight simultaneous HTTP creations with indexed dates all succeed' );
	$posts = array();
	try {
		for ( $i = 1; $i <= 12; ++$i ) {
			$posts[] = (int) wp_insert_post( array( 'post_title' => 'HTTP bulk fixture ' . $i, 'post_status' => 'draft' ) );
		}
		$job = \MSC\BulkPublication::start( $posts, 'site', 'post' );
		$path = '/site-a/?rest_route=/msc/v1/bulk-publication/' . $job;
		foreach ( array( array( '&from=0', 10, 10 ), array( '&from=10', 12, 2 ), array( '', 12, 12 ) ) as list( $query, $index, $size ) ) {
			[$code,,$body] = http_msc( $path . $query, $auth_headers, 'POST' );
			$response = json_decode( $body, true );
			if ( 200 !== $code || $index !== ( $response['index'] ?? null ) || $index !== ( $response['published'] ?? null )
				|| 0 !== ( $response['skipped'] ?? null ) || $size !== count( $response['results'] ?? array() ) ) {
				throw new RuntimeException( 'HTTP bulk publication returned the wrong progress, totals or result window.' );
			}
		}
		$held = $posts[0];
		wp_update_post( array( 'ID' => $held, 'post_status' => 'draft' ) );
		$keep_draft = static function ( array $data, array $post ) use ( $held ): array {
			if ( $held === (int) $post['ID'] ) { $data['post_status'] = 'draft'; }
			return $data;
		};
		add_filter( 'wp_insert_post_data', $keep_draft, 99, 2 );
		try { $report = \MSC\BulkPublication::step( \MSC\BulkPublication::start( array( $held ), 'site', 'post' ) ); }
		finally { remove_filter( 'wp_insert_post_data', $keep_draft, 99 ); }
		if ( 'draft' !== get_post_status( $held ) || ! str_starts_with( $report['results'][0]['status'], 'Skipped:' ) ) {
			throw new RuntimeException( 'Bulk Publish reported success for a post whose status was held at draft.' );
		}
		WP_CLI::log( 'PASS: Bulk publication reports a post as skipped when editorial validation keeps it in draft' );

		$job = \MSC\BulkPublication::start( array( $held ), 'site', 'post' );
		wp_update_post( array( 'ID' => $held, 'post_name' => 'changed-after-bulk-selection' ) );
		$report = \MSC\BulkPublication::step( $job );
		if ( 'draft' !== get_post_status( $held ) || ! str_starts_with( $report['results'][0]['status'], 'Skipped: Changed after selection' ) ) {
			throw new RuntimeException( 'Bulk Publish accepted a changed permalink.' );
		}
		WP_CLI::log( 'PASS: A permalink edit invalidates a bulk publication selection' );

		global $wpdb;
		$job = \MSC\BulkPublication::start( array( $held ), 'site', 'post' );
		$editor = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$changed = false;
		$change_before_lock = static function ( string $sql ) use ( $wpdb, $editor, $held, &$changed ): string {
			if ( "SELECT * FROM {$wpdb->posts} WHERE ID=$held FOR UPDATE" === $sql ) {
				$changed = 1 === $editor->update( $wpdb->posts, array( 'post_title' => 'Concurrent editor review' ), array( 'ID' => $held ) );
			}
			return $sql;
		};
		add_filter( 'query', $change_before_lock );
		try { $report = \MSC\BulkPublication::step( $job ); }
		finally { remove_filter( 'query', $change_before_lock ); }
		if ( ! $changed || 'draft' !== get_post_status( $held ) || 'Concurrent editor review' !== get_the_title( $held )
			|| ! str_starts_with( $report['results'][0]['status'], 'Skipped: Changed after selection' ) ) {
			throw new RuntimeException( 'Bulk Publish did not validate the revision under the native row lock.' );
		}
		WP_CLI::log( 'PASS: A concurrent native edit is preserved and skipped under the publication lock' );

		$editor->query( 'SET SESSION innodb_lock_wait_timeout=1' );
		$editor->suppress_errors();
		$blocked = false;
		$during_write = static function ( array $data, array $post ) use ( $held, $editor, $wpdb, &$blocked ): array {
			if ( $held === (int) $post['ID'] && 'publish' === $data['post_status'] ) {
				$blocked = false === $editor->update( $wpdb->posts, array( 'post_title' => 'Concurrent edit during publication' ), array( 'ID' => $held ) );
			}
			return $data;
		};
		add_filter( 'wp_insert_post_data', $during_write, 99, 2 );
		try { $report = \MSC\BulkPublication::step( \MSC\BulkPublication::start( array( $held ), 'site', 'post' ) ); }
		finally { remove_filter( 'wp_insert_post_data', $during_write, 99 ); }
		if ( ! $blocked || 'Published' !== $report['results'][0]['status'] || 'Concurrent editor review' !== get_the_title( $held ) ) {
			throw new RuntimeException( 'Bulk Publish released its native row lock before the status write.' );
		}
		wp_update_post( array( 'ID' => $held, 'post_status' => 'draft' ) );
		WP_CLI::log( 'PASS: The native row stays locked between selection validation and publication' );

		$job = \MSC\BulkPublication::start( array( $held ), 'site', 'post' );
		$editor->query( 'START TRANSACTION' );
		$editor->get_var( $editor->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID=%d FOR UPDATE", $held ) );
		$old_timeout = (int) $wpdb->get_var( 'SELECT @@innodb_lock_wait_timeout' );
		$wpdb->query( 'SET SESSION innodb_lock_wait_timeout=1' );
		$suppress = $wpdb->suppress_errors();
		$busy = false;
		try { \MSC\BulkPublication::step( $job ); }
		catch ( \MSC\DatabaseFailure $error ) { $busy = true; }
		finally {
			$editor->query( 'ROLLBACK' );
			$wpdb->query( 'SET SESSION innodb_lock_wait_timeout=' . $old_timeout );
			$wpdb->suppress_errors( $suppress );
		}
		if ( ! $busy || 0 !== \MSC\BulkPublication::job( $job )['index'] || 'Published' !== \MSC\BulkPublication::step( $job )['results'][0]['status'] ) {
			throw new RuntimeException( 'Bulk Publish did not leave a temporarily locked post retryable.' );
		}
		wp_update_post( array( 'ID' => $held, 'post_status' => 'draft' ) );
		WP_CLI::log( 'PASS: A temporary row lock leaves the same bulk job retryable' );

		$job = \MSC\BulkPublication::start( array( $held ), 'site', 'post' );
		$table = \MSC\Database::table( 'bulk_publications' );
		$fail_checkpoint = static fn( string $sql ): string => str_starts_with( $sql, "INSERT INTO $table " ) ? '' : $sql;
		add_filter( 'query', $fail_checkpoint );
		$failed = false;
		try { \MSC\BulkPublication::step( $job ); }
		catch ( RuntimeException $error ) { $failed = true; }
		finally { remove_filter( 'query', $fail_checkpoint ); }
		if ( ! $failed || 'draft' !== get_post_status( $held ) || 0 !== \MSC\BulkPublication::job( $job )['index'] ) {
			throw new RuntimeException( 'A failed checkpoint left the bulk publication or its progress committed.' );
		}
		$report = \MSC\BulkPublication::step( $job );
		if ( 'publish' !== get_post_status( $held ) || 'Published' !== $report['results'][0]['status'] ) {
			throw new RuntimeException( 'Retrying the failed checkpoint did not publish the unchanged draft.' );
		}
		WP_CLI::log( 'PASS: A failed bulk checkpoint rolls back publication and the same job can be retried' );

		$second = $posts[1];
		foreach ( array( $held, $second ) as $id ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) ); }
		$job = \MSC\BulkPublication::start( array( $held, $second ), 'site', 'post' );
		$abort_batch = static function ( string $sql ) use ( $wpdb, $second ): string {
			if ( str_starts_with( $sql, "UPDATE `{$wpdb->posts}` SET " ) && str_ends_with( $sql, " WHERE `ID` = $second" ) ) {
				$wpdb->query( 'ROLLBACK' );
				return '';
			}
			return $sql;
		};
		$failed = false; $previous_suppression = $wpdb->suppress_errors();
		add_filter( 'query', $abort_batch );
		try { \MSC\BulkPublication::step( $job ); }
		catch ( RuntimeException $error ) { $failed = true; }
		finally { remove_filter( 'query', $abort_batch ); $wpdb->suppress_errors( $previous_suppression ); }
		if ( ! $failed || 'draft' !== get_post_status( $held ) || 'draft' !== get_post_status( $second ) || 0 !== \MSC\BulkPublication::job( $job )['index'] ) {
			throw new RuntimeException( 'Bulk progress advanced after the database discarded the batch transaction.' );
		}
		WP_CLI::log( 'PASS: A lost bulk transaction cannot advance the checkpoint' );
	} finally {
		foreach ( $posts as $post_id ) { wp_delete_post( $post_id, true ); }
	}
	WP_CLI::log( 'PASS: Bulk publication returns only new result rows when requested and still supports the full history' );
	WP_Session_Tokens::get_instance( 1 )->destroy( $token ); unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	WP_CLI::success( '26 HTTP smoke checks passed.' );
} finally { restore_current_blog(); }
