<?php
/**
 * Fixed error envelope.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\REST;

use StackBolt\BoltChat\Security\Ulid;

defined( 'ABSPATH' ) || exit;

/**
 * Maps codes to HTTP statuses; never leaks traces or SQL.
 */
final class ErrorResponder {

	public const STATUS = array(
		'invalid_request'         => 400,
		'unauthorized'            => 401,
		'invalid_session'         => 401,
		'forbidden'               => 403,
		'not_found'               => 404,
		'indexing_in_progress'    => 409,
		'rate_limit_exceeded'     => 429,
		'quota_exceeded'          => 429,
		'upload_invalid'          => 400,
		'internal_error'          => 500,
		'provider_not_configured' => 503,
		'provider_unavailable'    => 503,
		'provider_timeout'        => 504,
	);

	/**
	 * Build an error.
	 *
	 * @param string               $code    Code.
	 * @param string               $message Visitor-safe message.
	 * @param array<string, mixed> $data    Extra data.
	 */
	public static function error( string $code, string $message, array $data = array() ): \WP_Error {
		$code   = isset( self::STATUS[ $code ] ) ? $code : 'internal_error';
		$data   = array_merge( $data, array( 'status' => self::STATUS[ $code ] ) );
		if ( current_user_can( 'manage_boltchat' ) ) {
			$data['request_id'] = Ulid::generate();
		}
		return new \WP_Error( $code, $message, $data );
	}

	/**
	 * Generic internal error (details go to the log, not the response).
	 */
	public static function internal(): \WP_Error {
		return self::error( 'internal_error', __( 'Something went wrong. Please try again.', 'boltchat-ai' ) );
	}
}
