<?php
/**
 * Object cache store.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Cache;

use WoassistcartAi\Contracts\Cache_Store_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Request- or minutes-scoped values held in `wp_cache_*`.
 *
 * On a store with Redis or Memcached this is effectively free; on a store
 * without one it degrades to per-request memory, which is still a win because a
 * single agent turn may read the same product several times.
 *
 * @since 0.2.0
 */
final class Object_Cache_Store implements Cache_Store_Interface {

	/**
	 * Object cache group.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private string $group;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group Object cache group.
	 */
	public function __construct( string $group = 'woassistcart-ai' ) {
		$this->group = $group;
	}

	/**
	 * Reads a raw value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key   Fully namespaced key.
	 * @param bool   $found Set to true when the key existed.
	 * @return mixed
	 */
	public function get( string $key, bool &$found ): mixed {
		$found = false;

		$value = wp_cache_get( $key, $this->group, false, $found );

		return false === $found ? null : $value;
	}

	/**
	 * Writes a raw value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key   Fully namespaced key.
	 * @param mixed  $value Serializable value.
	 * @param int    $ttl   Lifetime in seconds.
	 * @return bool
	 */
	public function set( string $key, mixed $value, int $ttl ): bool {
		return (bool) wp_cache_set( $key, $value, $this->group, max( 0, $ttl ) );
	}

	/**
	 * Deletes a raw value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key Fully namespaced key.
	 * @return bool
	 */
	public function delete( string $key ): bool {
		return (bool) wp_cache_delete( $key, $this->group );
	}
}
