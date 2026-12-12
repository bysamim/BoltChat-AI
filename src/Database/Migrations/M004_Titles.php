<?php
/**
 * 0.1.3: plain-text titles.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Database\Migrations;

use StackBolt\BoltChat\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Earlier versions stored titles with HTML entities ("Pass &#8211; Monthly"); decode them in sources and chunks.
 */
final class M004_Titles implements MigrationInterface { // phpcs:ignore PEAR.NamingConventions.ValidClassName.Invalid

	/**
	 * {@inheritDoc}
	 */
	public function version(): int {
		return 4;
	}

	/**
	 * {@inheritDoc}
	 */
	public function up(): void {
		global $wpdb;
		foreach ( array( 'sources' => array( 'title' ), 'chunks' => array( 'title', 'content' ) ) as $short => $columns ) {
			$table = Schema::table( $short );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT id, " . implode( ', ', $columns ) . " FROM `{$table}` WHERE title LIKE '%&%;%'", ARRAY_A );
			foreach ( $rows ?: array() as $row ) {
				$data = array();
				foreach ( $columns as $column ) {
					$data[ $column ] = html_entity_decode( (string) $row[ $column ], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				}
				$wpdb->update( $table, $data, array( 'id' => (int) $row['id'] ) );
			}
		}
	}
}
