<?php
/**
 * Idempotency store.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Replay cache for mutating tool results.
 *
 * @since 0.5.0
 */
interface Idempotency_Store_Interface {

	/**
	 * Returns a stored result, or null.
	 *
	 * @since 0.5.0
	 *
	 * @param string $key Idempotency key.
	 * @return array<string,mixed>|null
	 */
	public function get( string $key ): ?array;

	/**
	 * Stores a result.
	 *
	 * @since 0.5.0
	 *
	 * @param string              $key    Key.
	 * @param string              $tool   Tool name.
	 * @param array<string,mixed> $result Result payload.
	 * @return void
	 */
	public function put( string $key, string $tool, array $result ): void;
}
