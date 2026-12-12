<?php
/**
 * Runs ordered migrations under a lock.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Database;

use StackBolt\BoltChat\Database\Migrations\M001_Initial;
use StackBolt\BoltChat\Database\Migrations\M002_Timeout;
use StackBolt\BoltChat\Database\Migrations\M003_Products;
use StackBolt\BoltChat\Database\Migrations\M004_Titles;
use StackBolt\BoltChat\Database\Migrations\MigrationInterface;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Brings the database schema up to Schema::VERSION.
 */
final class Migrator {

	private const LOCK_OPTION = 'boltchat_migration_lock';
	private const LOCK_TTL    = 300;

	/**
	 * Ordered migrations.
	 *
	 * @return MigrationInterface[]
	 */
	public static function migrations(): array {
		return array(
			new M001_Initial(),
			new M002_Timeout(),
			new M003_Products(),
			new M004_Titles(),
		);
	}

	/**
	 * Installed schema version.
	 */
	public static function installed_version(): int {
		return (int) get_option( 'boltchat_db_version', 0 );
	}

	/**
	 * Whether migrations are pending.
	 */
	public static function needs_migration(): bool {
		return self::installed_version() < Schema::VERSION;
	}

	/**
	 * Run pending migrations. Returns the version reached.
	 *
	 * @param bool $force Re-run dbDelta even when up to date (repair).
	 */
	public static function migrate( bool $force = false ): int {
		if ( ! $force && ! self::needs_migration() ) {
			return self::installed_version();
		}
		if ( ! self::acquire_lock() ) {
			return self::installed_version();
		}

		try {
			$current = $force ? 0 : self::installed_version();
			foreach ( self::migrations() as $migration ) {
				if ( $migration->version() > $current ) {
					$migration->up();
					update_option( 'boltchat_db_version', $migration->version(), true );
				}
			}
			if ( $force ) {
				Schema::install();
			}

			$state                       = Options::get( 'boltchat_state' );
			$state['fulltext_available'] = Schema::has_fulltext();
			Options::update( 'boltchat_state', $state );
		} finally {
			self::release_lock();
		}

		return self::installed_version();
	}

	/**
	 * Take the lock. add_option() is atomic thanks to the unique option_name key.
	 */
	private static function acquire_lock(): bool {
		$now = time();
		if ( add_option( self::LOCK_OPTION, $now, '', false ) ) {
			return true;
		}
		$held_since = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $held_since > 0 && ( $now - $held_since ) > self::LOCK_TTL ) {
			delete_option( self::LOCK_OPTION );
			return (bool) add_option( self::LOCK_OPTION, $now, '', false );
		}
		return false;
	}

	/**
	 * Release the lock.
	 */
	private static function release_lock(): void {
		delete_option( self::LOCK_OPTION );
	}
}
