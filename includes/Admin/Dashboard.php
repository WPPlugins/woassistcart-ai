<?php
/**
 * Admin dashboard statistics.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Analytics\Analytics_Service;
use WoassistcartAi\Data\Repository\Conversation_Repository;
use WoassistcartAi\Data\Repository\Tool_Call_Repository;
use WoassistcartAi\Data\Repository\Usage_Repository;
use WoassistcartAi\Data\Table_Names;
use WoassistcartAi\Provider\Provider_Registry;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads live admin dashboard figures. Missing tables or empty stores produce
 * empty states rather than invented numbers.
 *
 * @since 0.6.1
 */
final class Dashboard {

	/**
	 * Settings.
	 *
	 * @since 0.6.1
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Provider registry.
	 *
	 * @since 0.6.1
	 * @var Provider_Registry
	 */
	private Provider_Registry $providers;

	/**
	 * Table names.
	 *
	 * @since 0.6.1
	 * @var Table_Names
	 */
	private Table_Names $tables;

	/**
	 * Usage repository.
	 *
	 * @since 0.6.1
	 * @var Usage_Repository
	 */
	private Usage_Repository $usage;

	/**
	 * Conversation repository.
	 *
	 * @since 0.6.1
	 * @var Conversation_Repository
	 */
	private Conversation_Repository $conversations;

	/**
	 * Tool-call repository.
	 *
	 * @since 0.6.1
	 * @var Tool_Call_Repository
	 */
	private Tool_Call_Repository $tool_calls;

	/**
	 * Analytics service.
	 *
	 * @since 1.0.10
	 * @var Analytics_Service|null
	 */
	private ?Analytics_Service $analytics;

	/**
	 * Constructor.
	 *
	 * @since 0.6.1
	 *
	 * @param Settings                $settings         Settings.
	 * @param Provider_Registry       $providers        Providers.
	 * @param Table_Names             $tables           Tables.
	 * @param Usage_Repository        $usage            Usage.
	 * @param Conversation_Repository $conversations    Conversations.
	 * @param Tool_Call_Repository    $tool_calls       Tool calls.
	 * @param Analytics_Service|null  $analytics        Analytics.
	 */
	public function __construct(
		Settings $settings,
		Provider_Registry $providers,
		Table_Names $tables,
		Usage_Repository $usage,
		Conversation_Repository $conversations,
		Tool_Call_Repository $tool_calls,
		?Analytics_Service $analytics = null
	) {
		$this->settings      = $settings;
		$this->providers     = $providers;
		$this->tables        = $tables;
		$this->usage         = $usage;
		$this->conversations = $conversations;
		$this->tool_calls    = $tool_calls;
		$this->analytics     = $analytics;
	}

	/**
	 * Query-level search insights from recent tool calls.
	 *
	 * @since 0.13.0
	 *
	 * @return array<string,mixed>
	 */
	public function search_insights(): array {
		return array();
	}

	/**
	 * Returns the number of recorded provider calls.
	 *
	 * @since 0.6.1
	 *
	 * @return int
	 */
	public function request_count(): int {
		return (int) ( $this->usage_totals()['calls'] ?? 0 );
	}

