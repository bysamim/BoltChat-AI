<?php
/**
 * Knowledge settings helpers.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge;

use StackBolt\BoltChat\Security\SafeHttpClient;
use StackBolt\BoltChat\Security\UrlPolicy;
use StackBolt\BoltChat\Settings\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the URL policy and HTTP client from settings.
 */
final class KnowledgeSettings {

	/**
	 * Settings array.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		return Options::get( 'boltchat_knowledge_settings' );
	}

	/**
	 * Own host.
	 */
	public static function own_host(): string {
		return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * All exclusion patterns (defaults + admin).
	 *
	 * @return string[]
	 */
	public static function exclusions(): array {
		$defaults = require dirname( __DIR__, 2 ) . '/config/exclusions.php';
		$custom   = (array) ( self::get()['exclusions'] ?? array() );
		return array_values( array_filter( array_map( 'strval', array_merge( $defaults, $custom ) ) ) );
	}

	/**
	 * URL policy.
	 */
	public static function policy(): UrlPolicy {
		return new UrlPolicy( self::own_host(), (array) ( self::get()['extra_hosts'] ?? array() ), self::exclusions() );
	}

	/**
	 * HTTP client.
	 */
	public static function client(): SafeHttpClient {
		return new SafeHttpClient( self::policy() );
	}

	/**
	 * Synonym map: term => [alternatives].
	 *
	 * @return array<string, string[]>
	 */
	public static function synonyms(): array {
		$map = array();
		foreach ( (array) ( self::get()['synonyms'] ?? array() ) as $line ) {
			if ( ! is_string( $line ) || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $term, $alts ) = explode( ':', $line, 2 );
			$term                = mb_strtolower( trim( $term ) );
			$alts                = array_filter( array_map( static fn( $a ) => mb_strtolower( trim( $a ) ), explode( ',', $alts ) ) );
			if ( '' !== $term && $alts ) {
				$map[ $term ] = array_values( $alts );
			}
		}
		return $map;
	}
}
