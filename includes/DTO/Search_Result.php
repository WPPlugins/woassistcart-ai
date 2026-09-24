<?php
/**
 * Catalog search result.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * ID list plus paging metadata. Product facts are hydrated separately.
 *
 * @since 0.3.0
 */
final class Search_Result {

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param int[]               $ids       Matching product IDs.
	 * @param int                  $total     Total matches.
	 * @param Search_Criteria      $criteria  Applied criteria.
	 * @param bool                 $truncated Whether more matches exist than returned.
	 * @param bool                 $cache_hit Whether the ID list came from cache.
	 */
	public function __construct(
		public readonly array $ids,
		public readonly int $total,
		public readonly Search_Criteria $criteria,
		public readonly bool $truncated,
		public readonly bool $cache_hit
	) {}

	/**
	 * JSON form.
	 *
	 * @since 0.3.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'ids'       => $this->ids,
			'total'     => $this->total,
			'truncated' => $this->truncated,
			'cache_hit' => $this->cache_hit,
			'criteria'  => $this->criteria->to_array(),
		);
	}
}
