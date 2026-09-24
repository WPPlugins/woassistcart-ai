<?php
/**
 * Stock service.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\Contracts\Stock_Service_Interface;
use WoassistcartAi\DTO\Availability_DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Uncached stock and price reads.
 *
 * @since 0.3.0
 */
final class Stock_Service implements Stock_Service_Interface {

	/**
	 * Projector.
	 *
	 * @since 0.3.0
	 * @var Product_Projector
	 */
	private Product_Projector $projector;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Product_Projector $projector Projector.
	 */
	public function __construct( Product_Projector $projector ) {
		$this->projector = $projector;
	}

	/**
	 * Live availability for a catalog-visible product or a matching variation.
	 *
	 * @since 0.3.0
	 *
	 * @param int $product_id Product or variation ID.
	 * @return Availability_DTO|null
	 */
	public function get_availability( int $product_id ): ?Availability_DTO {
		if ( 1 > $product_id || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );

			if ( ! $parent instanceof \WC_Product || ! $this->projector->is_catalog_visible( $parent ) ) {
				return null;
			}

			if ( (int) $product->get_parent_id() !== (int) $parent->get_id() ) {
				return null;
			}

			return $this->projector->to_availability( $product );
		}

		if ( ! $this->projector->is_catalog_visible( $product ) ) {
			return null;
		}

		return $this->projector->to_availability( $product );
	}
}
