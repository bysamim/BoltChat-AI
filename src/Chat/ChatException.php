<?php
/**
 * Chat failure with a public error code.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Chat;

defined( 'ABSPATH' ) || exit;

/**
 * Mapped to the REST error envelope by ErrorResponder.
 */
final class ChatException extends \RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string               $error_code Public code.
	 * @param string               $message    Visitor-safe message.
	 * @param array<string, mixed> $data       Extra data (retry_after).
	 */
	public function __construct( private string $error_code, string $message, private array $data = array() ) {
		parent::__construct( $message );
	}

	/**
	 * Code.
	 */
	public function error_code(): string {
		return $this->error_code;
	}

	/**
	 * Data.
	 *
	 * @return array<string, mixed>
	 */
	public function data(): array {
		return $this->data;
	}
}
