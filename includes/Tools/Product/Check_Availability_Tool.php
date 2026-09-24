<?php
/**
 * Availability tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Product;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Stock_Service_Interface;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Live stock and price for a visible product or variation.
 *
 * @since 0.3.0
 */
final class Check_Availability_Tool extends Abstract_Tool {

	/**
	 * Stock service.
	 *
	 * @since 0.3.0
	 * @var Stock_Service_Interface
	 */
	private Stock_Service_Interface $stock;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Stock_Service_Interface $stock Stock service.
	 */
	public function __construct( Stock_Service_Interface $stock ) {
		$this->stock = $stock;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'check_availability';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Read live WooCommerce price and stock for a product or variation ID. Never guess stock or price.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'product_id' ),
			'properties'         => array(
				'product_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 2147483647,
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $context );

		$availability = $this->stock->get_availability( $this->absint_arg( $args, 'product_id' ) );

		if ( ! $availability ) {
			return Tool_Result::not_found( 'Availability is not available for that item.' );
		}

		return Tool_Result::ok(
			array( 'availability' => $availability->to_array() ),
			array( $availability->ref )
		);
	}
}
