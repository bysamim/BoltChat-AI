<?php
/**
 * Lightweight spam checks.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Access;

defined( 'ABSPATH' ) || exit;

/**
 * Honeypot, timing, link-spam and length checks. No fingerprinting.
 */
final class SpamGuard {

	/**
	 * Session creation check: honeypot must be empty and the widget must have been open ≥ 1 s.
	 *
	 * @param string $honeypot Honeypot value.
	 * @param int    $opened   Client timestamp (seconds) when the widget loaded.
	 */
	public static function session_ok( string $honeypot, int $opened ): bool {
		if ( '' !== $honeypot ) {
			return false;
		}
		if ( $opened > 0 ) {
			$age = time() - $opened;
			// Too fast to be human, or a timestamp from the far past/future (replayed).
			if ( $age < 1 || $age > DAY_IN_SECONDS ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Message content check.
	 *
	 * @param string $message Text.
	 * @param int    $max_len Max length.
	 * @return string|null Error code, null when fine.
	 */
	public static function message_problem( string $message, int $max_len ): ?string {
		$len = mb_strlen( $message );
		if ( 0 === $len ) {
			return 'invalid_request';
		}
		if ( $max_len > 0 && $len > $max_len ) {
			return 'message_too_long';
		}
		if ( preg_match_all( '#https?://#i', $message ) > 3 ) {
			return 'spam_detected';
		}
		// Long runs of the same character.
		if ( preg_match( '/(.)\1{49,}/u', $message ) ) {
			return 'spam_detected';
		}
		return null;
	}
}
