<?php
/**
 * Google Gemini adapter (Gemini API, v1beta REST).
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI\Providers\Gemini;

use StackBolt\BoltChat\AI\AIProviderInterface;
use StackBolt\BoltChat\AI\DTO\ChatRequest;
use StackBolt\BoltChat\AI\DTO\ChatResponse;
use StackBolt\BoltChat\AI\DTO\ModelInfo;
use StackBolt\BoltChat\AI\DTO\ProviderConfig;
use StackBolt\BoltChat\AI\DTO\Usage;
use StackBolt\BoltChat\AI\ProviderException;

defined( 'ABSPATH' ) || exit;

/**
 * Calls generativelanguage.googleapis.com directly with the WordPress HTTP API.
 * The key travels in the x-goog-api-key header, never in the URL.
 */
final class GeminiProvider implements AIProviderInterface {

	public const BASE = 'https://generativelanguage.googleapis.com/v1beta/';

	/**
	 * HTTP transport: fn(string $method, string $url, array $args): array|\WP_Error.
	 *
	 * @var callable
	 */
	private $transport;

	/**
	 * Sleep function (injectable so tests do not wait).
	 *
	 * @var callable
	 */
	private $sleeper;

	/**
	 * Constructor.
	 *
	 * @param callable|null $transport HTTP transport.
	 * @param callable|null $sleeper   Sleep in seconds.
	 */
	public function __construct( ?callable $transport = null, ?callable $sleeper = null ) {
		$this->transport = $transport ?? static function ( string $method, string $url, array $args ) {
			$args['method'] = $method;
			return wp_remote_request( $url, $args );
		};
		$this->sleeper   = $sleeper ?? 'sleep';
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'gemini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return 'Google Gemini';
	}

