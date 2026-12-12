<?php
/**
 * Splits normalised text into overlapping chunks.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge;

defined( 'ABSPATH' ) || exit;

/**
 * Heading-aware chunker. Token counts are estimated as chars / 4.
 */
final class Chunker {

	/**
	 * Constructor.
	 *
	 * @param int $target  Target tokens per chunk.
	 * @param int $overlap Overlap tokens.
	 */
	public function __construct( private int $target = 600, private int $overlap = 80 ) {
		$this->target  = max( 100, min( 2000, $target ) );
		$this->overlap = max( 0, min( (int) ( $this->target / 2 ), $overlap ) );
	}

	/**
	 * Chunk a document.
	 *
	 * @param string $title Document title.
	 * @param string $text  Normalised text with "#" heading lines.
	 * @return array<int, array{heading: string, content: string, tokens: int}>
	 */
	public function chunk( string $title, string $text ): array {
		$sections = $this->sections( $text );
		$chunks   = array();
		foreach ( $sections as $section ) {
			$heading = $section['heading'];
			$prefix  = trim( $title . ( '' !== $heading ? ' > ' . $heading : '' ) );
			$units   = $this->units( $section['body'] );
			$buffer  = '';
			foreach ( $units as $unit ) {
				$candidate = '' === $buffer ? $unit : $buffer . "\n\n" . $unit;
				if ( '' !== $buffer && Normalizer::tokens( $candidate ) > $this->target ) {
					$chunks[] = $this->make( $prefix, $heading, $buffer );
					$buffer   = $this->tail( $buffer ) . ( '' !== $this->tail( $buffer ) ? "\n\n" : '' ) . $unit;
				} else {
					$buffer = $candidate;
				}
			}
			if ( '' !== trim( $buffer ) ) {
				$chunks[] = $this->make( $prefix, $heading, $buffer );
			}
		}
		return $chunks;
	}

	/**
	 * Split by heading lines.
	 *
	 * @param string $text Text.
	 * @return array<int, array{heading: string, body: string}>
	 */
	private function sections( string $text ): array {
		$sections = array();
		$heading  = '';
		$body     = array();
		$path     = array();
		foreach ( explode( "\n", $text ) as $line ) {
			if ( preg_match( '/^(#{1,6})\s+(.+)$/', $line, $m ) ) {
				if ( '' !== trim( implode( "\n", $body ) ) ) {
					$sections[] = array(
						'heading' => $heading,
						'body'    => trim( implode( "\n", $body ) ),
					);
				}
				$level          = strlen( $m[1] );
				$path           = array_slice( $path, 0, $level - 1 );
				$path[ $level ] = trim( $m[2] );
				$heading        = implode( ' > ', array_slice( array_filter( $path ), -2 ) );
				$body           = array();
				continue;
			}
			$body[] = $line;
		}
		if ( '' !== trim( implode( "\n", $body ) ) ) {
			$sections[] = array(
				'heading' => $heading,
				'body'    => trim( implode( "\n", $body ) ),
			);
		}
		return $sections;
	}

	/**
	 * Paragraphs, with over-long paragraphs split into sentences, then hard-split.
	 *
	 * @param string $body Body.
	 * @return string[]
	 */
	private function units( string $body ): array {
		$units = array();
		foreach ( preg_split( '/\n\s*\n/u', $body ) ?: array() as $para ) {
			$para = trim( $para );
			if ( '' === $para ) {
				continue;
			}
			if ( Normalizer::tokens( $para ) <= $this->target ) {
				$units[] = $para;
				continue;
			}
			$sentences = preg_split( '/(?<=[.!?])\s+/u', $para ) ?: array( $para );
			$current   = '';
			foreach ( $sentences as $sentence ) {
				if ( Normalizer::tokens( $sentence ) > $this->target ) {
					if ( '' !== $current ) {
						$units[] = $current;
						$current = '';
					}
					foreach ( mb_str_split( $sentence, $this->target * 4 ) as $piece ) {
						$units[] = $piece;
					}
					continue;
				}
				$next = '' === $current ? $sentence : $current . ' ' . $sentence;
				if ( Normalizer::tokens( $next ) > $this->target ) {
					$units[] = $current;
					$current = $sentence;
				} else {
					$current = $next;
				}
			}
			if ( '' !== $current ) {
				$units[] = $current;
			}
		}
		return $units;
	}

	/**
	 * Overlap tail of a chunk, cut at a word boundary.
	 *
	 * @param string $text Text.
	 */
	private function tail( string $text ): string {
		if ( 0 === $this->overlap ) {
			return '';
		}
		$chars = $this->overlap * 4;
		if ( mb_strlen( $text ) <= $chars ) {
			return '';
		}
		$tail  = mb_substr( $text, -$chars );
		$space = mb_strpos( $tail, ' ' );
		return false === $space ? $tail : '…' . mb_substr( $tail, $space + 1 );
	}

	/**
	 * Build a chunk.
	 *
	 * @param string $prefix  Context prefix.
	 * @param string $heading Heading.
	 * @param string $body    Body.
	 * @return array{heading: string, content: string, tokens: int}
	 */
	private function make( string $prefix, string $heading, string $body ): array {
		$content = ( '' !== $prefix ? $prefix . "\n" : '' ) . trim( $body );
		return array(
			'heading' => mb_substr( $heading, 0, 250 ),
			'content' => $content,
			'tokens'  => Normalizer::tokens( $content ),
		);
	}
}
