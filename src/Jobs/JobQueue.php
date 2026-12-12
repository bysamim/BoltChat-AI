<?php
/**
 * Database-backed job queue.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Jobs;

use StackBolt\BoltChat\Database\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Push, claim, complete and fail jobs in {prefix}boltchat_jobs.
 */
final class JobQueue {

	public const TYPES = array( 'crawl', 'index_source', 'sync', 'cleanup' );

	/**
	 * Queue a job. With a dedupe key, an identical queued/running job is reused.
	 *
	 * @param string               $type       Job type.
	 * @param array<string, mixed> $payload    JSON-safe payload. Never secrets.
	 * @param string|null          $dedupe     Dedupe string (hashed).
	 * @param int                  $delay      Seconds before it may run.
	 * @return int Job id.
	 */
	public function push( string $type, array $payload = array(), ?string $dedupe = null, int $delay = 0 ): int {
		global $wpdb;
		$t   = Schema::table( 'jobs' );
		$key = null === $dedupe ? null : hash( 'sha256', $type . '|' . $dedupe );
		if ( null !== $key ) {
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE dedupe_key = %s", $key ) );
			if ( $existing ) {
				return (int) $existing;
			}
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		$ok  = $wpdb->insert(
			$t,
			array(
				'type'       => $type,
				'payload'    => wp_json_encode( $payload ),
				'dedupe_key' => $key,
				'status'     => 'queued',
				'run_after'  => gmdate( 'Y-m-d H:i:s', time() + $delay ),
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		if ( ! $ok && null !== $key ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE dedupe_key = %s", $key ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Claim the next due job, locking it for $lock seconds.
	 *
	 * @param int $lock Seconds.
	 * @return array<string, mixed>|null
	 */
	public function claim( int $lock = 60 ): ?array {
		global $wpdb;
		$t   = Schema::table( 'jobs' );
		$now = gmdate( 'Y-m-d H:i:s' );
		for ( $try = 0; $try < 5; $try++ ) {
			$job = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM `{$t}` WHERE ( status = 'queued' AND run_after <= %s ) OR ( status = 'running' AND locked_until < %s ) ORDER BY run_after ASC, id ASC LIMIT 1",
					$now,
					$now
				),
				ARRAY_A
			);
			if ( ! $job ) {
				return null;
			}
			$claimed = $wpdb->query(
				$wpdb->prepare(
					"UPDATE `{$t}` SET status = 'running', locked_until = %s, attempts = attempts + 1, updated_at = %s WHERE id = %d AND ( locked_until IS NULL OR locked_until < %s )",
					gmdate( 'Y-m-d H:i:s', time() + $lock ),
					$now,
					(int) $job['id'],
					$now
				)
			);
			if ( 1 === (int) $claimed ) {
				$job['payload']  = json_decode( (string) $job['payload'], true ) ?: array();
				$job['attempts'] = (int) $job['attempts'] + 1;
				return $job;
			}
		}
		return null;
	}

	/**
	 * Save progress and payload, keep the job running (re-queued for the next slice).
	 *
	 * @param int                  $id      Job id.
	 * @param array<string, mixed> $payload New payload.
	 * @param int                  $done    Progress done.
	 * @param int                  $total   Progress total.
	 * @param int                  $delay   Seconds before next slice.
	 */
	public function reschedule( int $id, array $payload, int $done, int $total, int $delay = 0 ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'jobs' ),
			array(
				'status'         => 'queued',
				'payload'        => wp_json_encode( $payload ),
				'progress_done'  => $done,
				'progress_total' => $total,
				'locked_until'   => null,
				'attempts'       => 0,
				'run_after'      => gmdate( 'Y-m-d H:i:s', time() + $delay ),
				'updated_at'     => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id )
		);
	}

	/**
	 * Mark done. Clears the dedupe key so the same work can be queued again.
	 *
	 * @param int $id    Job id.
	 * @param int $done  Progress done.
	 * @param int $total Progress total.
	 */
	public function complete( int $id, int $done = 0, int $total = 0 ): void {
		global $wpdb;
		$data = array(
			'status'       => 'done',
			'dedupe_key'   => null,
			'locked_until' => null,
			'updated_at'   => gmdate( 'Y-m-d H:i:s' ),
		);
		if ( $total > 0 ) {
			$data['progress_done']  = $done;
			$data['progress_total'] = $total;
		}
		$wpdb->update( Schema::table( 'jobs' ), $data, array( 'id' => $id ) );
	}

	/**
	 * Record a failure; retries with backoff until max_attempts.
	 *
	 * @param array<string, mixed> $job   Job row.
	 * @param string               $error Message.
	 */
	public function fail( array $job, string $error ): void {
		global $wpdb;
		$final = (int) $job['attempts'] >= (int) $job['max_attempts'];
		$wpdb->update(
			Schema::table( 'jobs' ),
			array(
				'status'       => $final ? 'failed' : 'queued',
				'dedupe_key'   => $final ? null : $job['dedupe_key'],
				'locked_until' => null,
				'last_error'   => mb_substr( $error, 0, 255 ),
				'run_after'    => gmdate( 'Y-m-d H:i:s', time() + 60 * (int) $job['attempts'] ),
				'updated_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $job['id'] )
		);
	}

	/**
	 * Cancel queued jobs of a type.
	 *
	 * @param string $type Type.
	 */
	public function cancel_type( string $type ): int {
		global $wpdb;
		$t = Schema::table( 'jobs' );
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET status = 'cancelled', dedupe_key = NULL WHERE type = %s AND status IN ('queued','running')", $type ) );
	}

	/**
	 * Whether a job of this type is queued or running.
	 *
	 * @param string $type Type.
	 */
	public function has_active( string $type ): bool {
		global $wpdb;
		$t = Schema::table( 'jobs' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE type = %s AND status IN ('queued','running') LIMIT 1", $type ) );
	}

	/**
	 * Recent jobs.
	 *
	 * @param string $status Filter (optional).
	 * @param int    $limit  Limit.
	 * @return array<int, array<string, mixed>>
	 */
	public function recent( string $status = '', int $limit = 50 ): array {
		global $wpdb;
		$t = Schema::table( 'jobs' );
		if ( '' !== $status ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, type, status, progress_done, progress_total, attempts, last_error, run_after, created_at, updated_at FROM `{$t}` WHERE status = %s ORDER BY id DESC LIMIT %d", $status, $limit ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, type, status, progress_done, progress_total, attempts, last_error, run_after, created_at, updated_at FROM `{$t}` ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A );
		}
		return $rows ?: array();
	}

	/**
	 * Counts of queued/running jobs and the oldest overdue age in seconds.
	 *
	 * @return array{queued: int, running: int, failed: int, overdue_seconds: int}
	 */
	public function stats(): array {
		global $wpdb;
		$t      = Schema::table( 'jobs' );
		$row    = $wpdb->get_row( "SELECT SUM(status='queued') AS queued, SUM(status='running') AS running, SUM(status='failed') AS failed, MIN(CASE WHEN status='queued' THEN run_after END) AS oldest FROM `{$t}`", ARRAY_A );
		$oldest = ! empty( $row['oldest'] ) ? strtotime( $row['oldest'] . ' UTC' ) : 0;
		return array(
			'queued'          => (int) ( $row['queued'] ?? 0 ),
			'running'         => (int) ( $row['running'] ?? 0 ),
			'failed'          => (int) ( $row['failed'] ?? 0 ),
			'overdue_seconds' => $oldest ? max( 0, time() - $oldest ) : 0,
		);
	}

	/**
	 * Purge finished jobs: done after 14 days, failed/cancelled after 30.
	 */
	public function purge(): void {
		global $wpdb;
		$t = Schema::table( 'jobs' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE status = 'done' AND updated_at < %s LIMIT 500", gmdate( 'Y-m-d H:i:s', time() - 14 * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$t}` WHERE status IN ('failed','cancelled') AND updated_at < %s LIMIT 500", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
	}
}
