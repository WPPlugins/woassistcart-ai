<?php
/**
 * Cart line totals from WooCommerce.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Live cart money. Never supplied by the model.
 *
 * @since 0.5.0
 */
final class Cart_Totals_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param Money|null $subtotal      Subtotal.
	 * @param Money|null $discount_total Discount.
	 * @param Money|null $shipping_total Shipping.
	 * @param Money|null $tax_total     Tax.
	 * @param Money|null $total         Grand total.
	 */
	public function __construct(
		public readonly ?Money $subtotal,
		public readonly ?Money $discount_total,
		public readonly ?Money $shipping_total,
		public readonly ?Money $tax_total,
		public readonly ?Money $total
	) {}

	/**
	 * JSON form.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'_schema'        => 'cart_totals.v1',
			'subtotal'       => $this->subtotal ? $this->subtotal->to_array() : null,
			'discount_total' => $this->discount_total ? $this->discount_total->to_array() : null,
			'shipping_total' => $this->shipping_total ? $this->shipping_total->to_array() : null,
			'tax_total'      => $this->tax_total ? $this->tax_total->to_array() : null,
			'total'          => $this->total ? $this->total->to_array() : null,
		);
	}
}
