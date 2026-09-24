<?php
/**
 * List my orders tool.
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
 * Lists recent orders for the authenticated shopper. No customer_id argument.
 *
 * @since 0.7.0
 */
final class List_My_Orders_Tool extends Abstract_Tool {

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
		return 'list_my_orders';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'List recent orders for the currently signed-in shopper. Do not pass a customer_id. WooCommerce decides which orders belong to this shopper.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $args );

		try {
			return Order_Tool_Response::list( $this->orders->list_for_actor( $context ) );
		} catch ( Order_Exception $exception ) {
			return Order_Tool_Response::from_exception( $exception );
		}
	}
}
