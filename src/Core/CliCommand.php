<?php
/**
 * WP-CLI commands.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

use StackBolt\BoltChat\Database\Migrator;
use StackBolt\BoltChat\Jobs\JobQueue;
use StackBolt\BoltChat\Jobs\JobRunner;
use StackBolt\BoltChat\Knowledge\SourceService;

defined( 'ABSPATH' ) || exit;

/**
 * Manage BoltChat AI from the command line.
 */
final class CliCommand {

	/**
	 * Run due background jobs.
	 *
	 * ## OPTIONS
	 *
	 * [--seconds=<seconds>]
	 * : Time budget. Default 50.
	 *
	 * @param string[]              $args  Args.
	 * @param array<string, string> $assoc Options.
	 */
	public function run_jobs( array $args, array $assoc ): void {
		unset( $args );
		$n = Plugin::service( JobRunner::class )->run( (int) ( $assoc['seconds'] ?? 50 ) );
		\WP_CLI::success( sprintf( '%d job(s) processed.', $n ) );
	}

	/**
	 * Start a crawl.
	 *
	 * ## OPTIONS
	 *
	 * [--mode=<mode>]
	 * : posts, sitemap or homepage. Default posts.
	 *
	 * [--post_types=<types>]
	 * : Comma-separated post types.
	 *
	 * [--sitemap=<url>]
	 * : Sitemap URL for sitemap mode.
	 *
	 * @param string[]              $args  Args.
	 * @param array<string, string> $assoc Options.
	 */
	public function crawl( array $args, array $assoc ): void {
		unset( $args );
		$job = Plugin::service( SourceService::class )->start_crawl(
			array(
				'mode'        => $assoc['mode'] ?? 'posts',
				'post_types'  => isset( $assoc['post_types'] ) ? explode( ',', $assoc['post_types'] ) : null,
				'sitemap_url' => $assoc['sitemap'] ?? '',
			)
		);
		$job ? \WP_CLI::success( "Crawl job #{$job} queued. Run: wp boltchat run_jobs" ) : \WP_CLI::warning( 'A crawl is already running.' );
	}

	/**
	 * Show status.
	 */
	public function status(): void {
		foreach ( SystemStatus::report() as $row ) {
			\WP_CLI::log( sprintf( '%s %s: %s', $row['ok'] ? '[ok]  ' : '[warn]', $row['label'], $row['value'] ) );
		}
		$stats = ( new JobQueue() )->stats();
		\WP_CLI::log( sprintf( 'Jobs: %d queued, %d running, %d failed', $stats['queued'], $stats['running'], $stats['failed'] ) );
	}

	/**
	 * Re-run database migrations (repair).
	 */
	public function migrate(): void {
		\WP_CLI::success( 'Schema version ' . Migrator::migrate( true ) );
	}
}
