<?php
/**
 * Anonymous visitor sessions.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Chat;

use StackBolt\BoltChat\Database\Schema;
use StackBolt\BoltChat\Security\TokenHasher;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Issues tokens (only their HMAC is stored) and resolves them.
 */
final class SessionService {

	public const TTL = 30 * DAY_IN_SECONDS;

	/**
	 * Create a session.
	 *
	 * @param string   $ip_hash Hashed IP (may be empty).
	 * @param string   $ua      User agent.
	 * @param int|null $user_id Logged-in user.
	 * @return array{token: string, id: int}
	 */
	public function create( string $ip_hash, string $ua, ?int $user_id ): array {
		global $wpdb;
		$token = TokenHasher::generate();
		$now   = gmdate( 'Y-m-d H:i:s' );
		$wpdb->insert(
			Schema::table( 'sessions' ),
			array(
				'token_hash'      => TokenHasher::hash( $token ),
				'user_id'         => $user_id ?: null,
				'ip_hash'         => '' !== $ip_hash ? $ip_hash : null,
				'user_agent_hash' => '' !== $ua ? hash( 'sha256', $ua ) : null,
				'status'          => 'active',
				'created_at'      => $now,
				'last_seen_at'    => $now,
			)
		);
		return array(
			'token' => $token,
			'id'    => (int) $wpdb->insert_id,
		);
	}

	/**
	 * Resolve a token to an active session.
	 *
	 * @param string   $token   Raw token from the header.
	 * @param int|null $user_id Current logged-in user (0/null for guests).
	 * @return array<string, mixed>|null
	 */
	public function resolve( string $token, ?int $user_id = null ): ?array {
		global $wpdb;
		if ( ! TokenHasher::is_well_formed( $token ) ) {
			return null;
		}
		$t   = Schema::table( 'sessions' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE token_hash = %s", TokenHasher::hash( $token ) ), ARRAY_A );
		if ( ! $row || ! hash_equals( (string) $row['token_hash'], TokenHasher::hash( $token ) ) ) {
			return null;
		}
		if ( 'active' !== $row['status'] ) {
			return null;
		}
		if ( strtotime( $row['last_seen_at'] . ' UTC' ) < time() - self::TTL ) {
			$wpdb->update( $t, array( 'status' => 'expired' ), array( 'id' => (int) $row['id'] ) );
			return null;
		}
		// A session bound to one user can never be used by another user or by a guest.
		if ( ! empty( $row['user_id'] ) && (int) $row['user_id'] !== (int) $user_id ) {
			return null;
		}
		$update = array();
		if ( strtotime( $row['last_seen_at'] . ' UTC' ) < time() - 60 ) {
			$update['last_seen_at'] = gmdate( 'Y-m-d H:i:s' );
		}
		if ( empty( $row['user_id'] ) && $user_id ) {
			$update['user_id'] = $user_id;
			$row['user_id']    = $user_id;
		}
		if ( $update ) {
			$wpdb->update( $t, $update, array( 'id' => (int) $row['id'] ) );
		}
		return $row;
	}

	/**
	 * Expire a session (reset / delete my chat).
	 *
	 * @param int $id Session id.
	 */
	public function expire( int $id ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'sessions' ), array( 'status' => 'expired' ), array( 'id' => $id ) );
	}

	/**
	 * Sessions created from this IP hash in the last hour.
	 *
	 * @param string $ip_hash IP hash.
	 */
	public function created_last_hour( string $ip_hash ): int {
		global $wpdb;
		$t = Schema::table( 'sessions' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$t}` WHERE ip_hash = %s AND created_at > %s", $ip_hash, gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
	}

	/**
	 * Increment the message counter.
	 *
	 * @param int $id Session id.
	 */
	public function bump( int $id ): void {
		global $wpdb;
		$t = Schema::table( 'sessions' );
		$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET message_count = message_count + 1, last_seen_at = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s' ), $id ) );
	}
}
