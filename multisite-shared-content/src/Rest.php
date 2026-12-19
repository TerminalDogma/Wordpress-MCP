<?php
namespace MSC;
final class Rest {
	public static function routes(): void {
		register_rest_route( 'msc/v1', '/records', array(
			array( 'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => array( self::class, 'listing' ), 'args' => array( 'type' => array( 'type' => 'string' ), 'limit' => array( 'type' => 'integer' ), 'after' => array( 'type' => 'integer' ) ) ),
			array( 'methods' => 'POST', 'permission_callback' => static fn() => current_user_can( 'msc_create_global' ), 'callback' => static fn( $q ) => self::attempt( static fn() => Plugin::store()->create( (string) $q['type'], self::object( $q['data'] ) ) ), 'args' => array( 'type' => array( 'type' => 'string', 'required' => true ) ) ),
		) );
		register_rest_route( 'msc/v1', '/records/(?P<uuid>[a-f0-9-]{36})', array(
			array( 'methods' => 'GET', 'permission_callback' => array( self::class, 'can_read' ), 'callback' => array( self::class, 'read' ) ),
			array( 'methods' => 'PATCH', 'permission_callback' => static fn() => current_user_can( 'msc_edit_global' ), 'callback' => static fn( $q ) => self::attempt( static fn() => Plugin::store()->update( $q['uuid'], self::object( $q['data'] ), (int) $q['version'] ) ) ),
		) );
		register_rest_route( 'msc/v1', '/records/(?P<uuid>[a-f0-9-]{36})/local', array( 'methods' => 'PATCH', 'permission_callback' => static fn() => current_user_can( 'msc_override_local' ) || current_user_can( 'msc_publish_local' ), 'callback' => static fn( $q ) => self::attempt( static fn() => Plugin::store()->local( $q['uuid'], self::object( $q['values'] ), (array) ( $q['reset'] ?? array() ), (int) $q['local_version'], $q['status'] ) ) ) );
		register_rest_route( 'msc/v1', '/records/(?P<uuid>[a-f0-9-]{36})/lifecycle', array( 'methods' => 'POST', 'permission_callback' => static fn() => current_user_can( 'manage_network_options' ), 'callback' => static fn( $q ) => self::attempt( static fn() => Plugin::store()->update( $q['uuid'], array(), (int) $q['version'], (string) $q['state'] ) ) ) );
		register_rest_route( 'msc/v1', '/records/(?P<uuid>[a-f0-9-]{36})/revisions', array( 'methods' => 'GET', 'permission_callback' => static fn() => current_user_can( 'msc_edit_global' ), 'callback' => static fn( $q ) => self::attempt( static fn() => Plugin::store()->revisions( $q['uuid'] ) ) ) );
		register_rest_route( 'msc/v1', '/records/(?P<uuid>[a-f0-9-]{36})/restore', array( 'methods' => 'POST', 'permission_callback' => static fn() => current_user_can( 'msc_edit_global' ), 'callback' => static fn( $q ) => self::attempt( static fn() => Plugin::store()->restore( $q['uuid'], (int) $q['revision'], (int) $q['version'] ) ) ) );
		register_rest_route( 'msc/v1', '/queue', array( 'methods' => 'GET', 'permission_callback' => static fn() => current_user_can( 'manage_network_options' ), 'callback' => static fn() => Queue::status() ) );
	}
	private static function object( $value ): array {
		if ( null === $value ) { return array(); }
		if ( ! is_array( $value ) ) { throw new \InvalidArgumentException( 'Expected JSON object.' ); }
		return $value;
	}
	public static function attempt( callable $callback ) {
		try { return rest_ensure_response( $callback() ); }
		catch ( \InvalidArgumentException $e ) { return new \WP_Error( 'msc_invalid', $e->getMessage(), array( 'status' => 400 ) ); }
		catch ( AccessDenied $e ) { return new \WP_Error( 'msc_failed', $e->getMessage(), array( 'status' => 403 ) ); }
		catch ( \Throwable $e ) {
			if ( $e instanceof \RuntimeException && str_starts_with( $e->getMessage(), 'Conflict:' ) ) {
				return new \WP_Error( 'msc_failed', $e->getMessage(), array( 'status' => 409 ) );
			}
			return self::failure();
		}
	}
	private static function failure(): \WP_Error {
		return new \WP_Error( 'msc_failed', 'The shared-content request failed. Please try again.', array( 'status' => 500 ) );
	}
	public static function can_read( $q ): bool|\WP_Error {
		try { return self::can_read_record( Plugin::store()->resolved( $q['uuid'] ) ); }
		catch ( \Throwable $e ) { return self::failure(); }
	}
	private static function can_read_record( ?array $r ): bool {
		if ( ! $r ) { return false; }
		if ( Presentation::is_public( $r ) ) { return true; }
		$post = (int) ( $r['mapping']['post_id'] ?? 0 );
		return $post && current_user_can( 'edit_post', $post ) && Schema::enabled( $r['type'] ) && NetworkSites::accepts( $r );
	}
	public static function read( $q ) {
		return self::attempt( static function () use ( $q ) {
			$r = Plugin::store()->resolved( $q['uuid'] );
			if ( ! self::can_read_record( $r ) ) {
				return new \WP_Error( 'rest_forbidden', 'This record is unavailable.', array( 'status' => rest_authorization_required_code() ) );
			}
			$r = GamePolicy::project( $r );
			$m = $r['mapping'];
			if ( ! current_user_can( 'edit_post', (int) ( $m['post_id'] ?? 0 ) ) ) { return array( 'uuid' => $r['uuid'], 'type' => $r['type'], 'data' => $r['data'] ); }
			return $r;
		} );
	}
	public static function listing( $q ) {
		return self::attempt( static function () use ( $q ) {
			$type = (string) ( $q['type'] ?? 'msc_show' );
			if ( ! Schema::enabled( $type ) ) { return array(); }
			$store = Plugin::store();
			$filters = (array) ( $q['filters'] ?? array() );
			$after = (int) ( $q['after'] ?? 0 );
			$limit = min( 500, max( 1, (int) ( $q['limit'] ?? 50 ) ) );
			$batch = max( 50, $limit );
			$result = array();
			do {
				$ids = $store->query( $type, $filters, get_current_blog_id(), $batch, $after );
				foreach ( $ids as $id ) {
					$r = $store->resolved( $id );
					if ( ! self::can_read_record( $r ) ) { continue; }
					$r = GamePolicy::project( $r );
					$result[] = array( 'id' => $id, 'uuid' => $r['uuid'], 'type' => $type, 'data' => $r['data'] );
					if ( count( $result ) === $limit ) { return $result; }
				}
				$after = end( $ids );
			} while ( count( $ids ) === $batch );
			return $result;
		} );
	}
}
