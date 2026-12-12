<?php
/**
 * Admin menu and screens.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Admin;

use StackBolt\BoltChat\Frontend\WidgetConfig;
use StackBolt\BoltChat\Integrations\WordPress\PostSourceProvider;
use StackBolt\BoltChat\Knowledge\Extractors\FileExtractor;
use StackBolt\BoltChat\Security\Capabilities;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * One top-level "BoltChat AI" menu with eight screens plus the setup wizard.
 * Screens are a PHP shell enhanced by assets/admin/admin.js calling the admin REST routes.
 */
final class Menu {

	/**
	 * Screen slug => [title, capability].
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function screens(): array {
		return array(
			'boltchat'               => array( __( 'Dashboard', 'boltchat-ai' ), Capabilities::VIEW ),
			'boltchat-conversations' => array( __( 'Conversations', 'boltchat-ai' ), Capabilities::VIEW ),
			'boltchat-knowledge'     => array( __( 'Knowledge Base', 'boltchat-ai' ), Capabilities::MANAGE ),
			'boltchat-providers'     => array( __( 'AI Providers', 'boltchat-ai' ), Capabilities::MANAGE ),
			'boltchat-appearance'    => array( __( 'Chat Appearance', 'boltchat-ai' ), Capabilities::MANAGE ),
			'boltchat-analytics'     => array( __( 'Analytics', 'boltchat-ai' ), Capabilities::VIEW ),
			'boltchat-settings'      => array( __( 'Settings', 'boltchat-ai' ), Capabilities::MANAGE ),
			'boltchat-help'          => array( __( 'Help & Documentation', 'boltchat-ai' ), Capabilities::MANAGE ),
			'boltchat-setup'         => array( __( 'Setup Wizard', 'boltchat-ai' ), Capabilities::MANAGE ),
		);
	}

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_init', array( self::class, 'activation_redirect' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
	}

	/**
	 * Build the menu.
	 */
	public static function menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#a7aaad" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		add_menu_page( 'BoltChat AI', 'BoltChat AI', Capabilities::VIEW, 'boltchat', array( self::class, 'render' ), $icon, 58 );
		$complete = (bool) Options::get( 'boltchat_state' )['setup_complete'];
		foreach ( self::screens() as $slug => $screen ) {
			if ( 'boltchat-setup' === $slug && $complete ) {
				// Still reachable by URL; hidden from the menu once done.
				add_submenu_page( 'options.php', $screen[0], $screen[0], $screen[1], $slug, array( self::class, 'render' ) );
				continue;
			}
			add_submenu_page( 'boltchat', $screen[0] . ' ‹ BoltChat AI', $screen[0], $screen[1], $slug, array( self::class, 'render' ) );
		}
	}

	/**
	 * Current BoltChat screen slug, or ''.
	 */
	public static function current(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( self::screens()[ $page ] ) ? $page : '';
	}

	/**
	 * Render a screen shell.
	 */
	public static function render(): void {
		$slug = self::current();
		if ( '' === $slug || ! current_user_can( self::screens()[ $slug ][1] ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'boltchat-ai' ) );
		}
		$title  = self::screens()[ $slug ][0];
		$screen = 'boltchat' === $slug ? 'dashboard' : substr( $slug, 9 );
		include BOLTCHAT_DIR . 'templates/admin/screen.php';
	}

	/**
	 * Enqueue admin assets on BoltChat screens only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( string $hook ): void {
		unset( $hook );
		$slug = self::current();
		if ( '' === $slug ) {
			return;
		}
		wp_enqueue_style( 'boltchat-admin', BOLTCHAT_URL . 'assets/admin/admin.css', array(), BOLTCHAT_VERSION );
		wp_enqueue_script( 'boltchat-admin', BOLTCHAT_URL . 'assets/admin/admin.js', array( 'wp-api-fetch', 'wp-i18n' ), BOLTCHAT_VERSION, true );
		if ( 'boltchat-appearance' === $slug ) {
			wp_enqueue_media();
		}
		$settings = Options::get( 'boltchat_settings' );
		$boot     = array(
			'screen'     => 'boltchat' === $slug ? 'dashboard' : substr( $slug, 9 ),
			'adminUrl'   => admin_url( 'admin.php' ),
			'homeUrl'    => home_url( '/' ),
			'siteName'   => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'canManage'  => current_user_can( Capabilities::MANAGE ),
			'postTypes'  => PostSourceProvider::available_post_types(),
			'pdf'        => FileExtractor::pdf_supported(),
			'privacyUrl' => admin_url( 'options-privacy.php?tab=policyguide' ),
			'widgetUrl'  => BOLTCHAT_URL . 'assets/widget/',
			'version'    => BOLTCHAT_VERSION,
			'enabled'    => (bool) $settings['enabled'],
			'config'     => current_user_can( Capabilities::MANAGE ) ? WidgetConfig::get() : array(),
			'cronUrl'    => site_url( 'wp-cron.php?doing_wp_cron' ),
		);
		wp_add_inline_script( 'boltchat-admin', 'window.BoltChatAdmin=' . wp_json_encode( $boot ) . ';', 'before' );
		wp_set_script_translations( 'boltchat-admin', 'boltchat-ai', BOLTCHAT_DIR . 'languages' );
	}

	/**
	 * Send the admin to the wizard after first activation.
	 */
	public static function activation_redirect(): void {
		if ( ! get_transient( 'boltchat_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'boltchat_activation_redirect' );
		if ( wp_doing_ajax() || isset( $_GET['activate-multi'] ) || ! current_user_can( Capabilities::MANAGE ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=boltchat-setup' ) );
		exit;
	}

	/**
	 * Notices on BoltChat screens.
	 */
	public static function notices(): void {
		if ( '' === self::current() || ! current_user_can( Capabilities::MANAGE ) ) {
			return;
		}
		$settings = Options::get( 'boltchat_settings' );
		if ( $settings['enabled'] && 'everyone' !== $settings['visibility'] ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'BoltChat is in preview mode: only administrators see the chat on the site. Switch it to everyone in Chat Appearance when you are ready.', 'boltchat-ai' ) . '</p></div>';
		}
	}
}
