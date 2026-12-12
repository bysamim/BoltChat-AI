<?php
/**
 * Text normalisation.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge;

defined( 'ABSPATH' ) || exit;

/**
 * UTF-8 clean-up, entity decoding and whitespace collapsing. Keeps "#" heading lines.
 */
final class Normalizer {

	/**
	 * Normalise text.
	 *
	 * @param string $text Text.
	 */
	public static function normalize( string $text ): string {
		if ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			$text = (string) mb_convert_encoding( $text, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252' );
		}
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		// Zero-width and BOM characters, then control characters except newline and tab.
		$text = (string) preg_replace( '/[\x{200B}-\x{200D}\x{2060}\x{FEFF}\x{00AD}]/u', '', $text );
		$text = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text );
		$text = str_replace( array( "\r\n", "\r", "\xC2\xA0" ), array( "\n", "\n", ' ' ), $text );
		$text = (string) preg_replace( '/[ \t]+/u', ' ', $text );
		$text = (string) preg_replace( '/ *\n */u', "\n", $text );
		$text = (string) preg_replace( '/\n{3,}/u', "\n\n", $text );
		return trim( $text );
	}

	/**
	 * Rough token estimate (chars / 4).
	 *
	 * @param string $text Text.
	 */
	public static function tokens( string $text ): int {
		return (int) ceil( mb_strlen( $text ) / 4 );
	}
}