	/**
	 * Returns dashboard cards.
	 *
	 * @since 0.6.1
	 *
	 * @return array<int,array{label:string,value:string,empty:bool,icon:string}>
	 */
	public function cards(): array {
		$providers = $this->settings->providers();
		$primary   = isset( $providers['primary'] ) ? sanitize_key( (string) $providers['primary'] ) : '';
		$labels    = $this->providers->labels();
		$model     = isset( $providers['model'] ) ? (string) $providers['model'] : '';

		if ( '' === $model && '' !== $primary && $this->providers->has( $primary ) ) {
			try {
				$model = $this->providers->get( $primary )->default_model();
			} catch ( \Throwable $exception ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				$model = '';
			}
		}

		$usage         = $this->usage_totals();
		$conversations = $this->conversation_count();
		$tools         = $this->tool_counts();

		$search = (int) ( $tools['search_products'] ?? 0 );
		$recs   = (int) ( $tools['recommend_products'] ?? 0 ) + (int) ( $tools['compare_products'] ?? 0 );
		$cart   = (int) ( $tools['add_to_cart'] ?? 0 )
			+ (int) ( $tools['update_quantity'] ?? 0 )
			+ (int) ( $tools['remove_from_cart'] ?? 0 )
			+ (int) ( $tools['clear_cart'] ?? 0 )
			+ (int) ( $tools['get_cart'] ?? 0 );
		$orders = (int) ( $tools['get_order'] ?? 0 )
			+ (int) ( $tools['list_my_orders'] ?? 0 )
			+ (int) ( $tools['verify_guest_order'] ?? 0 );

		if ( $this->analytics && $this->analytics->is_enabled() ) {
			$life   = $this->analytics->lifetime_counts();
			$search = max( $search, (int) ( $life[ Analytics_Service::EVENT_SEARCH ] ?? 0 ) );
			$recs   = max( $recs, (int) ( $life[ Analytics_Service::EVENT_RECOMMEND ] ?? 0 ) );
			$cart   = max( $cart, (int) ( $life[ Analytics_Service::EVENT_CART ] ?? 0 ) );
			$orders = max( $orders, (int) ( $life[ Analytics_Service::EVENT_ORDER ] ?? 0 ) );
		}

		return array(
			array(
				'label' => __( 'AI Provider', 'woassistcart-ai' ),
				'value' => '' !== $primary && isset( $labels[ $primary ] ) ? (string) $labels[ $primary ] : '',
				'empty' => '' === $primary || ! isset( $labels[ $primary ] ),
				'icon'  => 'provider',
			),
			array(
				'label' => __( 'Active Model', 'woassistcart-ai' ),
				'value' => $model,
				'empty' => '' === $model,
				'icon'  => 'developer',
			),
			array(
				'label' => __( 'AI Requests', 'woassistcart-ai' ),
				'value' => number_format_i18n( (int) ( $usage['calls'] ?? 0 ) ),
				'empty' => 0 === (int) ( $usage['calls'] ?? 0 ),
				'icon'  => 'usage',
			),
			array(
				'label' => __( 'Product Searches', 'woassistcart-ai' ),
				'value' => number_format_i18n( $search ),
				'empty' => 0 === $search,
				'icon'  => 'search',
			),
			array(
				'label' => __( 'Recommendations', 'woassistcart-ai' ),
				'value' => number_format_i18n( $recs ),
				'empty' => 0 === $recs,
				'icon'  => 'recommendations',
			),
			array(
				'label' => __( 'Cart Actions', 'woassistcart-ai' ),
				'value' => number_format_i18n( $cart ),
				'empty' => 0 === $cart,
				'icon'  => 'cart',
			),
			array(
				'label' => __( 'Order Queries', 'woassistcart-ai' ),
				'value' => number_format_i18n( $orders ),
				'empty' => 0 === $orders,
				'icon'  => 'orders',
			),
			array(
				'label' => __( 'Conversations', 'woassistcart-ai' ),
				'value' => number_format_i18n( $conversations ),
				'empty' => 0 === $conversations,
				'icon'  => 'qa',
			),
		);
	}

	/**
	 * Returns usage totals since the Unix epoch, or zeros when the table is missing.
	 *
	 * @since 0.6.1
	 *
	 * @return array<string,int>
	 */
	private function usage_totals(): array {
		if ( ! $this->tables->exists( $this->tables->usage() ) ) {
			return array(
				'calls'       => 0,
				'tokens'      => 0,
				'cost_micros' => 0,
			);
		}

		return $this->usage->totals_since( 0 );
	}

	/**
	 * Returns the conversation count, or zero when the table is missing.
	 *
	 * @since 0.6.1
	 *
	 * @return int
	 */
	private function conversation_count(): int {
		if ( ! $this->tables->exists( $this->tables->conversations() ) ) {
			return 0;
		}

		return $this->conversations->count();
	}

	/**
	 * Returns tool invocation counts.
	 *
	 * @since 0.6.1
	 *
	 * @return array<string,int>
	 */
	private function tool_counts(): array {
		if ( ! $this->tables->exists( $this->tables->tool_calls() ) ) {
			return array();
		}

		return $this->tool_calls->count_by_names(
			array(
				'search_products',
				'recommend_products',
				'compare_products',
				'add_to_cart',
				'update_quantity',
				'remove_from_cart',
				'clear_cart',
				'get_cart',
				'get_order',
				'list_my_orders',
				'verify_guest_order',
			)
		);
	}
}
