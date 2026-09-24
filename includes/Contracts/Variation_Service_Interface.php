<?php
/**
 * Variation service contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\DTO\Variation_DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Variable-product reads. Invalid parent or variation IDs return null.
 *
 * @since 0.3.0
 */
interface Variation_Service_Interface {

	/**
	 * Lists purchasable variations of a catalog-visible parent.
	 *
	 * @since 0.3.0
	 *
	 * @param int $parent_id Parent product ID.
	 * @param int $limit     Maximum variations.
	 * @return array{variations: Variation_DTO[], unresolved: string[], total: int, truncated: bool}|null
	 */
	public function list_for_product( int $parent_id, int $limit = 20 ): ?array;

	/**
	 * Resolves a variation by ID, only if it belongs to the given parent.
	 *
	 * @since 0.3.0
	 *
	 * @param int $parent_id    Parent product ID.
	 * @param int $variation_id Variation ID.
	 * @return Variation_DTO|null
	 */
	public function get_variation( int $parent_id, int $variation_id ): ?Variation_DTO;

	/**
	 * Resolves a variation from selected attributes.
	 *
	 * @since 0.3.0
	 *
	 * @param int                  $parent_id  Parent product ID.
	 * @param array<string,string> $attributes Attribute slug => option.
	 * @return Variation_DTO|null
	 */
	public function resolve( int $parent_id, array $attributes ): ?Variation_DTO;
}
