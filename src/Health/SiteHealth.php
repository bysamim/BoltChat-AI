<?php
/**
 * Site Health tests.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Health;

use StackBolt\BoltChat\Core\SystemStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Adds BoltChat checks to Tools → Site Health.
 */
final class SiteHealth {

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'tests' ) );
	}

	/**
	 * Register tests.
	 *
	 * @param array<string, mixed> $tests Tests.
	 * @return array<string, mixed>
	 */
	public static function tests( array $tests ): array {
		$tests['direct']['boltchat_status'] = array(
			'label' => __( 'BoltChat AI', 'boltchat-ai' ),
			'test'  => array( self::class, 'run' ),
		);
		return $tests;
	}

	/**
	 * Run.
	 *
	 * @return array<string, mixed>
	 */
	public static function run(): array {
		$report   = SystemStatus::report();
		$problems = array();
		foreach ( array( 'schema', 'fulltext', 'cron', 'storage', 'rest', 'sodium' ) as $key ) {
			if ( isset( $report[ $key ] ) && ! $report[ $key ]['ok'] ) {
				$problems[] = $report[ $key ]['label'] . ': ' . $report[ $key ]['value'] . ( ! empty( $report[ $key ]['help'] ) ? ' ' . $report[ $key ]['help'] : '' );
			}
		}
		$ok = ! $problems;
		return array(
			'label'       => $ok ? __( 'BoltChat AI is working correctly', 'boltchat-ai' ) : __( 'BoltChat AI needs attention', 'boltchat-ai' ),
			'status'      => $ok ? 'good' : 'recommended',
			'badge'       => array(
				'label' => 'BoltChat AI',
				'color' => $ok ? 'blue' : 'orange',
			),
			'description' => $ok ? '<p>' . esc_html__( 'Tables, search index, background jobs and the visitor REST API look fine.', 'boltchat-ai' ) . '</p>' : '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $problems ) ) . '</li></ul>',
			'actions'     => '<p><a href="' . esc_url( admin_url( 'admin.php?page=boltchat-help' ) ) . '">' . esc_html__( 'Open BoltChat Help', 'boltchat-ai' ) . '</a></p>',
			'test'        => 'boltchat_status',
		);
	}
}
