<?php
/**
 * Availability DTO.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Live price and stock. Never cached.
 *
 * @since 0.3.0
 */
final class Availability_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param int        $product_id     Product or variation ID.
	 * @param string     $ref            Grounding handle.
	 * @param Money|null $price           Display price.
	 * @param string     $stock_status    Stock status.
	 * @param int|null   $stock_quantity   Quantity when managed.
	 * @param bool       $in_stock         Whether in stock.
	 * @param bool       $backorder        Whether on backorder.
	 * @param bool       $purchasable     Whether purchasable.
	 */
	public function __construct(
		public readonly int $product_id,
		public readonly string $ref,
		public readonly ?Money $price,
		public readonly string $stock_status,
		public readonly ?int $stock_quantity,
		public readonly bool $in_stock,
		public readonly bool $backorder,
		public readonly bool $purchasable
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
			'_schema'        => 'availability.v1',
			'product_id'    => $this->product_id,
			'ref'            => $this->ref,
			'price'          => $this->price ? $this->price->to_array() : null,
			'stock_status'    => $this->stock_status,
			'stock_quantity'  => $this->stock_quantity,
			'in_stock'        => $this->in_stock,
			'backorder'       => $this->backorder,
			'purchasable'    => $this->purchasable,
		);
	}
}
