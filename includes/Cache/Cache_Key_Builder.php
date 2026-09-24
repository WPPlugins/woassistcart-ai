<?php
/**
 * Cache key construction.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Builds namespaced, length-safe cache keys.
 *
 * Keys carry a version segment so a plugin update can invalidate everything
 * atomically without a mass delete. Callers on multi-language or
 * multi-currency stores must include locale and currency in the key, because a
 * cached value keyed without them is a real and well-known source of bugs with
 * WPML, Polylang and currency switchers installed.
 *
 * @since 0.2.0
 */
final class Cache_Key_Builder {

	/**
	 * Shared key prefix.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const PREFIX = 'woassistcart-ai';

	/**
	 * Builds a fully namespaced key.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group   Cache group.
	 * @param string $key     Caller-supplied key material.
	 * @param int    $version Cache namespace version.
	 * @return string
	 */
	public function build( string $group, string $key, int $version ): string {
		$group = sanitize_key( $group );
		$hash  = md5( $key );

		// Transient keys are stored as option names, so the result stays well
		// inside the 191-character index limit.
		return sprintf( '%s_v%d_%s_%s', self::PREFIX, max( 1, $version ), $group, $hash );
	}

	/**
	 * Returns the object-cache group name for a logical group.
	 *
	 * @since 0.2.0
	 *
	 * @param string $group Cache group.
	 * @return string
	 */
	public function group( string $group ): string {
		return self::PREFIX . '_' . sanitize_key( $group );
	}
}
