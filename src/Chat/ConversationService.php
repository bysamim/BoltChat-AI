<?php
/**
 * Conversations and messages.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Chat;

use StackBolt\BoltChat\Database\Schema;
use StackBolt\BoltChat\Security\Ulid;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * All SQL for conversations, messages and feedback.
 */
final class ConversationService {

	/**
	 * Create a conversation.
	 *
	 * @param int      $session_id Session.
	 * @param int|null $user_id    User.
	 * @param string   $title      Title (first message).
	 * @param string   $page_url   Page URL.
	 * @param string   $locale     Locale.
	 * @return array<string, mixed>
	 */
	public function create( int $session_id, ?int $user_id, string $title, string $page_url, string $locale ): array {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$row = array(
			'public_id'  => Ulid::generate(),
			'session_id' => $session_id,
			'user_id'    => $user_id ?: null,
			'title'      => self::title( $title ),
			'status'     => 'open',
			'page_url'   => '' !== $page_url ? mb_substr( $page_url, 0, 2048 ) : null,
			'locale'     => '' !== $locale ? mb_substr( $locale, 0, 20 ) : null,
			'created_at' => $now,
			'updated_at' => $now,
		);
		$wpdb->insert( Schema::table( 'conversations' ), $row );
		$row['id'] = (int) $wpdb->insert_id;
		return $row;
	}

	/**
	 * Title from first message (60 chars).
	 *
	 * @param string $text Text.
	 */
	public static function title( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return mb_strlen( $text ) > 60 ? rtrim( mb_substr( $text, 0, 59 ) ) . '…' : $text;
	}

