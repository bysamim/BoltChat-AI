<?php
/**
 * InnoDB FULLTEXT retrieval with a LIKE fallback.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge\Retrieval;

use StackBolt\BoltChat\Database\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * MATCH ... AGAINST in natural language mode over indexed sources.
 */
final class FulltextRetriever implements RetrieverInterface {

	/**
	 * Constructor.
	 *
	 * @param bool $fulltext Whether the FULLTEXT index exists.
	 */
	public function __construct( private bool $fulltext = true ) {}

	/**
	 * {@inheritDoc}
	 */
	public function search( string $query, int $limit = 20 ): array {
		$query = trim( $query );
		if ( '' === $query ) {
			return array();
		}
		// FULLTEXT alone under-scores words that appear in many chunks (e.g. "membership" on a membership
		// shop), so add keyword matches and let ContextBuilder rank the union.
		$rows = $this->fulltext ? $this->match( $query, $limit * 3 ) : array();
		$seen = array();
		foreach ( $rows as $row ) {
			$seen[ (int) $row['id'] ] = true;
		}
		$ft_max = 0.0;
		foreach ( $rows as $row ) {
			$ft_max = max( $ft_max, (float) $row['score'] );
		}
		foreach ( $this->keyword( $query, $limit * 2 ) as $row ) {
			if ( ! isset( $seen[ (int) $row['id'] ] ) ) {
				// Keyword scores count term hits; scale them under the FULLTEXT range.
				$row['score'] = $ft_max > 0 ? min( $ft_max, (float) $row['score'] / 10 * $ft_max ) : (float) $row['score'];
				$rows[]       = $row;
			}
		}
		return $rows;
	}

	/**
	 * FULLTEXT search.
	 *
	 * @param string $query Query.
	 * @param int    $limit Limit.
	 * @return array<int, array<string, mixed>>
	 */
	private function match( string $query, int $limit ): array {
		global $wpdb;
		$c    = Schema::table( 'chunks' );
		$s    = Schema::table( 'sources' );
		$sql  = "SELECT c.id, c.source_id, c.title, c.heading, c.content, c.token_estimate, s.url, s.type, s.priority,
				MATCH(c.title, c.heading, c.content) AGAINST (%s IN NATURAL LANGUAGE MODE) AS score
			FROM `{$c}` c INNER JOIN `{$s}` s ON s.id = c.source_id
			WHERE s.status = 'indexed' AND MATCH(c.title, c.heading, c.content) AGAINST (%s IN NATURAL LANGUAGE MODE)
			ORDER BY score DESC LIMIT %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $query, $query, $limit ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Bounded LIKE search on the five longest terms.
	 *
	 * @param string $query Query.
	 * @param int    $limit Limit.
	 * @return array<int, array<string, mixed>>
	 */
	private function keyword( string $query, int $limit ): array {
		global $wpdb;
		$terms = array_unique( array_filter( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $query ) ) ?: array(), static fn( $t ) => mb_strlen( $t ) >= 3 ) );
		usort( $terms, static fn( $a, $b ) => mb_strlen( $b ) <=> mb_strlen( $a ) );
		$terms = array_slice( $terms, 0, 6 );
		if ( ! $terms ) {
			return array();
		}
		$c      = Schema::table( 'chunks' );
		$s      = Schema::table( 'sources' );
		$scores = array();
		$where  = array();
		$params = array();
		foreach ( $terms as $term ) {
			$like     = '%' . $wpdb->esc_like( $term ) . '%';
			$scores[] = '(c.content LIKE %s) + 2 * (c.title LIKE %s)';
			$where[]  = 'c.content LIKE %s OR c.title LIKE %s';
			array_push( $params, $like, $like );
		}
		$all_params = array_merge( $params, $params, array( $limit ) );
		$sql        = 'SELECT c.id, c.source_id, c.title, c.heading, c.content, c.token_estimate, s.url, s.type, s.priority, (' . implode( ' + ', $scores ) . ") AS score
			FROM `{$c}` c INNER JOIN `{$s}` s ON s.id = c.source_id
			WHERE s.status = 'indexed' AND (" . implode( ' OR ', $where ) . ')
			ORDER BY score DESC LIMIT %d';
		$rows       = $wpdb->get_results( $wpdb->prepare( $sql, $all_params ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}
}
