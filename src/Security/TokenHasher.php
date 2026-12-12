<?php
/**
 * Visitor session tokens.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Generates 256-bit tokens and stores only their HMAC.
 */
final class TokenHasher {

	/**
	 * New random token, base64url without padding (43 chars).
	 */
	public static function generate(): string {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Whether a value looks like a token we issued.
	 *
	 * @param string $token Candidate.
	 */
	public static function is_well_formed( string $token ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_-]{43}$/', $token );
	}

	/**
	 * HMAC-SHA256 of a token with the site's auth salt.
	 *
	 * @param string $token Token.
	 */
	public static function hash( string $token ): string {
		return hash_hmac( 'sha256', $token, self::secret() );
	}

	/**
	 * Salted, daily-rotated hash of an IP address (abuse signal only).
	 *
	 * @param string $ip IP address.
	 */
	public static function ip_hash( string $ip ): string {
		return hash_hmac( 'sha256', $ip . '|' . gmdate( 'Y-m-d' ), self::secret() . 'ip' );
	}

	/**
	 * HMAC secret.
	 */
	private static function secret(): string {
		return function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'boltchat-test-salt';
	}
}
