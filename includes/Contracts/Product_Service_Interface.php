<?php
/**
 * Product service contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\DTO\Availability_DTO;
use WoassistcartAi\DTO\Product_Content_DTO;
use WoassistcartAi\DTO\Product_DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Catalog product reads. WooCommerce is the only source of truth.
 *
 * @since 0.3.0
 */
interface Product_Service_Interface {

	/**
	 * Returns a catalog-visible published product, or null when it must not be shown.
	 *
	 * Invalid, private, hidden and non-product IDs all return null so callers
	 * cannot distinguish a missing SKU from a hidden one.
	 *
	 * @since 0.3.0
	 *
	 * @param int $product_id Product ID.
	 * @return Product_DTO|null
	 */
	public function get_product( int $product_id ): ?Product_DTO;

	/**
	 * Batch read. Missing IDs are omitted, never invented.
	 *
	 * @since 0.3.0
	 *
	 * @param int[] $ids Product IDs.
	 * @return array<int,Product_DTO> Keyed by product ID.
	 */
	public function get_products( array $ids ): array;

	/**
	 * Uncached live price and stock for render time.
	 *
	 * @since 0.3.0
	 *
	 * @param int $product_id Product ID.
	 * @return Availability_DTO|null
	 */
	public function get_live_availability( int $product_id ): ?Availability_DTO;

	/**
	 * Sanitized product content for Q&A grounding.
	 *
	 * @since 0.3.0
	 *
	 * @param int $product_id Product ID.
	 * @return Product_Content_DTO|null
	 */
	public function get_content( int $product_id ): ?Product_Content_DTO;
}
