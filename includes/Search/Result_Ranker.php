<?php
/**
 * Search result ranking.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\DTO\Search_Criteria;

defined( 'ABSPATH' ) || exit;

/**
 * Ranks live catalog rows. Does not invent products.
 *
 * @since 0.10.0
 */
final class Result_Ranker {

	/**
	 * Products.
	 *
	 * @since 0.10.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Constructor.
	 *
	 * @since 0.10.0
	 *
	 * @param Product_Service_Interface $products Product service.
	 */
	public function __construct( Product_Service_Interface $products ) {
		$this->products = $products;
	}

	/**
	 * Orders IDs by stock, filters, catalog text and original provider order.
	 *
	 * @since 0.10.0
	 *
	 * @param int[]           $ids      Validated IDs.
	 * @param Search_Criteria $criteria Criteria.
	 * @return int[]
	 */
	public function rank( array $ids, Search_Criteria $criteria ): array {
		if ( 1 >= count( $ids ) ) {
			return array_values( $ids );
		}

		$hydrated = $this->products->get_products( $ids );
		$prices   = $this->candidate_prices( $hydrated );
		$scored   = array();

		foreach ( array_values( $ids ) as $index => $id ) {
			$product = $hydrated[ $id ] ?? null;
			$score   = 1000 - $index;

			if ( $product instanceof Product_DTO ) {
				$score += $this->score_product( $product, $criteria, $prices, $index );
			}

			/**
			 * Filters a search ranking score.
			 *
			 * @since 0.13.0
			 *
			 * @param int             $score    Score.
			 * @param int             $id       Product ID.
			 * @param Search_Criteria $criteria Criteria.
			 */
			$score = (int) apply_filters( 'woassistcart_ai_search_rank_score', $score, $id, $criteria );

			$scored[] = array(
				'id'    => $id,
				'score' => $score,
			);
		}

		usort(
			$scored,
			static function ( array $left, array $right ): int {
				return $right['score'] <=> $left['score'];
			}
		);

		return array_map(
			static fn( array $row ): int => (int) $row['id'],
			$scored
		);
	}

	/**
	 * Scores one live product.
	 *
	 * @since 0.13.0
	 *
	 * @param Product_DTO     $product  Product.
	 * @param Search_Criteria $criteria Criteria.
	 * @param float[]         $prices   Candidate prices.
	 * @param int             $index    Original index.
	 * @return int
	 */
	private function score_product( Product_DTO $product, Search_Criteria $criteria, array $prices, int $index ): int {
		unset( $index );
		$score = 0;

		if ( 'instock' === $product->stock_status ) {
			$score += 50;
		}

		if ( $product->purchasable ) {
			$score += 10;
		}

		$score += $this->token_score( $product, $this->tokens( $criteria->query ) );
		$score += $this->attribute_score( $product, $criteria );
		$score += $this->category_score( $product, $criteria );
		$score += $this->preference_score( $product, $criteria );
		$score += $this->price_score( $product, $criteria, $prices );

		if ( $product->average_rating && 4.0 <= $product->average_rating ) {
			$score += 5;
		}

		return $score;
	}

	/**
	 * Query tokens for title matching.
	 *
	 * @since 0.10.0
	 *
	 * @param string $query Query.
	 * @return string[]
	 */
	private function tokens( string $query ): array {
		$parts = preg_split( '/\s+/', strtolower( trim( $query ) ) ) ?: array();

		return array_values(
			array_filter(
				$parts,
				static fn( string $token ): bool => 1 < strlen( $token )
			)
		);
	}

	/**
	 * Extra score when the live title contains query tokens.
	 *
	 * @since 0.10.0
	 *
	 * @param Product_DTO $product Product.
	 * @param string[]    $tokens  Tokens.
	 * @return int
	 */
	private function token_score( Product_DTO $product, array $tokens ): int {
		if ( array() === $tokens ) {
			return 0;
		}

		$haystack = strtolower( $product->name . ' ' . $product->sku );
		$hits     = 0;

		foreach ( $tokens as $token ) {
			if ( false !== strpos( $haystack, $token ) ) {
				++$hits;
			}
		}

		return 8 * $hits;
	}

