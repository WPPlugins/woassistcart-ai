<?php
/**
 * Search router.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Contracts\Search_Service_Interface;
use WoassistcartAi\DTO\Search_Criteria;
use WoassistcartAi\DTO\Search_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Validates and ranks live WooCommerce keyword search results.
 *
 * @since 0.10.0
 */
final class Search_Router implements Search_Service_Interface {

	public const MODE_NATIVE = 'native';

	/**
	 * Native catalog search.
	 *
	 * @since 0.10.0
	 * @var Search_Service_Interface
	 */
	private Search_Service_Interface $catalog;

	/**
	 * Live catalog gate.
	 *
	 * @since 0.10.0
	 * @var Candidate_Validator
	 */
	private Candidate_Validator $validator;

	/**
	 * Ranker.
	 *
	 * @since 0.10.0
	 * @var Result_Ranker
	 */
	private Result_Ranker $ranker;

	/**
	 * Optional search config.
	 *
	 * @since 0.13.0
	 * @var Search_Config|null
	 */
	private ?Search_Config $config;

	/**
	 * Constructor.
	 *
	 * @since 0.10.0
	 *
	 * @param Search_Service_Interface $catalog   Native WooCommerce search.
	 * @param Candidate_Validator      $validator Live validator.
	 * @param Result_Ranker            $ranker    Ranker.
	 * @param Search_Config|null       $config    Search config.
	 */
	public function __construct(
		Search_Service_Interface $catalog,
		Candidate_Validator $validator,
		Result_Ranker $ranker,
		?Search_Config $config = null
	) {
		$this->catalog   = $catalog;
		$this->validator = $validator;
		$this->ranker    = $ranker;
		$this->config    = $config;
	}

	/**
	 * {@inheritDoc}
	 */
	public function search( Search_Criteria $criteria ): Search_Result {
		$window = $this->candidate_window( $criteria );
		$final  = max( 1, $criteria->limit );
		$result = $this->catalog->search( $window );
		$ids    = $this->finish( $result->ids, $criteria, $final );

		return new Search_Result(
			$ids,
			max( count( $ids ), $result->total ),
			$criteria,
			$result->truncated || count( $ids ) < $result->total,
			$result->cache_hit
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_categories( int $limit = 50 ): array {
		return $this->catalog->list_categories( $limit );
	}

	/**
	 * Resolved search mode. This package always uses WooCommerce keyword search.
	 *
	 * @since 0.10.0
	 *
	 * @return string
	 */
	public function resolved_mode(): string {
		return self::MODE_NATIVE;
	}

	/**
	 * Validates, ranks and slices candidate IDs.
	 *
	 * @since 0.13.0
	 *
	 * @param int[]           $ids      Candidate IDs.
	 * @param Search_Criteria $criteria Criteria.
	 * @param int             $final    Result size.
	 * @return int[]
	 */
	private function finish( array $ids, Search_Criteria $criteria, int $final ): array {
		$ids = $this->validator->keep( $ids, $criteria );
		$ids = apply_filters( 'woassistcart_ai_search_candidate_ids', $ids, $criteria );
		$ids = is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();
		$ids = $this->ranker->rank( $ids, $criteria );
		$ids = apply_filters( 'woassistcart_ai_search_results', $ids, $criteria );
		$ids = is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();

		return array_slice( $ids, 0, $final );
	}

	/**
	 * Criteria used for retrieval (larger window than the shopper-facing page).
	 *
	 * @since 0.13.0
	 *
	 * @param Search_Criteria $criteria Criteria.
	 * @return Search_Criteria
	 */
	private function candidate_window( Search_Criteria $criteria ): Search_Criteria {
		$limit = $this->config ? $this->config->candidate_limit() : Search_Criteria::MAX_LIMIT;

		return $criteria->with_limit( max( $criteria->limit, $limit ) );
	}
}
