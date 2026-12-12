<?php
/**
 * Environment requirements check.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Checks PHP, WordPress, database and extension requirements.
 */
final class Requirements {

	public const MIN_PHP     = '8.1';
	public const MIN_WP      = '6.5';
	public const MIN_MYSQL   = '5.7';
	public const MIN_MARIADB = '10.4';

	/**
	 * Run every check against the live environment.
	 *
	 * @return string[] Human-readable problems. Empty when all requirements are met.
	 */
	public static function problems(): array {
		global $wp_version, $wpdb;

		$db_version = '';
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'db_server_info' ) ) {
			$db_version = (string) $wpdb->db_server_info();
		}

		return self::check(
			PHP_VERSION,
			(string) $wp_version,
			$db_version,
			array(
				'json'     => extension_loaded( 'json' ),
				'mbstring' => extension_loaded( 'mbstring' ) || function_exists( 'mb_strlen' ),
				'dom'      => class_exists( 'DOMDocument' ),
			)
		);
	}

	/**
	 * Pure check, so it can be unit tested.
	 *
	 * @param string              $php_version PHP version string.
	 * @param string              $wp_version  WordPress version string.
	 * @param string              $db_server   Database server info, e.g. "10.11.6-MariaDB" or "8.0.36".
	 * @param array<string, bool> $extensions  Extension name => loaded.
	 * @return string[]
	 */
	public static function check( string $php_version, string $wp_version, string $db_server, array $extensions ): array {
		$problems = array();

		if ( version_compare( $php_version, self::MIN_PHP, '<' ) ) {
			/* translators: 1: required version, 2: current version. */
			$problems[] = sprintf( __( 'PHP %1$s or newer is required (found %2$s).', 'boltchat-ai' ), self::MIN_PHP, $php_version );
		}

		if ( '' !== $wp_version && version_compare( self::normalise_wp_version( $wp_version ), self::MIN_WP, '<' ) ) {
			/* translators: 1: required version, 2: current version. */
			$problems[] = sprintf( __( 'WordPress %1$s or newer is required (found %2$s).', 'boltchat-ai' ), self::MIN_WP, $wp_version );
		}

		if ( '' !== $db_server ) {
			$db = self::parse_db_server( $db_server );
			if ( null !== $db ) {
				$min = 'mariadb' === $db['type'] ? self::MIN_MARIADB : self::MIN_MYSQL;
				if ( version_compare( $db['version'], $min, '<' ) ) {
					$problems[] = sprintf(
						/* translators: 1: database name, 2: required version, 3: current version. */
						__( '%1$s %2$s or newer is required (found %3$s).', 'boltchat-ai' ),
						'mariadb' === $db['type'] ? 'MariaDB' : 'MySQL',
						$min,
						$db['version']
					);
				}
			}
		}

		foreach ( $extensions as $name => $loaded ) {
			if ( ! $loaded ) {
				/* translators: %s: PHP extension name. */
				$problems[] = sprintf( __( 'The PHP extension "%s" is required.', 'boltchat-ai' ), $name );
			}
		}

		return $problems;
	}

	/**
	 * Split a database server string into type and version.
	 *
	 * @param string $server_info Raw server info.
	 * @return array{type: string, version: string}|null
	 */
	public static function parse_db_server( string $server_info ): ?array {
		// MariaDB sometimes reports "5.5.5-10.11.6-MariaDB".
		$is_maria = false !== stripos( $server_info, 'mariadb' );
		$info     = preg_replace( '/^5\.5\.5-/', '', $server_info );
		if ( ! is_string( $info ) || ! preg_match( '/(\d+\.\d+(?:\.\d+)?)/', $info, $m ) ) {
			return null;
		}
		return array(
			'type'    => $is_maria ? 'mariadb' : 'mysql',
			'version' => $m[1],
		);
	}

	/**
	 * Strip suffixes like "-RC1" or "-alpha-12345" so version_compare treats them as the base release.
	 *
	 * @param string $version WordPress version.
	 */
	private static function normalise_wp_version( string $version ): string {
		return (string) preg_replace( '/-.*$/', '', $version );
	}
}
