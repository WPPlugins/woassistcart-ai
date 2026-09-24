<?php
/**
 * Remove from cart tool.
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
 * Removes a line from the shopper's own cart.
 *
 * @since 0.5.0
 */
final class Remove_From_Cart_Tool extends Abstract_Mutating_Tool {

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
		return 'remove_from_cart';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Remove one line from the shopper\'s cart. cart_item_key must come from get_cart. Invalid keys are omitted, never guessed.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'cart_item_key' ),
			'properties'          => array(
				'cart_item_key' => array(
					'type'      => 'string',
					'minLength' => 16,
					'maxLength' => 64,
					'pattern'   => '^[a-zA-Z0-9]+$',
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
			return Cart_Tool_Response::preview( $this->cart->preview_remove( (string) ( $args['cart_item_key'] ?? '' ) ) );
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
				$this->cart->remove_item( (string) ( $args['cart_item_key'] ?? '' ) ),
				'Item removed.'
			);
		} catch ( Cart_Exception $exception ) {
			return Cart_Tool_Response::from_exception( $exception );
		}
	}
}
