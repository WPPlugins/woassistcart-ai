<?php
/**
 * Money value object.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * A monetary amount in integer minor units.
 *
 * @since 0.3.0
 */
final class Money {

	/**
	 * Amount in minor units (cents).
	 *
	 * @since 0.3.0
	 * @var int
	 */
	public readonly int $amount_minor;

	/**
	 * ISO currency code.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public readonly string $currency;

	/**
	 * Store-formatted display string, HTML stripped.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	public readonly string $formatted;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param int    $amount_minor Amount in minor units.
	 * @param string $currency     Currency code.
	 * @param string $formatted    Display string.
	 */
	public function __construct( int $amount_minor, string $currency, string $formatted ) {
		$this->amount_minor = $amount_minor;
		$this->currency     = strtoupper( $currency );
		$this->formatted    = $formatted;
	}

	/**
	 * Builds from a WooCommerce decimal price string.
	 *
	 * @since 0.3.0
	 *
	 * @param string      $price    Decimal string.
	 * @param string|null $currency  Currency code, or null for the store default.
	 * @return self|null
	 */
	public static function from_decimal( string $price, ?string $currency = null ): ?self {
		$price = trim( $price );

		if ( '' === $price ) {
			return null;
		}

		$currency = $currency ? strtoupper( $currency ) : ( function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD' );
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
		$float    = (float) $price;

		if ( ! is_finite( $float ) ) {
			return null;
		}

		$amount_minor = (int) round( $float * ( 10 ** max( 0, $decimals ) ) );
		$formatted    = function_exists( 'wc_price' )
			? wp_strip_all_tags( (string) wc_price( $float ) )
			: ( $currency . ' ' . number_format( $float, $decimals, '.', '' ) );

		return new self( $amount_minor, $currency, $formatted );
	}

	/**
	 * Amount in major currency units, for range checks.
	 *
	 * @since 0.4.0
	 *
	 * @return float
	 */
	public function as_major(): float {
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;

		return $this->amount_minor / ( 10 ** max( 0, $decimals ) );
	}

	/**
	 * JSON form.
	 *
	 * @since 0.3.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'_schema'      => 'money.v1',
			'amount_minor' => $this->amount_minor,
			'currency'     => $this->currency,
			'formatted'    => $this->formatted,
		);
	}
}
