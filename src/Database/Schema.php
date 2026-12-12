<?php
/**
 * Table names and dbDelta DDL.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the plugin's nine custom tables.
 */
final class Schema {

	/**
	 * Current schema version. Bump when a migration is added.
	 */
	public const VERSION = 4;

	/**
	 * Short table names (without the WordPress prefix).
	 */
	public const TABLES = array(
		'sessions',
		'conversations',
		'messages',
		'feedback',
		'usage',
		'sources',
		'chunks',
		'jobs',
		'logs',
	);

	/**
	 * Full table name for a short name.
	 *
	 * @param string $short Short name, e.g. "messages".
	 */
	public static function table( string $short ): string {
		global $wpdb;
		return $wpdb->prefix . 'boltchat_' . $short;
	}

	/**
	 * Every full table name.
	 *
	 * @return string[]
	 */
	public static function tables(): array {
		return array_map( array( self::class, 'table' ), self::TABLES );
	}

	/**
	 * CREATE TABLE statements in dbDelta format (two spaces after PRIMARY KEY, no comments).
	 *
	 * @param string $prefix          Table prefix including "boltchat_" stem's parent prefix, e.g. "wp_".
	 * @param string $charset_collate Charset clause from $wpdb->get_charset_collate().
	 * @return array<string, string> Short name => SQL.
	 */
	public static function ddl( string $prefix, string $charset_collate ): array {
		$p = $prefix . 'boltchat_';
		$c = $charset_collate;

		return array(
			'sessions'      => "CREATE TABLE {$p}sessions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token_hash char(64) NOT NULL,
  user_id bigint(20) unsigned NULL,
  ip_hash char(64) NULL,
  user_agent_hash char(64) NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  message_count int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  last_seen_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token_hash (token_hash),
  KEY user_id (user_id),
  KEY ip_hash_created (ip_hash,created_at),
  KEY last_seen_at (last_seen_at)
) {$c};",
			'conversations' => "CREATE TABLE {$p}conversations (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  public_id char(26) NOT NULL,
  session_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NULL,
  title varchar(190) NULL,
  status varchar(20) NOT NULL DEFAULT 'open',
  message_count int(10) unsigned NOT NULL DEFAULT 0,
  unanswered_count smallint(5) unsigned NOT NULL DEFAULT 0,
  page_url varchar(2048) NULL,
  locale varchar(20) NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY public_id (public_id),
  KEY session_id (session_id),
  KEY user_id (user_id),
  KEY status_updated (status,updated_at),
  KEY updated_at (updated_at),
  KEY created_at (created_at)
) {$c};",
			'messages'      => "CREATE TABLE {$p}messages (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  conversation_id bigint(20) unsigned NOT NULL,
  role varchar(20) NOT NULL,
  content mediumtext NOT NULL,
  client_message_id char(36) NULL,
  citations text NULL,
  answered tinyint(1) NULL,
  error_code varchar(40) NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY client_msg (conversation_id,client_message_id),
  KEY conversation_created (conversation_id,created_at),
  KEY role_created (role,created_at),
  KEY answered_created (answered,created_at)
) {$c};",
			'feedback'      => "CREATE TABLE {$p}feedback (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  message_id bigint(20) unsigned NOT NULL,
  conversation_id bigint(20) unsigned NOT NULL,
  rating tinyint(4) NOT NULL,
  comment varchar(500) NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY message_id (message_id),
  KEY conversation_id (conversation_id),
  KEY rating_created (rating,created_at)
) {$c};",
			'usage'         => "CREATE TABLE {$p}usage (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  message_id bigint(20) unsigned NULL,
  conversation_id bigint(20) unsigned NULL,
  context varchar(20) NOT NULL,
  provider varchar(40) NOT NULL,
  model varchar(100) NOT NULL,
  input_tokens int(10) unsigned NOT NULL DEFAULT 0,
  output_tokens int(10) unsigned NOT NULL DEFAULT 0,
  thinking_tokens int(10) unsigned NOT NULL DEFAULT 0,
  cached_tokens int(10) unsigned NOT NULL DEFAULT 0,
  cost_estimate decimal(12,6) NULL,
  latency_ms int(10) unsigned NULL,
  status varchar(20) NOT NULL,
  error_code varchar(40) NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY conversation_id (conversation_id),
  KEY provider_model_created (provider,model,created_at)
) {$c};",
			'sources'       => "CREATE TABLE {$p}sources (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(20) NOT NULL,
  title varchar(255) NOT NULL,
  url varchar(2048) NULL,
  url_hash char(64) NULL,
  object_id bigint(20) unsigned NULL,
  body mediumtext NULL,
  file_path varchar(255) NULL,
  status varchar(20) NOT NULL DEFAULT 'pending',
  error_code varchar(40) NULL,
  error_message varchar(255) NULL,
  content_hash char(64) NULL,
  priority tinyint(4) NOT NULL DEFAULT 0,
  chunk_count int(10) unsigned NOT NULL DEFAULT 0,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  source_modified_at datetime NULL,
  last_indexed_at datetime NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY url_hash (url_hash),
  KEY type_object (type,object_id),
  KEY status (status),
  KEY last_indexed_at (last_indexed_at)
) {$c};",
			'chunks'        => "CREATE TABLE {$p}chunks (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  source_id bigint(20) unsigned NOT NULL,
  chunk_index smallint(5) unsigned NOT NULL,
  title varchar(255) NOT NULL,
  heading varchar(255) NULL,
  content text NOT NULL,
  token_estimate smallint(5) unsigned NOT NULL,
  chunk_hash char(64) NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_chunk (source_id,chunk_index),
  KEY chunk_hash (chunk_hash),
  FULLTEXT KEY ft_content (title,heading,content)
) {$c};",
			'jobs'          => "CREATE TABLE {$p}jobs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(40) NOT NULL,
  payload text NULL,
  dedupe_key char(64) NULL,
  status varchar(20) NOT NULL DEFAULT 'queued',
  attempts tinyint(3) unsigned NOT NULL DEFAULT 0,
  max_attempts tinyint(3) unsigned NOT NULL DEFAULT 3,
  progress_done int(10) unsigned NOT NULL DEFAULT 0,
  progress_total int(10) unsigned NOT NULL DEFAULT 0,
  locked_until datetime NULL,
  run_after datetime NOT NULL,
  last_error varchar(255) NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY dedupe_key (dedupe_key),
  KEY status_run_after (status,run_after),
  KEY type_status (type,status)
) {$c};",
			'logs'          => "CREATE TABLE {$p}logs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  level varchar(10) NOT NULL,
  channel varchar(30) NOT NULL,
  code varchar(40) NOT NULL,
  message varchar(500) NOT NULL,
  context text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY level_created (level,created_at),
  KEY channel_created (channel,created_at)
) {$c};",
		);
	}

	/**
	 * Create or update every table with dbDelta. Safe to run repeatedly.
	 *
	 * @return array{fulltext: bool, missing: string[]}
	 */
	public static function install(): array {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( self::ddl( $wpdb->prefix, $wpdb->get_charset_collate() ) as $sql ) {
			dbDelta( $sql );
		}

		return array(
			'fulltext' => self::has_fulltext(),
			'missing'  => self::missing_tables(),
		);
	}

	/**
	 * Tables that should exist but do not.
	 *
	 * @return string[]
	 */
	public static function missing_tables(): array {
		global $wpdb;
		$missing = array();
		foreach ( self::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			if ( $found !== $table ) {
				$missing[] = $table;
			}
		}
		return $missing;
	}

	/**
	 * Whether the chunks table has its FULLTEXT index.
	 */
	public static function has_fulltext(): bool {
		global $wpdb;
		$table = self::table( 'chunks' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'ft_content'" );
		return ! empty( $row );
	}

	/**
	 * Drop every plugin table. Used by uninstall only.
	 */
	public static function drop(): void {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}
	}
}
