<?php
namespace MSC;

/** Queues matched WordPress actions without replacing the hook registry during validation. */
final class PublicationHooks {
	private array $events = array();

	private function __construct( private \WP_Hook|self $all, private \Closure $matches ) {}

	public static function capture( callable $write, \Closure $matches, array &$events ) {
		global $wp_filter, $wp_current_filter;
		$all = $wp_filter['all'] ?? new \WP_Hook();
		$gate = new self( $all, $matches );
		$stack = $wp_current_filter;
		$wp_filter['all'] = $gate;
		try { return $write(); }
		finally {
			$events = $gate->events;
			$wp_current_filter = $stack;
			if ( $all->has_filters() ) { $wp_filter['all'] = $all; }
			else { unset( $wp_filter['all'] ); }
		}
	}

	public function do_all_hook( array &$args ): void {
		if ( ! ( $this->matches )( $args ) ) {
			if ( $this->all->has_filters() ) { $this->all->do_all_hook( $args ); }
			return;
		}
		self::intercept( $args[0], function ( string $hook, array $args ): void {
			$this->events[] = array( $hook, $args );
		} );
	}

	public static function intercept( string $hook, ?callable $accept = null ): void {
		global $wp_filter;
		$listeners = $wp_filter[ $hook ] ?? null;
		$wp_filter[ $hook ] = new \WP_Hook();
		add_action( $hook, static function ( ...$args ) use ( $hook, $listeners, $accept ): void {
			global $wp_actions, $wp_filter;
			if ( $listeners ) { $wp_filter[ $hook ] = $listeners; }
			else { unset( $wp_filter[ $hook ] ); }
			// Core counted the action before calling 'all'. Count it only when it is replayed.
			--$wp_actions[ $hook ];
			if ( $accept ) { $accept( $hook, $args ); }
		}, 10, PHP_INT_MAX );
	}

	public static function post_metadata_action( array $args, int $post, array &$deletions ): bool {
		$hook = $args[0];
		if ( 'add_post_meta' === $hook ) { return $post === (int) ( $args[1] ?? 0 ); }
		if ( in_array( $hook, array( 'delete_postmeta', 'deleted_postmeta' ), true ) ) {
			$key = serialize( array_values( (array) $args[1] ) );
			$matches = isset( $deletions[ $key ] );
			if ( 'deleted_postmeta' === $hook ) { unset( $deletions[ $key ] ); }
			return $matches;
		}
		if ( ! in_array( $hook, array( 'added_post_meta', 'update_post_meta', 'updated_post_meta', 'update_postmeta', 'updated_postmeta',
			'delete_post_meta', 'deleted_post_meta' ), true ) ) { return false; }
		if ( $post !== (int) ( $args[2] ?? 0 ) ) { return false; }
		if ( 'delete_post_meta' === $hook ) { $deletions[ serialize( array_values( (array) $args[1] ) ) ] = true; }
		return true;
	}

	public static function post_data_action( array $args, int $post, array &$deletions ): bool {
		if ( in_array( $args[0], array( 'add_term_relationship', 'added_term_relationship', 'delete_term_relationships',
			'deleted_term_relationships', 'set_object_terms' ), true ) ) {
			return $post === (int) ( $args[1] ?? 0 );
		}
		return self::post_metadata_action( $args, $post, $deletions );
	}

	// Keep the dispatcher installed if validation removes the last 'all' callback.
	public function has_filters(): bool { return true; }
	public function __get( string $name ): array {
		return $this->all->callbacks ?: array( PHP_INT_MAX => array() );
	}
	public function __call( string $name, array $args ) { return $this->all->$name( ...$args ); }
}
