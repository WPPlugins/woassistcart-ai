<?php
/**
 * Recommender contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\DTO\Requirement_Set;

defined( 'ABSPATH' ) || exit;

/**
 * Ranks WooCommerce catalog products against shopper requirements.
 *
 * @since 0.4.0
 */
interface Recommender_Interface {

	/**
	 * Returns ranked recommendations. Empty when the catalog has no matches.
	 *
	 * @since 0.4.0
	 *
	 * @param Requirement_Set $requirements Shopper requirements.
	 * @return array{recommendations: array<int,array<string,mixed>>, requirements: array<string,mixed>, candidate_count: int}
	 */
	public function recommend( Requirement_Set $requirements ): array;
}
