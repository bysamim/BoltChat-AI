<?php
/**
 * Capability map.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Grants and removes BoltChat capabilities.
 */
final class Capabilities {

	public const MANAGE = 'manage_boltchat';
	public const VIEW   = 'view_boltchat_conversations';

	/**
	 * Capability => roles map.
	 *
	 * @return array<string, string[]>
	 */
	public static function map(): array {
		return require dirname( __DIR__, 2 ) . '/config/capabilities.php';
	}

	/**
	 * Grant capabilities to their roles.
	 */
	public static function grant(): void {
		foreach ( self::map() as $cap => $roles ) {
			foreach ( $roles as $role_name ) {
				$role = get_role( $role_name );
				if ( $role ) {
					$role->add_cap( $cap );
				}
			}
		}
	}

	/**
	 * Remove capabilities from every role.
	 */
	public static function revoke(): void {
		$roles = wp_roles();
		foreach ( array_keys( $roles->roles ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( array_keys( self::map() ) as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}
}
