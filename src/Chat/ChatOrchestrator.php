<?php
/**
 * One visitor message in, one grounded answer out.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Chat;

use StackBolt\BoltChat\Access\RateLimiter;
use StackBolt\BoltChat\Access\SpamGuard;
use StackBolt\BoltChat\AI\AIService;
use StackBolt\BoltChat\AI\ProviderException;
use StackBolt\BoltChat\Core\Logger;
use StackBolt\BoltChat\Knowledge\KnowledgeSettings;
use StackBolt\BoltChat\Knowledge\Retrieval\ContextBuilder;
use StackBolt\BoltChat\Knowledge\Retrieval\FulltextRetriever;
use StackBolt\BoltChat\Knowledge\Retrieval\RetrieverInterface;
use StackBolt\BoltChat\Knowledge\SourceRepository;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Access gate → conversation → retrieval → prompt → provider → validation → storage.
 */
final class ChatOrchestrator {

	/**
	 * Constructor.
	 *
	 * @param ConversationService $conversations Conversations.
	 * @param SessionService      $sessions      Sessions.
	 * @param AIService           $ai            AI.
	 * @param RateLimiter         $limiter       Limits.
	 * @param SourceRepository    $sources       Sources.
	 * @param Logger              $logger        Logger.
	 */
	public function __construct(
		private ConversationService $conversations,
		private SessionService $sessions,
		private AIService $ai,
		private RateLimiter $limiter,
		private SourceRepository $sources,
		private Logger $logger
	) {}

