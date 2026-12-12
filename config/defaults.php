<?php
/**
 * Default values for every BoltChat option. Keys are option names.
 *
 * Secrets are never stored here. The API key lives in wp-config.php
 * (BOLTCHAT_GEMINI_API_KEY) or, encrypted, in the boltchat_secrets option (Phase 2).
 *
 * @package StackBolt\BoltChat
 */

defined( 'ABSPATH' ) || exit;

return array(
	// Autoloaded: read on every front-end page, so keep it small.
	'boltchat_settings'           => array(
		'enabled'    => false,          // Widget stays off until the admin switches it on.
		'visibility' => 'admins',       // admins|everyone. "admins" = preview mode for manage_boltchat users only.
		'display'    => array(
			'mode'             => 'all', // all|include|exclude.
			'paths'            => array(),
			'hide_logged_in'   => false,
		),
		'appearance' => array(
			'name'            => 'Bolt',
			'welcome'         => 'Hi! Ask me anything about this site.',
			'intro'           => 'Answers come from this website\'s own content.',
			'avatar_id'       => 0,
			'primary'         => '#6D28D9',
			'accent'          => '#B5EB00',
			'ink'             => '#0B0B14',
			'position'        => 'right',
			'size'            => 'medium',
			'radius'          => 20,
			'launcher_icon'   => 'sparkle',
			'header'          => 'solid',
			'suggested'       => array(),
			'powered_by'      => true,
		),
	),
	'boltchat_ai_settings'        => array(
		'provider'          => 'gemini',
		'model'             => 'gemini-3.5-flash-lite',
		'temperature'       => 1.0,  // Google recommends the default 1.0 for Gemini 3 models.
		'max_output_tokens' => 2048, // Includes thinking tokens on Gemini 3 models.
		'thinking_level'    => 'low', // minimal|low|medium|high|'' (model default).
		'timeout'           => 30,
		'history_turns'     => 6,
		'instructions'      => '',
		'contact_fallback'  => '',
	),
	'boltchat_secrets'            => array(),
	'boltchat_knowledge_settings' => array(
		'chunk_tokens'    => 600,
		'chunk_overlap'   => 80,
		'extra_hosts'     => array(),
		'exclusions'      => array(), // Added to config/exclusions.php defaults.
		'post_types'      => array( 'page', 'post' ),
		'max_urls'        => 500,
		'schedule'        => 'daily',   // off|daily|weekly.
		'selectors'       => array(),   // Extra ".class" / "#id" / "tag" selectors to strip.
		'synonyms'        => array(),   // "refund: money back, return" lines.
		'respect_robots'  => true,
	),
	'boltchat_limits'             => array(
		'session_messages_10min' => 20,
		'session_messages_day'   => 100,
		'global_messages_minute' => 30,
		'daily_token_budget'     => 2000000,
		'max_message_length'     => 1000,
		'sessions_per_hour_ip'   => 10,
		'trusted_proxy_header'   => '',
	),
	'boltchat_pricing'            => array(), // Seeded from config/pricing.php on install.
	'boltchat_advanced_settings'  => array(
		'log_level'                => 'warning', // debug|info|warning|error.
		'retention_days'           => 90,
		'hash_ip'                  => true,
		'delete_data_on_uninstall' => false,
	),
	'boltchat_widget_cache'       => array(),
	'boltchat_state'              => array(
		'installed_version'  => '',
		'installed_at'       => '',
		'fulltext_available' => null,
		'setup_complete'     => false,
		'first_crawl_queued' => false,
		'recrawl_needed'     => false,
	),
);
