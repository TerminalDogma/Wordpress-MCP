<?php
namespace MSC;
final class Permissions {
	public const CAPS = array( 'msc_manage_schemas', 'msc_create_global', 'msc_edit_global', 'msc_override_local', 'msc_publish_local', 'msc_trash_global' );
	/** Match the built-in Editor capability while honoring stronger feature-specific checks. */
	public const EDITOR = 'edit_others_posts';

	public static function edit_post( int $post_id ): bool {
		return $post_id > 0 && current_user_can( self::EDITOR ) && current_user_can( 'edit_post', $post_id );
	}

	public static function boot(): void {
		add_filter( 'map_meta_cap', array( self::class, 'editor_floor' ), 10, 4 );
		add_filter( 'allowed_block_types_all', array( self::class, 'allowed_blocks' ) );
	}

	public static function editor_floor( array $caps, string $cap, int $user_id, array $args ): array {
		if ( in_array( $cap, self::CAPS, true ) ) {
			$caps[] = self::EDITOR;
		} elseif ( in_array( $cap, array( 'edit_post', 'delete_post', 'edit_page', 'delete_page' ), true ) && ! empty( $args[0] ) ) {
			$post_id = (int) $args[0];
			$type = get_post_type( wp_is_post_revision( $post_id ) ?: $post_id );
			if ( in_array( $type, array( 'msc_review', EditorialCoverage::TYPE, AffiliateLists::TYPE, AffiliateLists::ITEM, AutoListicals::TYPE, HubPages::TYPE ), true ) || isset( Schema::all()[ $type ] ) ) {
				$caps[] = self::EDITOR;
			}
		}
		return $caps;
	}

	public static function allowed_blocks( $allowed ) {
		if ( false === $allowed || current_user_can( self::EDITOR ) ) { return $allowed; }
		$registered = true === $allowed ? array_keys( \WP_Block_Type_Registry::get_instance()->get_all_registered() ) : $allowed;
		return array_values( array_diff( $registered, array( 'msc/record', 'msc/coverage-timeline', AffiliateLists::BLOCK ) ) );
	}

	public static function require( string $cap, ?string $type = null ): void {
		if ( ! current_user_can( $cap ) || ( $type && ! Schema::enabled( $type ) ) ) { throw new AccessDenied( 'Permission denied or type is not enabled on this site.' ); }
	}
	public static function install_roles(): void {
		$role = get_role( 'administrator' );
		if ( $role ) { foreach ( self::CAPS as $cap ) { $role->add_cap( $cap ); } }
		// Editors get local work only; network administrators may grant global capabilities explicitly.
		$editor = get_role( 'editor' );
		if ( $editor ) { $editor->add_cap( 'msc_override_local' ); $editor->add_cap( 'msc_publish_local' ); }
	}
	public static function ensure_roles(): void {
		if ( ! get_option( 'msc_roles_version' ) ) { self::install_roles(); update_option( 'msc_roles_version', MSC_VERSION ); }
	}
}
