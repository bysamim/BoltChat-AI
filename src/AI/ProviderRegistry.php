<?php
/**
 * Provider registry.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI;

use StackBolt\BoltChat\AI\Providers\Gemini\GeminiProvider;

defined( 'ABSPATH' ) || exit;

/**
 * Collects provider adapters through the boltchat_register_providers filter.
 */
final class ProviderRegistry {

	/**
	 * Providers keyed by id.
	 *
	 * @var array<string, AIProviderInterface>|null
	 */
	private ?array $providers = null;

	/**
	 * All providers.
	 *
	 * @return array<string, AIProviderInterface>
	 */
	public function all(): array {
		if ( null === $this->providers ) {
			$list = array( 'gemini' => new GeminiProvider() );
			/**
			 * Register extra AI providers.
			 *
			 * @param array<string, AIProviderInterface> $list Providers keyed by id.
			 */
			$list            = apply_filters( 'boltchat_register_providers', $list );
			$this->providers = array();
			foreach ( (array) $list as $provider ) {
				if ( $provider instanceof AIProviderInterface ) {
					$this->providers[ $provider->id() ] = $provider;
				}
			}
		}
		return $this->providers;
	}

	/**
	 * One provider.
	 *
	 * @param string $id Provider id.
	 */
	public function get( string $id ): ?AIProviderInterface {
		return $this->all()[ $id ] ?? null;
	}
}
