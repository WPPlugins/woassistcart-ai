<?php
/**
 * Cache contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * One API over the object cache and the transient store.
 *
 * Authoritative commerce values (price, stock, cart, totals, order status) are
 * never cached. Services that read them are deliberately constructed without a
 * cache collaborator, so the absence of the dependency is the enforcement
 * mechanism rather than a comment asking developers to behave.
 *
 * @since 0.2.0
 */
interface Cache_Interface {

	/**
	 * Reads a cached value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group Cache group, e.g. `catalog`.
	 * @param string $key   Key within the group.
	 * @param mixed  $default_value Value returned on a miss.
	 * @return mixed
	 */
	public function get( string $group, string $key, mixed $default_value = null ): mixed;

	/**
	 * Writes a cached value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group      Cache group.
	 * @param string $key        Key within the group.
	 * @param mixed  $value      Serializable value.
	 * @param int    $ttl        Lifetime in seconds.
	 * @param bool   $persistent Whether the value must survive without a persistent object cache.
	 * @return bool
	 */
	public function set( string $group, string $key, mixed $value, int $ttl, bool $persistent = false ): bool;

	/**
	 * Deletes a cached value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group Cache group.
	 * @param string $key   Key within the group.
	 * @return bool
	 */
	public function delete( string $group, string $key ): bool;

	/**
	 * Invalidates every key in the plugin's cache namespace by bumping its version.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function flush(): void;
}
