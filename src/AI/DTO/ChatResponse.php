<?php
/**
 * Provider-neutral chat response.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Generated text plus metadata.
 */
final class ChatResponse {

	/**
	 * Constructor.
	 *
	 * @param string                    $text          Raw text.
	 * @param array<string, mixed>|null $json          Parsed JSON when requested and valid.
	 * @param string                    $finish_reason Provider finish reason.
	 * @param Usage                     $usage         Token usage.
	 * @param string                    $request_id    Provider request id, if any.
	 * @param int                       $latency_ms    Wall time.
	 */
	public function __construct(
		public string $text,
		public ?array $json,
		public string $finish_reason,
		public Usage $usage,
		public string $request_id = '',
		public int $latency_ms = 0
	) {}
}
