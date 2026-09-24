<?php
/**
 * Requirement scoring and catalog-grounded reasons.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recommendation;

use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\DTO\Requirement_Set;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Scores a WooCommerce product against requirements using only DTO fields.
 *
 * @since 0.4.0
 */
final class Requirement_Scorer {

	/**
	 * Sanitizer.
	 *
	 * @since 0.4.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 *
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Content_Sanitizer $sanitizer ) {
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Scores a product. Reasons cite only fields present on the product.
	 *
	 * @since 0.4.0
	 *
	 * @param Product_DTO     $product      Product.
	 * @param Requirement_Set $requirements Requirements.
	 * @return array{score: int, reasons: string[], matches: array<string,mixed>}
	 */
	public function score( Product_DTO $product, Requirement_Set $requirements ): array {
		$score   = 0;
		$reasons = array();
		$matches = array();

		if ( $product->price && null !== $requirements->max_price && $product->price->as_major() <= $requirements->max_price ) {
			$score    += 30;
			$reasons[] = sprintf(
				'Priced at %1$s, which is within the maximum of %2$s.',
				$product->price->formatted,
				(string) $requirements->max_price
			);
			$matches['budget'] = true;
		}

		if ( $product->price && null !== $requirements->min_price && $product->price->as_major() >= $requirements->min_price ) {
			$score += 10;
			$matches['min_price'] = true;
		}

		foreach ( $requirements->attributes as $wanted ) {
			$label = $this->attribute_label( $product, (string) $wanted );

			if ( '' !== $label ) {
				$score    += 20;
				$reasons[] = 'Listed option: ' . $this->sanitizer->sanitize( $label, 40 ) . '.';
				$matches['attributes'][] = (string) $wanted;
			}
		}

		if ( '' !== $requirements->stock_status && $product->stock_status === $requirements->stock_status ) {
			$score    += 15;
			$reasons[] = 'instock' === $product->stock_status ? 'In stock.' : 'Stock status: ' . $product->stock_status . '.';
			$matches['stock'] = true;
		} elseif ( 'instock' === $product->stock_status ) {
			$score += 5;
		}

		$haystack = strtolower( $product->name . ' ' . $product->short_description );
		$tokens  = array_values(
			array_unique(
				array_merge(
					preg_split( '/\s+/', strtolower( $requirements->query ) ) ?: array(),
					$requirements->needs
				)
			)
		);

		foreach ( $tokens as $token ) {
			$token = strtolower( (string) $token );

			if ( 2 >= strlen( $token ) ) {
				continue;
			}

			if ( false !== strpos( $haystack, $token ) ) {
				$score    += 8;
				$reasons[] = 'Catalog text includes “' . $this->sanitizer->sanitize( $token, 40 ) . '”.';
				$matches['needs'][] = $token;
			}
		}

		if ( $requirements->on_sale && $product->on_sale ) {
			$score    += 10;
			$reasons[] = 'Currently on sale.';
			$matches['on_sale'] = true;
		}

		if ( $product->average_rating && 4.0 <= $product->average_rating ) {
			$score += 5;
			$matches['rating'] = $product->average_rating;
		}

		$reasons = array_slice( array_values( array_unique( $reasons ) ), 0, 6 );

		return array(
			'score'   => $score,
			'reasons' => $reasons,
			'matches' => $matches,
		);
	}

	/**
	 * Returns a matching option label if present.
	 *
	 * @since 0.4.0
	 *
	 * @param Product_DTO $product Product.
	 * @param string      $wanted Wanted term.
	 * @return string
	 */
	private function attribute_label( Product_DTO $product, string $wanted ): string {
		$wanted = strtolower( sanitize_title( $wanted ) );

		foreach ( $product->attributes as $attribute ) {
			if ( ! isset( $attribute['options'] ) || ! is_array( $attribute['options'] ) ) {
				continue;
			}

			foreach ( $attribute['options'] as $option ) {
				if ( strtolower( sanitize_title( (string) $option ) ) === $wanted ) {
					return (string) $option;
				}
			}
		}

		return '';
	}
}
