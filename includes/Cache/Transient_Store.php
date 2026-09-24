<?php
/**
 * Transient cache store.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Cache;

use WoassistcartAi\Contracts\Cache_Store_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Values that must survive a request even without a persistent object cache.
 *
 * @since 0.2.0
 */
final class Transient_Store implements Cache_Store_Interface {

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
		$value = get_transient( $key );

		$found = false !== $value;

		return $found ? $value : null;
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
		return set_transient( $key, $value, max( 0, $ttl ) );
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
		return delete_transient( $key );
	}
}
