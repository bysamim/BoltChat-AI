<?php
/**
 * Public widget routes.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\REST;

use StackBolt\BoltChat\Access\SpamGuard;
use StackBolt\BoltChat\Chat\ChatException;
use StackBolt\BoltChat\Chat\ChatOrchestrator;
use StackBolt\BoltChat\Chat\ConversationService;
use StackBolt\BoltChat\Chat\SessionService;
use StackBolt\BoltChat\Core\Logger;
use StackBolt\BoltChat\Frontend\WidgetConfig;
use StackBolt\BoltChat\Security\Capabilities;
use StackBolt\BoltChat\Security\TokenHasher;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Visitors authenticate with the X-BoltChat-Session header (no cookies, so no CSRF).
 */
final class PublicController {

	/**
	 * Constructor.
	 *
	 * @param SessionService      $sessions      Sessions.
	 * @param ConversationService $conversations Conversations.
	 * @param ChatOrchestrator    $chat          Orchestrator.
	 * @param Logger              $logger        Logger.
	 */
	public function __construct(
		private SessionService $sessions,
		private ConversationService $conversations,
		private ChatOrchestrator $chat,
		private Logger $logger
	) {}

	/**
	 * Register routes.
	 */
	public function register(): void {
		$ns = Routes::NAMESPACE;
		register_rest_route(
			$ns,
			'/widget-config',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'widget_config' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			$ns,
			'/sessions',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_session' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'hp' => array(
						'type'    => 'string',
						'default' => '',
					),
					't'  => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/chat',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'chat' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'conversation_id'   => array(
						'type'    => array( 'string', 'null' ),
						'default' => null,
					),
					'message'           => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 8000,
					),
					'page_url'          => array(
						'type'    => 'string',
						'default' => '',
					),
					'client_message_id' => array(
						'type'    => 'string',
						'default' => '',
						'pattern' => '^([0-9a-fA-F-]{36})?$',
					),
					'locale'            => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/conversations/(?P<id>[0-9A-Za-z]{26})',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_conversation' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'before' => array(
							'type'    => 'string',
							'default' => '',
						),
						'limit'  => array(
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => 100,
						),
					),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_conversation' ),
					'permission_callback' => '__return_true',
				),
			)
		);
		register_rest_route(
			$ns,
			'/feedback',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'feedback' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'message_id' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^m_[0-9]+$',
					),
					'rating'     => array(
						'type'     => 'integer',
						'required' => true,
						'enum'     => array( 1, -1 ),
					),
					'comment'    => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 500,
					),
				),
			)
		);
	}

	/**
	 * GET /widget-config.
	 */
	public function widget_config(): \WP_REST_Response {
		$config = WidgetConfig::get();
		// The config is public and identical for everyone; let browsers cache it.
		$response = new \WP_REST_Response( $config );
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}

	/**
	 * POST /sessions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_session( \WP_REST_Request $request ) {
		$gate = $this->gate();
		if ( $gate ) {
			return $gate;
		}
		if ( ! SpamGuard::session_ok( (string) $request['hp'], (int) $request['t'] ) ) {
			return ErrorResponder::error( 'forbidden', __( 'Sorry, something went wrong starting the chat.', 'boltchat-ai' ) );
		}
		$limits  = Options::get( 'boltchat_limits' );
		$ip      = self::client_ip( (string) $limits['trusted_proxy_header'] );
		$ip_hash = '' !== $ip ? TokenHasher::ip_hash( $ip ) : '';
		$bypass  = current_user_can( Capabilities::MANAGE );
		if ( ! $bypass && '' !== $ip_hash && (int) $limits['sessions_per_hour_ip'] > 0 && $this->sessions->created_last_hour( $ip_hash ) >= (int) $limits['sessions_per_hour_ip'] ) {
			return ErrorResponder::error( 'rate_limit_exceeded', __( 'Too many new chats from your network. Please try again later.', 'boltchat-ai' ), array( 'retry_after' => 600 ) );
		}
		$store_ip = (bool) Options::get( 'boltchat_advanced_settings' )['hash_ip'];
		$ua       = (string) $request->get_header( 'user_agent' );
		$session  = $this->sessions->create( $store_ip ? $ip_hash : '', $ua, get_current_user_id() ?: null );
		$response = new \WP_REST_Response(
			array(
				'session_token' => $session['token'],
				'expires_in'    => SessionService::TTL,
			),
			201
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * POST /chat.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function chat( \WP_REST_Request $request ) {
		$gate = $this->gate();
		if ( $gate ) {
			return $gate;
		}
		$session = $this->session( $request );
		if ( ! $session ) {
			return ErrorResponder::error( 'invalid_session', __( 'Your chat session expired.', 'boltchat-ai' ) );
		}
		try {
			$body = $this->chat->handle(
				$session,
				array(
					'conversation_id'   => (string) ( $request['conversation_id'] ?? '' ),
					'message'           => (string) $request['message'],
					'page_url'          => (string) $request['page_url'],
					'client_message_id' => strtolower( (string) $request['client_message_id'] ),
					'locale'            => (string) $request['locale'],
				),
				current_user_can( Capabilities::MANAGE )
			);
		} catch ( ChatException $e ) {
			return ErrorResponder::error( $e->error_code(), $e->getMessage(), $e->data() );
		} catch ( \Throwable $e ) {
			$this->logger->error( 'rest', 'chat_failed', $e->getMessage() );
			return ErrorResponder::internal();
		}
		$response = new \WP_REST_Response( $body );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * GET /conversations/{id}.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_conversation( \WP_REST_Request $request ) {
		$session = $this->session( $request );
		if ( ! $session ) {
			return ErrorResponder::error( 'invalid_session', __( 'Your chat session expired.', 'boltchat-ai' ) );
		}
		$conversation = $this->conversations->find_owned( (string) $request['id'], (int) $session['id'] );
		if ( ! $conversation ) {
			// Same answer whether it does not exist or belongs to someone else.
			return ErrorResponder::error( 'not_found', __( 'That conversation could not be found.', 'boltchat-ai' ) );
		}
		$before = (int) preg_replace( '/^m_/', '', (string) $request['before'] );
		$page   = $this->conversations->page( (int) $conversation['id'], $before, (int) $request['limit'] );
		$out    = array(
			'id'       => (string) $conversation['public_id'],
			'title'    => (string) $conversation['title'],
			'status'   => (string) $conversation['status'],
			'messages' => array_map( array( ConversationService::class, 'to_public' ), $page['messages'] ),
			'has_more' => $page['has_more'],
		);
		$response = new \WP_REST_Response( $out );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * DELETE /conversations/{id} ("Delete my chat").
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_conversation( \WP_REST_Request $request ) {
		$session = $this->session( $request );
		if ( ! $session ) {
			return ErrorResponder::error( 'invalid_session', __( 'Your chat session expired.', 'boltchat-ai' ) );
		}
		$conversation = $this->conversations->find_owned( (string) $request['id'], (int) $session['id'] );
		if ( ! $conversation ) {
			return ErrorResponder::error( 'not_found', __( 'That conversation could not be found.', 'boltchat-ai' ) );
		}
		$this->conversations->delete( array( (int) $conversation['id'] ) );
		$this->sessions->expire( (int) $session['id'] );
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}

	/**
	 * POST /feedback.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function feedback( \WP_REST_Request $request ) {
		$session = $this->session( $request );
		if ( ! $session ) {
			return ErrorResponder::error( 'invalid_session', __( 'Your chat session expired.', 'boltchat-ai' ) );
		}
		$id      = (int) substr( (string) $request['message_id'], 2 );
		$message = $this->conversations->find_message_with_session( $id );
		if ( ! $message || (int) $message['session_id'] !== (int) $session['id'] || 'assistant' !== $message['role'] ) {
			return ErrorResponder::error( 'not_found', __( 'That message could not be found.', 'boltchat-ai' ) );
		}
		$this->conversations->save_feedback( $id, (int) $message['conversation_id'], (int) $request['rating'], sanitize_textarea_field( (string) $request['comment'] ) );
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Refuse when the widget is off, or in admins-only mode for non-admins.
	 */
	private function gate(): ?\WP_Error {
		$settings = Options::get( 'boltchat_settings' );
		$admin    = current_user_can( Capabilities::MANAGE );
		if ( ( empty( $settings['enabled'] ) || 'everyone' !== $settings['visibility'] ) && ! $admin ) {
			return ErrorResponder::error( 'forbidden', __( 'The assistant is not available right now.', 'boltchat-ai' ) );
		}
		return null;
	}

	/**
	 * Resolve the session header.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>|null
	 */
	private function session( \WP_REST_Request $request ): ?array {
		$token = trim( (string) $request->get_header( 'x_boltchat_session' ) );
		if ( '' === $token ) {
			return null;
		}
		return $this->sessions->resolve( $token, get_current_user_id() ?: null );
	}

	/**
	 * Client IP. Proxy headers are trusted only when the admin chose one.
	 *
	 * @param string $trusted_header $_SERVER key or ''.
	 */
	public static function client_ip( string $trusted_header = '' ): string {
		$candidates = array();
		if ( '' !== $trusted_header && ! empty( $_SERVER[ $trusted_header ] ) ) {
			$raw          = sanitize_text_field( wp_unslash( (string) $_SERVER[ $trusted_header ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
			$candidates[] = trim( explode( ',', $raw )[0] );
		}
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$candidates[] = sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) );
		}
		foreach ( $candidates as $ip ) {
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
		return '';
	}
}
