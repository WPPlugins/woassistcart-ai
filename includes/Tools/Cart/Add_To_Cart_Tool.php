<?php
/**
 * Add to cart tool.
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
 * Stages/executes add-to-cart. Price and stock are never taken from the model.
 *
 * @since 0.5.0
 */
final class Add_To_Cart_Tool extends Abstract_Mutating_Tool {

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
		return 'add_to_cart';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Add a catalog product to the WooCommerce cart. Use a product_id from search. For variable products pass variation_id or attributes (e.g. pa_color=black). Quantity defaults to 1. Do not send a price. WooCommerce re-checks stock and purchasability.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'product_id' ),
			'properties'          => array(
				'product_id'   => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 2147483647,
				),
				'quantity'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 99,
					'default' => 1,
				),
				'variation_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 2147483647,
				),
				'attributes'   => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'      => 'string',
						'maxLength' => 80,
					),
				),
			),
		);
	}

	/**
	 * Live confirmation preview. Does not mutate the cart.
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
			return Cart_Tool_Response::preview( $this->cart->preview_add( ...$this->normalized( $args ) ) );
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
			$cart = $this->cart->add_item( ...$this->normalized( $args ) );

			return Cart_Tool_Response::cart( $cart, 'Item added. Copy prices from the cart payload.' );
		} catch ( Cart_Exception $exception ) {
			return Cart_Tool_Response::from_exception( $exception );
		}
	}

	/**
	 * Canonical add arguments. No price field exists.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string,mixed> $args Args.
	 * @return array{0:int,1:int,2:int,3:array<string,string>}
	 */
	private function normalized( array $args ): array {
		$attributes = array();

		if ( isset( $args['attributes'] ) && is_array( $args['attributes'] ) ) {
			foreach ( $args['attributes'] as $key => $value ) {
				$attributes[ (string) $key ] = (string) $value;
			}
		}

		return array(
			$this->absint_arg( $args, 'product_id' ),
			isset( $args['quantity'] ) ? max( 1, (int) $args['quantity'] ) : 1,
			$this->absint_arg( $args, 'variation_id' ),
			$attributes,
		);
	}
}
