<?php
/**
 * Live free-shipping remaining amount from WooCommerce.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Shipping;

use WoassistcartAi\DTO\Money;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads enabled WooCommerce free-shipping methods. Never invents a threshold.
 *
 * @since 1.0.26
 */
final class Free_Shipping_Meter {

	/**
	 * Settings.
	 *
	 * @since 1.0.26
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.26
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Whether the remaining-amount prompt is on.
	 *
	 * @since 1.0.26
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'free_shipping_meter_enabled', false );
	}

	/**
	 * Snapshot for the current cart, or null when the feature is off.
	 *
	 * @since 1.0.26
	 *
	 * @return array<string,mixed>|null
	 */
	public function snapshot(): ?array {
		if ( ! $this->is_enabled() ) {
			return null;
		}

		if ( ! function_exists( 'WC' ) || ! WC() || ! WC()->cart ) {
			return $this->empty_snapshot( 'unavailable' );
		}

		$method = $this->matching_method();

		if ( ! $method instanceof \WC_Shipping_Free_Shipping ) {
			return $this->empty_snapshot( 'none' );
		}

		$requires = (string) $method->get_option( 'requires', '' );
		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		$coupon   = $this->has_free_shipping_coupon();
		$minimum  = (float) $method->get_option( 'min_amount', 0 );
		$current  = $this->qualifying_total( $method );
		$met_min  = $minimum > 0 && $current >= $minimum;
		$qualified = $this->is_qualified( $requires, $met_min, $coupon, $minimum );
		$remaining = 0.0;

		if ( in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) && $minimum > 0 && ! $met_min ) {
			$remaining = max( 0, $minimum - $current );
		}

		$remaining_money = Money::from_decimal( (string) $remaining, $currency );
		$minimum_money   = $minimum > 0 ? Money::from_decimal( (string) $minimum, $currency ) : null;
		$current_money   = Money::from_decimal( (string) $current, $currency );

