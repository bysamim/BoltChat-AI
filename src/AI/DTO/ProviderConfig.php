<?php
/**
 * Provider configuration for one call.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Key, model and generation defaults. Never serialise this object.
 */
final class ProviderConfig {

	/**
	 * Constructor.
	 *
	 * @param string $api_key           Decrypted key (kept in memory only).
	 * @param string $model             Model id.
	 * @param float  $temperature       Temperature.
	 * @param int    $max_output_tokens Output cap (includes thinking for Gemini 3).
	 * @param int    $timeout           Seconds.
	 * @param string $thinking_level    minimal|low|medium|high|'' (provider default).
	 */
	public function __construct(
		public string $api_key,
		public string $model,
		public float $temperature = 1.0,
		public int $max_output_tokens = 2048,
		public int $timeout = 20,
		public string $thinking_level = 'low'
	) {}

	/**
	 * Hide the key from var_dump / print_r.
	 *
	 * @return array<string, mixed>
	 */
	public function __debugInfo(): array {
		return array(
			'api_key' => '' === $this->api_key ? '' : '[redacted]',
			'model'   => $this->model,
		);
	}
}
