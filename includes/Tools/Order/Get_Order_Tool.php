<?php
/**
 * Get order tool.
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
 * Reads one owned order. Ownership is re-checked server-side every time.
 *
 * @since 0.7.0
 */
final class Get_Order_Tool extends Abstract_Tool {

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
		return 'get_order';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Read one of the current shopper\'s orders: status, date, items, total, payment status, shipping and tracking when available. When the shopper quotes an order number or ID such as #4343, pass that value as order_number even if a different order was already shown. Ownership is checked server-side. Omit both arguments only when they ask for the latest order and did not quote a number. Never pass customer_id.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'order_id'     => array(
					'type'        => 'integer',
					'minimum'     => 0,
					'default'     => 0,
					'description' => 'Numeric order ID. 0 or omit when using order_number, or for the latest owned order.',
				),
				'order_number' => array(
					'type'        => 'string',
					'maxLength'   => 64,
					'description' => 'Shopper-facing order number, with or without #. Use this when they quote an order number.',
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		try {
			$number = isset( $args['order_number'] ) ? trim( (string) $args['order_number'] ) : '';
			$order  = $this->orders->get_for_actor( $context, $this->absint_arg( $args, 'order_id' ), $number );

			return Order_Tool_Response::order( $order );
		} catch ( Order_Exception $exception ) {
			return Order_Tool_Response::from_exception( $exception );
		}
	}
}
