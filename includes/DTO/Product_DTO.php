<?php
/**
 * Product DTO.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Catalog product projection the model is allowed to see.
 *
 * @since 0.3.0
 */
final class Product_DTO {

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param int                    $id                Product ID.
	 * @param string                 $ref               Grounding handle.
	 * @param string                 $name              Name.
	 * @param string                 $type              Product type.
	 * @param string                 $permalink         Permalink.
	 * @param string                 $short_description Plain short description.
	 * @param Money|null             $price              Display price.
	 * @param Money|null             $regular_price     Regular price.
	 * @param Money|null             $sale_price        Sale price.
	 * @param string                 $stock_status       Stock status.
	 * @param int|null               $stock_quantity    Stock quantity when managed.
	 * @param array<int,array<string,mixed>> $categories Categories.
	 * @param array<int,array<string,mixed>> $attributes Attributes.
	 * @param float|null             $average_rating    Average rating.
	 * @param int                    $review_count      Review count.
	 * @param string                 $image_url         Image URL.
	 * @param string                 $sku                SKU.
	 * @param bool                   $on_sale            Whether on sale.
	 * @param bool                   $purchasable       Whether purchasable.
	 * @param bool                   $featured          Whether featured.
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $ref,
		public readonly string $name,
		public readonly string $type,
		public readonly string $permalink,
		public readonly string $short_description,
		public readonly ?Money $price,
		public readonly ?Money $regular_price,
		public readonly ?Money $sale_price,
		public readonly string $stock_status,
		public readonly ?int $stock_quantity,
		public readonly array $categories,
		public readonly array $attributes,
		public readonly ?float $average_rating,
		public readonly int $review_count,
		public readonly string $image_url,
		public readonly string $sku,
		public readonly bool $on_sale,
		public readonly bool $purchasable,
		public readonly bool $featured = false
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
			'_schema'            => 'product.v1',
			'id'                 => $this->id,
			'ref'                => $this->ref,
			'name'               => $this->name,
			'type'               => $this->type,
			'permalink'          => $this->permalink,
			'short_description'  => $this->short_description,
			'price'              => $this->price ? $this->price->to_array() : null,
			'regular_price'      => $this->regular_price ? $this->regular_price->to_array() : null,
			'sale_price'         => $this->sale_price ? $this->sale_price->to_array() : null,
			'stock_status'        => $this->stock_status,
			'stock_quantity'      => $this->stock_quantity,
			'categories'         => $this->categories,
			'attributes'         => $this->attributes,
			'average_rating'      => $this->average_rating,
			'review_count'       => $this->review_count,
			'image_url'          => $this->image_url,
			'sku'                => $this->sku,
			'on_sale'            => $this->on_sale,
			'purchasable'        => $this->purchasable,
			'featured'           => $this->featured,
		);
	}

	/**
	 * Compact form for search result lists.
	 *
	 * @since 0.3.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_summary(): array {
		return array(
			'ref'          => $this->ref,
			'id'           => $this->id,
			'name'         => $this->name,
			'type'         => $this->type,
			'price'        => $this->price ? $this->price->formatted : null,
			'stock_status' => $this->stock_status,
			'on_sale'      => $this->on_sale,
			'permalink'    => $this->permalink,
		);
	}

	/**
	 * Frontend product-card payload. Prices are hints; live values come from refresh.
	 *
	 * @since 0.4.0
	 *
	 * @param string $reason Catalog-grounded match reason, or empty.
	 * @return array<string,mixed>
	 */
	public function to_card( string $reason = '' ): array {
		$card = array(
			'_schema'      => 'product_card.v1',
			'ref'          => $this->ref,
			'id'           => $this->id,
			'name'         => $this->name,
			'type'         => $this->type,
			'permalink'    => $this->permalink,
			'image_url'    => $this->image_url,
			'price'        => $this->price ? $this->price->formatted : null,
			'stock_status' => $this->stock_status,
			'in_stock'     => 'instock' === $this->stock_status,
			'backorder'    => 'onbackorder' === $this->stock_status,
			'on_sale'      => $this->on_sale,
		);

		if ( null !== $this->stock_quantity ) {
			$card['stock_quantity'] = max( 0, $this->stock_quantity );
		}

		if ( '' !== $reason ) {
			$card['reason'] = $reason;
		}

		if ( $this->on_sale && $this->regular_price ) {
			$card['regular_price'] = $this->regular_price->formatted;
		}

		if ( $this->review_count > 0 && null !== $this->average_rating ) {
			$card['average_rating'] = round( (float) $this->average_rating, 1 );
			$card['review_count']   = $this->review_count;
		}

		return $card;
	}
}
