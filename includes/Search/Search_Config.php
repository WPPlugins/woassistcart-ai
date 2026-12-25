<?php
/**
 * Typed product-search settings.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Contracts\Feature_Gate_Interface;
use WoassistcartAi\DTO\Search_Criteria;
use WoassistcartAi\License\Feature_Gate;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads search settings with Core/Pro clamps.
 *
 * @since 0.13.0
 */
final class Search_Config {

	/**
	 * Settings.
	 *
	 * @since 0.13.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Feature gate.
	 *
	 * @since 0.13.0
	 * @var Feature_Gate_Interface
	 */
	private Feature_Gate_Interface $gate;

	/**
	 * Constructor.
	 *
	 * @since 0.13.0
	 *
	 * @param Settings               $settings Settings.
	 * @param Feature_Gate_Interface $gate     Feature gate.
	 */
	public function __construct( Settings $settings, Feature_Gate_Interface $gate ) {
		$this->settings = $settings;
		$this->gate     = $gate;
	}

	/**
	 * Underlying settings object.
	 *
	 * @since 0.13.0
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Whether catalog search is allowed.
	 *
	 * @since 0.13.0
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->gate->is_allowed( Feature_Gate::SEARCH )
			&& $this->settings->is_tool_enabled( 'search_products' );
	}

	/**
	 * Configured search mode. This package always uses WooCommerce keyword search.
	 *
	 * @since 0.13.0
	 *
	 * @return string
	 */
	public function mode(): string {
		return 'native';
	}

	/**
	 * Shopper-facing result size.
	 *
	 * @since 0.13.0
	 *
	 * @return int
	 */
	public function max_results(): int {
		return max( 1, min( Search_Criteria::MAX_LIMIT, $this->settings->get_int( 'search_max_results', 8 ) ) );
	}

	/**
	 * Candidate window retrieved before ranking.
	 *
	 * @since 0.13.0
	 *
	 * @return int
	 */
	public function candidate_limit(): int {
		return Search_Criteria::MAX_LIMIT;
	}

	/**
	 * Whether out-of-stock products may be returned.
	 *
	 * @since 0.13.0
	 *
	 * @return bool
	 */
	public function include_out_of_stock(): bool {
		return $this->settings->get_bool( 'search_include_out_of_stock', false )
			|| $this->settings->get_bool( 'stock_alerts_enabled', false );
	}

	/**
	 * Whether empty exact matches may fall back to similar catalog rows.
	 *
	 * @since 0.13.0
	 *
	 * @return bool
	 */
	public function fallback_enabled(): bool {
		return $this->settings->get_bool( 'search_fallback_enabled', true );
	}

	/**
	 * Applies stock defaults onto criteria.
	 *
	 * @since 0.13.0
	 *
	 * @param Search_Criteria $criteria Criteria.
	 * @return Search_Criteria
	 */
	public function apply_defaults( Search_Criteria $criteria ): Search_Criteria {
		$limit = $criteria->limit;

		if ( 8 === $limit ) {
			$limit = $this->max_results();
		}

		return $criteria
			->with_limit( $limit )
			->with_stock_default( $this->include_out_of_stock() );
	}
}