	/**
	 * Find a conversation owned by a session.
	 *
	 * @param string $public_id  ULID.
	 * @param int    $session_id Session.
	 * @return array<string, mixed>|null
	 */
	public function find_owned( string $public_id, int $session_id ): ?array {
		global $wpdb;
		if ( ! Ulid::is_valid( $public_id ) ) {
			return null;
		}
		$t   = Schema::table( 'conversations' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE public_id = %s AND session_id = %d", $public_id, $session_id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Find by id.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$t   = Schema::table( 'conversations' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", $id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Store a message.
	 *
	 * @param int                  $conversation_id Conversation.
	 * @param string               $role            user|assistant|system_note.
	 * @param string               $content         Content.
	 * @param array<string, mixed> $extra           client_message_id, citations, answered, error_code.
	 */
	public function add_message( int $conversation_id, string $role, string $content, array $extra = array() ): int {
		global $wpdb;
		$row = array(
			'conversation_id'   => $conversation_id,
			'role'              => $role,
			'content'           => $content,
			'client_message_id' => $extra['client_message_id'] ?? null,
			'citations'         => isset( $extra['citations'] ) ? wp_json_encode( $extra['citations'] ) : null,
			'answered'          => isset( $extra['answered'] ) ? (int) (bool) $extra['answered'] : null,
			'error_code'        => $extra['error_code'] ?? null,
			'created_at'        => gmdate( 'Y-m-d H:i:s' ),
		);
		$wpdb->insert( Schema::table( 'messages' ), $row );
		$id = (int) $wpdb->insert_id;
		if ( $id ) {
			$c          = Schema::table( 'conversations' );
			$unanswered = ( 'assistant' === $role && isset( $extra['answered'] ) && ! $extra['answered'] ) ? 1 : 0;
			$wpdb->query( $wpdb->prepare( "UPDATE `{$c}` SET message_count = message_count + 1, unanswered_count = unanswered_count + %d, updated_at = %s WHERE id = %d", $unanswered, gmdate( 'Y-m-d H:i:s' ), $conversation_id ) );
		}
		return $id;
	}

	/**
	 * Find a user message by client id, plus the assistant reply that followed it.
	 *
	 * @param int    $conversation_id Conversation.
	 * @param string $client_id       Client message id.
	 * @return array{user: array<string, mixed>, reply: array<string, mixed>|null}|null
	 */
	public function find_by_client_id( int $conversation_id, string $client_id ): ?array {
		global $wpdb;
		$t    = Schema::table( 'messages' );
		$user = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE conversation_id = %d AND client_message_id = %s", $conversation_id, $client_id ), ARRAY_A );
		if ( ! $user ) {
			return null;
		}
		$reply = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE conversation_id = %d AND id > %d ORDER BY id ASC LIMIT 1", $conversation_id, (int) $user['id'] ), ARRAY_A );
		return array(
			'user'  => $user,
			'reply' => ( $reply && 'assistant' === $reply['role'] ) ? $reply : null,
		);
	}

	/**
	 * Last N user/assistant turns before a message id (oldest first).
	 *
	 * @param int $conversation_id Conversation.
	 * @param int $turns           Turns.
	 * @param int $before_id       Exclude this and later.
	 * @return array<int, array{role: string, text: string}>
	 */
	public function history( int $conversation_id, int $turns, int $before_id ): array {
		global $wpdb;
		if ( $turns <= 0 ) {
			return array();
		}
		$t    = Schema::table( 'messages' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT role, content FROM `{$t}` WHERE conversation_id = %d AND id < %d AND role IN ('user','assistant') AND error_code IS NULL ORDER BY id DESC LIMIT %d", $conversation_id, $before_id, $turns ), ARRAY_A );
		$out  = array();
		foreach ( array_reverse( $rows ?: array() ) as $row ) {
			$out[] = array(
				'role' => (string) $row['role'],
				'text' => mb_substr( (string) $row['content'], 0, 1000 ),
			);
		}
		return $out;
	}

	/**
	 * Previous user message text before a message id.
	 *
	 * @param int $conversation_id Conversation.
	 * @param int $before_id       Before.
	 */
	public function previous_user_text( int $conversation_id, int $before_id ): string {
		global $wpdb;
		$t = Schema::table( 'messages' );
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT content FROM `{$t}` WHERE conversation_id = %d AND id < %d AND role = 'user' ORDER BY id DESC LIMIT 1", $conversation_id, $before_id ) );
	}

	/**
	 * Messages page for the widget (newest page first, returned oldest first).
	 *
	 * @param int $conversation_id Conversation.
	 * @param int $before_id       Only older than this (0 = latest).
	 * @param int $limit           Limit.
	 * @return array{messages: array<int, array<string, mixed>>, has_more: bool}
	 */
	public function page( int $conversation_id, int $before_id, int $limit ): array {
		global $wpdb;
		$t     = Schema::table( 'messages' );
		$limit = max( 1, min( 100, $limit ) );
		if ( $before_id > 0 ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE conversation_id = %d AND id < %d AND role IN ('user','assistant') ORDER BY id DESC LIMIT %d", $conversation_id, $before_id, $limit + 1 ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE conversation_id = %d AND role IN ('user','assistant') ORDER BY id DESC LIMIT %d", $conversation_id, $limit + 1 ), ARRAY_A );
		}
		$rows     = $rows ?: array();
		$has_more = count( $rows ) > $limit;
		$rows     = array_slice( $rows, 0, $limit );
		return array(
			'messages' => array_reverse( $rows ),
			'has_more' => $has_more,
		);
	}

	/**
	 * All messages (admin transcript).
	 *
	 * @param int $conversation_id Conversation.
	 * @return array<int, array<string, mixed>>
	 */
	public function all_messages( int $conversation_id ): array {
		global $wpdb;
		$t = Schema::table( 'messages' );
		$f = Schema::table( 'feedback' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT m.*, fb.rating, fb.comment AS feedback_comment FROM `{$t}` m LEFT JOIN `{$f}` fb ON fb.message_id = m.id WHERE m.conversation_id = %d ORDER BY m.id ASC", $conversation_id ), ARRAY_A ) ?: array();
	}

	/**
	 * Public shape of a message for the widget.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	public static function to_public( array $row ): array {
		$out = array(
			'id'         => 'm_' . (int) $row['id'],
			'role'       => (string) $row['role'],
			'content'    => (string) $row['content'],
			'created_at' => gmdate( 'c', (int) strtotime( $row['created_at'] . ' UTC' ) ),
		);
		if ( 'assistant' === $row['role'] ) {
			$citations      = json_decode( (string) ( $row['citations'] ?? '' ), true );
			$out['answered'] = null === $row['answered'] ? null : (bool) $row['answered'];
			$out['sources']  = array();
			foreach ( is_array( $citations ) ? $citations : array() as $c ) {
				$out['sources'][] = array(
					'title' => (string) ( $c['title'] ?? '' ),
					'url'   => isset( $c['url'] ) ? (string) $c['url'] : null,
				);
			}
		}
		return $out;
	}

	/**
	 * Find a message with its conversation's session (feedback ownership).
	 *
	 * @param int $message_id Message.
	 * @return array<string, mixed>|null
	 */
	public function find_message_with_session( int $message_id ): ?array {
		global $wpdb;
		$m   = Schema::table( 'messages' );
		$c   = Schema::table( 'conversations' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT m.id, m.role, m.conversation_id, c.session_id FROM `{$m}` m INNER JOIN `{$c}` c ON c.id = m.conversation_id WHERE m.id = %d", $message_id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Save or replace feedback.
	 *
	 * @param int    $message_id      Message.
	 * @param int    $conversation_id Conversation.
	 * @param int    $rating          1 or -1.
	 * @param string $comment         Comment.
	 */
	public function save_feedback( int $message_id, int $conversation_id, int $rating, string $comment ): void {
		global $wpdb;
		$t = Schema::table( 'feedback' );
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO `{$t}` (message_id, conversation_id, rating, comment, created_at) VALUES (%d, %d, %d, %s, %s) ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), created_at = VALUES(created_at)",
				$message_id,
				$conversation_id,
				$rating,
				mb_substr( $comment, 0, 500 ),
				gmdate( 'Y-m-d H:i:s' )
			)
		);
	}

	/**
	 * Set status.
	 *
	 * @param int    $id     Conversation.
	 * @param string $status Status.
	 */
	public function set_status( int $id, string $status ): void {
		global $wpdb;
		$wpdb->update( Schema::table( 'conversations' ), array( 'status' => $status ), array( 'id' => $id ) );
	}

	/**
	 * Delete conversations and their messages and feedback.
	 *
	 * @param int[] $ids Conversation ids.
	 */
	public function delete( array $ids ): int {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		foreach ( array( 'feedback', 'messages' ) as $short ) {
			$t = Schema::table( $short );
			$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE conversation_id IN ({$in})", $ids ) );
		}
		$u = Schema::table( 'usage' );
		$wpdb->query( $wpdb->prepare( "UPDATE `{$u}` SET conversation_id = NULL, message_id = NULL WHERE conversation_id IN ({$in})", $ids ) );
		$c = Schema::table( 'conversations' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$c}` WHERE id IN ({$in})", $ids ) );
	}

	/**
	 * Recent user message in this conversation with the same text (duplicate detection).
	 *
	 * @param int    $conversation_id Conversation.
	 * @param string $text            Text.
	 * @param int    $seconds         Window.
	 */
	public function is_duplicate( int $conversation_id, string $text, int $seconds = 30 ): bool {
		global $wpdb;
		$t = Schema::table( 'messages' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE conversation_id = %d AND role = 'user' AND content = %s AND created_at > %s LIMIT 1", $conversation_id, $text, gmdate( 'Y-m-d H:i:s', time() - $seconds ) ) );
	}
}
