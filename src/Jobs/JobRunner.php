<?php
/**
 * Drains the job queue in short, time-boxed slices.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Jobs;

use StackBolt\BoltChat\Core\Logger;
use StackBolt\BoltChat\Knowledge\SourceService;

defined( 'ABSPATH' ) || exit;

/**
 * Runs from WP-Cron (every minute), WP-CLI, or the admin "Run now" button.
 */
final class JobRunner {

	/**
	 * Constructor.
	 *
	 * @param JobQueue      $queue   Queue.
	 * @param SourceService $sources Sources.
	 * @param Logger        $logger  Logger.
	 */
	public function __construct(
		private JobQueue $queue,
		private SourceService $sources,
		private Logger $logger
	) {}

	/**
	 * Run jobs until the time budget or memory limit is reached.
	 *
	 * @param int $seconds Wall-time budget.
	 * @return int Jobs processed.
	 */
	public function run( int $seconds = 20 ): int {
		$until     = microtime( true ) + max( 2, $seconds );
		$processed = 0;
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'boltchat' );
		}
		while ( microtime( true ) < $until && ! $this->memory_exceeded() ) {
			$job = $this->queue->claim( max( 30, $seconds + 10 ) );
			if ( null === $job ) {
				break;
			}
			++$processed;
			try {
				$this->dispatch( $job, $until );
			} catch ( \Throwable $e ) {
				$this->queue->fail( $job, $e->getMessage() );
				$this->logger->error( 'jobs', 'job_failed', sprintf( 'Job #%d (%s) failed: %s', (int) $job['id'], (string) $job['type'], $e->getMessage() ) );
			}
		}
		return $processed;
	}

	/**
	 * Run one job.
	 *
	 * @param array<string, mixed> $job   Job.
	 * @param float                $until Deadline.
	 */
	private function dispatch( array $job, float $until ): void {
		$id      = (int) $job['id'];
		$payload = (array) $job['payload'];
		switch ( $job['type'] ) {
			case 'index_source':
				$status = $this->sources->index_now( (int) ( $payload['source_id'] ?? 0 ), ! empty( $payload['force'] ) );
				$this->queue->complete( $id, 1, 1 );
				if ( 'failed' === $status && (int) $job['attempts'] < (int) $job['max_attempts'] ) {
					// Leave the source failed; the admin can retry. No automatic loop.
					return;
				}
				return;
			case 'crawl':
				$result = $this->sources->crawl_slice( $payload, $until );
				if ( $result['done'] ) {
					$this->queue->complete( $id, $result['progress'][0], $result['progress'][1] );
				} else {
					$this->queue->reschedule( $id, $result['payload'], $result['progress'][0], $result['progress'][1] );
				}
				return;
			case 'sync':
				$this->sources->sync();
				$this->queue->complete( $id );
				return;
			case 'cleanup':
				\StackBolt\BoltChat\Privacy\RetentionJob::run();
				$this->queue->complete( $id );
				return;
			default:
				$this->queue->fail( $job, 'Unknown job type.' );
		}
	}

	/**
	 * Over 80% of memory_limit.
	 */
	private function memory_exceeded(): bool {
		$limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit <= 0 ) {
			return false;
		}
		return memory_get_usage( true ) > $limit * 0.8;
	}
}
