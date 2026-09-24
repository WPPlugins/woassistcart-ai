<?php
/**
 * Clear cart tool.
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
 * Empties the shopper's WooCommerce cart.
 *
 * @since 0.5.0
 */
final class Clear_Cart_Tool extends Abstract_Mutating_Tool {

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
		return 'clear_cart';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Empty the shopper\'s WooCommerce cart. Requires confirmation. Does not place or cancel orders.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'          => array(),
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
		unset( $args, $context );

		try {
			return Cart_Tool_Response::preview( $this->cart->preview_clear() );
		} catch ( Cart_Exception $exception ) {
			return Cart_Tool_Response::from_exception( $exception );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $args, $context );

		try {
			return Cart_Tool_Response::cart( $this->cart->clear(), 'Cart emptied.' );
		} catch ( Cart_Exception $exception ) {
			return Cart_Tool_Response::from_exception( $exception );
		}
	}
}
