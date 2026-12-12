<?php
/**
 * Minimal robots.txt support.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Knowledge\Crawl;

defined( 'ABSPATH' ) || exit;

/**
 * Parses Disallow/Allow rules for "*" and "BoltChatBot" groups.
 */
final class Robots {

	/**
	 * Rules: list of [allow(bool), pattern].
	 *
	 * @var array<int, array{0: bool, 1: string}>
	 */
	private array $rules = array();

	/**
	 * Constructor.
	 *
	 * @param string $content robots.txt body.
	 */
	public function __construct( string $content ) {
		$groups  = array();
		$agents  = array();
		$in_rule = false;
		foreach ( preg_split( '/\r?\n/', $content ) ?: array() as $line ) {
			$line = trim( (string) preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $field, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$field                 = strtolower( $field );
			if ( 'user-agent' === $field ) {
				if ( $in_rule ) {
					$agents  = array();
					$in_rule = false;
				}
				$agents[] = strtolower( $value );
				continue;
			}
			if ( in_array( $field, array( 'allow', 'disallow' ), true ) ) {
				$in_rule = true;
				foreach ( $agents as $agent ) {
					$groups[ $agent ][] = array( 'allow' === $field, $value );
				}
			}
		}
		$specific    = $groups['boltchatbot'] ?? null;
		$this->rules = $specific ?? ( $groups['*'] ?? array() );
	}

	/**
	 * Whether a path may be fetched. Longest matching rule wins; Allow wins ties.
	 *
	 * @param string $path Path with query.
	 */
	public function allowed( string $path ): bool {
		$best     = -1;
		$decision = true;
		foreach ( $this->rules as $rule ) {
			list( $allow, $pattern ) = $rule;
			if ( '' === $pattern ) {
				continue; // "Disallow:" with no value allows everything.
			}
			$regex = '#^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $pattern, '#' ) ) . '#';
			if ( preg_match( $regex, $path ) ) {
				$len = strlen( $pattern );
				if ( $len > $best || ( $len === $best && $allow ) ) {
					$best     = $len;
					$decision = $allow;
				}
			}
		}
		return $decision;
	}
}
