<?php
/**
 * Authenticated encryption for secrets at rest (libsodium secretbox).
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts and decrypts short secrets such as provider API keys.
 *
 * Protects against database dumps and SQL-read bugs. It cannot protect against
 * anyone who can run PHP on the server, because the key material is on the server.
 */
final class Crypto {

	private const PREFIX = 'bc1:';

	/**
	 * Raw 32-byte key.
	 *
	 * @var string
	 */
	private string $key;

	/**
	 * Constructor.
	 *
	 * @param string|null $key 32-byte key. Defaults to self::derive_key().
	 */
	public function __construct( ?string $key = null ) {
		$this->key = $key ?? self::derive_key();
	}

	/**
	 * Key source label for status screens.
	 */
	public static function key_source(): string {
		return ( defined( 'BOLTCHAT_ENCRYPTION_KEY' ) && '' !== (string) constant( 'BOLTCHAT_ENCRYPTION_KEY' ) ) ? 'constant' : 'salts';
	}

	/**
	 * Derive the encryption key from BOLTCHAT_ENCRYPTION_KEY or the WordPress salts.
	 */
	public static function derive_key(): string {
		if ( 'constant' === self::key_source() ) {
			$material = (string) constant( 'BOLTCHAT_ENCRYPTION_KEY' );
		} else {
			$material = ( defined( 'LOGGED_IN_KEY' ) ? LOGGED_IN_KEY : '' ) . ( defined( 'LOGGED_IN_SALT' ) ? LOGGED_IN_SALT : '' );
			if ( '' === $material && function_exists( 'wp_salt' ) ) {
				$material = wp_salt( 'logged_in' );
			}
		}
		return hash_hkdf( 'sha256', $material, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'boltchat-v1' );
	}

	/**
	 * Encrypt plaintext.
	 *
	 * @param string $plaintext Secret.
	 * @return string Prefixed base64 of nonce + ciphertext.
	 */
	public function encrypt( string $plaintext ): string {
		$nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = sodium_crypto_secretbox( $plaintext, $nonce, $this->key );
		return self::PREFIX . sodium_bin2base64( $nonce . $cipher, SODIUM_BASE64_VARIANT_ORIGINAL );
	}

	/**
	 * Decrypt. Returns null when the value was tampered with or the key changed.
	 *
	 * @param string $encoded Value from encrypt().
	 */
	public function decrypt( string $encoded ): ?string {
		if ( 0 !== strpos( $encoded, self::PREFIX ) ) {
			return null;
		}
		try {
			$raw = sodium_base642bin( substr( $encoded, strlen( self::PREFIX ) ), SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( \SodiumException $e ) {
			return null;
		}
		if ( strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}
		$nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		try {
			$plain = sodium_crypto_secretbox_open( $cipher, $nonce, $this->key );
		} catch ( \SodiumException $e ) {
			return null;
		}
		return false === $plain ? null : $plain;
	}
}
