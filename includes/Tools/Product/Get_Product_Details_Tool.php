<?php
/**
 * Product retrieval tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Product;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Returns one catalog-visible product. Invalid IDs are not found.
 *
 * @since 0.3.0
 */
final class Get_Product_Details_Tool extends Abstract_Tool {

	/**
	 * Product service.
	 *
	 * @since 0.3.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Product_Service_Interface $products Product service.
	 */
	public function __construct( Product_Service_Interface $products ) {
		$this->products = $products;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'get_product_details';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Retrieve one WooCommerce product by ID. Use only IDs previously returned by search_products. Invalid or hidden IDs return not_found. Never invent a product.';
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
		$product = $this->products->get_product( $this->absint_arg( $args, 'product_id' ) );

		if ( ! $product ) {
			return Tool_Result::not_found( 'That product is not available. Do not invent details for it.' );
		}

		return Tool_Result::ok(
			array( 'product' => $product->to_array() ),
			array( $product->ref )
		);
	}
}
