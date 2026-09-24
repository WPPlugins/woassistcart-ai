<?php
/**
 * Cache store contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * A single physical cache backend behind Cache_Interface.
 *
 * @since 0.2.0
 */
interface Cache_Store_Interface {

	/**
	 * Reads a raw value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key Fully namespaced key.
	 * @param bool   $found Set by reference to true when the key existed.
	 * @return mixed
	 */
	public function get( string $key, bool &$found ): mixed;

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
	public function set( string $key, mixed $value, int $ttl ): bool;

	/**
	 * Deletes a raw value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $key Fully namespaced key.
	 * @return bool
	 */
	public function delete( string $key ): bool;
}
