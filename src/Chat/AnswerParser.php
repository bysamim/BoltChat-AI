<?php
/**
 * Validates model output.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Chat;

use StackBolt\BoltChat\AI\DTO\ChatResponse;

defined( 'ABSPATH' ) || exit;

/**
 * Parses the JSON answer, validates source ids against supplied chunks and blocks prompt leaks.
 */
final class AnswerParser {

	/**
	 * Parse.
	 *
	 * @param ChatResponse                     $response Provider response.
	 * @param array<int, array<string, mixed>> $chunks   Supplied chunks (block id = index + 1).
	 * @param string                           $fallback Text when the answer is unusable.
	 * @return array{answer: string, answered: bool, citations: array<int, array<string, mixed>>, leak: bool}
	 */
	public static function parse( ChatResponse $response, array $chunks, string $fallback ): array {
		$json     = $response->json;
		$answer   = '';
		$answered = false;
		$ids      = array();
		if ( is_array( $json ) && isset( $json['answer'] ) && is_string( $json['answer'] ) ) {
			$answer   = trim( $json['answer'] );
			$answered = ! empty( $json['answered'] );
			$ids      = is_array( $json['source_ids'] ?? null ) ? $json['source_ids'] : array();
		} else {
			// The model ignored the JSON format: use its text, but cite nothing.
			$answer   = trim( $response->text );
			$answered = '' !== $answer && (bool) $chunks;
		}

		$leak = false !== stripos( $answer, PromptBuilder::canary() ) || false !== stripos( $answer, '# Rules (fixed)' );
		if ( $leak || '' === $answer ) {
			return array(
				'answer'    => $fallback,
				'answered'  => false,
				'citations' => array(),
				'leak'      => $leak,
			);
		}

		$citations = array();
		$seen      = array();
		foreach ( $ids as $id ) {
			$index = (int) $id - 1;
			if ( ! isset( $chunks[ $index ] ) ) {
				continue; // Unknown ids are dropped.
			}
			$chunk = $chunks[ $index ];
			$sid   = (int) $chunk['source_id'];
			if ( isset( $seen[ $sid ] ) ) {
				continue;
			}
			$seen[ $sid ] = true;
			$url          = ! empty( $chunk['url'] ) ? (string) $chunk['url'] : null;
			$citations[]  = array(
				'source_id' => $sid,
				'chunk_id'  => (int) $chunk['id'],
				'title'     => (string) $chunk['title'],
				'url'       => $url,
			);
		}
		if ( $answered && ! $citations && $chunks && self::looks_factual( $answer ) ) {
			// Claimed an answer from knowledge but cited nothing valid: keep text, mark ungrounded.
			$answered = false;
		}
		return array(
			'answer'    => mb_substr( $answer, 0, 6000 ),
			'answered'  => $answered,
			'citations' => $citations,
			'leak'      => false,
		);
	}

	/**
	 * Heuristic: long enough to be a factual answer rather than a greeting.
	 *
	 * @param string $answer Answer.
	 */
	private static function looks_factual( string $answer ): bool {
		return mb_strlen( $answer ) > 160;
	}
}
