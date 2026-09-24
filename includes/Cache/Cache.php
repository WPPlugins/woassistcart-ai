<?php
/**
 * Cache facade.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Cache;

use WoassistcartAi\Contracts\Cache_Interface;
use WoassistcartAi\Contracts\Cache_Store_Interface;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * One cache API over the object cache and transients.
 *
 * The dividing line for what may be cached is authority, not cost: if a wrong
 * value costs the store money or a customer's trust — a price, a stock level, a
 * cart total, an order status — it is never cached here. Services that read
 * those values are constructed without a cache at all.
 *
 * @since 0.2.0
 */
final class Cache implements Cache_Interface {

	/**
	 * Non-persistent store.
	 *
	 * @since 0.2.0
	 * @var Cache_Store_Interface
	 */
	private Cache_Store_Interface $object_store;

	/**
	 * Persistent store.
	 *
	 * @since 0.2.0
	 * @var Cache_Store_Interface
	 */
	private Cache_Store_Interface $transient_store;

	/**
	 * Key builder.
	 *
	 * @since 0.2.0
	 * @var Cache_Key_Builder
	 */
	private Cache_Key_Builder $keys;

	/**
	 * Settings, for the namespace version and the kill switch.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Cache_Store_Interface $object_store    Non-persistent store.
	 * @param Cache_Store_Interface $transient_store Persistent store.
	 * @param Cache_Key_Builder     $keys            Key builder.
	 * @param Settings              $settings        Settings.
	 */
	public function __construct(
		Cache_Store_Interface $object_store,
		Cache_Store_Interface $transient_store,
		Cache_Key_Builder $keys,
		Settings $settings
	) {
		$this->object_store    = $object_store;
		$this->transient_store = $transient_store;
		$this->keys            = $keys;
		$this->settings        = $settings;
	}

	/**
	 * Reads a cached value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group         Cache group.
	 * @param string $key           Key within the group.
	 * @param mixed  $default_value Value returned on a miss.
	 * @return mixed
	 */
	public function get( string $group, string $key, mixed $default_value = null ): mixed {
		if ( ! $this->is_enabled( $group ) ) {
			return $default_value;
		}

		$namespaced = $this->namespaced_key( $group, $key );

		$found = false;
		$value = $this->object_store->get( $namespaced, $found );

		if ( $found ) {
			return $value;
		}

		$found = false;
		$value = $this->transient_store->get( $namespaced, $found );

		return $found ? $value : $default_value;
	}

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
	public function set( string $group, string $key, mixed $value, int $ttl, bool $persistent = false ): bool {
		if ( ! $this->is_enabled( $group ) ) {
			return false;
		}

		$namespaced = $this->namespaced_key( $group, $key );
		$ttl        = $this->ttl( $ttl, $group, $key );

		if ( $persistent ) {
			return $this->transient_store->set( $namespaced, $value, $ttl );
		}

		return $this->object_store->set( $namespaced, $value, $ttl );
	}

	/**
	 * Deletes a cached value from both stores.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group Cache group.
	 * @param string $key   Key within the group.
	 * @return bool
	 */
	public function delete( string $group, string $key ): bool {
		$namespaced = $this->namespaced_key( $group, $key );

		$object    = $this->object_store->delete( $namespaced );
		$transient = $this->transient_store->delete( $namespaced );

		return $object || $transient;
	}

	/**
	 * Invalidates every key by bumping the namespace version.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->settings->bump_cache_version();
	}

	/**
	 * Whether caching is active for a group.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group Cache group.
	 * @return bool
	 */
	private function is_enabled( string $group ): bool {
		/**
		 * Filters whether caching is active for a group.
		 *
		 * @since 0.2.0
		 *
		 * @param bool   $enabled Whether caching is active.
		 * @param string $group   Cache group.
		 */
		return (bool) apply_filters( 'woassistcart_ai_cache_enabled', true, $group );
	}

	/**
	 * Resolves the effective TTL.
	 *
	 * @since 0.2.0
	 *
	 * @param int    $ttl   Requested TTL in seconds.
	 * @param string $group Cache group.
	 * @param string $key   Key within the group.
	 * @return int
	 */
	private function ttl( int $ttl, string $group, string $key ): int {
		/**
		 * Filters a cache entry's lifetime.
		 *
		 * @since 0.2.0
		 *
		 * @param int    $ttl   Lifetime in seconds.
		 * @param string $group Cache group.
		 * @param string $key   Key within the group.
		 */
		$filtered = (int) apply_filters( 'woassistcart_ai_cache_ttl', $ttl, $group, $key );

		return max( 0, $filtered );
	}

	/**
	 * Builds the namespaced key for a group and key pair.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group Cache group.
	 * @param string $key   Key within the group.
	 * @return string
	 */
	private function namespaced_key( string $group, string $key ): string {
		return $this->keys->build( $group, $key, $this->settings->cache_version() );
	}
}
