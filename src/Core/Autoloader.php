<?php
/**
 * Minimal PSR-4 autoloader so the release ZIP needs no Composer runtime.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Registers a PSR-4 autoloader for one namespace prefix.
 */
final class Autoloader {

	/**
	 * Registered prefix => base directory pairs.
	 *
	 * @var array<string, string>
	 */
	private static array $prefixes = array();

	/**
	 * Register a namespace prefix and its base directory.
	 *
	 * @param string $prefix   Namespace prefix with trailing backslash.
	 * @param string $base_dir Directory with trailing slash.
	 */
	public static function register( string $prefix, string $base_dir ): void {
		if ( empty( self::$prefixes ) ) {
			spl_autoload_register( array( self::class, 'load' ) );
		}
		self::$prefixes[ $prefix ] = rtrim( $base_dir, '/\\' ) . '/';
	}

	/**
	 * Load a class file if it belongs to a registered prefix.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		foreach ( self::$prefixes as $prefix => $base_dir ) {
			if ( 0 !== strncmp( $class_name, $prefix, strlen( $prefix ) ) ) {
				continue;
			}
			$relative = substr( $class_name, strlen( $prefix ) );
			$file     = $base_dir . str_replace( '\\', '/', $relative ) . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
			return;
		}
	}
}
