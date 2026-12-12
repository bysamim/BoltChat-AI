<?php
/**
 * System status report for the Help screen and Site Health.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

use StackBolt\BoltChat\Database\Migrator;
use StackBolt\BoltChat\Database\Schema;
use StackBolt\BoltChat\Jobs\JobQueue;
use StackBolt\BoltChat\Knowledge\Extractors\FileExtractor;
use StackBolt\BoltChat\Knowledge\PrivateStorage;
use StackBolt\BoltChat\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Collects environment facts. Never includes secrets.
 */
final class SystemStatus {

	/**
	 * Report.
	 *
	 * @return array<string, array{label: string, value: string, ok: bool, help?: string}>
	 */
	public static function report(): array {
		global $wpdb, $wp_version;
		$missing = Schema::missing_tables();
		$jobs    = ( new JobQueue() )->stats();
		$cron    = wp_next_scheduled( Cron::RUN_JOBS );
		$dir     = PrivateStorage::dir();
		$guard   = file_exists( $dir . '.htaccess' ) && file_exists( $dir . 'index.php' );

		$rest_ok = self::guest_rest_reachable();

		return array(
			'plugin'    => array(
				'label' => 'BoltChat AI',
				'value' => BOLTCHAT_VERSION,
				'ok'    => true,
			),
			'php'       => array(
				'label' => 'PHP',
				'value' => PHP_VERSION,
				'ok'    => version_compare( PHP_VERSION, Requirements::MIN_PHP, '>=' ),
			),
			'wp'        => array(
				'label' => 'WordPress',
				'value' => (string) $wp_version,
				'ok'    => version_compare( (string) $wp_version, Requirements::MIN_WP, '>=' ),
			),
			'db'        => array(
				'label' => 'Database',
				'value' => (string) $wpdb->db_server_info(),
				'ok'    => array() === Requirements::check( PHP_VERSION, '', (string) $wpdb->db_server_info(), array() ),
			),
			'schema'    => array(
				'label' => __( 'Database tables', 'boltchat-ai' ),
				'value' => $missing ? sprintf( /* translators: %s: table list */ __( 'Missing: %s', 'boltchat-ai' ), implode( ', ', $missing ) ) : sprintf( /* translators: %d: schema version */ __( 'All 9 present (schema v%d)', 'boltchat-ai' ), Migrator::installed_version() ),
				'ok'    => ! $missing,
			),
			'fulltext'  => array(
				'label' => __( 'FULLTEXT search', 'boltchat-ai' ),
				'value' => Schema::has_fulltext() ? __( 'Available', 'boltchat-ai' ) : __( 'Unavailable: keyword search fallback in use', 'boltchat-ai' ),
				'ok'    => Schema::has_fulltext(),
			),
			'sodium'    => array(
				'label' => __( 'Key encryption', 'boltchat-ai' ),
				'value' => 'constant' === Crypto::key_source() ? __( 'libsodium, BOLTCHAT_ENCRYPTION_KEY', 'boltchat-ai' ) : __( 'libsodium, key derived from WordPress salts', 'boltchat-ai' ),
				'ok'    => function_exists( 'sodium_crypto_secretbox' ),
			),
			'cron'      => array(
				'label' => __( 'Background jobs', 'boltchat-ai' ),
				'value' => ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? __( 'Server cron (WP-Cron disabled)', 'boltchat-ai' ) : __( 'WP-Cron (traffic-triggered)', 'boltchat-ai' ) ) . sprintf( /* translators: 1: queued, 2: failed */ __( ' · %1$d queued, %2$d failed', 'boltchat-ai' ), $jobs['queued'], $jobs['failed'] ),
				'ok'    => (bool) $cron && $jobs['overdue_seconds'] < 600,
				'help'  => $jobs['overdue_seconds'] >= 600 ? __( 'Jobs are more than 10 minutes overdue. Set up a real server cron (see Help).', 'boltchat-ai' ) : '',
			),
			'storage'   => array(
				'label' => __( 'Private upload folder', 'boltchat-ai' ),
				'value' => is_dir( $dir ) ? ( $guard ? __( 'Protected', 'boltchat-ai' ) : __( 'Missing protection files', 'boltchat-ai' ) ) : __( 'Not created yet', 'boltchat-ai' ),
				'ok'    => ! is_dir( $dir ) || $guard,
			),
			'pdf'       => array(
				'label' => __( 'PDF text extraction', 'boltchat-ai' ),
				'value' => FileExtractor::pdf_supported() ? __( 'Available', 'boltchat-ai' ) : __( 'Not bundled in this build', 'boltchat-ai' ),
				'ok'    => FileExtractor::pdf_supported(),
			),
			'rest'      => array(
				'label' => __( 'REST API for visitors', 'boltchat-ai' ),
				'value' => null === $rest_ok ? __( 'Could not check', 'boltchat-ai' ) : ( $rest_ok ? __( 'Reachable', 'boltchat-ai' ) : __( 'Blocked for guests', 'boltchat-ai' ) ),
				'ok'    => false !== $rest_ok,
				'help'  => false === $rest_ok ? __( 'A security or performance plugin is blocking the REST API for logged-out visitors. Allow the boltchat/v1 namespace.', 'boltchat-ai' ) : '',
			),
			'wp_debug'  => array(
				'label' => 'WP_DEBUG_DISPLAY',
				'value' => ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) ? __( 'On (turn off on live sites)', 'boltchat-ai' ) : __( 'Off', 'boltchat-ai' ),
				'ok'    => ! ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ),
			),
		);
	}

	/**
	 * Unauthenticated loopback request to /widget-config. Cached 1 hour.
	 */
	public static function guest_rest_reachable(): ?bool {
		$cached = get_transient( 'boltchat_rest_check' );
		if ( in_array( $cached, array( 'yes', 'no' ), true ) ) {
			return 'yes' === $cached;
		}
		$res = wp_remote_get(
			rest_url( 'boltchat/v1/widget-config' ),
			array(
				'timeout'   => 5,
				'sslverify' => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				'cookies'   => array(),
			)
		);
		if ( is_wp_error( $res ) ) {
			return null;
		}
		$ok = 200 === (int) wp_remote_retrieve_response_code( $res );
		set_transient( 'boltchat_rest_check', $ok ? 'yes' : 'no', HOUR_IN_SECONDS );
		return $ok;
	}
}
