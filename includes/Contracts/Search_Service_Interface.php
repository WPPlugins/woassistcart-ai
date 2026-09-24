<?php
/**
 * Catalog search contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\DTO\Category_DTO;
use WoassistcartAi\DTO\Search_Criteria;
use WoassistcartAi\DTO\Search_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Structured catalog search. Returns ID lists; callers hydrate live DTOs.
 *
 * @since 0.3.0
 */
interface Search_Service_Interface {

	/**
	 * Executes a structured product query.
	 *
	 * @since 0.3.0
	 *
	 * @param Search_Criteria $criteria Structured filters.
	 * @return Search_Result
	 */
	public function search( Search_Criteria $criteria ): Search_Result;

	/**
	 * Lists catalog-visible product categories.
	 *
	 * @since 0.3.0
	 *
	 * @param int $limit Maximum categories.
	 * @return Category_DTO[]
	 */
	public function list_categories( int $limit = 50 ): array;
}
