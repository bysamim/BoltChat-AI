<?php
/**
 * Plugin Name:       BoltChat AI
 * Plugin URI:        https://stackbolt.net/boltchat
 * Description:       A grounded AI support assistant that answers visitors from your own site content, using your own AI provider key.
 * Version:           0.1.4
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            StackBolt
 * Author URI:        https://stackbolt.net
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       boltchat-ai
 * Domain Path:       /languages
 *
 * @package StackBolt\BoltChat
 */

// This file must stay parseable on old PHP versions so the requirements notice can show.
// Keep modern syntax out of it; everything else lives in src/.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BOLTCHAT_VERSION', '0.1.4' );
define( 'BOLTCHAT_FILE', __FILE__ );
define( 'BOLTCHAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'BOLTCHAT_URL', plugin_dir_url( __FILE__ ) );
define( 'BOLTCHAT_MIN_PHP', '8.1' );
define( 'BOLTCHAT_MIN_WP', '6.5' );

if ( version_compare( PHP_VERSION, BOLTCHAT_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: required PHP version, 2: current PHP version. */
					__( 'BoltChat AI needs PHP %1$s or newer. This site runs PHP %2$s, so the plugin is paused.', 'boltchat-ai' ),
					BOLTCHAT_MIN_PHP,
					PHP_VERSION
				)
			);
			echo '</p></div>';
		}
	);
	return;
}

require_once BOLTCHAT_DIR . 'src/Core/Autoloader.php';
\StackBolt\BoltChat\Core\Autoloader::register( 'StackBolt\\BoltChat\\', BOLTCHAT_DIR . 'src/' );

register_activation_hook( __FILE__, array( '\\StackBolt\\BoltChat\\Core\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\\StackBolt\\BoltChat\\Core\\Deactivator', 'deactivate' ) );

add_action( 'plugins_loaded', array( '\\StackBolt\\BoltChat\\Core\\Plugin', 'boot' ), 5 );
