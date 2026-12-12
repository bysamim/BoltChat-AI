<?php
/**
 * WP-Cron schedules and handlers.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * boltchat_run_jobs (every minute), boltchat_daily (cleanup), boltchat_sync (knowledge schedule).
 */
final class Cron {

	public const RUN_JOBS = 'boltchat_run_jobs';
	public const DAILY    = 'boltchat_daily';
	public const SYNC     = 'boltchat_sync';

	/**
	 * Add the one-minute schedule.
	 *
	 * @param array<string, array<string, mixed>> $schedules Schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function schedules( array $schedules ): array {
		$schedules['boltchat_minute'] = array(
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Every minute (BoltChat AI)', 'boltchat-ai' ),
		);
		return $schedules;
	}

	/**
	 * Schedule events if missing.
	 */
	public static function schedule(): void {
		// On activation the plugin has not booted yet, so the custom interval must be registered here.
		if ( ! has_filter( 'cron_schedules', array( self::class, 'schedules' ) ) ) {
			add_filter( 'cron_schedules', array( self::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected
		}
		if ( ! wp_next_scheduled( self::RUN_JOBS ) ) {
			wp_schedule_event( time() + 60, 'boltchat_minute', self::RUN_JOBS );
		}
		if ( ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( strtotime( 'tomorrow 03:17 UTC' ), 'daily', self::DAILY );
		}
		self::reschedule_sync();
	}

	/**
	 * Match the sync event to the knowledge schedule setting.
	 */
	public static function reschedule_sync(): void {
		$schedule = (string) ( Options::get( 'boltchat_knowledge_settings' )['schedule'] ?? 'daily' );
		$event    = wp_get_scheduled_event( self::SYNC );
		$want     = 'weekly' === $schedule ? 'weekly' : ( 'daily' === $schedule ? 'daily' : '' );
		if ( $event && $event->schedule === $want ) {
			return;
		}
		wp_clear_scheduled_hook( self::SYNC );
		if ( '' !== $want ) {
			wp_schedule_event( strtotime( 'tomorrow 02:41 UTC' ), $want, self::SYNC );
		}
	}

	/**
	 * Remove all events.
	 */
	public static function clear(): void {
		foreach ( array( self::RUN_JOBS, self::DAILY, self::SYNC ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
