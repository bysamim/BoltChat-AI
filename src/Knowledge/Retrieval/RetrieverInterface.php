<?php
/**
 * Retriever contract.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge\Retrieval;

defined( 'ABSPATH' ) || exit;

/**
 * Returns candidate chunks for a query. Replace with the boltchat_retriever filter.
 */
interface RetrieverInterface {

	/**
	 * Search.
	 *
	 * @param string $query Search text (already expanded).
	 * @param int    $limit Max candidates.
	 * @return array<int, array<string, mixed>> Rows with id, source_id, title, heading, content, token_estimate, score, url, type, priority.
	 */
	public function search( string $query, int $limit = 20 ): array;
}
