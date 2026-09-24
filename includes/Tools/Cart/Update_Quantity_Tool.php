<?php
/**
 * Update cart quantity tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Cart;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Cart_Service_Interface;
use WoassistcartAi\Exceptions\Cart_Exception;
use WoassistcartAi\Tools\Abstract_Mutating_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Changes quantity on a line in the shopper's own cart.
 *
 * @since 0.5.0
 */
final class Update_Quantity_Tool extends Abstract_Mutating_Tool {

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
	public function get_name(): string {
		return 'update_quantity';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Change the quantity of an existing cart line. cart_item_key must come from get_cart. WooCommerce re-checks stock. Do not send a price.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'cart_item_key', 'quantity' ),
			'properties'          => array(
				'cart_item_key' => array(
					'type'      => 'string',
					'minLength' => 16,
					'maxLength' => 64,
					'pattern'   => '^[a-zA-Z0-9]+$',
				),
				'quantity'      => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 99,
				),
			),
		);
	}

	/**
	 * Preview.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string,mixed>      $args    Args.
	 * @param Agent_Context_Interface $context Context.
	 * @return Tool_Result
	 */
	public function preview( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $context );

		try {
			return Cart_Tool_Response::preview(
				$this->cart->preview_update(
					(string) ( $args['cart_item_key'] ?? '' ),
					isset( $args['quantity'] ) ? (int) $args['quantity'] : 0
				)
			);
		} catch ( Cart_Exception $exception ) {
			return Cart_Tool_Response::from_exception( $exception );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $context );

		try {
			return Cart_Tool_Response::cart(
				$this->cart->update_quantity(
					(string) ( $args['cart_item_key'] ?? '' ),
					isset( $args['quantity'] ) ? (int) $args['quantity'] : 0
				),
				'Quantity updated. Copy prices from the cart payload.'
			);
		} catch ( Cart_Exception $exception ) {
			return Cart_Tool_Response::from_exception( $exception );
		}
	}
}