	/**
	 * Attribute option hits.
	 *
	 * @since 0.13.0
	 *
	 * @param Product_DTO     $product  Product.
	 * @param Search_Criteria $criteria Criteria.
	 * @return int
	 */
	private function attribute_score( Product_DTO $product, Search_Criteria $criteria ): int {
		if ( array() === $criteria->attributes ) {
			return 0;
		}

		$score = 0;

		foreach ( $criteria->attributes as $wanted ) {
			$wanted = strtolower( sanitize_title( (string) $wanted ) );

			foreach ( $product->attributes as $attribute ) {
				if ( ! isset( $attribute['options'] ) || ! is_array( $attribute['options'] ) ) {
					continue;
				}

				foreach ( $attribute['options'] as $option ) {
					if ( strtolower( sanitize_title( (string) $option ) ) === $wanted ) {
						$score += 25;
						break 2;
					}
				}
			}
		}

		return $score;
	}

	/**
	 * Category / type hits.
	 *
	 * @since 0.13.0
	 *
	 * @param Product_DTO     $product  Product.
	 * @param Search_Criteria $criteria Criteria.
	 * @return int
	 */
	private function category_score( Product_DTO $product, Search_Criteria $criteria ): int {
		$score = 0;
		$tokens = $this->tokens( $criteria->query );

		if ( '' !== $criteria->gender ) {
			$tokens[] = $criteria->gender;
		}

		foreach ( $product->categories as $category ) {
			if ( ! is_array( $category ) ) {
				continue;
			}

			$slug = isset( $category['slug'] ) ? strtolower( (string) $category['slug'] ) : '';
			$name = isset( $category['name'] ) ? strtolower( (string) $category['name'] ) : '';

			if ( '' !== $criteria->category_slug && $slug === $criteria->category_slug ) {
				$score += 40;
			}

			$haystack = $slug . ' ' . $name;

			foreach ( $tokens as $token ) {
				if ( false !== strpos( $haystack, $token ) ) {
					$score += 12;
				}
			}
		}

		return $score;
	}

	/**
	 * Preference tokens in name or short description.
	 *
	 * @since 0.13.0
	 *
	 * @param Product_DTO     $product  Product.
	 * @param Search_Criteria $criteria Criteria.
	 * @return int
	 */
	private function preference_score( Product_DTO $product, Search_Criteria $criteria ): int {
		if ( array() === $criteria->preferences ) {
			return 0;
		}

		$haystack = strtolower( $product->name . ' ' . $product->short_description );
		$score    = 0;

		foreach ( $criteria->preferences as $token ) {
			$token = strtolower( (string) $token );

			if ( 2 < strlen( $token ) && false !== strpos( $haystack, $token ) ) {
				$score += 20;
			}
		}

		return $score;
	}

	/**
	 * Price window and cheap/premium relative to this candidate set.
	 *
	 * @since 0.13.0
	 *
	 * @param Product_DTO     $product  Product.
	 * @param Search_Criteria $criteria Criteria.
	 * @param float[]         $prices   Candidate prices.
	 * @return int
	 */
	private function price_score( Product_DTO $product, Search_Criteria $criteria, array $prices ): int {
		if ( ! $product->price ) {
			return 0;
		}

		$major = $product->price->as_major();
		$score = 0;

		if ( null !== $criteria->max_price && $major <= $criteria->max_price ) {
			$score += 30;
		}

		if ( null !== $criteria->min_price && $major >= $criteria->min_price ) {
			$score += 10;
		}

		if ( null !== $criteria->price_around ) {
			$low  = $criteria->price_around * 0.8;
			$high = $criteria->price_around * 1.2;

			if ( $major >= $low && $major <= $high ) {
				$score += 20;
			}
		}

		if ( 2 > count( $prices ) ) {
			return $score;
		}

		sort( $prices );
		$count = count( $prices );
		$low   = $prices[ (int) floor( ( $count - 1 ) * 0.3 ) ];
		$high  = $prices[ (int) ceil( ( $count - 1 ) * 0.7 ) ];

		if ( in_array( 'cheap', $criteria->preferences, true ) || in_array( 'affordable', $criteria->preferences, true ) ) {
			if ( $major <= $low ) {
				$score += 15;
			}
		}

		if ( in_array( 'premium', $criteria->preferences, true ) || in_array( 'luxury', $criteria->preferences, true ) ) {
			if ( $major >= $high ) {
				$score += 15;
			}
		}

		return $score;
	}

	/**
	 * Numeric prices from the candidate set.
	 *
	 * @since 0.13.0
	 *
	 * @param array<int,Product_DTO> $hydrated Products.
	 * @return float[]
	 */
	private function candidate_prices( array $hydrated ): array {
		$prices = array();

		foreach ( $hydrated as $product ) {
			if ( $product instanceof Product_DTO && $product->price ) {
				$prices[] = $product->price->as_major();
			}
		}

		return $prices;
	}
}
