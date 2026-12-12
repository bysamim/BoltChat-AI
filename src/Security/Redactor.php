<?php
/**
 * Removes secrets from text and structured data before it is logged or returned.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Secret scrubber used by the logger, error responder and provider exceptions.
 */
final class Redactor {

	public const MASK = '[redacted]';

	/**
	 * Extra literal secrets registered at runtime (e.g. the decrypted API key).
	 *
	 * @var string[]
	 */
	private static array $secrets = array();

	/**
	 * Array keys whose values are always masked.
	 */
	private const SENSITIVE_KEYS = '/(api[_-]?key|secret|password|passwd|token|authorization|x-goog-api-key|cookie|nonce)/i';

	/**
	 * Register a literal secret so it is masked wherever it appears.
	 *
	 * @param string $secret Secret value. Values under 8 chars are ignored to avoid over-masking.
	 */
	public static function register_secret( string $secret ): void {
		if ( strlen( $secret ) >= 8 && ! in_array( $secret, self::$secrets, true ) ) {
			self::$secrets[] = $secret;
		}
	}

	/**
	 * Forget registered secrets (tests).
	 */
	public static function reset(): void {
		self::$secrets = array();
	}

	/**
	 * Redact a string.
	 *
	 * @param string $text Input.
	 */
	public static function text( string $text ): string {
		foreach ( self::$secrets as $secret ) {
			$text = str_replace( $secret, self::MASK, $text );
		}
		$patterns = array(
			'/AIza[0-9A-Za-z_\-]{35}/',                                   // Google API keys.
			'/(sk-(?:ant-|proj-)?[A-Za-z0-9_\-]{16,})/',                   // OpenAI / Anthropic style keys.
			'/(x-goog-api-key["\']?\s*[:=]\s*["\']?)[^\s"\',}]+/i',        // Header dumps.
			'/(authorization["\']?\s*[:=]\s*["\']?(?:bearer\s+)?)[^\s"\',}]+/i',
			'/([?&](?:key|api_key|apikey|token)=)[^&\s"\']+/i',            // Query strings.
		);
		$replace  = array( self::MASK, self::MASK, '$1' . self::MASK, '$1' . self::MASK, '$1' . self::MASK );
		return (string) preg_replace( $patterns, $replace, $text );
	}

	/**
	 * Redact any value recursively. Sensitive keys are masked whole.
	 *
	 * @param mixed $value Input.
	 * @return mixed
	 */
	public static function value( $value ) {
		if ( is_string( $value ) ) {
			return self::text( $value );
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $key => $item ) {
				if ( is_string( $key ) && preg_match( self::SENSITIVE_KEYS, $key ) && ( is_string( $item ) || is_numeric( $item ) ) && '' !== (string) $item ) {
					$out[ $key ] = self::MASK;
					continue;
				}
				$out[ $key ] = self::value( $item );
			}
			return $out;
		}
		if ( is_object( $value ) ) {
			return self::value( get_object_vars( $value ) );
		}
		return $value;
	}
}