	/**
	 * {@inheritDoc}
	 */
	public function key_constant(): string {
		return 'BOLTCHAT_GEMINI_API_KEY';
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_models( ProviderConfig $config ): array {
		$this->require_key( $config );
		$models = array();
		$token  = '';
		for ( $page = 0; $page < 10; $page++ ) {
			$url  = self::BASE . 'models?pageSize=100' . ( '' !== $token ? '&pageToken=' . rawurlencode( $token ) : '' );
			$data = $this->request( 'GET', $url, null, $config, 15 );
			foreach ( (array) ( $data['models'] ?? array() ) as $model ) {
				if ( ! is_array( $model ) ) {
					continue;
				}
				$info = self::to_model_info( $model );
				if ( null !== $info ) {
					$models[ $info->id ] = $info;
				}
			}
			$token = (string) ( $data['nextPageToken'] ?? '' );
			if ( '' === $token ) {
				break;
			}
		}
		uasort(
			$models,
			static function ( ModelInfo $a, ModelInfo $b ): int {
				return strnatcasecmp( $b->id, $a->id );
			}
		);
		return array_values( $models );
	}

	/**
	 * Keep text-generation Gemini models only.
	 *
	 * @param array<string, mixed> $model Raw model.
	 */
	public static function to_model_info( array $model ): ?ModelInfo {
		$name    = (string) ( $model['name'] ?? '' );
		$id      = preg_replace( '#^models/#', '', $name );
		$methods = (array) ( $model['supportedGenerationMethods'] ?? array() );
		if ( ! is_string( $id ) || 0 !== strpos( $id, 'gemini' ) || ! in_array( 'generateContent', $methods, true ) ) {
			return null;
		}
		if ( preg_match( '/(embedding|image|tts|audio|live|robotics|computer-use|veo|imagen|aqa)/i', $id ) ) {
			return null;
		}
		return new ModelInfo(
			$id,
			(string) ( $model['displayName'] ?? $id ),
			(int) ( $model['inputTokenLimit'] ?? 0 ),
			(int) ( $model['outputTokenLimit'] ?? 0 )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function test_connection( ProviderConfig $config ): array {
		$start = microtime( true );
		try {
			$this->require_key( $config );
			$this->request( 'GET', self::BASE . 'models?pageSize=1', null, $config, 10 );
			$probe = new ProviderConfig( $config->api_key, $config->model, $config->temperature, 256, min( 20, $config->timeout ), $config->thinking_level );
			$this->generate(
				new ChatRequest( 'You are a connection test. Reply with the single word OK.', array( array( 'role' => 'user', 'text' => 'Ping' ) ) ),
				$probe
			);
			return array(
				'ok'              => true,
				'latency_ms'      => (int) round( ( microtime( true ) - $start ) * 1000 ),
				'model_available' => true,
			);
		} catch ( ProviderException $e ) {
			return array(
				'ok'              => false,
				'latency_ms'      => (int) round( ( microtime( true ) - $start ) * 1000 ),
				'model_available' => 'provider_bad_model' !== $e->error_code() && 'provider_auth_failed' !== $e->error_code(),
				'code'            => $e->error_code(),
				'message'         => self::friendly( $e ),
			);
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function generate( ChatRequest $request, ProviderConfig $config ): ChatResponse {
		$this->require_key( $config );
		$model = self::sanitize_model( $config->model );
		if ( '' === $model ) {
			throw new ProviderException( 'provider_bad_model', 'No model selected.' );
		}
		$timeout = $request->timeout ?? $config->timeout;
		$body    = self::build_body( $request, $config, $model );
		$url     = self::BASE . 'models/' . rawurlencode( $model ) . ':generateContent';

		$start    = microtime( true );
		$deadline = $start + $timeout;
		$attempt  = 0;
		while ( true ) {
			++$attempt;
			try {
				$remaining = max( 3, (int) floor( $deadline - microtime( true ) ) );
				$data      = $this->request( 'POST', $url, $body, $config, $remaining );
				break;
			} catch ( ProviderException $e ) {
				// Older or newer models may reject thinkingConfig: retry once without it.
				if ( 400 === $e->http_status() && isset( $body['generationConfig']['thinkingConfig'] ) && false !== stripos( $e->getMessage(), 'thinking' ) ) {
					unset( $body['generationConfig']['thinkingConfig'] );
					continue;
				}
				if ( 1 === $attempt && $e->is_retryable() && ( $deadline - microtime( true ) ) > 5 ) {
					( $this->sleeper )( 1 );
					continue;
				}
				throw $e;
			}
		}

		return self::parse_response( $data, $model, $request->json, (int) round( ( microtime( true ) - $start ) * 1000 ) );
	}

	/**
	 * Build the generateContent body.
	 *
	 * @param ChatRequest    $request Request.
	 * @param ProviderConfig $config  Config.
	 * @param string         $model   Model id.
	 * @return array<string, mixed>
	 */
	public static function build_body( ChatRequest $request, ProviderConfig $config, string $model ): array {
		$contents = array();
		foreach ( $request->turns as $turn ) {
			$text = (string) ( $turn['text'] ?? '' );
			if ( '' === $text ) {
				continue;
			}
			$contents[] = array(
				'role'  => 'assistant' === ( $turn['role'] ?? '' ) ? 'model' : 'user',
				'parts' => array( array( 'text' => $text ) ),
			);
		}
		$generation = array(
			'temperature'     => $request->temperature ?? $config->temperature,
			'maxOutputTokens' => $request->max_output_tokens ?? $config->max_output_tokens,
		);
		if ( $request->json ) {
			$generation['responseMimeType'] = 'application/json';
		}
		if ( '' !== $config->thinking_level && preg_match( '/^gemini-[3-9]/', $model ) ) {
			$generation['thinkingConfig'] = array( 'thinkingLevel' => $config->thinking_level );
		}
		$body = array(
			'contents'         => $contents,
			'generationConfig' => $generation,
		);
		if ( '' !== $request->system ) {
			$body['systemInstruction'] = array( 'parts' => array( array( 'text' => $request->system ) ) );
		}
		return $body;
	}

	/**
	 * Turn a decoded generateContent response into a ChatResponse.
	 *
	 * @param array<string, mixed> $data       Decoded body.
	 * @param string               $model      Model id.
	 * @param bool                 $want_json  JSON requested.
	 * @param int                  $latency_ms Latency.
	 * @throws ProviderException When blocked or malformed.
	 */
	public static function parse_response( array $data, string $model, bool $want_json, int $latency_ms ): ChatResponse {
		if ( ! empty( $data['promptFeedback']['blockReason'] ) ) {
			throw new ProviderException( 'provider_blocked', 'Prompt blocked: ' . (string) $data['promptFeedback']['blockReason'] );
		}
		$candidate = $data['candidates'][0] ?? null;
		if ( ! is_array( $candidate ) ) {
			throw new ProviderException( 'provider_bad_response', 'No candidates in response.' );
		}
		$finish = (string) ( $candidate['finishReason'] ?? '' );
		if ( in_array( $finish, array( 'SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII', 'RECITATION' ), true ) ) {
			throw new ProviderException( 'provider_blocked', 'Response blocked: ' . $finish );
		}
		$text = '';
		foreach ( (array) ( $candidate['content']['parts'] ?? array() ) as $part ) {
			if ( is_array( $part ) && isset( $part['text'] ) && empty( $part['thought'] ) ) {
				$text .= (string) $part['text'];
			}
		}
		if ( '' === trim( $text ) ) {
			throw new ProviderException( 'provider_bad_response', 'Empty response (finish reason: ' . $finish . ').' );
		}
		$meta  = (array) ( $data['usageMetadata'] ?? array() );
		$usage = new Usage(
			(int) ( $meta['promptTokenCount'] ?? 0 ),
			(int) ( $meta['candidatesTokenCount'] ?? 0 ),
			(int) ( $meta['thoughtsTokenCount'] ?? 0 ),
			(int) ( $meta['cachedContentTokenCount'] ?? 0 ),
			(string) ( $data['modelVersion'] ?? $model )
		);
		$json = $want_json ? self::decode_json( $text ) : null;
		return new ChatResponse( $text, $json, $finish, $usage, (string) ( $data['responseId'] ?? '' ), $latency_ms );
	}

	/**
	 * Decode a JSON object, tolerating Markdown fences.
	 *
	 * @param string $text Text.
	 * @return array<string, mixed>|null
	 */
	public static function decode_json( string $text ): ?array {
		$text = trim( $text );
		$text = (string) preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $text );
		$data = json_decode( $text, true );
		if ( ! is_array( $data ) ) {
			$start = strpos( $text, '{' );
			$end   = strrpos( $text, '}' );
			if ( false !== $start && false !== $end && $end > $start ) {
				$data = json_decode( substr( $text, $start, $end - $start + 1 ), true );
			}
		}
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Perform a request and map errors.
	 *
	 * @param string                    $method  Method.
	 * @param string                    $url     URL.
	 * @param array<string, mixed>|null $body    JSON body.
	 * @param ProviderConfig            $config  Config.
	 * @param int                       $timeout Seconds.
	 * @return array<string, mixed>
	 * @throws ProviderException On failure.
	 */
	private function request( string $method, string $url, ?array $body, ProviderConfig $config, int $timeout ): array {
		$args = array(
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => array(
				'x-goog-api-key' => $config->api_key,
				'Content-Type'   => 'application/json',
				'Accept'         => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = (string) wp_json_encode( $body );
		}
		$response = ( $this->transport )( $method, $url, $args );

		if ( is_wp_error( $response ) ) {
			$msg = $response->get_error_message();
			if ( false !== stripos( $msg, 'timed out' ) || false !== stripos( $msg, 'timeout' ) ) {
				throw new ProviderException( 'provider_timeout', $msg );
			}
			throw new ProviderException( 'provider_unavailable', $msg );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw    = (string) wp_remote_retrieve_body( $response );
		$data   = json_decode( $raw, true );

		if ( $status >= 200 && $status < 300 ) {
			if ( ! is_array( $data ) ) {
				throw new ProviderException( 'provider_bad_response', 'Response was not JSON.', $status );
			}
			return $data;
		}

		$message = is_array( $data ) ? (string) ( $data['error']['message'] ?? '' ) : '';
		$reason  = is_array( $data ) ? (string) ( $data['error']['status'] ?? '' ) : '';
		throw new ProviderException( self::map_status( $status, $message, $reason ), trim( $reason . ' ' . $message ), $status );
	}

	/**
	 * Map an HTTP error to a provider code.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $message Provider message.
	 * @param string $reason  Provider status string.
	 */
	public static function map_status( int $status, string $message, string $reason = '' ): string {
		$haystack = strtolower( $message . ' ' . $reason );
		if ( 401 === $status || 403 === $status || str_contains( $haystack, 'api key not valid' ) || str_contains( $haystack, 'api_key_invalid' ) || str_contains( $haystack, 'permission_denied' ) ) {
			return 'provider_auth_failed';
		}
		if ( 404 === $status || ( 400 === $status && str_contains( $haystack, 'model' ) && ( str_contains( $haystack, 'not found' ) || str_contains( $haystack, 'not supported' ) ) ) ) {
			return 'provider_bad_model';
		}
		if ( 429 === $status ) {
			return 'provider_rate_limited';
		}
		if ( 504 === $status ) {
			return 'provider_timeout';
		}
		if ( $status >= 500 ) {
			return 'provider_unavailable';
		}
		return 'provider_bad_response';
	}

	/**
	 * Admin-facing message for an exception.
	 *
	 * @param ProviderException $e Exception.
	 */
	public static function friendly( ProviderException $e ): string {
		switch ( $e->error_code() ) {
			case 'provider_not_configured':
				return __( 'No Gemini API key is set.', 'boltchat-ai' );
			case 'provider_auth_failed':
				return __( 'Google rejected the API key. Check it in Google AI Studio and enter it again.', 'boltchat-ai' );
			case 'provider_bad_model':
				return __( 'This model is not available to your key. Pick another model from the list.', 'boltchat-ai' );
			case 'provider_rate_limited':
				return __( 'Google is rate limiting this key (HTTP 429). Wait a minute or check your quota.', 'boltchat-ai' );
			case 'provider_timeout':
				return __( 'Google did not answer in time.', 'boltchat-ai' );
			case 'provider_unavailable':
				return __( 'Google Gemini is unavailable right now.', 'boltchat-ai' );
			case 'provider_blocked':
				return __( 'Google blocked the request for safety reasons.', 'boltchat-ai' );
			default:
				return __( 'Google returned an unexpected response.', 'boltchat-ai' ) . ( '' !== $e->getMessage() ? ' ' . $e->getMessage() : '' );
		}
	}

	/**
	 * Allow only model-id characters.
	 *
	 * @param string $model Model id.
	 */
	public static function sanitize_model( string $model ): string {
		$model = preg_replace( '#^models/#', '', trim( $model ) );
		return is_string( $model ) && preg_match( '/^[a-z0-9][a-z0-9.\-_]{1,99}$/i', $model ) ? $model : '';
	}

	/**
	 * Fail fast when no key.
	 *
	 * @param ProviderConfig $config Config.
	 * @throws ProviderException When the key is empty.
	 */
	private function require_key( ProviderConfig $config ): void {
		if ( '' === $config->api_key ) {
			throw new ProviderException( 'provider_not_configured', 'No API key configured.' );
		}
	}
}
