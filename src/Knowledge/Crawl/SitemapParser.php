<?php
/**
 * XML sitemap parsing with XXE protection.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge\Crawl;

defined( 'ABSPATH' ) || exit;

/**
 * Reads <urlset> and <sitemapindex> documents.
 */
final class SitemapParser {

	public const MAX_BYTES = 5242880;
	public const MAX_URLS  = 50000;

	/**
	 * Parse a sitemap body.
	 *
	 * @param string $xml XML.
	 * @return array{type: string, urls: string[]} type is urlset|index|invalid.
	 */
	public static function parse( string $xml ): array {
		$invalid = array(
			'type' => 'invalid',
			'urls' => array(),
		);
		if ( '' === trim( $xml ) || strlen( $xml ) > self::MAX_BYTES ) {
			return $invalid;
		}
		// Refuse DTDs outright: no entity tricks possible.
		if ( false !== stripos( $xml, '<!DOCTYPE' ) || false !== stripos( $xml, '<!ENTITY' ) ) {
			return $invalid;
		}
		$previous = libxml_use_internal_errors( true );
		$doc      = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( false === $doc ) {
			return $invalid;
		}
		$root = strtolower( $doc->getName() );
		$urls = array();
		$doc->registerXPathNamespace( 's', 'http://www.sitemaps.org/schemas/sitemap/0.9' );
		$nodes = $doc->xpath( '//s:loc' );
		if ( ! $nodes ) {
			$nodes = $doc->xpath( '//loc' );
		}
		foreach ( (array) $nodes as $loc ) {
			$url = trim( (string) $loc );
			if ( '' !== $url && preg_match( '#^https?://#i', $url ) ) {
				$urls[] = $url;
			}
			if ( count( $urls ) >= self::MAX_URLS ) {
				break;
			}
		}
		return array(
			'type' => 'sitemapindex' === $root ? 'index' : ( 'urlset' === $root ? 'urlset' : 'invalid' ),
			'urls' => array_values( array_unique( $urls ) ),
		);
	}

	/**
	 * Extract same-host links from HTML (homepage crawl).
	 *
	 * @param string $html HTML.
	 * @param string $base Base URL.
	 * @param string $host Allowed host.
	 * @return string[]
	 */
	public static function links( string $html, string $base, string $host ): array {
		$links = array();
		if ( ! preg_match_all( '/<a\s[^>]*href\s*=\s*["\']([^"\'#]+)/i', $html, $m ) ) {
			return $links;
		}
		foreach ( $m[1] as $href ) {
			$href = html_entity_decode( trim( $href ), ENT_QUOTES );
			if ( preg_match( '#^(mailto|tel|javascript|data):#i', $href ) ) {
				continue;
			}
			$abs = \WP_Http::make_absolute_url( $href, $base );
			if ( strtolower( (string) wp_parse_url( $abs, PHP_URL_HOST ) ) === strtolower( $host ) ) {
				$links[] = strtok( $abs, '#' );
			}
		}
		return array_values( array_unique( array_filter( $links ) ) );
	}
}
