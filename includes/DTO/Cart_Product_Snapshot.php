<?php
/**
 * Catalog snapshot used only for cart validation.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce-derived facts. Never built from model arguments.
 *
 * @since 0.5.0
 */
final class Cart_Product_Snapshot {

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param int                  $id               Product or variation ID.
	 * @param int                  $parent_id        Parent ID, or 0.
	 * @param string               $type             WooCommerce type.
	 * @param string               $status           Post status.
	 * @param bool                 $catalog_visible  Catalog visibility.
	 * @param bool                 $purchasable      Purchasable flag.
	 * @param bool                 $in_stock         In stock.
	 * @param bool                 $backorder        Backorder allowed and in effect.
	 * @param bool                 $managing_stock   Stock managed.
	 * @param int|null             $stock_quantity   Qty when managed.
	 * @param bool                 $sold_individually Sold individually.
	 * @param array<string,string> $attributes       Variation attributes.
	 * @param string               $name             Name.
	 * @param string               $permalink        Permalink.
	 * @param string               $image_url        Image.
	 * @param Money|null           $price            Live price.
	 * @param string               $stock_status     Stock status slug.
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $parent_id,
		public readonly string $type,
		public readonly string $status,
		public readonly bool $catalog_visible,
		public readonly bool $purchasable,
		public readonly bool $in_stock,
		public readonly bool $backorder,
		public readonly bool $managing_stock,
		public readonly ?int $stock_quantity,
		public readonly bool $sold_individually,
		public readonly array $attributes,
		public readonly string $name,
		public readonly string $permalink,
		public readonly string $image_url,
		public readonly ?Money $price,
		public readonly string $stock_status
	) {}

	/**
	 * Whether this row is a variation.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public function is_variation(): bool {
		return 'variation' === $this->type;
	}

	/**
	 * Whether this row is a variable parent.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public function is_variable(): bool {
		return 'variable' === $this->type;
	}

	/**
	 * Whether this row is a simple product.
	 *
	 * @since 0.5.0
	 *
	 * @return bool
	 */
	public function is_simple(): bool {
		return 'simple' === $this->type;
	}
}
