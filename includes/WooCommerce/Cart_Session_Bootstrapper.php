<?php
/**
 * REST cart session bootstrapper.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Loads WC()->session and WC()->cart on REST requests and hydrates the cart.
 *
 * @since 0.5.0
 */
final class Cart_Session_Bootstrapper {

	/**
	 * Whether this request already booted.
	 *
	 * @since 0.5.0
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Ensures cart and session exist, then hydrates lines from the session.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public function boot(): bool {
		if ( $this->booted ) {
			return $this->is_ready();
		}

		$this->maybe_use_cart_token();

		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}

		if ( ! $this->is_ready() ) {
			return false;
		}

		WC()->cart->get_cart();
		$this->booted = true;

		return true;
	}

	/**
	 * Whether WooCommerce cart APIs are usable.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public function is_ready(): bool {
		if ( ! function_exists( 'WC' ) ) {
			return false;
		}

		$wc = WC();

		return isset( $wc->cart ) && $wc->cart instanceof \WC_Cart;
	}

	/**
	 * Optionally swaps in the Store API session handler when a Cart-Token is present.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	private function maybe_use_cart_token(): void {
		$token = isset( $_SERVER['HTTP_CART_TOKEN'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CART_TOKEN'] ) )
			: '';

		if ( '' === $token ) {
			return;
		}

		$utils = '\\Automattic\\WooCommerce\\StoreApi\\Utilities\\CartTokenUtils';

		if ( ! class_exists( $utils ) || ! is_callable( array( $utils, 'validate_cart_token' ) ) ) {
			return;
		}

		if ( ! $utils::validate_cart_token( $token ) ) {
			return;
		}

		$handler = '\\Automattic\\WooCommerce\\StoreApi\\SessionHandler';

		if ( ! class_exists( $handler ) ) {
			return;
		}

		add_filter(
			'woocommerce_session_handler',
			static fn(): string => $handler
		);
	}
}
