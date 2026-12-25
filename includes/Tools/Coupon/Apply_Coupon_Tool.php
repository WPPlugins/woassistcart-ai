<?php
/**
 * Apply coupon tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Coupon;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Cart_Service_Interface;
use WoassistcartAi\Exceptions\Cart_Exception;
use WoassistcartAi\Tools\Abstract_Mutating_Tool;
use WoassistcartAi\Tools\Cart\Cart_Tool_Response;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Applies an existing WooCommerce coupon after confirmation. Never creates coupons.
 *
 * @since 1.0.9
 */
final class Apply_Coupon_Tool extends Abstract_Mutating_Tool {

	/**
	 * Cart service.
	 *
	 * @since 1.0.9
	 * @var Cart_Service_Interface
	 */
	private Cart_Service_Interface $cart;

	/**
	 * Constructor.
	 *
	 * @since 1.0.9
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
		return 'apply_coupon';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Apply an existing WooCommerce coupon code to the shopper cart. The code must already exist in WooCommerce. Never create a coupon. The shopper must confirm.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'code' ),
			'properties'          => array(
				'code' => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 40,
				),
			),
		);
	}

	/**
	 * Live confirmation preview. Does not mutate the cart.
	 *
	 * @since 1.0.9
	 *
	 * @param array<string,mixed>      $args    Args.
	 * @param Agent_Context_Interface $context Context.
	 * @return Tool_Result
	 */
	public function preview( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $context );

		try {
			return Cart_Tool_Response::preview( $this->cart->preview_apply_coupon( $this->code( $args ) ) );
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
			return Cart_Tool_Response::cart( $this->cart->apply_coupon( $this->code( $args ) ) );
		} catch ( Cart_Exception $exception ) {
			return Cart_Tool_Response::from_exception( $exception );
		}
	}

	/**
	 * Coupon code argument.
	 *
	 * @since 1.0.9
	 *
	 * @param array<string,mixed> $args Args.
	 * @return string
	 */
	private function code( array $args ): string {
		return isset( $args['code'] ) ? (string) $args['code'] : '';
	}
}
