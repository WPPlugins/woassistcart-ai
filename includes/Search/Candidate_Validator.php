<?php
/**
 * Live WooCommerce validation of search candidate IDs.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Contracts\Variation_Service_Interface;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\DTO\Search_Criteria;
use WoassistcartAi\DTO\Variation_DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Re-fetches catalog rows and drops stale, hidden or filter-mismatched IDs.
 *
 * @since 0.10.0
 */
final class Candidate_Validator {

	/**
	 * Products.
	 *
	 * @since 0.10.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Optional variation reader.
	 *
	 * @since 0.13.0
	 * @var Variation_Service_Interface|null
	 */
	private ?Variation_Service_Interface $variations;

	/**
	 * Constructor.
	 *
	 * @since 0.10.0
	 *
	 * @param Product_Service_Interface        $products   Product service.
	 * @param Variation_Service_Interface|null $variations Variation service.
	 */
	public function __construct( Product_Service_Interface $products, ?Variation_Service_Interface $variations = null ) {
		$this->products   = $products;
		$this->variations = $variations;
	}

	/**
	 * Returns IDs that still exist, are visible, and match live filters.
	 *
	 * @since 0.10.0
	 *
	 * @param int[]           $ids      Candidate IDs.
	 * @param Search_Criteria $criteria Filters to re-apply on live data.
	 * @return int[]
	 */
	public function keep( array $ids, Search_Criteria $criteria ): array {
		$ids      = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$hydrated = $this->products->get_products( $ids );
		$kept     = array();

		foreach ( $ids as $id ) {
			$product = $hydrated[ $id ] ?? null;

			if ( ! $product instanceof Product_DTO ) {
				continue;
			}

			if ( ! $this->matches( $product, $criteria ) ) {
				continue;
			}

			$kept[] = $id;
		}

		return $kept;
	}

	/**
	 * Live filter match. WooCommerce is the source of truth for price and stock.
	 *
	 * @since 0.10.0
	 *
	 * @param Product_DTO     $product  Live product.
	 * @param Search_Criteria $criteria Criteria.
	 * @return bool
	 */
	private function matches( Product_DTO $product, Search_Criteria $criteria ): bool {
		if ( '' !== $criteria->product_type && $criteria->product_type !== $product->type ) {
			return false;
		}

		if ( '' !== $criteria->sku ) {
			$sku_lookup = '' === $criteria->query || 0 === strcasecmp( $criteria->query, $criteria->sku );
			$gtin_query = '' !== Catalog_Lexicon::gtin_from_query( $criteria->sku );

			if ( $sku_lookup && ! $gtin_query && 0 !== strcasecmp( $criteria->sku, $product->sku ) ) {
				return false;
			}
		}

		if ( '' !== $criteria->stock_status && $criteria->stock_status !== $product->stock_status ) {
			return false;
		}

		if ( $criteria->on_sale && ! $product->on_sale ) {
			return false;
		}

		if ( $criteria->featured && ! $product->featured ) {
			return false;
		}

		if ( null === $product->price ) {
			return null === $criteria->min_price && null === $criteria->max_price;
		}

		$major = $product->price->as_major();

		if ( null !== $criteria->min_price && $major < $criteria->min_price ) {
			return false;
		}

		if ( null !== $criteria->max_price && $major > $criteria->max_price ) {
			return false;
		}

		if ( 'variable' === $product->type && array() !== $criteria->attributes && ! $this->has_purchasable_variation( $product->id, $criteria ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether a variable product has a purchasable variation for the requested attributes.
	 *
	 * @since 0.13.0
	 *
	 * @param int             $product_id Parent ID.
	 * @param Search_Criteria $criteria   Criteria.
	 * @return bool
	 */
	private function has_purchasable_variation( int $product_id, Search_Criteria $criteria ): bool {
		if ( ! $this->variations ) {
			return true;
		}

		$resolved = $this->variations->resolve( $product_id, $criteria->attributes );

		if ( $resolved instanceof Variation_DTO ) {
			return $resolved->purchasable;
		}

		$listed = $this->variations->list_for_product( $product_id, 30 );

		if ( ! is_array( $listed ) || empty( $listed['variations'] ) || ! is_array( $listed['variations'] ) ) {
			return false;
		}

		$wanted = array();

		foreach ( $criteria->attributes as $key => $value ) {
			$wanted[ sanitize_title( (string) $key ) ] = sanitize_title( (string) $value );
		}

		foreach ( $listed['variations'] as $variation ) {
			if ( ! $variation instanceof Variation_DTO || ! $variation->purchasable ) {
				continue;
			}

			if ( $this->variation_matches( $variation, $wanted ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether variation attributes cover the requested filters.
	 *
	 * @since 0.13.0
	 *
	 * @param Variation_DTO        $variation Variation.
	 * @param array<string,string> $wanted    Requested slug => term.
	 * @return bool
	 */
	private function variation_matches( Variation_DTO $variation, array $wanted ): bool {
		$have = array();

		foreach ( $variation->attributes as $key => $value ) {
			$have[ sanitize_title( str_replace( 'attribute_', '', (string) $key ) ) ] = sanitize_title( (string) $value );
		}

		foreach ( $wanted as $key => $term ) {
			$key = sanitize_title( str_replace( 'pa_', '', (string) $key ) );

			$matched = false;

			foreach ( $have as $attr => $option ) {
				$attr = str_replace( 'pa_', '', $attr );

				if ( $attr === $key && $option === $term ) {
					$matched = true;
					break;
				}

				if ( $option === $term ) {
					$matched = true;
					break;
				}
			}

			if ( ! $matched ) {
				return false;
			}
		}

		return true;
	}
}
