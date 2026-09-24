<?php
/**
 * Staged-intent store.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Persistence for confirmation intents. Implementations must not execute cart writes.
 *
 * @since 0.5.0
 */
interface Intent_Store_Interface {

	/**
	 * Inserts a pending intent and returns its UUID.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string,mixed> $row Intent fields.
	 * @return string
	 */
	public function create_pending( array $row ): string;

	/**
	 * Finds an intent by UUID.
	 *
	 * @since 0.5.0
	 *
	 * @param string $uuid Intent UUID.
	 * @return array<string,mixed>|null
	 */
	public function find_by_uuid( string $uuid ): ?array;

	/**
	 * Atomically marks a pending, unexpired intent as redeemed.
	 *
	 * @since 0.5.0
	 *
	 * @param string $uuid Intent UUID.
	 * @return bool
	 */
	public function mark_redeemed( string $uuid ): bool;

	/**
	 * Cancels a pending intent.
	 *
	 * @since 0.5.0
	 *
	 * @param string $uuid Intent UUID.
	 * @return bool
	 */
	public function mark_cancelled( string $uuid ): bool;
}
