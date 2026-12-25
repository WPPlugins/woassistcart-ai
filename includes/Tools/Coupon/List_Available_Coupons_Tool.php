<?php
/**
 * List available coupons tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Coupon;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Coupon\Coupon_Catalog;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Returns published WooCommerce coupons the shopper may use. Never invents codes.
 *
 * @since 1.0.9
 */
final class List_Available_Coupons_Tool extends Abstract_Tool {

	/**
	 * Coupon catalog.
	 *
	 * @since 1.0.9
	 * @var Coupon_Catalog
	 */
	private Coupon_Catalog $coupons;

	/**
	 * Constructor.
	 *
	 * @since 1.0.9
	 *
	 * @param Coupon_Catalog $coupons Coupon catalog.
	 */
	public function __construct( Coupon_Catalog $coupons ) {
		$this->coupons = $coupons;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'list_available_coupons';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'List valid published WooCommerce coupons the current shopper may use. Never invent, create, or guess a coupon code. If none are available, say so.';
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

		$coupons = $this->coupons->offerable();

		if ( array() === $coupons ) {
			return Tool_Result::empty(
				array( 'coupons' => array() ),
				array( 'returned' => 0 ),
				'No valid WooCommerce coupons are available for this shopper.'
			);
		}

		return Tool_Result::ok(
			array( 'coupons' => $coupons ),
			array(),
			array( 'returned' => count( $coupons ) ),
			'Cite only these coupon codes and amounts. Do not invent additional coupons.'
		);
	}
}
