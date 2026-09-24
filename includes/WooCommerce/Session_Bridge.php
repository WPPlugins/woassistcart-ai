<?php
/**
 * WooCommerce session bridge.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\Contracts\Session_Bridge_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * The only place the plugin's session layer touches WooCommerce.
 *
 * Conversations live in the plugin's own tables; WooCommerce's session holds
 * nothing but the pointer. That split buys free session continuity across page
 * loads and cart merging on login, while keeping the transcript queryable —
 * which the admin conversation viewer and the analytics screens both need and
 * a serialized session blob could never support.
 *
 * @since 0.2.0
 */
final class Session_Bridge implements Session_Bridge_Interface {

	/**
	 * Session key holding the conversation UUID.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const POINTER_KEY = 'woassistcart_ai_conversation';

	/**
	 * Whether a WooCommerce session is available in this request.
	 *
	 * On a plain `wp-json` request WooCommerce leaves both `WC()->session` and
	 * `WC()->cart` null, so this is false far more often than it looks.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		if ( ! function_exists( 'WC' ) ) {
			return false;
		}

		$wc = WC();

		return isset( $wc->session ) && $wc->session instanceof \WC_Session;
	}

	/**
	 * Returns WooCommerce's own customer/session identifier.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_customer_id(): string {
		if ( ! $this->is_available() ) {
			return '';
		}

		return (string) WC()->session->get_customer_id();
	}

	/**
	 * Reads the stored conversation pointer.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_conversation_pointer(): string {
		if ( ! $this->is_available() ) {
			return '';
		}

		$pointer = WC()->session->get( self::POINTER_KEY, '' );

		return is_string( $pointer ) ? $pointer : '';
	}

	/**
	 * Stores the conversation pointer.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return void
	 */
	public function set_conversation_pointer( string $conversation_uuid ): void {
		if ( ! $this->is_available() ) {
			return;
		}

		WC()->session->set( self::POINTER_KEY, $conversation_uuid );
	}

	/**
	 * Clears the conversation pointer.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function clear_conversation_pointer(): void {
		if ( ! $this->is_available() ) {
			return;
		}

		WC()->session->set( self::POINTER_KEY, '' );
	}

	/**
	 * Returns the store's currency code.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_currency(): string {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
	}
}
