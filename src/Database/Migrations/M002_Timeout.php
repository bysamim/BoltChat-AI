<?php
/**
 * 0.1.1: longer Gemini timeout.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Database\Migrations;

use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Gemini can take over 20 s on a first, cold request: raise the old 20 s default to 30 s.
 */
final class M002_Timeout implements MigrationInterface { // phpcs:ignore PEAR.NamingConventions.ValidClassName.Invalid

	/**
	 * {@inheritDoc}
	 */
	public function version(): int {
		return 2;
	}

	/**
	 * {@inheritDoc}
	 */
	public function up(): void {
		$ai = Options::get( 'boltchat_ai_settings' );
		if ( 20 === (int) ( $ai['timeout'] ?? 0 ) ) {
			$ai['timeout'] = 30;
			Options::update( 'boltchat_ai_settings', $ai );
		}
	}
}
