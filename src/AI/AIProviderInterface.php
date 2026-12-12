<?php
/**
 * Provider contract.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI;

use StackBolt\BoltChat\AI\DTO\ChatRequest;
use StackBolt\BoltChat\AI\DTO\ChatResponse;
use StackBolt\BoltChat\AI\DTO\ModelInfo;
use StackBolt\BoltChat\AI\DTO\ProviderConfig;

defined( 'ABSPATH' ) || exit;

/**
 * Every AI provider adapter implements this. Add adapters with the
 * boltchat_register_providers filter.
 */
interface AIProviderInterface {

	/**
	 * Stable id, e.g. "gemini".
	 */
	public function id(): string;

	/**
	 * Display name, e.g. "Google Gemini".
	 */
	public function label(): string;

	/**
	 * Name of the wp-config.php constant that may hold the key.
	 */
	public function key_constant(): string;

	/**
	 * Selectable text models.
	 *
	 * @param ProviderConfig $config Config.
	 * @return ModelInfo[]
	 * @throws ProviderException On failure.
	 */
	public function list_models( ProviderConfig $config ): array;

	/**
	 * Prove the key works and the model is reachable.
	 *
	 * @param ProviderConfig $config Config.
	 * @return array{ok: bool, latency_ms: int, model_available: bool, code?: string, message?: string}
	 */
	public function test_connection( ProviderConfig $config ): array;

	/**
	 * Generate a reply.
	 *
	 * @param ChatRequest    $request Request.
	 * @param ProviderConfig $config  Config.
	 * @throws ProviderException On failure.
	 */
	public function generate( ChatRequest $request, ProviderConfig $config ): ChatResponse;
}
