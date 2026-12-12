<?php
/**
 * Public widget configuration (no secrets).
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Frontend;

use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and caches the JSON the widget fetches on first open.
 */
final class WidgetConfig {

	/**
	 * Cached config, rebuilt when missing.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$cache = get_option( 'boltchat_widget_cache', array() );
		if ( ! is_array( $cache ) || empty( $cache['config'] ) || ( $cache['plugin'] ?? '' ) !== BOLTCHAT_VERSION ) {
			$cache = self::rebuild();
		}
		return (array) $cache['config'];
	}

	/**
	 * Version hash for cache busting.
	 */
	public static function version(): string {
		$cache = get_option( 'boltchat_widget_cache', array() );
		if ( ! is_array( $cache ) || empty( $cache['version'] ) ) {
			$cache = self::rebuild();
		}
		return (string) $cache['version'];
	}

	/**
	 * Rebuild and store.
	 *
	 * @return array{config: array<string, mixed>, version: string, plugin: string}
	 */
	public static function rebuild(): array {
		$settings = Options::get( 'boltchat_settings' );
		$look     = $settings['appearance'];
		$limits   = Options::get( 'boltchat_limits' );
		$avatar   = $look['avatar_id'] ? wp_get_attachment_image_url( (int) $look['avatar_id'], 'thumbnail' ) : '';
		$privacy  = (string) get_privacy_policy_url();
		$hosts    = array_values( array_unique( array_merge( array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ), (array) Options::get( 'boltchat_knowledge_settings' )['extra_hosts'] ) ) );

		$config = array(
			'enabled'        => (bool) $settings['enabled'],
			'name'           => (string) $look['name'],
			'avatar_url'     => $avatar ? (string) $avatar : '',
			'welcome'        => (string) $look['welcome'],
			'intro'          => (string) $look['intro'],
			'suggested'      => array_values( (array) $look['suggested'] ),
			'theme'          => array(
				'primary'       => (string) $look['primary'],
				'accent'        => (string) $look['accent'],
				'ink'           => (string) $look['ink'],
				'position'      => (string) $look['position'],
				'size'          => (string) $look['size'],
				'radius'        => (int) $look['radius'],
				'launcher_icon' => (string) $look['launcher_icon'],
				'header'        => (string) $look['header'],
			),
			'powered_by'     => (bool) $look['powered_by'],
			'limits'         => array( 'max_message_length' => (int) $limits['max_message_length'] ),
			'allowed_hosts'  => $hosts,
			'privacy_url'    => $privacy,
			'privacy_notice' => __( 'Your messages are processed by Google Gemini to generate answers.', 'boltchat-ai' ),
			'site_host'      => $hosts[0],
			'i18n'           => self::strings(),
		);
		/**
		 * Filter the public widget configuration. Never add secrets here.
		 *
		 * @param array $config Config.
		 */
		$config = (array) apply_filters( 'boltchat_widget_config', $config );
		$cache  = array(
			'config'  => $config,
			'version' => substr( hash( 'sha256', (string) wp_json_encode( $config ) . BOLTCHAT_VERSION ), 0, 12 ),
			'plugin'  => BOLTCHAT_VERSION,
		);
		update_option( 'boltchat_widget_cache', $cache, true );
		return $cache;
	}

	/**
	 * Translatable widget strings.
	 *
	 * @return array<string, string>
	 */
	public static function strings(): array {
		return array(
			'open'          => __( 'Open chat', 'boltchat-ai' ),
			'close'         => __( 'Close chat', 'boltchat-ai' ),
			'minimise'      => __( 'Minimise chat', 'boltchat-ai' ),
			'reset'         => __( 'Start a new chat', 'boltchat-ai' ),
			'delete'        => __( 'Delete my chat', 'boltchat-ai' ),
			'online'        => __( 'Website assistant · online', 'boltchat-ai' ),
			'placeholder'   => __( 'Ask a question…', 'boltchat-ai' ),
			'followup'      => __( 'Ask a follow-up…', 'boltchat-ai' ),
			'send'          => __( 'Send message', 'boltchat-ai' ),
			'popular'       => __( 'Popular questions', 'boltchat-ai' ),
			'typing'        => __( 'is typing', 'boltchat-ai' ),
			'helpful'       => __( 'Helpful', 'boltchat-ai' ),
			'not_helpful'   => __( 'Not helpful', 'boltchat-ai' ),
			'thanks'        => __( 'Thanks for the feedback!', 'boltchat-ai' ),
			'retry'         => __( 'Try again', 'boltchat-ai' ),
			'error'         => __( 'Something went wrong. Please try again.', 'boltchat-ai' ),
			'offline'       => __( "You're offline. Check your connection and try again.", 'boltchat-ai' ),
			'expired'       => __( 'Your previous chat expired, so this is a new one.', 'boltchat-ai' ),
			'sources'       => __( 'Sources', 'boltchat-ai' ),
			'more'          => __( 'more', 'boltchat-ai' ),
			'privacy'       => __( 'Privacy', 'boltchat-ai' ),
			'powered'       => __( 'Powered by BoltChat', 'boltchat-ai' ),
			'newline'       => __( 'Shift + Enter for a new line', 'boltchat-ai' ),
			'deleted'       => __( 'Your chat was deleted.', 'boltchat-ai' ),
			'confirm_del'   => __( 'Delete this chat from the server? This cannot be undone.', 'boltchat-ai' ),
			'feedback_ask'  => __( 'What was missing? (optional)', 'boltchat-ai' ),
			'feedback_send' => __( 'Send', 'boltchat-ai' ),
			'you'           => __( 'You', 'boltchat-ai' ),
			'chars_left'    => __( 'characters left', 'boltchat-ai' ),
			'mistakes'      => __( 'AI can make mistakes', 'boltchat-ai' ),
			'intro'         => __( "I answer from this website's pages and link the pages I used.", 'boltchat-ai' ),
		);
	}
}
