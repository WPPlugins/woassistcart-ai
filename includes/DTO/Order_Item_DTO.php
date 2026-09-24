<?php
/**
 * Order line item DTO.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * One purchased line. Totals come from WooCommerce.
 *
 * @since 0.7.0
 */
final class Order_Item_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param string     $name       Product name.
	 * @param int        $quantity   Quantity.
	 * @param Money|null $total      Line total.
	 * @param int        $product_id Catalog product ID, or 0.
	 * @param string     $ref        Grounding handle, or empty.
	 */
	public function __construct(
		public readonly string $name,
		public readonly int $quantity,
		public readonly ?Money $total,
		public readonly int $product_id = 0,
		public readonly string $ref = ''
	) {}

	/**
	 * JSON form.
	 *
	 * @since 0.7.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'_schema'    => 'order_item.v1',
			'name'       => $this->name,
			'quantity'   => $this->quantity,
			'total'      => $this->total ? $this->total->to_array() : null,
			'product_id' => $this->product_id,
			'ref'        => $this->ref,
		);
	}
}
