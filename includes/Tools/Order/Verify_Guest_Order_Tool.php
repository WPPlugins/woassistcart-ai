<?php
/**
 * Verify guest order tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Order;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Order_Service_Interface;
use WoassistcartAi\Exceptions\Order_Exception;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Proves guest ownership before any order data is returned.
 *
 * @since 0.7.0
 */
final class Verify_Guest_Order_Tool extends Abstract_Tool {

	/**
	 * Orders.
	 *
	 * @since 0.7.0
	 * @var Order_Service_Interface
	 */
	private Order_Service_Interface $orders;

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param Order_Service_Interface $orders Orders.
	 */
	public function __construct( Order_Service_Interface $orders ) {
		$this->orders = $orders;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'verify_guest_order';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'For guest shoppers only. Confirm an order number and the billing email used at checkout before reading that order. WooCommerce checks ownership. Never repeat the billing email in your reply. Do not pass customer_id.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'order_number', 'email' ),
			'properties'           => array(
				'order_number' => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 64,
				),
				'email'        => array(
					'type'      => 'string',
					'minLength' => 3,
					'maxLength' => 100,
				),
				'order_key'    => array(
					'type'      => 'string',
					'maxLength' => 64,
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		$number = isset( $args['order_number'] ) ? (string) $args['order_number'] : '';
		$email  = isset( $args['email'] ) ? (string) $args['email'] : '';
		$key    = isset( $args['order_key'] ) ? (string) $args['order_key'] : '';

		try {
			$order = $this->orders->verify_guest_order( $context, $number, $email, $key );

			return Order_Tool_Response::order(
				$order,
				'Guest ownership was verified for this order only. Copy facts from the payload. Do not invent other orders.'
			);
		} catch ( Order_Exception $exception ) {
			return Order_Tool_Response::from_exception( $exception );
		}
	}
}
