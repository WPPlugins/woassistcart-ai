<?php
/**
 * Variation DTO.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * One variation of a variable product.
 *
 * @since 0.3.0
 */
final class Variation_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param int                    $id             Variation ID.
	 * @param int                    $parent_id      Parent product ID.
	 * @param string                 $ref            Grounding handle.
	 * @param string                 $sku            SKU.
	 * @param Money|null             $price           Display price.
	 * @param string                 $stock_status    Stock status.
	 * @param int|null               $stock_quantity   Quantity when managed.
	 * @param array<string,string> $attributes      Attribute slug => option.
	 * @param bool                   $purchasable     Whether purchasable.
	 * @param bool                   $in_stock         Whether in stock.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $parent_id,
		public readonly string $ref,
		public readonly string $sku,
		public readonly ?Money $price,
		public readonly string $stock_status,
		public readonly ?int $stock_quantity,
		public readonly array $attributes,
		public readonly bool $purchasable,
		public readonly bool $in_stock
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
			'_schema'        => 'variation.v1',
			'id'             => $this->id,
			'parent_id'      => $this->parent_id,
			'ref'            => $this->ref,
			'sku'            => $this->sku,
			'price'          => $this->price ? $this->price->to_array() : null,
			'stock_status'    => $this->stock_status,
			'stock_quantity'  => $this->stock_quantity,
			'attributes'     => $this->attributes,
			'purchasable'    => $this->purchasable,
			'in_stock'        => $this->in_stock,
		);
	}
}
