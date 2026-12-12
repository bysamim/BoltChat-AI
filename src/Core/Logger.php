<?php
/**
 * Structured admin log stored in {prefix}boltchat_logs.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

use StackBolt\BoltChat\Database\Schema;
use StackBolt\BoltChat\Security\Redactor;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Writes redacted log rows. Never stores secrets; message bodies only at debug level.
 */
final class Logger {

	public const LEVELS = array(
		'debug'   => 0,
		'info'    => 1,
		'warning' => 2,
		'error'   => 3,
	);

	/**
	 * Minimum level to record.
	 *
	 * @var string|null
	 */
	private ?string $min_level = null;

	/**
	 * Log a message.
	 *
	 * @param string               $level   debug|info|warning|error.
	 * @param string               $channel provider|crawler|jobs|security|rest|core.
	 * @param string               $code    Short machine code.
	 * @param string               $message Human message.
	 * @param array<string, mixed> $context Extra data. Redacted before storage.
	 */
	public function log( string $level, string $channel, string $code, string $message, array $context = array() ): void {
		if ( ! isset( self::LEVELS[ $level ] ) || self::LEVELS[ $level ] < self::LEVELS[ $this->min_level() ] ) {
			return;
		}
		global $wpdb;
		$row = array(
			'level'      => $level,
			'channel'    => substr( sanitize_key( $channel ), 0, 30 ),
			'code'       => substr( sanitize_key( $code ), 0, 40 ),
			'message'    => mb_substr( Redactor::text( $message ), 0, 500 ),
			'context'    => empty( $context ) ? null : wp_json_encode( Redactor::value( $context ) ),
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( Schema::table( 'logs' ), $row );
	}

	/**
	 * Shortcut.
	 *
	 * @param string               $channel Channel.
	 * @param string               $code    Code.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function error( string $channel, string $code, string $message, array $context = array() ): void {
		$this->log( 'error', $channel, $code, $message, $context );
	}

	/**
	 * Shortcut.
	 *
	 * @param string               $channel Channel.
	 * @param string               $code    Code.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function warning( string $channel, string $code, string $message, array $context = array() ): void {
		$this->log( 'warning', $channel, $code, $message, $context );
	}

	/**
	 * Shortcut.
	 *
	 * @param string               $channel Channel.
	 * @param string               $code    Code.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function info( string $channel, string $code, string $message, array $context = array() ): void {
		$this->log( 'info', $channel, $code, $message, $context );
	}

	/**
	 * Shortcut.
	 *
	 * @param string               $channel Channel.
	 * @param string               $code    Code.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	public function debug( string $channel, string $code, string $message, array $context = array() ): void {
		$this->log( 'debug', $channel, $code, $message, $context );
	}

	/**
	 * Delete rows older than $days and keep at most $max rows.
	 *
	 * @param int $days Age limit.
	 * @param int $max  Row limit.
	 */
	public static function trim( int $days = 30, int $max = 10000 ): void {
		global $wpdb;
		$table = Schema::table( 'logs' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		$cut = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$table}` ORDER BY id DESC LIMIT 1 OFFSET %d", $max ) );
		if ( $cut ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE id <= %d", (int) $cut ) );
		}
		// Debug rows may contain message text: keep them 24 hours only.
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE level = 'debug' AND created_at < %s", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );
		// phpcs:enable
	}

	/**
	 * Configured minimum level.
	 */
	private function min_level(): string {
		if ( null === $this->min_level ) {
			$level           = (string) ( Options::get( 'boltchat_advanced_settings' )['log_level'] ?? 'warning' );
			$this->min_level = isset( self::LEVELS[ $level ] ) ? $level : 'warning';
		}
		return $this->min_level;
	}
}
