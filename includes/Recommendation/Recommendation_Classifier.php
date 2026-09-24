<?php
/**
 * Upsell vs cross-sell classification.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recommendation;

use WoassistcartAi\DTO\Product_DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Labels catalog candidates using WooCommerce relationships, category and price.
 *
 * Never invents products. An expensive unrelated item is not an upsell.
 *
 * @since 0.14.0
 */
final class Recommendation_Classifier {

	/**
	 * Maximum upsell price multiple of the seed.
	 *
	 * @since 0.14.0
	 * @var float
	 */
	private const MAX_UPSELL_MULTIPLE = 2.5;

	/**
	 * Classifies a live catalog product against the seed.
	 *
	 * @since 0.14.0
	 *
	 * @param Product_DTO $candidate   Candidate.
	 * @param Product_DTO|null $seed   Seed product, if any.
	 * @param int[]       $upsell_ids  WooCommerce upsell IDs.
	 * @param int[]       $cross_ids   WooCommerce cross-sell IDs.
	 * @param int[]       $related_ids WooCommerce related IDs.
	 * @return string upsell|cross_sell|smart|''.
	 */
	public function classify(
		Product_DTO $candidate,
		?Product_DTO $seed,
		array $upsell_ids,
		array $cross_ids,
		array $related_ids
	): string {
		$id = $candidate->id;

		if ( in_array( $id, $upsell_ids, true ) ) {
			return 'upsell';
		}

		if ( in_array( $id, $cross_ids, true ) ) {
			return 'cross_sell';
		}

		if ( ! $seed instanceof Product_DTO ) {
			return in_array( $id, $related_ids, true ) ? 'smart' : 'cross_sell';
		}

		$same_type  = $this->shares_category( $candidate, $seed );
		$seed_price = $seed->price ? $seed->price->as_major() : null;
		$cand_price = $candidate->price ? $candidate->price->as_major() : null;

		if ( in_array( $id, $related_ids, true ) ) {
			if ( $same_type && null !== $seed_price && null !== $cand_price
				&& $cand_price > ( $seed_price * 1.05 )
				&& $cand_price <= ( $seed_price * self::MAX_UPSELL_MULTIPLE ) ) {
				return 'upsell';
			}

			if ( $same_type ) {
				return 'smart';
			}

			return 'cross_sell';
		}

		if ( $same_type && null !== $seed_price && null !== $cand_price ) {
			if ( $cand_price > ( $seed_price * 1.05 ) && $cand_price <= ( $seed_price * self::MAX_UPSELL_MULTIPLE ) ) {
				return 'upsell';
			}

			if ( $cand_price <= ( $seed_price * 1.05 ) ) {
				return '';
			}

			return '';
		}

		if ( $same_type ) {
			return '';
		}

		if ( in_array( $id, $related_ids, true ) || in_array( $id, $cross_ids, true ) ) {
			return 'cross_sell';
		}

		if ( null !== $seed_price && null !== $cand_price && $cand_price > ( $seed_price * 1.5 ) ) {
			return '';
		}

		return 'cross_sell';
	}

	/**
	 * Short catalog-grounded reason.
	 *
	 * @since 0.14.0
	 *
	 * @param string           $kind      Recommendation kind.
	 * @param Product_DTO      $candidate Candidate.
	 * @param Product_DTO|null $seed      Seed.
	 * @param int[]            $upsell_ids WooCommerce upsell IDs.
	 * @param int[]            $cross_ids  WooCommerce cross-sell IDs.
	 * @return string
	 */
	public function reason(
		string $kind,
		Product_DTO $candidate,
		?Product_DTO $seed,
		array $upsell_ids = array(),
		array $cross_ids = array()
	): string {
		if ( 'upsell' === $kind ) {
			if ( $seed instanceof Product_DTO && $seed->price && $candidate->price ) {
				return sprintf(
					'A higher-value option at %s.',
					$candidate->price->formatted
				);
			}

			return 'A higher-spec option in the same range.';
		}

		if ( 'cross_sell' === $kind ) {
			if ( in_array( $candidate->id, $cross_ids, true ) && $seed instanceof Product_DTO ) {
				return 'Popular accessory for this product.';
			}

			if ( $seed instanceof Product_DTO && '' !== $seed->name ) {
				$name = $seed->name;

				if ( 40 < strlen( $name ) ) {
					$name = rtrim( substr( $name, 0, 37 ) ) . '...';
				}

				return 'Pairs well with ' . $name . '.';
			}

			return 'Completes the setup.';
		}

		unset( $upsell_ids );

		return 'Recommended from this store’s catalog.';
	}

	/**
	 * Shopper-facing headline for a block.
	 *
	 * @since 0.14.0
	 *
	 * @param string $kind   Recommendation kind.
	 * @param string $source product|cart|chat.
	 * @return string
	 */
	public function headline( string $kind, string $source ): string {
		if ( 'cart' === $source && 'cross_sell' === $kind ) {
			return __( 'Complete your purchase', 'woassistcart-ai' );
		}

		if ( 'cart' === $source ) {
			return __( 'You may also like', 'woassistcart-ai' );
		}

		if ( 'upsell' === $kind ) {
			return __( 'Looking for an upgrade?', 'woassistcart-ai' );
		}

		if ( 'cross_sell' === $kind ) {
			return __( 'You may also need', 'woassistcart-ai' );
		}

		return __( 'Recommended for you', 'woassistcart-ai' );
	}

	/**
	 * Whether two products share a category slug.
	 *
	 * @since 0.14.0
	 *
	 * @param Product_DTO $left  Left.
	 * @param Product_DTO $right Right.
	 * @return bool
	 */
	private function shares_category( Product_DTO $left, Product_DTO $right ): bool {
		$left_slugs  = array_column( $left->categories, 'slug' );
		$right_slugs = array_column( $right->categories, 'slug' );

		if ( array() === $left_slugs || array() === $right_slugs ) {
			return false;
		}

		return array() !== array_intersect( $left_slugs, $right_slugs );
	}
}
