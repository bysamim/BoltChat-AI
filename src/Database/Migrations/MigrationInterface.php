<?php
/**
 * Migration contract.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Database\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * One ordered, idempotent schema step.
 */
interface MigrationInterface {

	/**
	 * Schema version this migration brings the database to.
	 */
	public function version(): int;

	/**
	 * Apply the migration. Must be safe to run more than once.
	 */
	public function up(): void;
}
