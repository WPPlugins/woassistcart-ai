<?php
/**
 * Related-product ID source.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce related, upsell and cross-sell IDs. Never invents IDs.
 *
 * @since 0.4.0
 */
interface Related_Product_Source_Interface {

	/**
	 * Related product IDs for a catalog-visible parent.
	 *
	 * @since 0.4.0
	 *
	 * @param int $product_id Seed product ID.
	 * @param int $limit      Maximum IDs.
	 * @return int[]
	 */
	public function related_ids( int $product_id, int $limit = 8 ): array;

	/**
	 * Upsell IDs for a catalog-visible parent.
	 *
	 * @since 0.4.0
	 *
	 * @param int $product_id Seed product ID.
	 * @return int[]
	 */
	public function upsell_ids( int $product_id ): array;

	/**
	 * Cross-sell IDs for a catalog-visible parent.
	 *
	 * @since 0.4.0
	 *
	 * @param int $product_id Seed product ID.
	 * @return int[]
	 */
	public function cross_sell_ids( int $product_id ): array;
}