		return array(
			'available'           => true,
			'qualified'           => $qualified,
			'requires'            => $requires,
			'needs_coupon'        => in_array( $requires, array( 'coupon', 'both' ), true ) && ! $coupon,
			'has_coupon'          => $coupon,
			'remaining'           => $remaining_money ? $remaining_money->to_array() : null,
			'minimum'             => $minimum_money ? $minimum_money->to_array() : null,
			'current'             => $current_money ? $current_money->to_array() : null,
			'remaining_formatted' => $remaining_money ? html_entity_decode( $remaining_money->formatted, ENT_QUOTES, 'UTF-8' ) : '',
			'minimum_formatted'   => $minimum_money ? html_entity_decode( $minimum_money->formatted, ENT_QUOTES, 'UTF-8' ) : '',
			'current_formatted'   => $current_money ? html_entity_decode( $current_money->formatted, ENT_QUOTES, 'UTF-8' ) : '',
			'status'              => $qualified ? 'qualified' : ( $remaining > 0 ? 'remaining' : ( 'coupon' === $requires ? 'coupon' : 'none' ) ),
		);
	}

	/**
	 * Shopper sentence for a snapshot.
	 *
	 * @since 1.0.26
	 *
	 * @param array<string,mixed>|null $snapshot Snapshot.
	 * @param string                   $language Language code.
	 * @return string
	 */
	public function message( ?array $snapshot, string $language ): string {
		if ( ! $this->is_enabled() ) {
			return \WoassistcartAi\Language\Shopper_Copy::get( $language, 'free_shipping_off' );
		}

		if ( ! is_array( $snapshot ) || empty( $snapshot['available'] ) ) {
			return \WoassistcartAi\Language\Shopper_Copy::get( $language, 'free_shipping_none' );
		}

		if ( ! empty( $snapshot['qualified'] ) ) {
			return \WoassistcartAi\Language\Shopper_Copy::get( $language, 'free_shipping_reached' );
		}

		$remaining = isset( $snapshot['remaining_formatted'] ) ? (string) $snapshot['remaining_formatted'] : '';
		$minimum   = isset( $snapshot['minimum_formatted'] ) ? (string) $snapshot['minimum_formatted'] : '';

		if ( ! empty( $snapshot['needs_coupon'] ) && '' === $remaining ) {
			return \WoassistcartAi\Language\Shopper_Copy::get( $language, 'free_shipping_coupon' );
		}

		if ( '' !== $remaining ) {
			$item_count = 0;

			if ( function_exists( 'WC' ) && WC() && WC()->cart ) {
				$item_count = (int) WC()->cart->get_cart_contents_count();
			}

			if ( $item_count < 1 && '' !== $minimum ) {
				return \WoassistcartAi\Language\Shopper_Copy::get( $language, 'free_shipping_empty', $minimum );
			}

			$text = \WoassistcartAi\Language\Shopper_Copy::get( $language, 'free_shipping_left', $remaining );

			if ( ! empty( $snapshot['needs_coupon'] ) ) {
				$text .= ' ' . \WoassistcartAi\Language\Shopper_Copy::get( $language, 'free_shipping_coupon' );
			}

			return $text;
		}

		if ( ! empty( $snapshot['needs_coupon'] ) ) {
			return \WoassistcartAi\Language\Shopper_Copy::get( $language, 'free_shipping_coupon' );
		}

		return \WoassistcartAi\Language\Shopper_Copy::get( $language, 'free_shipping_none' );
	}

	/**
	 * Enabled free-shipping method for this cart.
	 *
	 * @since 1.0.26
	 *
	 * @return \WC_Shipping_Free_Shipping|null
	 */
	private function matching_method(): ?\WC_Shipping_Free_Shipping {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return null;
		}

		$zone = $this->matching_zone();

		if ( $zone instanceof \WC_Shipping_Zone ) {
			$method = $this->free_shipping_in_zone( $zone );

			if ( $method instanceof \WC_Shipping_Free_Shipping ) {
				return $method;
			}
		}

		$best     = null;
		$best_min = null;

		foreach ( $this->all_zones() as $candidate ) {
			$method = $this->free_shipping_in_zone( $candidate );

			if ( ! $method instanceof \WC_Shipping_Free_Shipping ) {
				continue;
			}

			$requires = (string) $method->get_option( 'requires', '' );
			$minimum  = (float) $method->get_option( 'min_amount', 0 );

			if ( ! in_array( $requires, array( '', 'min_amount', 'either', 'both', 'coupon' ), true ) ) {
				continue;
			}

			if ( null === $best ) {
				$best     = $method;
				$best_min = $minimum > 0 ? $minimum : PHP_FLOAT_MAX;
				continue;
			}

			if ( $minimum > 0 && $minimum < (float) $best_min ) {
				$best     = $method;
				$best_min = $minimum;
			}
		}

		return $best;
	}

	/**
	 * Zone matching the current shipping package.
	 *
	 * @since 1.0.26
	 *
	 * @return \WC_Shipping_Zone|null
	 */
	private function matching_zone(): ?\WC_Shipping_Zone {
		if ( ! WC()->cart ) {
			return null;
		}

		$packages = WC()->cart->get_shipping_packages();
		$package  = isset( $packages[0] ) && is_array( $packages[0] ) ? $packages[0] : array();

		if ( array() === $package ) {
			$package = array(
				'destination' => array(
					'country'  => WC()->customer ? (string) WC()->customer->get_shipping_country() : '',
					'state'    => WC()->customer ? (string) WC()->customer->get_shipping_state() : '',
					'postcode' => WC()->customer ? (string) WC()->customer->get_shipping_postcode() : '',
					'city'     => WC()->customer ? (string) WC()->customer->get_shipping_city() : '',
				),
			);
		}

		$zone = \WC_Shipping_Zones::get_zone_matching_package( $package );

		return $zone instanceof \WC_Shipping_Zone ? $zone : null;
	}

	/**
	 * All shipping zones, including the fallback zone.
	 *
	 * @since 1.0.26
	 *
	 * @return \WC_Shipping_Zone[]
	 */
	private function all_zones(): array {
		$zones = array();

		foreach ( \WC_Shipping_Zones::get_zones() as $row ) {
			$id = isset( $row['zone_id'] ) ? (int) $row['zone_id'] : ( isset( $row['id'] ) ? (int) $row['id'] : 0 );
			$zones[] = new \WC_Shipping_Zone( $id );
		}

		$zones[] = new \WC_Shipping_Zone( 0 );

		return $zones;
	}

	/**
	 * First enabled free-shipping method in a zone.
	 *
	 * @since 1.0.26
	 *
	 * @param \WC_Shipping_Zone $zone Zone.
	 * @return \WC_Shipping_Free_Shipping|null
	 */
	private function free_shipping_in_zone( \WC_Shipping_Zone $zone ): ?\WC_Shipping_Free_Shipping {
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( $method instanceof \WC_Shipping_Free_Shipping && $method->is_enabled() ) {
				return $method;
			}
		}

		return null;
	}

	/**
	 * Cart total WooCommerce uses for the minimum-amount check.
	 *
	 * @since 1.0.26
	 *
	 * @param \WC_Shipping_Free_Shipping $method Method.
	 * @return float
	 */
	private function qualifying_total( \WC_Shipping_Free_Shipping $method ): float {
		$total = (float) WC()->cart->get_displayed_subtotal();

		if ( 'no' === (string) $method->get_option( 'ignore_discounts', 'no' ) ) {
			$total -= (float) WC()->cart->get_discount_total();

			if ( WC()->cart->display_prices_including_tax() ) {
				$total -= (float) WC()->cart->get_discount_tax();
			}
		}

		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;

		return round( $total, $decimals );
	}

	/**
	 * Whether a valid free-shipping coupon is on the cart.
	 *
	 * @since 1.0.26
	 *
	 * @return bool
	 */
	private function has_free_shipping_coupon(): bool {
		foreach ( WC()->cart->get_coupons() as $coupon ) {
			if ( $coupon instanceof \WC_Coupon && $coupon->is_valid() && $coupon->get_free_shipping() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether WooCommerce would offer this free-shipping method.
	 *
	 * @since 1.0.26
	 *
	 * @param string $requires Requires setting.
	 * @param bool   $met_min  Minimum met.
	 * @param bool   $coupon   Free-shipping coupon present.
	 * @param float  $minimum  Minimum amount.
	 * @return bool
	 */
	private function is_qualified( string $requires, bool $met_min, bool $coupon, float $minimum ): bool {
		return match ( $requires ) {
			'min_amount' => $met_min,
			'coupon'     => $coupon,
			'both'       => $met_min && $coupon,
			'either'     => $met_min || $coupon,
			default      => true,
		} && ( 'min_amount' !== $requires || $minimum > 0 || $met_min );
	}

	/**
	 * Snapshot when no usable method exists.
	 *
	 * @since 1.0.26
	 *
	 * @param string $status Status.
	 * @return array<string,mixed>
	 */
	private function empty_snapshot( string $status ): array {
		return array(
			'available'           => false,
			'qualified'           => false,
			'requires'            => '',
			'needs_coupon'        => false,
			'has_coupon'          => false,
			'remaining'           => null,
			'minimum'             => null,
			'current'             => null,
			'remaining_formatted' => '',
			'minimum_formatted'   => '',
			'current_formatted'   => '',
			'status'              => $status,
		);
	}
}
