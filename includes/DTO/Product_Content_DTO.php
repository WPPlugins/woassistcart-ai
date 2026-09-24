<?php
/**
 * Product content DTO for Q&A grounding.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitized fields a Q&A answer may cite. Missing facts are listed, never guessed.
 *
 * @since 0.3.0
 */
final class Product_Content_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param int                         $id          Product ID.
	 * @param string                      $ref         Grounding handle.
	 * @param string                      $name        Name.
	 * @param string                      $description Sanitized description.
	 * @param string                      $short       Sanitized short description.
	 * @param string                      $sku         SKU.
	 * @param string                      $weight      Weight with unit, or empty.
	 * @param string                      $dimensions  Dimensions, or empty.
	 * @param array<int,array<string,mixed>> $attributes Attributes.
	 * @param string[]                    $categories Category names.
	 * @param string[]                    $unavailable Field keys with no store data.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $ref,
		public readonly string $name,
		public readonly string $description,
		public readonly string $short,
		public readonly string $sku,
		public readonly string $weight,
		public readonly string $dimensions,
		public readonly array $attributes,
		public readonly array $categories,
		public readonly array $unavailable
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
			'_schema'     => 'product_content.v1',
			'id'          => $this->id,
			'ref'         => $this->ref,
			'name'        => $this->name,
			'description' => $this->description,
			'short'       => $this->short,
			'sku'         => $this->sku,
			'weight'      => $this->weight,
			'dimensions'  => $this->dimensions,
			'attributes'  => $this->attributes,
			'categories'  => $this->categories,
			'unavailable' => $this->unavailable,
			'notice'      => 'Answer only from these fields. If a fact is listed in unavailable or is absent, say the information is unavailable. Never invent specifications.',
		);
	}
}
