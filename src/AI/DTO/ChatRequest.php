<?php
/**
 * Provider-neutral chat request.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * What the orchestrator asks a provider to generate.
 */
final class ChatRequest {

	/**
	 * Constructor.
	 *
	 * @param string                                          $system            System instruction.
	 * @param array<int, array{role: string, text: string}>   $turns             Ordered turns, role user|assistant.
	 * @param bool                                            $json              Ask for a JSON object.
	 * @param float|null                                      $temperature       Temperature override.
	 * @param int|null                                        $max_output_tokens Output cap override.
	 * @param int|null                                        $timeout           Seconds override.
	 */
	public function __construct(
		public string $system,
		public array $turns,
		public bool $json = false,
		public ?float $temperature = null,
		public ?int $max_output_tokens = null,
		public ?int $timeout = null
	) {}
}
