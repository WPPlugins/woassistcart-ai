<?php
/**
 * Service container.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi;

use WoassistcartAi\Exceptions\Configuration_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Small lazy service locator.
 *
 * Deliberately not a full dependency-injection framework: a commercial
 * WooCommerce plugin should not ship Symfony DI into a store's request cycle.
 * Factories are closures, resolution is lazy, and results are memoized.
 *
 * @since 0.2.0
 */
final class Container {

	/**
	 * Registered factories keyed by service ID.
	 *
	 * @since 0.2.0
	 * @var array<string,callable>
	 */
	private array $factories = array();

	/**
	 * Resolved instances keyed by service ID.
	 *
	 * @since 0.2.0
	 * @var array<string,mixed>
	 */
	private array $instances = array();

	/**
	 * Service IDs currently being resolved, used to detect circular wiring.
	 *
	 * @since 0.2.0
	 * @var array<string,bool>
	 */
	private array $resolving = array();

	/**
	 * Registers a factory.
	 *
	 * @since 0.2.0
	 *
	 * @param string   $id      Service ID.
	 * @param callable $factory Receives the container and returns the service.
	 * @return void
	 */
	public function set( string $id, callable $factory ): void {
		$this->factories[ $id ] = $factory;

		unset( $this->instances[ $id ] );
	}

	/**
	 * Whether a service is registered.
	 *
	 * @since 0.2.0
	 *
	 * @param string $id Service ID.
	 * @return bool
	 */
	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] );
	}

	/**
	 * Resolves a service.
	 *
	 * @since 0.2.0
	 *
	 * @param string $id Service ID.
	 * @return mixed
	 * @throws Configuration_Exception When the service is unknown or circular.
	 */
	public function get( string $id ): mixed {
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new Configuration_Exception(
				sprintf( 'Unknown service "%s".', esc_html( $id ) )
			);
		}

		if ( isset( $this->resolving[ $id ] ) ) {
			throw new Configuration_Exception(
				sprintf( 'Circular dependency detected while resolving "%s".', esc_html( $id ) )
			);
		}

		$this->resolving[ $id ] = true;

		try {
			$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
		} finally {
			unset( $this->resolving[ $id ] );
		}

		return $this->instances[ $id ];
	}

	/**
	 * Wraps an existing factory so an add-on can decorate a core service.
	 *
	 * @since 0.2.0
	 *
	 * @param string   $id        Service ID.
	 * @param callable $decorator Receives the resolved service and the container.
	 * @return void
	 * @throws Configuration_Exception When the service is unknown.
	 */
	public function extend( string $id, callable $decorator ): void {
		if ( ! isset( $this->factories[ $id ] ) ) {
			throw new Configuration_Exception(
				sprintf( 'Cannot extend unknown service "%s".', esc_html( $id ) )
			);
		}

		$previous = $this->factories[ $id ];

		$this->set(
			$id,
			static function ( Container $container ) use ( $previous, $decorator ) {
				return $decorator( $previous( $container ), $container );
			}
		);
	}

	/**
	 * Returns every registered service ID.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array_keys( $this->factories );
	}
}
