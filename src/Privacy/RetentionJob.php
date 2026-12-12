<?php
/**
 * Daily retention and housekeeping.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Privacy;

use StackBolt\BoltChat\Chat\ConversationService;
use StackBolt\BoltChat\Core\Logger;
use StackBolt\BoltChat\Database\Schema;
use StackBolt\BoltChat\Jobs\JobQueue;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Deletes expired conversations and sessions, purges jobs, trims logs and usage, in batches of 500.
 */
final class RetentionJob {

	/**
	 * Run all housekeeping.
	 *
	 * @return array<string, int>
	 */
	public static function run(): array {
		global $wpdb;
		$out  = array(
			'conversations' => 0,
			'sessions'      => 0,
			'usage'         => 0,
			'chunks'        => 0,
		);
		$days = (int) Options::get( 'boltchat_advanced_settings' )['retention_days'];
		$c    = Schema::table( 'conversations' );

		if ( $days > 0 ) {
			$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
			$svc    = new ConversationService();
			for ( $i = 0; $i < 20; $i++ ) {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM `{$c}` WHERE updated_at < %s LIMIT 500", $cutoff ) );
				if ( ! $ids ) {
					break;
				}
				$out['conversations'] += $svc->delete( array_map( 'intval', $ids ) );
			}
		}

		// Sessions idle 30+ days with no remaining conversations.
		$s                = Schema::table( 'sessions' );
		$out['sessions'] = (int) $wpdb->query( $wpdb->prepare( "DELETE s FROM `{$s}` s LEFT JOIN `{$c}` c ON c.session_id = s.id WHERE s.last_seen_at < %s AND c.id IS NULL", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );

		// Usage rows older than 13 months.
		$u            = Schema::table( 'usage' );
		$out['usage'] = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM `{$u}` WHERE created_at < %s LIMIT 5000", gmdate( 'Y-m-d H:i:s', strtotime( '-13 months' ) ) ) );

		// Orphan chunks.
		$ch            = Schema::table( 'chunks' );
		$src           = Schema::table( 'sources' );
		$out['chunks'] = (int) $wpdb->query( "DELETE ch FROM `{$ch}` ch LEFT JOIN `{$src}` s ON s.id = ch.source_id WHERE s.id IS NULL" );

		( new JobQueue() )->purge();
		Logger::trim();
		return $out;
	}
}
