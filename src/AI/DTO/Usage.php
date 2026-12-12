<?php
/**
 * Token usage for one provider call.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Normalised token counts.
 */
final class Usage {

	/**
	 * Constructor.
	 *
	 * @param int    $input    Prompt tokens.
	 * @param int    $output   Visible output tokens.
	 * @param int    $thinking Thinking tokens (billed as output by most providers).
	 * @param int    $cached   Cached prompt tokens.
	 * @param string $model    Model id that served the call.
	 */
	public function __construct(
		public int $input = 0,
		public int $output = 0,
		public int $thinking = 0,
		public int $cached = 0,
		public string $model = ''
	) {}

	/**
	 * Total tokens.
	 */
	public function total(): int {
		return $this->input + $this->output + $this->thinking;
	}
}
