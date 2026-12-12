<?php
/**
 * Query building, re-ranking and context budgeting.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge\Retrieval;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a conversation into a search query and picks the best chunks.
 */
final class ContextBuilder {

	private const STOPWORDS = array( 'a', 'an', 'and', 'are', 'as', 'at', 'be', 'but', 'by', 'can', 'could', 'do', 'does', 'for', 'from', 'have', 'how', 'i', 'if', 'in', 'is', 'it', 'its', 'me', 'my', 'of', 'on', 'or', 'please', 'so', 'tell', 'that', 'the', 'there', 'this', 'to', 'was', 'we', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with', 'would', 'you', 'your', 'about', 'any', 'hi', 'hello', 'thanks', 'want', 'know', 'get', 'need' );

	/**
	 * Build the search query from the latest and previous user message, with synonyms.
	 *
	 * @param string                  $latest   Latest user message.
	 * @param string                  $previous Previous user message.
	 * @param array<string, string[]> $synonyms Synonym map.
	 */
	public static function query( string $latest, string $previous = '', array $synonyms = array() ): string {
		$terms = self::terms( $latest );
		if ( count( $terms ) < 4 && '' !== $previous ) {
			$terms = array_merge( $terms, array_slice( self::terms( $previous ), 0, 6 ) );
		}
		$text = ' ' . mb_strtolower( $latest . ' ' . $previous ) . ' ';
		foreach ( $synonyms as $term => $alts ) {
			$all = array_merge( array( $term ), $alts );
			foreach ( $all as $candidate ) {
				if ( false !== mb_strpos( $text, ' ' . $candidate . ' ' ) || in_array( $candidate, $terms, true ) ) {
					foreach ( $all as $add ) {
						foreach ( self::terms( $add ) as $t ) {
							$terms[] = $t;
						}
					}
					break;
				}
			}
		}
		return implode( ' ', array_values( array_unique( $terms ) ) );
	}

	/**
	 * Lower-cased terms without stopwords.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function terms( string $text ): array {
		$words = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $text ) ) ?: array();
		$words = array_values( array_filter( $words, static fn( $w ) => mb_strlen( $w ) >= 2 && ! in_array( $w, self::STOPWORDS, true ) ) );
		$out   = array();
		foreach ( $words as $word ) {
			$out[] = $word;
			$stem  = self::stem( $word );
			if ( $stem !== $word ) {
				$out[] = $stem;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Light English singular form, so "memberships" also finds "membership" (FULLTEXT does not stem).
	 *
	 * @param string $word Lower-case word.
	 */
	public static function stem( string $word ): string {
		$len = mb_strlen( $word );
		if ( $len > 4 && str_ends_with( $word, 'ies' ) ) {
			return mb_substr( $word, 0, -3 ) . 'y';
		}
		if ( $len > 4 && preg_match( '/(ches|shes|sses|xes)$/u', $word ) ) {
			return mb_substr( $word, 0, -2 );
		}
		if ( $len > 3 && str_ends_with( $word, 's' ) && ! preg_match( '/(ss|us|is)$/u', $word ) ) {
			return mb_substr( $word, 0, -1 );
		}
		return $word;
	}

	/**
	 * Re-rank candidates and pick within budget.
	 *
	 * @param array<int, array<string, mixed>> $rows       Candidates.
	 * @param string                           $query      Query terms.
	 * @param int                              $max_chunks Max chunks.
	 * @param int                              $budget     Token budget.
	 * @param int                              $per_source Max chunks per source.
	 * @return array<int, array<string, mixed>>
	 */
	public static function select( array $rows, string $query, int $max_chunks = 6, int $budget = 3500, int $per_source = 2 ): array {
		$terms = self::terms( $query );
		$roots = array();
		foreach ( $terms as $term ) {
			$roots[ self::stem( $term ) ] = true;
		}
		$roots = array_keys( $roots );
		$max   = 0.0;
		foreach ( $rows as $row ) {
			$max = max( $max, (float) ( $row['score'] ?? 0 ) );
		}
		foreach ( $rows as &$row ) {
			// Database scores are not comparable across tiny corpora (a word in most chunks scores ~0),
			// so rank mainly on how many of the question's words each chunk contains.
			$base   = $max > 0 ? (float) ( $row['score'] ?? 0 ) / $max : 0.0;
			$title  = mb_strtolower( html_entity_decode( (string) $row['title'] . ' ' . (string) $row['heading'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$body   = mb_strtolower( (string) ( $row['content'] ?? '' ) );
			$hits   = 0;
			$cover  = 0;
			foreach ( $roots as $root ) {
				$in_title = false !== mb_strpos( $title, $root );
				if ( $in_title ) {
					++$hits;
				}
				if ( $in_title || false !== mb_strpos( $body, $root ) ) {
					++$cover;
				}
			}
			$coverage = $roots ? $cover / count( $roots ) : 0.0;
			$score    = 0.6 * $base + 2.0 * $coverage + 0.6 * $hits;
			if ( 'faq' === ( $row['type'] ?? '' ) ) {
				$score += 1.0;
			}
			$score += 0.3 * (int) ( $row['priority'] ?? 0 );
			if ( (int) ( $row['token_estimate'] ?? 0 ) < 15 ) {
				$score -= 0.5;
			}
			$row['rank'] = $score;
		}
		unset( $row );
		usort( $rows, static fn( $a, $b ) => $b['rank'] <=> $a['rank'] );

		$picked = array();
		$used   = 0;
		$count  = array();
		foreach ( $rows as $row ) {
			$sid = (int) $row['source_id'];
			if ( ( $count[ $sid ] ?? 0 ) >= $per_source ) {
				continue;
			}
			$tokens = (int) $row['token_estimate'];
			if ( $used + $tokens > $budget && $picked ) {
				continue;
			}
			$picked[]      = $row;
			$used         += $tokens;
			$count[ $sid ] = ( $count[ $sid ] ?? 0 ) + 1;
			if ( count( $picked ) >= $max_chunks ) {
				break;
			}
		}
		return $picked;
	}
}
