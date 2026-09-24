<?php
/**
 * Stock service contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\DTO\Availability_DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Uncached stock reads. Never cached.
 *
 * @since 0.3.0
 */
interface Stock_Service_Interface {

	/**
	 * Live availability for a catalog-visible product or variation.
	 *
	 * @since 0.3.0
	 *
	 * @param int $product_id Product or variation ID.
	 * @return Availability_DTO|null
	 */
	public function get_availability( int $product_id ): ?Availability_DTO;
}