	/**
	 * Handle a visitor message.
	 *
	 * @param array<string, mixed> $session Session row.
	 * @param array<string, mixed> $input   conversation_id, message, page_url, client_message_id, locale.
	 * @param bool                 $bypass  Admin bypasses limits.
	 * @return array<string, mixed> Response body.
	 * @throws ChatException On a visitor-facing failure.
	 */
	public function handle( array $session, array $input, bool $bypass = false ): array {
		$limits  = RateLimiter::limits();
		$message = trim( (string) ( $input['message'] ?? '' ) );
		$problem = SpamGuard::message_problem( $message, (int) $limits['max_message_length'] );
		if ( 'message_too_long' === $problem ) {
			/* translators: %d: character limit. */
			throw new ChatException( 'invalid_request', sprintf( __( 'Please keep your message under %d characters.', 'boltchat-ai' ), (int) $limits['max_message_length'] ) );
		}
		if ( null !== $problem ) {
			throw new ChatException( 'invalid_request', __( "Sorry, I can't process that message.", 'boltchat-ai' ) );
		}

		$session_id = (int) $session['id'];
		$user_id    = ! empty( $session['user_id'] ) ? (int) $session['user_id'] : null;
		$public_id  = (string) ( $input['conversation_id'] ?? '' );
		$client_id  = (string) ( $input['client_message_id'] ?? '' );

		$conversation = null;
		if ( '' !== $public_id ) {
			$conversation = $this->conversations->find_owned( $public_id, $session_id );
			if ( null === $conversation ) {
				throw new ChatException( 'not_found', __( 'That conversation could not be found.', 'boltchat-ai' ) );
			}
			if ( 'flagged' === $conversation['status'] ) {
				throw new ChatException( 'forbidden', __( 'This conversation has been closed.', 'boltchat-ai' ) );
			}
		}

		// Idempotent retry: same client id returns the stored answer.
		$existing_user = null;
		if ( $conversation && '' !== $client_id ) {
			$found = $this->conversations->find_by_client_id( (int) $conversation['id'], $client_id );
			if ( $found && $found['reply'] ) {
				return $this->payload( $conversation, $found['reply'] );
			}
			if ( $found ) {
				$existing_user = $found['user'];
			}
		}

		if ( ! $bypass && null === $existing_user ) {
			$denied = $this->limiter->check_message( $session_id );
			if ( $denied ) {
				throw new ChatException( $denied['code'], $denied['message'], array( 'retry_after' => $denied['retry_after'] ) );
			}
			if ( $conversation && $this->conversations->is_duplicate( (int) $conversation['id'], $message ) ) {
				throw new ChatException( 'rate_limit_exceeded', __( 'You just sent that message. Please wait for the answer.', 'boltchat-ai' ), array( 'retry_after' => 10 ) );
			}
		}

		if ( null === $conversation ) {
			$conversation = $this->conversations->create(
				$session_id,
				$user_id,
				$message,
				esc_url_raw( (string) ( $input['page_url'] ?? '' ) ),
				sanitize_text_field( (string) ( $input['locale'] ?? '' ) )
			);
		} elseif ( 'closed' === $conversation['status'] ) {
			$this->conversations->set_status( (int) $conversation['id'], 'open' );
		}
		$conversation_id = (int) $conversation['id'];

		if ( null === $existing_user ) {
			$user_message_id = $this->conversations->add_message(
				$conversation_id,
				'user',
				$message,
				array( 'client_message_id' => '' !== $client_id ? $client_id : null )
			);
			$this->sessions->bump( $session_id );
		} else {
			$user_message_id = (int) $existing_user['id'];
		}

		$answer = $this->answer( $conversation_id, $user_message_id, $message, 'chat' );

		$assistant_id = $this->conversations->add_message(
			$conversation_id,
			'assistant',
			$answer['answer'],
			array(
				'citations' => $answer['citations'],
				'answered'  => $answer['answered'],
			)
		);
		AIService::link_usage( $conversation_id, $assistant_id );
		$this->sources->add_hits( array_column( $answer['citations'], 'source_id' ) );

		$row = array(
			'id'         => $assistant_id,
			'role'       => 'assistant',
			'content'    => $answer['answer'],
			'citations'  => wp_json_encode( $answer['citations'] ),
			'answered'   => $answer['answered'] ? 1 : 0,
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		do_action( 'boltchat_message_answered', $conversation_id, $assistant_id, $answer );
		return $this->payload( $conversation, $row );
	}

	/**
	 * Admin preview: stateless, no storage, limits bypassed, returns debug info.
	 *
	 * @param array<int, array{role: string, text: string}> $history History from the client.
	 * @param string                                        $message Message.
	 * @return array<string, mixed>
	 * @throws ChatException On failure.
	 */
	public function preview( array $history, string $message ): array {
		$message = trim( $message );
		if ( '' === $message ) {
			throw new ChatException( 'invalid_request', __( 'Type a question first.', 'boltchat-ai' ) );
		}
		$clean = array();
		foreach ( array_slice( $history, -12 ) as $turn ) {
			$role = ( $turn['role'] ?? '' ) === 'assistant' ? 'assistant' : 'user';
			$clean[] = array(
				'role' => $role,
				'text' => mb_substr( sanitize_textarea_field( (string) ( $turn['text'] ?? '' ) ), 0, 1000 ),
			);
		}
		$previous = '';
		foreach ( array_reverse( $clean ) as $turn ) {
			if ( 'user' === $turn['role'] ) {
				$previous = $turn['text'];
				break;
			}
		}
		$result = $this->generate( $clean, $message, $previous, 'admin_preview', array() );
		return array(
			'message' => array(
				'role'     => 'assistant',
				'content'  => $result['answer'],
				'answered' => $result['answered'],
				'sources'  => array_map(
					static fn( $c ) => array(
						'title' => $c['title'],
						'url'   => $c['url'],
					),
					$result['citations']
				),
			),
			'debug'   => array(
				'query'  => $result['query'],
				'chunks' => array_map(
					static fn( $c ) => array(
						'source_id' => (int) $c['source_id'],
						'title'     => (string) $c['title'],
						'heading'   => (string) $c['heading'],
						'score'     => round( (float) ( $c['rank'] ?? 0 ), 3 ),
					),
					$result['chunks']
				),
				'usage'  => $result['usage'],
			),
		);
	}

	/**
	 * Build the answer for a stored conversation.
	 *
	 * @param int    $conversation_id Conversation.
	 * @param int    $user_message_id User message id.
	 * @param string $message         Message.
	 * @param string $context         Usage context.
	 * @return array{answer: string, answered: bool, citations: array<int, array<string, mixed>>}
	 * @throws ChatException On provider failure.
	 */
	private function answer( int $conversation_id, int $user_message_id, string $message, string $context ): array {
		$ai       = Options::get( 'boltchat_ai_settings' );
		$history  = $this->conversations->history( $conversation_id, max( 0, min( 20, (int) $ai['history_turns'] ) ), $user_message_id );
		$previous = $this->conversations->previous_user_text( $conversation_id, $user_message_id );
		try {
			$result = $this->generate( $history, $message, $previous, $context, array( 'conversation_id' => $conversation_id ) );
		} catch ( ChatException $e ) {
			$this->conversations->add_message( $conversation_id, 'system_note', '', array( 'error_code' => $e->error_code() ) );
			throw $e;
		}
		return $result;
	}

	/**
	 * Retrieval + provider call + parsing.
	 *
	 * @param array<int, array{role: string, text: string}> $history  History.
	 * @param string                                        $message  Message.
	 * @param string                                        $previous Previous user message.
	 * @param string                                        $context  Usage context.
	 * @param array<string, mixed>                          $ids      Usage ids.
	 * @return array{answer: string, answered: bool, citations: array<int, array<string, mixed>>, chunks: array<int, array<string, mixed>>, query: string, usage: array<string, int>}
	 * @throws ChatException On provider failure.
	 */
	private function generate( array $history, string $message, string $previous, string $context, array $ids ): array {
		if ( ! $this->ai->is_configured() ) {
			throw new ChatException( 'provider_not_configured', __( 'The assistant is not set up yet. Please try again later.', 'boltchat-ai' ) );
		}
		$ai    = Options::get( 'boltchat_ai_settings' );
		$look  = Options::get( 'boltchat_settings' )['appearance'];
		$query = ContextBuilder::query( $message, $previous, KnowledgeSettings::synonyms() );

		$state = Options::get( 'boltchat_state' );
		/**
		 * Swap the retriever (e.g. for embeddings).
		 *
		 * @param RetrieverInterface $retriever Default retriever.
		 */
		$retriever = apply_filters( 'boltchat_retriever', new FulltextRetriever( false !== $state['fulltext_available'] ) );
		$rows      = $retriever instanceof RetrieverInterface ? $retriever->search( $query, 25 ) : array();
		$chunks    = ContextBuilder::select( $rows, $query );
		/**
		 * Filter the knowledge chunks sent to the provider.
		 *
		 * @param array  $chunks  Chunks.
		 * @param string $message Visitor message.
		 */
		$chunks = (array) apply_filters( 'boltchat_prompt_context', $chunks, $message );

		$request = PromptBuilder::build( $ai, $look, array_values( $chunks ), $history, $message );
		/**
		 * Last chance to adjust the provider request.
		 *
		 * @param \StackBolt\BoltChat\AI\DTO\ChatRequest $request Request.
		 */
		$request = apply_filters( 'boltchat_before_send_to_provider', $request );

		try {
			$response = $this->ai->generate( $request, $context, $ids );
		} catch ( ProviderException $e ) {
			$map = array(
				'provider_not_configured' => array( 'provider_not_configured', __( 'The assistant is not set up yet. Please try again later.', 'boltchat-ai' ) ),
				'provider_timeout'        => array( 'provider_timeout', __( 'The assistant took too long to answer. Please try again.', 'boltchat-ai' ) ),
				'provider_blocked'        => array( 'invalid_request', __( "Sorry, I can't help with that request.", 'boltchat-ai' ) ),
			);
			$pair = $map[ $e->error_code() ] ?? array( 'provider_unavailable', __( 'The assistant is temporarily unavailable. Please try again shortly.', 'boltchat-ai' ) );
			throw new ChatException( $pair[0], $pair[1] );
		}

		$fallback = __( "I couldn't confirm that from this website, so I won't guess.", 'boltchat-ai' );
		$contact  = trim( (string) $ai['contact_fallback'] );
		if ( '' !== $contact ) {
			$fallback .= ' ' . $contact;
		}
		$parsed = AnswerParser::parse( $response, array_values( $chunks ), $fallback );
		if ( $parsed['leak'] ) {
			$this->logger->warning( 'security', 'prompt_leak_blocked', 'A reply that echoed the system prompt was blocked.' );
		}
		/**
		 * Filter the final answer before it is stored and shown.
		 *
		 * @param array $parsed  answer, answered, citations.
		 * @param string $message Visitor message.
		 */
		$parsed = (array) apply_filters( 'boltchat_answer', $parsed, $message );

		return array(
			'answer'    => (string) $parsed['answer'],
			'answered'  => (bool) $parsed['answered'],
			'citations' => (array) $parsed['citations'],
			'chunks'    => array_values( $chunks ),
			'query'     => $query,
			'usage'     => array(
				'input'    => $response->usage->input,
				'output'   => $response->usage->output,
				'thinking' => $response->usage->thinking,
			),
		);
	}

	/**
	 * Response body for /chat.
	 *
	 * @param array<string, mixed> $conversation Conversation.
	 * @param array<string, mixed> $row          Assistant message row.
	 * @return array<string, mixed>
	 */
	private function payload( array $conversation, array $row ): array {
		return array(
			'conversation_id' => (string) $conversation['public_id'],
			'message'         => ConversationService::to_public( $row ),
		);
	}
}
