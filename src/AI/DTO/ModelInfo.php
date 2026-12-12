<?php
/**
 * Model list entry.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * One selectable model.
 */
final class ModelInfo {

	/**
	 * Constructor.
	 *
	 * @param string $id           Model id, e.g. gemini-3.5-flash-lite.
	 * @param string $label        Display name.
	 * @param int    $input_limit  Max input tokens.
	 * @param int    $output_limit Max output tokens.
	 */
	public function __construct(
		public string $id,
		public string $label,
		public int $input_limit = 0,
		public int $output_limit = 0
	) {}

	/**
	 * Array form for REST.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'           => $this->id,
			'label'        => $this->label,
			'input_limit'  => $this->input_limit,
			'output_limit' => $this->output_limit,
		);
	}
}
