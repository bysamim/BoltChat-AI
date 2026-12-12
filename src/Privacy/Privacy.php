<?php
/**
 * WordPress privacy tools integration.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Privacy;

use StackBolt\BoltChat\Chat\ConversationService;
use StackBolt\BoltChat\Database\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Personal data exporter, eraser and suggested privacy-policy text.
 */
final class Privacy {

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( array $exporters ): array {
		$exporters['boltchat-ai'] = array(
			'exporter_friendly_name' => __( 'BoltChat AI conversations', 'boltchat-ai' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( array $erasers ): array {
		$erasers['boltchat-ai'] = array(
			'eraser_friendly_name' => __( 'BoltChat AI conversations', 'boltchat-ai' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Conversation ids for a user email.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (1-based).
	 * @return int[]
	 */
	private static function conversation_ids( string $email, int $page, int $per = 20 ): array {
		global $wpdb;
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array();
		}
		$c = Schema::table( 'conversations' );
		$s = Schema::table( 'sessions' );
		return array_map(
			'intval',
			$wpdb->get_col( $wpdb->prepare( "SELECT c.id FROM `{$c}` c LEFT JOIN `{$s}` s ON s.id = c.session_id WHERE c.user_id = %d OR s.user_id = %d ORDER BY c.id ASC LIMIT %d OFFSET %d", $user->ID, $user->ID, $per, ( $page - 1 ) * $per ) )
		);
	}

	/**
	 * Exporter callback.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array{data: array<int, mixed>, done: bool}
	 */
	public static function export( string $email, int $page = 1 ): array {
		$ids  = self::conversation_ids( $email, $page );
		$svc  = new ConversationService();
		$data = array();
		foreach ( $ids as $id ) {
			$conv = $svc->find( $id );
			if ( ! $conv ) {
				continue;
			}
			$transcript = array();
			foreach ( $svc->all_messages( $id ) as $m ) {
				if ( 'system_note' === $m['role'] ) {
					continue;
				}
				$transcript[] = '[' . $m['created_at'] . ' UTC] ' . ( 'user' === $m['role'] ? 'You' : 'Assistant' ) . ': ' . $m['content'];
			}
			$data[] = array(
				'group_id'    => 'boltchat-conversations',
				'group_label' => __( 'Chat conversations', 'boltchat-ai' ),
				'item_id'     => 'boltchat-conversation-' . $id,
				'data'        => array(
					array(
						'name'  => __( 'Started', 'boltchat-ai' ),
						'value' => (string) $conv['created_at'] . ' UTC',
					),
					array(
						'name'  => __( 'Page', 'boltchat-ai' ),
						'value' => (string) $conv['page_url'],
					),
					array(
						'name'  => __( 'Transcript', 'boltchat-ai' ),
						'value' => implode( "\n", $transcript ),
					),
				),
			);
		}
		return array(
			'data' => $data,
			'done' => count( $ids ) < 20,
		);
	}

	/**
	 * Eraser callback.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (always restarts at 1 because rows are deleted).
	 * @return array{items_removed: int, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( string $email, int $page = 1 ): array {
		unset( $page );
		$ids     = self::conversation_ids( $email, 1, 100 );
		$removed = ( new ConversationService() )->delete( $ids );
		if ( count( $ids ) < 100 ) {
			global $wpdb;
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				$wpdb->update( Schema::table( 'sessions' ), array( 'user_id' => null, 'status' => 'expired' ), array( 'user_id' => $user->ID ) );
			}
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < 100,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for the chat assistant. Edit it to match your settings.', 'boltchat-ai' ) . '</p>';
		$text .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'boltchat-ai' ) . ' </strong>';
		$text .= esc_html__( 'Our website has a chat assistant. When you use it, we store your messages, the assistant\'s replies, the page you were on, the time, any feedback you give and, if you are logged in, your user account. A random token in your browser\'s local storage links your chats to you; we store only a scrambled (hashed) version of it, and optionally a scrambled, daily-changing version of your IP address to prevent abuse.', 'boltchat-ai' ) . ' ';
		$text .= esc_html__( 'To answer, your message, the recent messages of the same conversation and relevant excerpts from this website are sent to Google (Gemini API), which processes them under Google\'s Gemini API terms. We do not send your IP address, email address or account details to Google.', 'boltchat-ai' ) . ' ';
		$text .= esc_html__( 'Chats are deleted automatically after the retention period set by the site owner. You can delete your current chat at any time with "Delete my chat" in the chat window. Logged-in users can request an export or erasure of their chats through our privacy request process.', 'boltchat-ai' ) . '</p>';
		wp_add_privacy_policy_content( 'BoltChat AI', wp_kses_post( $text ) );
	}
}
