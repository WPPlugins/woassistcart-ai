<?php
/**
 * Category DTO.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * A product category the model may filter on.
 *
 * @since 0.3.0
 */
final class Category_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param int    $id   Term ID.
	 * @param string $name Name.
	 * @param string $slug Slug.
	 * @param int    $count Published product count.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $name,
		public readonly string $slug,
		public readonly int $count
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
			'_schema' => 'category.v1',
			'id'      => $this->id,
			'name'    => $this->name,
			'slug'    => $this->slug,
			'count'   => $this->count,
		);
	}
}
