<?php
/**
 * Facade the rest of the plugin uses to talk to the active provider.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\AI;

use StackBolt\BoltChat\AI\DTO\ChatRequest;
use StackBolt\BoltChat\AI\DTO\ChatResponse;
use StackBolt\BoltChat\AI\DTO\ProviderConfig;
use StackBolt\BoltChat\Core\Logger;
use StackBolt\BoltChat\Database\Schema;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the active provider and key, calls it, and records usage.
 */
final class AIService {

	/**
	 * Constructor.
	 *
	 * @param ProviderRegistry $registry Registry.
	 * @param KeyStore         $keys     Key store.
	 * @param Logger           $logger   Logger.
	 */
	public function __construct(
		private ProviderRegistry $registry,
		private KeyStore $keys,
		private Logger $logger
	) {}

	/**
	 * Active provider.
	 *
	 * @throws ProviderException When the configured provider is missing.
	 */
	public function provider(): AIProviderInterface {
		$id       = (string) ( Options::get( 'boltchat_ai_settings' )['provider'] ?? 'gemini' );
		$provider = $this->registry->get( $id ) ?? $this->registry->get( 'gemini' );
		if ( null === $provider ) {
			throw new ProviderException( 'provider_not_configured', 'No provider registered.' );
		}
		return $provider;
	}

	/**
	 * Registry.
	 */
	public function registry(): ProviderRegistry {
		return $this->registry;
	}

	/**
	 * Key store.
	 */
	public function keys(): KeyStore {
		return $this->keys;
	}

	/**
	 * Build the config for the active provider.
	 *
	 * @param string|null $model Model override.
	 */
	public function config( ?string $model = null ): ProviderConfig {
		$ai = Options::get( 'boltchat_ai_settings' );
		return new ProviderConfig(
			$this->keys->get( $this->provider() ),
			$model ?? (string) $ai['model'],
			(float) $ai['temperature'],
			(int) $ai['max_output_tokens'],
			(int) $ai['timeout'],
			(string) ( $ai['thinking_level'] ?? '' )
		);
	}

	/**
	 * Whether a key is available.
	 */
	public function is_configured(): bool {
		try {
			return '' !== $this->keys->get( $this->provider() );
		} catch ( ProviderException $e ) {
			return false;
		}
	}

	/**
	 * Generate and record usage.
	 *
	 * @param ChatRequest          $request Request.
	 * @param string               $context chat|test|admin_preview.
	 * @param array<string, mixed> $ids     conversation_id, message_id.
	 * @throws ProviderException On failure (usage row still recorded).
	 */
	public function generate( ChatRequest $request, string $context = 'chat', array $ids = array() ): ChatResponse {
		$provider = $this->provider();
		$config   = $this->config();
		try {
			$response = $provider->generate( $request, $config );
		} catch ( ProviderException $e ) {
			$this->record( $provider->id(), $config->model, $context, $ids, null, $e->error_code() );
			$this->logger->warning( 'provider', $e->error_code(), $e->getMessage(), array( 'model' => $config->model, 'status' => $e->http_status() ) );
			throw $e;
		}
		$usage_id = $this->record( $provider->id(), $config->model, $context, $ids, $response, null );
		if ( $usage_id ) {
			$response->request_id = '' !== $response->request_id ? $response->request_id : (string) $usage_id;
		}
		return $response;
	}

	/**
	 * Attach a message id to a usage row after the assistant message is stored.
	 *
	 * @param int $conversation_id Conversation id.
	 * @param int $message_id      Message id.
	 */
	public static function link_usage( int $conversation_id, int $message_id ): void {
		global $wpdb;
		$table = Schema::table( 'usage' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET message_id = %d WHERE conversation_id = %d AND message_id IS NULL ORDER BY id DESC LIMIT 1", $message_id, $conversation_id ) );
	}

	/**
	 * Insert a usage row.
	 *
	 * @param string               $provider Provider id.
	 * @param string               $model    Model.
	 * @param string               $context  Context.
	 * @param array<string, mixed> $ids      Ids.
	 * @param ChatResponse|null    $response Response.
	 * @param string|null          $error    Error code.
	 */
	private function record( string $provider, string $model, string $context, array $ids, ?ChatResponse $response, ?string $error ): int {
		global $wpdb;
		$usage = $response ? $response->usage : null;
		$cost  = $usage ? ( new PricingTable() )->estimate( $provider, $usage, $model ) : null;
		$row   = array(
			'message_id'      => isset( $ids['message_id'] ) ? (int) $ids['message_id'] : null,
			'conversation_id' => isset( $ids['conversation_id'] ) ? (int) $ids['conversation_id'] : null,
			'context'         => substr( $context, 0, 20 ),
			'provider'        => $provider,
			'model'           => substr( $model, 0, 100 ),
			'input_tokens'    => $usage ? $usage->input : 0,
			'output_tokens'   => $usage ? $usage->output : 0,
			'thinking_tokens' => $usage ? $usage->thinking : 0,
			'cached_tokens'   => $usage ? $usage->cached : 0,
			'cost_estimate'   => $cost,
			'latency_ms'      => $response ? $response->latency_ms : null,
			'status'          => null === $error ? 'ok' : 'error',
			'error_code'      => $error,
			'created_at'      => gmdate( 'Y-m-d H:i:s' ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert( Schema::table( 'usage' ), $row );
		return (int) $wpdb->insert_id;
	}
}
