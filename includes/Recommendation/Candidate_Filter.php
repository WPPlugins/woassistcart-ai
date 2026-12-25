<?php
/**
 * Candidate filter against shopper requirements.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recommendation;

use WoassistcartAi\Agent\Guardrail\Competitor_Blocklist;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\DTO\Requirement_Set;

defined( 'ABSPATH' ) || exit;

/**
 * Hard-filters catalog products. Dropped products are never recommended.
 *
 * @since 0.4.0
 */
final class Candidate_Filter {

	/**
	 * Competitor blocklist.
	 *
	 * @since 1.0.13
	 * @var Competitor_Blocklist|null
	 */
	private ?Competitor_Blocklist $blocklist;

	/**
	 * Constructor.
	 *
	 * @since 1.0.13
	 *
	 * @param Competitor_Blocklist|null $blocklist Competitor blocklist.
	 */
	public function __construct( ?Competitor_Blocklist $blocklist = null ) {
		$this->blocklist = $blocklist;
	}

	/**
	 * Whether a product satisfies hard requirements.
	 *
	 * @since 0.4.0
	 *
	 * @param Product_DTO     $product      Catalog product.
	 * @param Requirement_Set $requirements Requirements.
	 * @return bool
	 */
	public function accepts( Product_DTO $product, Requirement_Set $requirements ): bool {
		if ( $requirements->seed_product_id === $product->id ) {
			return false;
		}

		if ( in_array( $product->id, $requirements->exclude_ids, true ) ) {
			return false;
		}

		if ( $this->blocklist && $this->blocklist->product_blocked( $product ) ) {
			return false;
		}

		if ( ! $product->purchasable && 'external' !== $product->type ) {
			return false;
		}

		if ( '' !== $requirements->stock_status && $product->stock_status !== $requirements->stock_status ) {
			return false;
		}

		if ( $requirements->on_sale && ! $product->on_sale ) {
			return false;
		}

		if ( null !== $requirements->max_price ) {
			if ( ! $product->price ) {
				return false;
			}

			if ( $product->price->as_major() > $requirements->max_price ) {
				return false;
			}
		}

		if ( null !== $requirements->min_price ) {
			if ( ! $product->price ) {
				return false;
			}

			if ( $product->price->as_major() < $requirements->min_price ) {
				return false;
			}
		}

		if ( '' !== $requirements->category_slug ) {
			$slugs = array_column( $product->categories, 'slug' );

			if ( ! in_array( $requirements->category_slug, $slugs, true ) ) {
				return false;
			}
		}

		foreach ( $requirements->attributes as $wanted ) {
			if ( ! $this->has_attribute_option( $product, (string) $wanted ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether any attribute option matches a wanted term.
	 *
	 * @since 0.4.0
	 *
	 * @param Product_DTO $product Product.
	 * @param string      $wanted Term slug or label.
	 * @return bool
	 */
	private function has_attribute_option( Product_DTO $product, string $wanted ): bool {
		$wanted = strtolower( $wanted );

		foreach ( $product->attributes as $attribute ) {
			if ( ! isset( $attribute['options'] ) || ! is_array( $attribute['options'] ) ) {
				continue;
			}

			foreach ( $attribute['options'] as $option ) {
				$option = strtolower( sanitize_title( (string) $option ) );

				if ( $option === $wanted || sanitize_title( $wanted ) === $option ) {
					return true;
				}
			}
		}

		return false;
	}
}
