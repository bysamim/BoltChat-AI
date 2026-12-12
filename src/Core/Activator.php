<?php
/**
 * Activation.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

use StackBolt\BoltChat\Database\Migrator;
use StackBolt\BoltChat\Knowledge\PrivateStorage;
use StackBolt\BoltChat\Security\Capabilities;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Creates tables, options, capabilities, the private folder and cron events. Never deletes data.
 */
final class Activator {

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			wp_die(
				esc_html__( 'BoltChat AI v1 supports single sites. Activate it on each site individually instead of network-wide.', 'boltchat-ai' ),
				esc_html__( 'Plugin activation error', 'boltchat-ai' ),
				array( 'back_link' => true )
			);
		}
		$problems = Requirements::problems();
		if ( $problems ) {
			wp_die(
				'<p><strong>' . esc_html__( 'BoltChat AI cannot be activated:', 'boltchat-ai' ) . '</strong></p><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $problems ) ) . '</li></ul>',
				esc_html__( 'Plugin activation error', 'boltchat-ai' ),
				array( 'back_link' => true )
			);
		}

		Options::install();
		Migrator::migrate( true );
		Capabilities::grant();
		PrivateStorage::ensure();
		Cron::schedule();

		$state = Options::get( 'boltchat_state' );
		if ( '' === $state['installed_at'] ) {
			$state['installed_at'] = gmdate( 'c' );
		}
		$state['installed_version'] = BOLTCHAT_VERSION;
		Options::update( 'boltchat_state', $state );

		if ( ! $state['setup_complete'] ) {
			set_transient( 'boltchat_activation_redirect', 1, 60 );
		}
	}
}
