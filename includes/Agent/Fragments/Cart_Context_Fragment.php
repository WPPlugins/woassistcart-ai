<?php
/**
 * Cart context prompt fragment.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Fragments;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Cart_Service_Interface;
use WoassistcartAi\Contracts\Prompt_Fragment_Interface;
use WoassistcartAi\Exceptions\Cart_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Fresh cart snapshot each turn. Never taken from conversation history.
 *
 * @since 0.5.0
 */
final class Cart_Context_Fragment implements Prompt_Fragment_Interface {

	/**
	 * Cart service.
	 *
	 * @since 0.5.0
	 * @var Cart_Service_Interface
	 */
	private Cart_Service_Interface $cart;

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Service_Interface $cart Cart.
	 */
	public function __construct( Cart_Service_Interface $cart ) {
		$this->cart = $cart;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_order(): int {
		return 50;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( Agent_Context_Interface $context ): string {
		unset( $context );

		try {
			$cart  = $this->cart->get_cart();
			$lines = array();

			foreach ( $cart->items as $item ) {
				$lines[] = sprintf(
					'- %1$s x%2$d key=%3$s ref=%4$s price=%5$s',
					$item->name,
					$item->quantity,
					$item->key,
					$item->ref,
					$item->price ? $item->price->formatted : 'unavailable'
				);
			}

			$body = array() === $lines ? 'empty' : implode( "\n", $lines );

			$shipping = '';

			if ( is_array( $cart->free_shipping ) && ! empty( $cart->free_shipping['message'] ) ) {
				$shipping = "\nFree shipping: " . (string) $cart->free_shipping['message'];
			}

			return "Current cart (live WooCommerce read):\n" . $body . "\nItem count: " . $cart->item_count . '. Totals must be copied from get_cart, never calculated.' . $shipping;
		} catch ( Cart_Exception $exception ) {
			unset( $exception );

			return 'Current cart: unavailable on this request. Call get_cart before describing cart contents.';
		}
	}
}
