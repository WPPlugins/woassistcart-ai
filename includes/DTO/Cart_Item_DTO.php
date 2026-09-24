<?php
/**
 * Cart line item.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * One WooCommerce cart row. Prices are copied from the cart, not the model.
 *
 * @since 0.5.0
 */
final class Cart_Item_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param string               $key          Cart item key.
	 * @param int                  $product_id   Parent or simple product ID.
	 * @param int                  $variation_id Variation ID, or 0.
	 * @param string               $ref          Grounding handle.
	 * @param string               $name         Name.
	 * @param int                  $quantity     Quantity.
	 * @param Money|null           $price        Line display price.
	 * @param string               $stock_status Stock status.
	 * @param string               $permalink    Permalink.
	 * @param string               $image_url    Image.
	 * @param array<string,string> $attributes   Variation attributes.
	 */
	public function __construct(
		public readonly string $key,
		public readonly int $product_id,
		public readonly int $variation_id,
		public readonly string $ref,
		public readonly string $name,
		public readonly int $quantity,
		public readonly ?Money $price,
		public readonly string $stock_status,
		public readonly string $permalink,
		public readonly string $image_url,
		public readonly array $attributes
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
			'_schema'      => 'cart_item.v1',
			'key'          => $this->key,
			'product_id'   => $this->product_id,
			'variation_id' => $this->variation_id,
			'ref'          => $this->ref,
			'name'         => $this->name,
			'quantity'     => $this->quantity,
			'price'        => $this->price ? $this->price->to_array() : null,
			'stock_status' => $this->stock_status,
			'permalink'    => $this->permalink,
			'image_url'    => $this->image_url,
			'attributes'   => $this->attributes,
		);
	}

	/**
	 * Product card for the widget.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_card(): array {
		$card = array(
			'_schema'       => 'product_card.v1',
			'ref'           => $this->ref,
			'id'            => $this->variation_id ? $this->variation_id : $this->product_id,
			'product_id'    => $this->product_id,
			'variation_id'  => $this->variation_id,
			'name'          => $this->name,
			'permalink'     => $this->permalink,
			'image_url'     => $this->image_url,
			'price'         => $this->price ? $this->price->formatted : null,
			'stock_status'  => $this->stock_status,
			'in_stock'      => 'instock' === $this->stock_status,
			'quantity'      => $this->quantity,
			'cart_item_key' => $this->key,
		);

		if ( array() !== $this->attributes ) {
			$card['attributes'] = $this->attributes;
		}

		return $card;
	}
}
