<?php
/**
 * Tiny service container.
 *
 * @package StackBolt\BoltChat
 */

namespace StackBolt\BoltChat\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Holds shared services. Factories run once, on first use.
 */
final class Container {

	/**
	 * Factories keyed by service id.
	 *
	 * @var array<string, callable(Container): mixed>
	 */
	private array $factories = array();

	/**
	 * Built services keyed by service id.
	 *
	 * @var array<string, mixed>
	 */
	private array $instances = array();

	/**
	 * Register a lazily built shared service.
	 *
	 * @param string                    $id      Service id, usually a class name.
	 * @param callable(Container): mixed $factory Builds the service.
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	/**
	 * Whether a service is registered.
	 *
	 * @param string $id Service id.
	 */
	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] ) || array_key_exists( $id, $this->instances );
	}

	/**
	 * Get a service, building it on first use.
	 *
	 * @param string $id Service id.
	 * @return mixed
	 * @throws \OutOfBoundsException When the id is unknown.
	 */
	public function get( string $id ) {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}
		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new \OutOfBoundsException( sprintf( 'Unknown BoltChat service "%s".', esc_html( $id ) ) );
		}
		$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
		return $this->instances[ $id ];
	}
}
