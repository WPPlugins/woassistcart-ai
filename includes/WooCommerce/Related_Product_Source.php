<?php
/**
 * WooCommerce related-product IDs.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\Contracts\Related_Product_Source_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Reads related, upsell and cross-sell IDs from WooCommerce.
 *
 * @since 0.4.0
 */
final class Related_Product_Source implements Related_Product_Source_Interface {

	/**
	 * Projector used for visibility.
	 *
	 * @since 0.4.0
	 * @var Product_Projector
	 */
	private Product_Projector $projector;

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 *
	 * @param Product_Projector $projector Projector.
	 */
	public function __construct( Product_Projector $projector ) {
		$this->projector = $projector;
	}

	/**
	 * {@inheritDoc}
	 */
	public function related_ids( int $product_id, int $limit = 8 ): array {
		$product = $this->visible( $product_id );

		if ( ! $product || ! function_exists( 'wc_get_related_products' ) ) {
			return array();
		}

		$limit = max( 1, min( 12, $limit ) );
		$ids   = wc_get_related_products( $product->get_id(), $limit );

		return $this->sanitize_ids( is_array( $ids ) ? $ids : array() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function upsell_ids( int $product_id ): array {
		$product = $this->visible( $product_id );

		if ( ! $product ) {
			return array();
		}

		return $this->sanitize_ids( $product->get_upsell_ids() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function cross_sell_ids( int $product_id ): array {
		$product = $this->visible( $product_id );

		if ( ! $product ) {
			return array();
		}

		return $this->sanitize_ids( $product->get_cross_sell_ids() );
	}

	/**
	 * Loads a catalog-visible product.
	 *
	 * @since 0.4.0
	 *
	 * @param int $product_id Product ID.
	 * @return \WC_Product|null
	 */
	private function visible( int $product_id ): ?\WC_Product {
		if ( 1 > $product_id || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) ) {
			return null;
		}

		return $this->projector->is_catalog_visible( $product ) ? $product : null;
	}

	/**
	 * Positive unique IDs, capped.
	 *
	 * @since 0.4.0
	 *
	 * @param mixed $ids Raw IDs.
	 * @return int[]
	 */
	private function sanitize_ids( mixed $ids ): array {
		if ( ! is_array( $ids ) ) {
			return array();
		}

		$clean = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );

		return array_slice( $clean, 0, 24 );
	}
}
