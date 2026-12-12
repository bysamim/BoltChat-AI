<?php
/**
 * Initial schema.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Database\Migrations;

use StackBolt\BoltChat\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the nine tables.
 */
final class M001_Initial implements MigrationInterface { // phpcs:ignore PEAR.NamingConventions.ValidClassName.Invalid

	/**
	 * {@inheritDoc}
	 */
	public function version(): int {
		return 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function up(): void {
		Schema::install();
	}
}
