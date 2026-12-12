<?php
/**
 * Typed access to BoltChat options with defaults.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin's options, always merged over defaults.
 */
final class Options {

	/**
	 * Options that WordPress should autoload. Everything else is loaded on demand.
	 */
	public const AUTOLOAD = array( 'boltchat_settings', 'boltchat_db_version', 'boltchat_widget_cache' );

	/**
	 * Cached defaults.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $defaults = null;

	/**
	 * All option defaults keyed by option name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function defaults(): array {
		if ( null === self::$defaults ) {
			/** @var array<string, array<string, mixed>> $defaults */
			$defaults       = require dirname( __DIR__, 2 ) . '/config/defaults.php';
			self::$defaults = $defaults;
		}
		return self::$defaults;
	}

	/**
	 * Every option name the plugin owns (used by uninstall).
	 *
	 * @return string[]
	 */
	public static function names(): array {
		return array_merge( array_keys( self::defaults() ), array( 'boltchat_db_version', 'boltchat_migration_lock' ) );
	}

	/**
	 * Get an option merged over its defaults.
	 *
	 * @param string $name Option name.
	 * @return array<string, mixed>
	 */
	public static function get( string $name ): array {
		$defaults = self::defaults()[ $name ] ?? array();
		$stored   = get_option( $name, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return self::merge( $defaults, $stored );
	}

	/**
	 * Save an option. Autoload follows self::AUTOLOAD.
	 *
	 * @param string               $name  Option name.
	 * @param array<string, mixed> $value Value.
	 */
	public static function update( string $name, array $value ): bool {
		return update_option( $name, $value, in_array( $name, self::AUTOLOAD, true ) );
	}

	/**
	 * Create any missing option with its defaults. Never overwrites existing values.
	 */
	public static function install(): void {
		foreach ( self::defaults() as $name => $value ) {
			if ( 'boltchat_knowledge_settings' === $name && class_exists( 'WooCommerce' ) && ! in_array( 'product', (array) $value['post_types'], true ) ) {
				$value['post_types'][] = 'product';
			}
			if ( false === get_option( $name, false ) ) {
				add_option( $name, $value, '', in_array( $name, self::AUTOLOAD, true ) );
			}
		}

		$pricing = get_option( 'boltchat_pricing', array() );
		if ( empty( $pricing ) ) {
			$seed = require dirname( __DIR__, 2 ) . '/config/pricing.php';
			update_option( 'boltchat_pricing', $seed, false );
		}
	}

	/**
	 * Recursively merge stored values over defaults. Lists (non-associative arrays)
	 * in the stored value replace the default list instead of being merged.
	 *
	 * @param array<mixed> $defaults Defaults.
	 * @param array<mixed> $stored   Stored values.
	 * @return array<mixed>
	 */
	public static function merge( array $defaults, array $stored ): array {
		$result = $defaults;
		foreach ( $stored as $key => $value ) {
			if ( is_array( $value ) && isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && self::is_assoc( $defaults[ $key ] ) ) {
				$result[ $key ] = self::merge( $defaults[ $key ], $value );
			} else {
				$result[ $key ] = $value;
			}
		}
		return $result;
	}

	/**
	 * Whether an array has string keys.
	 *
	 * @param array<mixed> $value Array.
	 */
	private static function is_assoc( array $value ): bool {
		return array() !== $value && array_keys( $value ) !== range( 0, count( $value ) - 1 );
	}
}
