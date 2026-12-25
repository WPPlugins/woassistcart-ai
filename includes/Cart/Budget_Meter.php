<?php
/**
 * Shopper budget remaining from the live WooCommerce cart.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Cart;

use WoassistcartAi\DTO\Money;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Search\Intent_Extractor;
use WoassistcartAi\Settings;
use WoassistcartAi\WooCommerce\Cart_Session_Bootstrapper;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers a shopper budget and subtracts the live cart total. Never invents prices.
 *
 * @since 1.0.44
 */
final class Budget_Meter {

	public const SESSION_KEY = 'woassistcart_ai_shopper_budget';

	/**
	 * Settings.
	 *
	 * @since 1.0.44
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Cart session bootstrapper.
	 *
	 * @since 1.0.44
	 * @var Cart_Session_Bootstrapper
	 */
	private Cart_Session_Bootstrapper $bootstrapper;

	/**
	 * Search parser.
	 *
	 * @since 1.0.44
	 * @var Intent_Extractor
	 */
	private Intent_Extractor $extractor;

	/**
	 * Constructor.
	 *
	 * @since 1.0.44
	 *
	 * @param Settings                    $settings     Settings.
	 * @param Cart_Session_Bootstrapper   $bootstrapper Cart session.
	 * @param Intent_Extractor            $extractor    Search parser.
	 */
	public function __construct( Settings $settings, Cart_Session_Bootstrapper $bootstrapper, Intent_Extractor $extractor ) {
		$this->settings     = $settings;
		$this->bootstrapper = $bootstrapper;
		$this->extractor    = $extractor;
	}

	/**
	 * Whether the remaining-budget prompt is on.
	 *
	 * @since 1.0.44
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'budget_meter_enabled', false );
	}

	/**
	 * Stores a budget from the shopper message when one is present.
	 *
	 * @since 1.0.44
	 *
	 * @param string $message Shopper message.
	 * @return void
	 */
	public function remember_from_message( string $message ): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		if ( $this->is_waiver( $message ) ) {
			$this->clear();
			return;
		}

		$criteria = $this->extractor->extract( $message );

		if ( null === $criteria->max_price || $criteria->max_price <= 0 ) {
			return;
		}

		$this->store( (float) $criteria->max_price );
	}

	/**
	 * Snapshot for the current cart, or null when the feature is off or no budget is set.
	 *
	 * @since 1.0.44
	 *
	 * @return array<string,mixed>|null
	 */
	public function snapshot(): ?array {
		if ( ! $this->is_enabled() ) {
			return null;
		}

		$budget = $this->current_budget();

		if ( null === $budget ) {
			return null;
		}

		$this->bootstrapper->boot();

		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		$current  = 0.0;

		if ( function_exists( 'WC' ) && WC() && WC()->cart ) {
			$current = (float) WC()->cart->get_total( 'edit' );
		}

		$remaining = max( 0, $budget - $current );
		$over      = $current > $budget;
		$reached   = ! $over && $remaining <= 0.00001;

		$budget_money    = Money::from_decimal( (string) $budget, $currency );
		$current_money   = Money::from_decimal( (string) $current, $currency );
		$remaining_money = Money::from_decimal( (string) $remaining, $currency );

		return array(
			'available'           => true,
			'over'                => $over,
			'reached'             => $reached,
			'budget'              => $budget_money ? $budget_money->to_array() : null,
			'current'             => $current_money ? $current_money->to_array() : null,
			'remaining'           => $remaining_money ? $remaining_money->to_array() : null,
			'budget_formatted'    => $budget_money ? html_entity_decode( $budget_money->formatted, ENT_QUOTES, 'UTF-8' ) : '',
			'current_formatted'   => $current_money ? html_entity_decode( $current_money->formatted, ENT_QUOTES, 'UTF-8' ) : '',
			'remaining_formatted' => $remaining_money ? html_entity_decode( $remaining_money->formatted, ENT_QUOTES, 'UTF-8' ) : '',
			'remaining_amount'    => $remaining,
			'status'              => $over ? 'over' : ( $reached ? 'reached' : 'remaining' ),
		);
	}

	/**
	 * Shopper sentence for a snapshot.
	 *
	 * @since 1.0.44
	 *
	 * @param array<string,mixed>|null $snapshot Snapshot.
	 * @param string                   $language Language code.
	 * @return string
	 */
	public function message( ?array $snapshot, string $language ): string {
		if ( ! $this->is_enabled() ) {
			return Shopper_Copy::get( $language, 'budget_off' );
		}

		if ( ! is_array( $snapshot ) || empty( $snapshot['available'] ) ) {
			return Shopper_Copy::get( $language, 'budget_none' );
		}

		$budget    = isset( $snapshot['budget_formatted'] ) ? (string) $snapshot['budget_formatted'] : '';
		$remaining = isset( $snapshot['remaining_formatted'] ) ? (string) $snapshot['remaining_formatted'] : '';
		$current   = isset( $snapshot['current_formatted'] ) ? (string) $snapshot['current_formatted'] : '';

		if ( ! empty( $snapshot['over'] ) ) {
			return Shopper_Copy::get( $language, 'budget_over', $current, $budget );
		}

		if ( ! empty( $snapshot['reached'] ) ) {
			return Shopper_Copy::get( $language, 'budget_reached', $budget );
		}

		return Shopper_Copy::get( $language, 'budget_left', $remaining, $budget );
	}

	/**
	 * Current remembered budget, if any.
	 *
	 * @since 1.0.44
	 *
	 * @return float|null
	 */
	public function current_budget(): ?float {
		$this->bootstrapper->boot();

		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return null;
		}

		$value = WC()->session->get( self::SESSION_KEY );

		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$budget = (float) $value;

		return $budget > 0 ? $budget : null;
	}

	/**
	 * Stores a budget amount in the WooCommerce session.
	 *
	 * @since 1.0.44
	 *
	 * @param float $budget Budget.
	 * @return void
	 */
	private function store( float $budget ): void {
		$this->bootstrapper->boot();

		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return;
		}

		WC()->session->set( self::SESSION_KEY, round( $budget, 2 ) );
	}

	/**
	 * Clears the remembered budget.
	 *
	 * @since 1.0.44
	 *
	 * @return void
	 */
	private function clear(): void {
		$this->bootstrapper->boot();

		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return;
		}

		WC()->session->set( self::SESSION_KEY, null );
	}

	/**
	 * Whether the shopper dropped the budget.
	 *
	 * @since 1.0.44
	 *
	 * @param string $message Shopper message.
	 * @return bool
	 */
	private function is_waiver( string $message ): bool {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $message, 'UTF-8' ) : strtolower( $message );

		return (bool) preg_match( '/\b(?:no budget|budget is not a problem|any budget|unlimited budget)\b/i', $text )
			|| (bool) preg_match( '/(?:বাজেট কোনো সমস্যা নয়|বাজেট কোনো সমস্যা নয়)/u', $text );
	}
}
