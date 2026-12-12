<?php
/**
 * Turns rendered HTML into structured plain text.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge;

defined( 'ABSPATH' ) || exit;

/**
 * DOM-based cleaner tuned for WordPress themes (including Flatsome).
 */
final class HtmlCleaner {

	private const DROP_TAGS = array( 'script', 'style', 'noscript', 'nav', 'header', 'footer', 'aside', 'form', 'iframe', 'svg', 'button', 'select', 'textarea', 'template', 'canvas', 'video', 'audio', 'picture', 'object', 'embed' );

	/**
	 * Default noise selectors: ".class", "#id" or "tag".
	 */
	public const DEFAULT_SELECTORS = array(
		'.cookie-notice',
		'.cmplz-cookiebanner',
		'#cookie-law-info-bar',
		'.screen-reader-text',
		'.skip-link',
		'.breadcrumbs',
		'.woocommerce-breadcrumb',
		'.share-icons',
		'.social-icons',
		'.related',
		'.comments-area',
		'#comments',
		'.header-wrapper',
		'.footer-wrapper',
		'.absolute-footer',
		'#header',
		'#footer',
		'.mfp-hide',
		'.off-canvas',
		'.sidebar',
		'#secondary',
	);

	/**
	 * Clean HTML.
	 *
	 * @param string   $html      HTML.
	 * @param string[] $selectors Extra selectors to drop.
	 * @return array{title: string, text: string, noindex: bool}
	 */
	public static function clean( string $html, array $selectors = array() ): array {
		$result = array(
			'title'   => '',
			'text'    => '',
			'noindex' => false,
		);
		if ( '' === trim( $html ) ) {
			return $result;
		}
		$dom      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$xpath = new \DOMXPath( $dom );

		foreach ( $xpath->query( '//meta[@name="robots"]' ) ?: array() as $meta ) {
			if ( $meta instanceof \DOMElement && false !== stripos( $meta->getAttribute( 'content' ), 'noindex' ) ) {
				$result['noindex'] = true;
			}
		}
		$title_node = $xpath->query( '//title' );
		if ( $title_node && $title_node->length > 0 ) {
			$result['title'] = trim( (string) $title_node->item( 0 )?->textContent );
		}

		foreach ( self::DROP_TAGS as $tag ) {
			self::remove_all( $xpath->query( '//' . $tag ) );
		}
		foreach ( array_merge( self::DEFAULT_SELECTORS, $selectors ) as $selector ) {
			$query = self::selector_to_xpath( (string) $selector );
			if ( null !== $query ) {
				self::remove_all( $xpath->query( $query ) );
			}
		}
		// Hidden elements.
		self::remove_all( $xpath->query( '//*[@hidden or @aria-hidden="true" or contains(translate(@style," ",""),"display:none")]' ) );

		$root = null;
		foreach ( array( '//main', '//*[@role="main"]', '//article', '//*[@id="content"]', '//*[@id="main"]', '//body' ) as $query ) {
			$found = $xpath->query( $query );
			if ( $found && $found->length > 0 ) {
				$root = $found->item( 0 );
				break;
			}
		}
		if ( null === $root ) {
			$root = $dom->documentElement;
		}
		$lines = array();
		if ( $root ) {
			self::walk( $root, $lines );
		}
		$result['text'] = Normalizer::normalize( implode( "\n", array_map( 'trim', $lines ) ) );
		return $result;
	}

	/**
	 * Recursive text extraction with structure markers.
	 *
	 * @param \DOMNode $node  Node.
	 * @param string[] $lines Output lines.
	 */
	private static function walk( \DOMNode $node, array &$lines ): void {
		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof \DOMText ) {
				// Keep single spaces at the edges so "costs <b>$9</b>." stays "costs $9.".
				$text = (string) preg_replace( '/\s+/u', ' ', $child->textContent );
				if ( '' !== $text ) {
					self::append_inline( $lines, $text );
				}
				continue;
			}
			if ( ! $child instanceof \DOMElement ) {
				continue;
			}
			$tag = strtolower( $child->tagName );
			if ( preg_match( '/^h([1-6])$/', $tag, $m ) ) {
				$text = self::inline_text( $child );
				if ( '' !== $text ) {
					$lines[] = '';
					$lines[] = str_repeat( '#', (int) $m[1] ) . ' ' . $text;
					$lines[] = '';
				}
				continue;
			}
			if ( 'li' === $tag ) {
				$text = self::inline_text( $child );
				if ( '' !== $text ) {
					$lines[] = '- ' . $text;
				}
				continue;
			}
			if ( 'tr' === $tag ) {
				$cells = array();
				foreach ( $child->childNodes as $cell ) {
					if ( $cell instanceof \DOMElement && in_array( strtolower( $cell->tagName ), array( 'td', 'th' ), true ) ) {
						$cells[] = self::inline_text( $cell );
					}
				}
				if ( array_filter( $cells ) ) {
					$lines[] = implode( ' | ', $cells );
				}
				continue;
			}
			if ( 'br' === $tag ) {
				$lines[] = '';
				continue;
			}
			if ( 'img' === $tag ) {
				continue;
			}
			$block = in_array( $tag, array( 'p', 'div', 'section', 'article', 'main', 'ul', 'ol', 'table', 'tbody', 'thead', 'blockquote', 'dl', 'dt', 'dd', 'pre', 'figure', 'figcaption', 'details', 'summary' ), true );
			if ( $block ) {
				$lines[] = '';
			}
			self::walk( $child, $lines );
			if ( $block ) {
				$lines[] = '';
			}
		}
	}

	/**
	 * Append inline text to the current line.
	 *
	 * @param string[] $lines Lines.
	 * @param string   $text  Text.
	 */
	private static function append_inline( array &$lines, string $text ): void {
		$last = count( $lines ) - 1;
		if ( $last >= 0 && '' !== $lines[ $last ] && ! str_starts_with( $lines[ $last ], '#' ) && ! str_starts_with( $lines[ $last ], '- ' ) ) {
			$lines[ $last ] = str_replace( '  ', ' ', $lines[ $last ] . $text );
		} elseif ( '' !== trim( $text ) ) {
			$lines[] = ltrim( $text );
		}
	}

	/**
	 * Flattened text of an element.
	 *
	 * @param \DOMElement $el Element.
	 */
	private static function inline_text( \DOMElement $el ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', $el->textContent ) );
	}

	/**
	 * Remove nodes.
	 *
	 * @param \DOMNodeList<\DOMNode>|false $nodes Nodes.
	 */
	private static function remove_all( $nodes ): void {
		if ( ! $nodes ) {
			return;
		}
		$list = array();
		foreach ( $nodes as $node ) {
			$list[] = $node;
		}
		foreach ( $list as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}
	}

	/**
	 * Convert ".class", "#id" or "tag" to XPath.
	 *
	 * @param string $selector Selector.
	 */
	public static function selector_to_xpath( string $selector ): ?string {
		$selector = trim( $selector );
		if ( preg_match( '/^\.([A-Za-z0-9_-]+)$/', $selector, $m ) ) {
			return '//*[contains(concat(" ", normalize-space(@class), " "), " ' . $m[1] . ' ")]';
		}
		if ( preg_match( '/^#([A-Za-z0-9_-]+)$/', $selector, $m ) ) {
			return '//*[@id="' . $m[1] . '"]';
		}
		if ( preg_match( '/^[a-z][a-z0-9]*$/i', $selector ) ) {
			return '//' . strtolower( $selector );
		}
		return null;
	}
}
