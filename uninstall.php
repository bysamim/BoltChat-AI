<?php
/**
 * Uninstall: removes data only when "Delete all data on uninstall" is ticked.
 *
 * @package StackBolt\BoltChat
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Core/Autoloader.php';
\StackBolt\BoltChat\Core\Autoloader::register( 'StackBolt\\BoltChat\\', __DIR__ . '/src/' );

$boltchat_advanced = get_option( 'boltchat_advanced_settings', array() );
\StackBolt\BoltChat\Core\Cron::clear();

if ( ! is_array( $boltchat_advanced ) || empty( $boltchat_advanced['delete_data_on_uninstall'] ) ) {
	return;
}

\StackBolt\BoltChat\Database\Schema::drop();
foreach ( \StackBolt\BoltChat\Settings\Options::names() as $boltchat_option ) {
	delete_option( $boltchat_option );
}
delete_option( 'boltchat_stats_gen' );
\StackBolt\BoltChat\Security\Capabilities::revoke();
\StackBolt\BoltChat\Knowledge\PrivateStorage::destroy();

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_boltchat\_%' OR option_name LIKE '\_transient\_timeout\_boltchat\_%'" );
