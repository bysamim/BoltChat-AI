<?php
/**
 * Rate limits and the daily token budget, counted from indexed tables.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Access;

use StackBolt\BoltChat\Database\Schema;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Session identity first; IPs are only a hashed signal for session creation.
 */
final class RateLimiter {

	/**
	 * Limits.
	 *
	 * @return array<string, mixed>
	 */
	public static function limits(): array {
		return Options::get( 'boltchat_limits' );
	}

	/**
	 * Check whether a session may send a message.
	 *
	 * @param int $session_id Session.
	 * @return array{code: string, message: string, retry_after: int}|null Null when allowed.
	 */
	public function check_message( int $session_id ): ?array {
		global $wpdb;
		$limits = self::limits();
		$m      = Schema::table( 'messages' );
		$c      = Schema::table( 'conversations' );

		$global = (int) $limits['global_messages_minute'];
		if ( $global > 0 ) {
			$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$m}` WHERE role = 'user' AND created_at > %s", gmdate( 'Y-m-d H:i:s', time() - 60 ) ) );
			if ( $n >= $global ) {
				return self::deny( 'rate_limit_exceeded', __( 'The assistant is busy right now. Please try again in a minute.', 'boltchat-ai' ), 60 );
			}
		}

		$windows = array(
			array( (int) $limits['session_messages_10min'], 600, __( "You're sending messages too quickly. Please wait a moment.", 'boltchat-ai' ) ),
			array( (int) $limits['session_messages_day'], DAY_IN_SECONDS, __( "You've reached today's message limit. Please come back tomorrow.", 'boltchat-ai' ) ),
		);
		foreach ( $windows as $window ) {
			list( $max, $seconds, $message ) = $window;
			if ( $max <= 0 ) {
				continue;
			}
			$since = gmdate( 'Y-m-d H:i:s', time() - $seconds );
			$n     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$m}` m INNER JOIN `{$c}` c ON c.id = m.conversation_id WHERE c.session_id = %d AND m.role = 'user' AND m.created_at > %s", $session_id, $since ) );
			if ( $n >= $max ) {
				$oldest = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(m.created_at) FROM `{$m}` m INNER JOIN `{$c}` c ON c.id = m.conversation_id WHERE c.session_id = %d AND m.role = 'user' AND m.created_at > %s", $session_id, $since ) );
				$retry  = $oldest ? max( 5, (int) strtotime( $oldest . ' UTC' ) + $seconds - time() ) : 60;
				return self::deny( 'rate_limit_exceeded', $message, $retry );
			}
		}

		return $this->check_budget();
	}

	/**
	 * Daily token budget (all contexts).
	 *
	 * @return array{code: string, message: string, retry_after: int}|null
	 */
	public function check_budget(): ?array {
		global $wpdb;
		$budget = (int) self::limits()['daily_token_budget'];
		if ( $budget <= 0 ) {
			return null;
		}
		$u     = Schema::table( 'usage' );
		$start = gmdate( 'Y-m-d 00:00:00' );
		$used  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(input_tokens + output_tokens + thinking_tokens), 0) FROM `{$u}` WHERE created_at >= %s", $start ) );
		if ( $used >= $budget ) {
			return self::deny( 'quota_exceeded', __( 'The assistant has reached its daily limit. Please try again tomorrow.', 'boltchat-ai' ), (int) ( strtotime( 'tomorrow UTC' ) - time() ) );
		}
		return null;
	}

	/**
	 * Tokens used today.
	 */
	public static function tokens_today(): int {
		global $wpdb;
		$u = Schema::table( 'usage' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(input_tokens + output_tokens + thinking_tokens), 0) FROM `{$u}` WHERE created_at >= %s", gmdate( 'Y-m-d 00:00:00' ) ) );
	}

	/**
	 * Build a denial.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $retry   Seconds.
	 * @return array{code: string, message: string, retry_after: int}
	 */
	private static function deny( string $code, string $message, int $retry ): array {
		return array(
			'code'        => $code,
			'message'     => $message,
			'retry_after' => $retry,
		);
	}
}
