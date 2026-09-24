<?php
/**
 * Get cart tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Cart;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Cart_Service_Interface;
use WoassistcartAi\Exceptions\Cart_Exception;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the shopper's own WooCommerce cart. Prices are live.
 *
 * @since 0.5.0
 */
final class Get_Cart_Tool extends Abstract_Tool {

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
		return 'get_cart';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Read the shopper\'s current WooCommerce cart. Prices and stock are live. Never invent line items or totals.';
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
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $args, $context );

		try {
			return Cart_Tool_Response::cart( $this->cart->get_cart() );
		} catch ( Cart_Exception $exception ) {
			return Cart_Tool_Response::from_exception( $exception );
		}
	}
}
