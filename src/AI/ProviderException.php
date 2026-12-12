<?php
/**
 * Normalised provider failure.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI;

use StackBolt\BoltChat\Security\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Carries one of the fixed provider error codes. Messages are redacted on creation.
 */
final class ProviderException extends \RuntimeException {

	public const CODES = array(
		'provider_not_configured',
		'provider_auth_failed',
		'provider_rate_limited',
		'provider_timeout',
		'provider_unavailable',
		'provider_blocked',
		'provider_bad_model',
		'provider_bad_response',
	);

	/**
	 * Error code.
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * HTTP status from the provider, 0 if none.
	 *
	 * @var int
	 */
	private int $http_status;

	/**
	 * Constructor.
	 *
	 * @param string $error_code  One of self::CODES.
	 * @param string $message     Admin-facing detail (redacted here).
	 * @param int    $http_status Provider HTTP status.
	 */
	public function __construct( string $error_code, string $message = '', int $http_status = 0 ) {
		$this->error_code  = in_array( $error_code, self::CODES, true ) ? $error_code : 'provider_bad_response';
		$this->http_status = $http_status;
		parent::__construct( Redactor::text( $message ) );
	}

	/**
	 * Error code.
	 */
	public function error_code(): string {
		return $this->error_code;
	}

	/**
	 * Provider HTTP status.
	 */
	public function http_status(): int {
		return $this->http_status;
	}

	/**
	 * Whether a retry may help.
	 */
	public function is_retryable(): bool {
		return in_array( $this->error_code, array( 'provider_rate_limited', 'provider_unavailable' ), true );
	}
}
