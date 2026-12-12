<?php
/**
 * Enqueues the launcher script when the widget should show.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Frontend;

use StackBolt\BoltChat\Security\Capabilities;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Reads only the autoloaded boltchat_settings option on front-end pages.
 */
final class WidgetLoader {

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Whether the widget should load on this request.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $path     Request path.
	 * @param bool                 $is_admin_user User can manage BoltChat.
	 * @param bool                 $logged_in Logged in.
	 */
	public static function should_load( array $settings, string $path, bool $is_admin_user, bool $logged_in ): bool {
		if ( empty( $settings['enabled'] ) ) {
			return false;
		}
		if ( 'everyone' !== ( $settings['visibility'] ?? 'admins' ) && ! $is_admin_user ) {
			return false;
		}
		$display = (array) ( $settings['display'] ?? array() );
		if ( ! empty( $display['hide_logged_in'] ) && $logged_in && ! $is_admin_user ) {
			return false;
		}
		$mode  = (string) ( $display['mode'] ?? 'all' );
		$paths = (array) ( $display['paths'] ?? array() );
		if ( 'all' === $mode || ! $paths ) {
			return 'include' !== $mode;
		}
		$match = false;
		foreach ( $paths as $pattern ) {
			$pattern = '/' . ltrim( trim( (string) $pattern ), '/' );
			$regex   = '#^' . str_replace( '\*', '.*', preg_quote( rtrim( $pattern, '/' ), '#' ) ) . '/?$#i';
			if ( preg_match( $regex, rtrim( $path, '/' ) . '/' ) || preg_match( $regex, $path ) ) {
				$match = true;
				break;
			}
		}
		return 'include' === $mode ? $match : ! $match;
	}

	/**
	 * Enqueue.
	 */
	public static function enqueue(): void {
		if ( is_admin() || wp_is_json_request() || is_feed() || is_embed() ) {
			return;
		}
		$settings = Options::get( 'boltchat_settings' );
		$path     = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/', PHP_URL_PATH );
		if ( ! self::should_load( $settings, '' !== $path ? $path : '/', current_user_can( Capabilities::MANAGE ), is_user_logged_in() ) ) {
			return;
		}
		$look   = $settings['appearance'];
		$suffix = file_exists( BOLTCHAT_DIR . 'assets/dist/launcher.min.js' ) ? '.min' : '';
		$base   = file_exists( BOLTCHAT_DIR . 'assets/dist/launcher.min.js' ) ? 'assets/dist/' : 'assets/widget/';

		wp_register_script(
			'boltchat-launcher',
			BOLTCHAT_URL . $base . 'launcher' . $suffix . '.js',
			array(),
			BOLTCHAT_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		$boot = array(
			'rest'     => esc_url_raw( rest_url( 'boltchat/v1/' ) ),
			'v'        => WidgetConfig::version(),
			'chatJs'   => BOLTCHAT_URL . $base . 'chat' . $suffix . '.js?ver=' . BOLTCHAT_VERSION,
			'chatCss'  => BOLTCHAT_URL . $base . 'chat' . $suffix . '.css?ver=' . BOLTCHAT_VERSION,
			'name'     => (string) $look['name'],
			'primary'  => (string) $look['primary'],
			'accent'   => (string) $look['accent'],
			'ink'      => (string) $look['ink'],
			'position' => (string) $look['position'],
			'icon'     => (string) $look['launcher_icon'],
			'label'    => __( 'Open chat', 'boltchat-ai' ),
			/* translators: %s: assistant name, e.g. Bolt. */
			'cta'      => sprintf( __( 'Ask %s', 'boltchat-ai' ), (string) $look['name'] ),
			'preview'  => 'everyone' !== $settings['visibility'],
		);
		if ( is_user_logged_in() ) {
			$boot['nonce'] = wp_create_nonce( 'wp_rest' );
		}
		wp_add_inline_script( 'boltchat-launcher', 'window.BoltChatBoot=' . wp_json_encode( $boot ) . ';', 'before' );
		wp_enqueue_script( 'boltchat-launcher' );
	}
}
