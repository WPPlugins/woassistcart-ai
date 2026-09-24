<?php
/**
 * WooCommerce session bridge contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * The seam between the plugin's session layer and WooCommerce's own session.
 *
 * This exists so that only the `WoassistcartAi\WooCommerce` namespace ever references a
 * `WC_*` class or a `wc_*` function. Everything above it depends on this
 * interface, which is what keeps the session and agent layers unit-testable
 * without a WordPress or WooCommerce bootstrap.
 *
 * @since 0.2.0
 */
interface Session_Bridge_Interface {

	/**
	 * Whether a WooCommerce session is available in the current request.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Returns WooCommerce's own customer/session identifier.
	 *
	 * @since 0.2.0
	 *
	 * @return string Empty string when no session exists.
	 */
	public function get_customer_id(): string;

	/**
	 * Reads the stored conversation pointer.
	 *
	 * The transcript itself lives in the plugin's own tables; only the pointer
	 * is kept in WooCommerce's session, which buys session continuity across
	 * page loads and cart merging on login for free.
	 *
	 * @since 0.2.0
	 *
	 * @return string Conversation UUID, or an empty string.
	 */
	public function get_conversation_pointer(): string;

	/**
	 * Stores the conversation pointer.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return void
	 */
	public function set_conversation_pointer( string $conversation_uuid ): void;

	/**
	 * Clears the conversation pointer.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function clear_conversation_pointer(): void;

	/**
	 * Returns the store's currency code.
	 *
	 * @since 0.2.0
	 *
	 * @return string Empty string when WooCommerce cannot tell us.
	 */
	public function get_currency(): string;
}
