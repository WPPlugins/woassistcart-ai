<?php
/**
 * Catalog candidate provider contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\DTO\Search_Criteria;

defined( 'ABSPATH' ) || exit;

/**
 * Returns candidate product IDs. Callers must re-hydrate from WooCommerce.
 *
 * Implementations must not invent products, prices or stock. Semantic or
 * vector stores may return stale IDs; {@see Search_Service_Interface} re-fetches
 * live catalog rows before anything is shown.
 *
 * @since 0.10.0
 */
interface Search_Provider_Interface {

	/**
	 * Stable machine ID, e.g. `woocommerce`.
	 *
	 * @since 0.10.0
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Whether this provider can return candidates on this request.
	 *
	 * @since 0.10.0
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Candidate catalog IDs for the structured criteria.
	 *
	 * @since 0.10.0
	 *
	 * @param Search_Criteria $criteria Structured filters.
	 * @return int[]
	 */
	public function find_ids( Search_Criteria $criteria ): array;
}
