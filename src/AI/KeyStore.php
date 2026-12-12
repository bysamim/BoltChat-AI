<?php
/**
 * API key storage.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI;

use StackBolt\BoltChat\Security\Crypto;
use StackBolt\BoltChat\Security\Redactor;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Priority: wp-config constant > encrypted database option.
 * Only a 4-character hint ever leaves this class towards the admin UI.
 */
final class KeyStore {

	/**
	 * Crypto.
	 *
	 * @var Crypto
	 */
	private Crypto $crypto;

	/**
	 * Constructor.
	 *
	 * @param Crypto|null $crypto Crypto.
	 */
	public function __construct( ?Crypto $crypto = null ) {
		$this->crypto = $crypto ?? new Crypto();
	}

	/**
	 * Decrypted key for a provider, or '' when none/unusable.
	 *
	 * @param AIProviderInterface $provider Provider.
	 */
	public function get( AIProviderInterface $provider ): string {
		$constant = $provider->key_constant();
		if ( '' !== $constant && defined( $constant ) && '' !== (string) constant( $constant ) ) {
			$key = (string) constant( $constant );
			Redactor::register_secret( $key );
			return $key;
		}
		$secrets = Options::get( 'boltchat_secrets' );
		$entry   = $secrets[ $provider->id() ] ?? null;
		if ( ! is_array( $entry ) || empty( $entry['value'] ) ) {
			return '';
		}
		$key = $this->crypto->decrypt( (string) $entry['value'] );
		if ( null === $key ) {
			return '';
		}
		Redactor::register_secret( $key );
		return $key;
	}

	/**
	 * Status for admin screens. Never contains the key.
	 *
	 * @param AIProviderInterface $provider Provider.
	 * @return array{api_key_set: bool, api_key_hint: string, api_key_source: string, needs_reentry: bool}
	 */
	public function status( AIProviderInterface $provider ): array {
		$constant = $provider->key_constant();
		if ( '' !== $constant && defined( $constant ) && '' !== (string) constant( $constant ) ) {
			return array(
				'api_key_set'    => true,
				'api_key_hint'   => substr( (string) constant( $constant ), -4 ),
				'api_key_source' => 'wp-config',
				'needs_reentry'  => false,
			);
		}
		$entry = Options::get( 'boltchat_secrets' )[ $provider->id() ] ?? null;
		if ( ! is_array( $entry ) || empty( $entry['value'] ) ) {
			return array(
				'api_key_set'    => false,
				'api_key_hint'   => '',
				'api_key_source' => 'none',
				'needs_reentry'  => false,
			);
		}
		$ok = null !== $this->crypto->decrypt( (string) $entry['value'] );
		return array(
			'api_key_set'    => $ok,
			'api_key_hint'   => $ok ? (string) ( $entry['hint'] ?? '' ) : '',
			'api_key_source' => 'database',
			'needs_reentry'  => ! $ok,
		);
	}

	/**
	 * Encrypt and save a key.
	 *
	 * @param AIProviderInterface $provider Provider.
	 * @param string              $key      Plain key.
	 */
	public function save( AIProviderInterface $provider, string $key ): void {
		$key = trim( $key );
		if ( '' === $key ) {
			return;
		}
		$secrets                    = Options::get( 'boltchat_secrets' );
		$secrets[ $provider->id() ] = array(
			'value'    => $this->crypto->encrypt( $key ),
			'hint'     => substr( $key, -4 ),
			'key_src'  => Crypto::key_source(),
			'saved_at' => gmdate( 'c' ),
		);
		Options::update( 'boltchat_secrets', $secrets );
	}

	/**
	 * Remove a stored key.
	 *
	 * @param AIProviderInterface $provider Provider.
	 */
	public function remove( AIProviderInterface $provider ): void {
		$secrets = Options::get( 'boltchat_secrets' );
		unset( $secrets[ $provider->id() ] );
		Options::update( 'boltchat_secrets', $secrets );
	}
}
