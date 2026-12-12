<?php
/**
 * Admin screen shell. Variables: $slug, $title, $screen.
 *
 * @package StackBolt\BoltChat
 */

defined( 'ABSPATH' ) || exit;

$boltchat_nav = \StackBolt\BoltChat\Admin\Menu::screens();
?>
<div class="wrap boltchat-wrap" data-screen="<?php echo esc_attr( $screen ); ?>">
	<header class="bc-top">
		<div class="bc-brand">
			<span class="bc-logo" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg></span>
			<span class="bc-brand-name">BoltChat AI</span>
			<span class="bc-version">v<?php echo esc_html( BOLTCHAT_VERSION ); ?></span>
		</div>
		<nav class="bc-tabs" aria-label="<?php esc_attr_e( 'BoltChat sections', 'boltchat-ai' ); ?>">
			<?php
			foreach ( $boltchat_nav as $boltchat_slug => $boltchat_item ) {
				if ( 'boltchat-setup' === $boltchat_slug || ! current_user_can( $boltchat_item[1] ) ) {
					continue;
				}
				printf(
					'<a href="%s" class="%s"%s>%s</a>',
					esc_url( admin_url( 'admin.php?page=' . $boltchat_slug ) ),
					$boltchat_slug === $slug ? 'is-active' : '',
					$boltchat_slug === $slug ? ' aria-current="page"' : '',
					esc_html( $boltchat_item[0] )
				);
			}
			?>
		</nav>
	</header>
	<h1 class="bc-title"><?php echo esc_html( $title ); ?></h1>
	<hr class="wp-header-end">
	<div id="boltchat-app" class="bc-app" aria-live="polite">
		<p class="bc-loading"><?php esc_html_e( 'Loading…', 'boltchat-ai' ); ?></p>
	</div>
	<noscript><div class="notice notice-error"><p><?php esc_html_e( 'BoltChat AI screens need JavaScript.', 'boltchat-ai' ); ?></p></div></noscript>
</div>
