<?php
/**
 * Catalog recommender.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recommendation;

use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Contracts\Recommender_Interface;
use WoassistcartAi\Contracts\Related_Product_Source_Interface;
use WoassistcartAi\Contracts\Search_Service_Interface;
use WoassistcartAi\DTO\Requirement_Set;

defined( 'ABSPATH' ) || exit;

/**
 * Candidate search, filter and score. Ranking never invents catalog rows.
 *
 * @since 0.4.0
 */
final class Recommender implements Recommender_Interface {

	/**
	 * Search service.
	 *
	 * @since 0.4.0
	 * @var Search_Service_Interface
	 */
	private Search_Service_Interface $search;

	/**
	 * Product service.
	 *
	 * @since 0.4.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Related IDs.
	 *
	 * @since 0.4.0
	 * @var Related_Product_Source_Interface
	 */
	private Related_Product_Source_Interface $related;

	/**
	 * Hard filter.
	 *
	 * @since 0.4.0
	 * @var Candidate_Filter
	 */
	private Candidate_Filter $filter;

	/**
	 * Scorer.
	 *
	 * @since 0.4.0
	 * @var Requirement_Scorer
	 */
	private Requirement_Scorer $scorer;

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 *
	 * @param Search_Service_Interface         $search   Search.
	 * @param Product_Service_Interface          $products Products.
	 * @param Related_Product_Source_Interface $related  Related IDs.
	 * @param Candidate_Filter                  $filter   Filter.
	 * @param Requirement_Scorer               $scorer   Scorer.
	 */
	public function __construct(
		Search_Service_Interface $search,
		Product_Service_Interface $products,
		Related_Product_Source_Interface $related,
		Candidate_Filter $filter,
		Requirement_Scorer $scorer
	) {
		$this->search   = $search;
		$this->products = $products;
		$this->related  = $related;
		$this->filter   = $filter;
		$this->scorer   = $scorer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function recommend( Requirement_Set $requirements ): array {
		$ids = $this->candidate_ids( $requirements );
		$dtos = $this->products->get_products( $ids );
		$rows = array();

		foreach ( $ids as $id ) {
			if ( ! isset( $dtos[ $id ] ) ) {
				continue;
			}

			$product = $dtos[ $id ];

			if ( ! $this->filter->accepts( $product, $requirements ) ) {
				continue;
			}

			$scored = $this->scorer->score( $product, $requirements );
			$reason = implode( ' ', $scored['reasons'] );

			$rows[] = array(
				'score'        => $scored['score'],
				'reasons'      => $scored['reasons'],
				'matches'      => $scored['matches'],
				'product'      => $product->to_summary(),
				'card'         => $product->to_card( $reason ),
				'ref'          => $product->ref,
			);
		}

		usort(
			$rows,
			static function ( array $left, array $right ): int {
				return ( (int) $right['score'] ) <=> ( (int) $left['score'] );
			}
		);

		$limit = $requirements->limit;
		$rows  = array_slice( $rows, 0, $limit );

		return array(
			'recommendations' => $rows,
			'requirements'    => $requirements->to_array(),
			'candidate_count' => count( $ids ),
			'matched_count'   => count( $rows ),
			'notice'          => 'Recommend only these products. Do not invent products, prices, stock or specifications.',
		);
	}

	/**
	 * WooCommerce IDs only: search plus optional related/upsell/cross-sell.
	 *
	 * @since 0.4.0
	 *
	 * @param Requirement_Set $requirements Requirements.
	 * @return int[]
	 */
	private function candidate_ids( Requirement_Set $requirements ): array {
		$ids = array();

		// Extra WooCommerce IDs with no search query must not browse the latest catalog.
		$skip_search = array() !== $requirements->extra_candidate_ids
			&& '' === $requirements->query
			&& '' === $requirements->category_slug;

		if ( ! $skip_search ) {
			$result = $this->search->search( $requirements->to_search_criteria() );
			$ids    = $result->ids;
		}

		if ( 0 < $requirements->seed_product_id ) {
			$ids = array_merge(
				$ids,
				$this->related->related_ids( $requirements->seed_product_id, 8 ),
				$this->related->upsell_ids( $requirements->seed_product_id ),
				$this->related->cross_sell_ids( $requirements->seed_product_id )
			);
		}

		if ( array() !== $requirements->extra_candidate_ids ) {
			$ids = array_merge( $ids, $requirements->extra_candidate_ids );
		}

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$ids = array_values( array_diff( $ids, $requirements->exclude_ids ) );

		if ( 0 < $requirements->seed_product_id ) {
			$ids = array_values( array_diff( $ids, array( $requirements->seed_product_id ) ) );
		}

		return array_slice( $ids, 0, 24 );
	}
}
