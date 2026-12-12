<?php
/**
 * Data access for knowledge sources and chunks.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge;

use StackBolt\BoltChat\Database\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * All SQL for boltchat_sources and boltchat_chunks lives here.
 */
final class SourceRepository {

	public const TYPES    = array( 'wp_post', 'url', 'faq', 'text', 'policy', 'file_txt', 'file_pdf' );
	public const STATUSES = array( 'pending', 'indexing', 'indexed', 'failed', 'excluded' );

	/**
	 * Normalise a URL for de-duplication.
	 *
	 * @param string $url URL.
	 */
	public static function normalise_url( string $url ): string {
		$parts = wp_parse_url( trim( $url ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return trim( $url );
		}
		$scheme = strtolower( $parts['scheme'] ?? 'https' );
		$host   = strtolower( $parts['host'] );
		$port   = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		$path   = $parts['path'] ?? '/';
		$path   = '' === $path ? '/' : $path;
		$query  = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
		return $scheme . '://' . $host . $port . $path . $query;
	}

	/**
	 * Hash for url_hash.
	 *
	 * @param string $url URL.
	 */
	public static function url_hash( string $url ): string {
		$n = self::normalise_url( $url );
		// Treat http/https and trailing slash variants as the same page.
		$n = (string) preg_replace( '#^https?://#', '', $n );
		$n = rtrim( $n, '/' );
		return hash( 'sha256', strtolower( $n ) );
	}

	/**
	 * Find by id.
	 *
	 * @param int $id Id.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;
		$t   = Schema::table( 'sources' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE id = %d", $id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Find by URL.
	 *
	 * @param string $url URL.
	 * @return array<string, mixed>|null
	 */
	public function find_by_url( string $url ): ?array {
		global $wpdb;
		$t   = Schema::table( 'sources' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE url_hash = %s", self::url_hash( $url ) ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Find a wp_post source.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, mixed>|null
	 */
	public function find_by_post( int $post_id ): ?array {
		global $wpdb;
		$t   = Schema::table( 'sources' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$t}` WHERE type = 'wp_post' AND object_id = %d", $post_id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Insert a source.
	 *
	 * @param array<string, mixed> $data Columns.
	 */
	public function insert( array $data ): int {
		global $wpdb;
		$now  = gmdate( 'Y-m-d H:i:s' );
		$data = array_merge(
			array(
				'status'     => 'pending',
				'created_at' => $now,
				'updated_at' => $now,
			),
			$data
		);
		if ( ! empty( $data['url'] ) && empty( $data['url_hash'] ) ) {
			$data['url_hash'] = self::url_hash( (string) $data['url'] );
		}
		$data['title'] = mb_substr( (string) ( $data['title'] ?? '' ), 0, 255 );
		$ok            = $wpdb->insert( Schema::table( 'sources' ), $data );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update a source.
	 *
	 * @param int                  $id   Id.
	 * @param array<string, mixed> $data Columns.
	 */
	public function update( int $id, array $data ): void {
		global $wpdb;
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		if ( isset( $data['title'] ) ) {
			$data['title'] = mb_substr( (string) $data['title'], 0, 255 );
		}
		if ( isset( $data['error_message'] ) ) {
			$data['error_message'] = mb_substr( (string) $data['error_message'], 0, 255 );
		}
		$wpdb->update( Schema::table( 'sources' ), $data, array( 'id' => $id ) );
	}

	/**
	 * Delete a source and its chunks.
	 *
	 * @param int $id Id.
	 * @return int Chunks removed.
	 */
	public function delete( int $id ): int {
		global $wpdb;
		$removed = $this->delete_chunks( $id );
		$wpdb->delete( Schema::table( 'sources' ), array( 'id' => $id ) );
		return $removed;
	}

	/**
	 * Delete a source's chunks.
	 *
	 * @param int $id Source id.
	 */
	public function delete_chunks( int $id ): int {
		global $wpdb;
		return (int) $wpdb->delete( Schema::table( 'chunks' ), array( 'source_id' => $id ) );
	}

	/**
	 * Replace a source's chunks inside a transaction. Chunks already stored for another
	 * source with the same hash are skipped (stored once).
	 *
	 * @param int                                                          $source_id Source.
	 * @param string                                                       $title     Title.
	 * @param array<int, array{heading: string, content: string, tokens: int}> $chunks Chunks.
	 * @return int Chunks stored.
	 */
	public function replace_chunks( int $source_id, string $title, array $chunks ): int {
		global $wpdb;
		$t = Schema::table( 'chunks' );
		$wpdb->query( 'START TRANSACTION' );
		$wpdb->delete( $t, array( 'source_id' => $source_id ) );
		$stored = 0;
		$now    = gmdate( 'Y-m-d H:i:s' );
		$seen   = array();
		foreach ( $chunks as $chunk ) {
			$hash = hash( 'sha256', $chunk['content'] );
			if ( isset( $seen[ $hash ] ) ) {
				continue;
			}
			$seen[ $hash ] = true;
			$dupe          = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `{$t}` WHERE chunk_hash = %s AND source_id <> %d LIMIT 1", $hash, $source_id ) );
			if ( $dupe ) {
				continue;
			}
			$ok = $wpdb->insert(
				$t,
				array(
					'source_id'      => $source_id,
					'chunk_index'    => $stored,
					'title'          => mb_substr( $title, 0, 255 ),
					'heading'        => '' !== $chunk['heading'] ? mb_substr( $chunk['heading'], 0, 255 ) : null,
					'content'        => mb_substr( $chunk['content'], 0, 16000 ),
					'token_estimate' => min( 65535, $chunk['tokens'] ),
					'chunk_hash'     => $hash,
					'created_at'     => $now,
				)
			);
			if ( $ok ) {
				++$stored;
			}
		}
		$wpdb->query( 'COMMIT' );
		return $stored;
	}

	/**
	 * Paged list.
	 *
	 * @param array<string, mixed> $filters status, type, search.
	 * @param int                  $page    Page.
	 * @param int                  $per     Per page.
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function list( array $filters, int $page = 1, int $per = 20 ): array {
		global $wpdb;
		$t      = Schema::table( 'sources' );
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$params[] = $filters['status'];
		}
		if ( ! empty( $filters['type'] ) && in_array( $filters['type'], self::TYPES, true ) ) {
			$where[]  = 'type = %s';
			$params[] = $filters['type'];
		}
		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $filters['search'] ) . '%';
			$where[]  = '(title LIKE %s OR url LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}
		$sql_where = implode( ' AND ', $where );
		$offset    = max( 0, ( $page - 1 ) * $per );
		$count_sql = "SELECT COUNT(*) FROM `{$t}` WHERE {$sql_where}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );
		$rows      = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, type, title, url, object_id, status, error_code, error_message, chunk_count, hits, priority, last_indexed_at, updated_at FROM `{$t}` WHERE {$sql_where} ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per, $offset ) ) ),
			ARRAY_A
		);
		return array(
			'rows'  => $rows ?: array(),
			'total' => $total,
		);
	}

	/**
	 * Counts by status.
	 *
	 * @return array<string, int>
	 */
	public function counts(): array {
		global $wpdb;
		$t      = Schema::table( 'sources' );
		$counts = array_fill_keys( self::STATUSES, 0 );
		foreach ( $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM `{$t}` GROUP BY status", ARRAY_A ) ?: array() as $row ) {
			$counts[ (string) $row['status'] ] = (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * Increment hit counters for cited sources.
	 *
	 * @param int[] $ids Source ids.
	 */
	public function add_hits( array $ids ): void {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return;
		}
		$t            = Schema::table( 'sources' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$wpdb->query( $wpdb->prepare( "UPDATE `{$t}` SET hits = hits + 1 WHERE id IN ({$placeholders})", $ids ) );
	}
}
