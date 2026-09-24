<?php
/**
 * Typed upsell/cross-sell settings.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recommendation;

use WoassistcartAi\Contracts\Feature_Gate_Interface;
use WoassistcartAi\License\Feature_Gate;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads recommendation settings with licence clamps.
 *
 * @since 0.14.0
 */
final class Recommendation_Config {

	/**
	 * Settings.
	 *
	 * @since 0.14.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Feature gate.
	 *
	 * @since 0.14.0
	 * @var Feature_Gate_Interface
	 */
	private Feature_Gate_Interface $gate;

	/**
	 * Constructor.
	 *
	 * @since 0.14.0
	 *
	 * @param Settings               $settings Settings.
	 * @param Feature_Gate_Interface $gate     Feature gate.
	 */
	public function __construct( Settings $settings, Feature_Gate_Interface $gate ) {
		$this->settings = $settings;
		$this->gate     = $gate;
	}

	/**
	 * Underlying settings.
	 *
	 * @since 0.14.0
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Whether the recommendation layer may run.
	 *
	 * @since 0.14.0
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->gate->is_allowed( Feature_Gate::RECOMMENDATIONS )
			&& $this->settings->get_bool( 'rec_enabled', true )
			&& $this->settings->is_tool_enabled( 'recommend_products' );
	}

	/**
	 * Maximum cards per recommendation block.
	 *
	 * @since 0.14.0
	 *
	 * @return int
	 */
	public function max_results(): int {
		return max( 1, min( 4, $this->settings->get_int( 'rec_max_results', 3 ) ) );
	}

	/**
	 * Product-page suggestions when the widget opens.
	 *
	 * @since 0.14.0
	 *
	 * @return bool
	 */
	public function product_page_enabled(): bool {
		return $this->enabled() && $this->settings->get_bool( 'rec_product_page', true );
	}

	/**
	 * Cart-page suggestions when the widget opens.
	 *
	 * @since 0.14.0
	 *
	 * @return bool
	 */
	public function cart_enabled(): bool {
		return $this->enabled() && $this->settings->get_bool( 'rec_cart', true );
	}

	/**
	 * Chat upsell/cross-sell turns.
	 *
	 * @since 0.14.0
	 *
	 * @return bool
	 */
	public function chat_enabled(): bool {
		return $this->enabled() && $this->settings->get_bool( 'rec_chat', true );
	}

	/**
	 * Whether an optional AI interpretation may run.
	 *
	 * @since 0.14.0
	 *
	 * @return bool
	 */
	public function ai_enabled(): bool {
		return false;
	}

	/**
	 * AI timeout in seconds.
	 *
	 * @since 0.14.0
	 *
	 * @return int
	 */
	public function timeout(): int {
		$providers = $this->settings->providers();
		$base      = isset( $providers['timeout'] ) ? (int) $providers['timeout'] : 30;

		return max( 5, min( 60, $base ) );
	}
}
