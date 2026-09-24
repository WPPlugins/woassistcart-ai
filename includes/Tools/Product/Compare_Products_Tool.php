<?php
/**
 * Compare products tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Product;

use WoassistcartAi\Comparison\Product_Comparer;
use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Side-by-side comparison of catalog-visible products.
 *
 * @since 0.4.0
 */
final class Compare_Products_Tool extends Abstract_Tool {

	/**
	 * Comparer.
	 *
	 * @since 0.4.0
	 * @var Product_Comparer
	 */
	private Product_Comparer $comparer;

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 *
	 * @param Product_Comparer $comparer Comparer.
	 */
	public function __construct( Product_Comparer $comparer ) {
		$this->comparer = $comparer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'compare_products';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Compare 2 to 4 WooCommerce products by ID. Use only IDs previously returned by search or recommend. Invalid IDs are omitted. Empty fields mean the information is unavailable.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'product_ids' ),
			'properties'         => array(
				'product_ids' => array(
					'type'     => 'array',
					'minItems' => 2,
					'maxItems' => 2,
					'items'    => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 2147483647,
					),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $context );

		$ids    = isset( $args['product_ids'] ) && is_array( $args['product_ids'] ) ? $args['product_ids'] : array();
		$result = $this->comparer->compare( $ids );

		if ( array() === $result['products'] ) {
			return Tool_Result::empty(
				$result,
				array(),
				'Not enough valid catalog products to compare. Do not invent a comparison.'
			);
		}

		$refs = isset( $result['refs'] ) && is_array( $result['refs'] ) ? $result['refs'] : array();

		return Tool_Result::ok(
			$result,
			array_values( array_filter( $refs, 'is_string' ) ),
			array(
				'compared' => count( $result['products'] ),
				'omitted'  => $result['omitted'],
			)
		);
	}
}
