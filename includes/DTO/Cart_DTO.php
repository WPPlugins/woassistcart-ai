<?php
/**
 * Cart DTO.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Session cart projection. Totals always come from WooCommerce.
 *
 * @since 0.5.0
 */
final class Cart_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Item_DTO[]  $items          Lines.
	 * @param Cart_Totals_DTO  $totals         Totals.
	 * @param int              $item_count     Sum of quantities.
	 * @param string           $currency       Currency code.
	 * @param string           $checkout_url   Checkout URL from WooCommerce, or empty.
	 * @param bool             $needs_shipping Whether shipping is required.
	 * @param string           $cart_url       Cart URL from WooCommerce, or empty.
	 */
	public function __construct(
		public readonly array $items,
		public readonly Cart_Totals_DTO $totals,
		public readonly int $item_count,
		public readonly string $currency,
		public readonly string $checkout_url,
		public readonly bool $needs_shipping,
		public readonly string $cart_url = ''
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
			'_schema'        => 'cart.v1',
			'items'          => array_map(
				static fn( Cart_Item_DTO $item ): array => $item->to_array(),
				$this->items
			),
			'cards'          => array_map(
				static fn( Cart_Item_DTO $item ): array => $item->to_card(),
				$this->items
			),
			'totals'         => $this->totals->to_array(),
			'item_count'     => $this->item_count,
			'currency'       => $this->currency,
			'checkout_url'   => $this->checkout_url,
			'needs_shipping' => $this->needs_shipping,
			'cart_url'       => $this->cart_url,
			'notice'         => 'Prices and stock are from WooCommerce. Do not invent totals.',
		);
	}

	/**
	 * Grounding refs.
	 *
	 * @since 0.5.0
	 *
	 * @return string[]
	 */
	public function refs(): array {
		return array_values(
			array_filter(
				array_map(
					static fn( Cart_Item_DTO $item ): string => $item->ref,
					$this->items
				)
			)
		);
	}
}
