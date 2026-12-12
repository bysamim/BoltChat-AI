<?php
/**
 * Deactivation.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Clears cron events only. Data stays until uninstall (and only if the admin opted in).
 */
final class Deactivator {

	/**
	 * Deactivation hook.
	 */
	public static function deactivate(): void {
		Cron::clear();
		delete_transient( 'boltchat_models' );
		delete_transient( 'boltchat_rest_check' );
	}
}
