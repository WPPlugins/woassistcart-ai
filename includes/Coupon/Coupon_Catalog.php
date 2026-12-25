<?php
/**
 * Live WooCommerce coupon offers.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Coupon;

use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Lists published coupons the current shopper may use. Never creates coupons.
 *
 * @since 1.0.9
 */
final class Coupon_Catalog {

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.9
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.9
	 *
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Content_Sanitizer $sanitizer ) {
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Offerable coupons for the current shopper.
	 *
	 * @since 1.0.9
	 *
	 * @param int $limit Maximum coupons.
	 * @return array<int,array<string,mixed>>
	 */
	public function offerable( int $limit = 8 ): array {
		if ( ! class_exists( '\WC_Coupon' ) ) {
			return array();
		}

		$limit = max( 1, min( 12, $limit ) );
		$posts = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 40,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$out = array();

		foreach ( $posts as $post ) {
			$card = $this->card_for( new \WC_Coupon( $post->ID ) );

			if ( null === $card ) {
				continue;
			}

			$out[] = $card;

			if ( $limit <= count( $out ) ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Whether any offerable coupon exists.
	 *
	 * @since 1.0.9
	 *
	 * @return bool
	 */
	public function has_offerable(): bool {
		return array() !== $this->offerable( 1 );
	}

	/**
	 * Public card for one coupon, or null when it should not be offered.
	 *
	 * @since 1.0.9
	 *
	 * @param \WC_Coupon $coupon Coupon.
	 * @return array<string,mixed>|null
	 */
	public function card_for( \WC_Coupon $coupon ): ?array {
		$code = wc_format_coupon_code( (string) $coupon->get_code() );

		if ( '' === $code || $coupon->get_id() < 1 ) {
			return null;
		}

		if ( 'publish' !== get_post_status( $coupon->get_id() ) ) {
			return null;
		}

		$expires = $coupon->get_date_expires();

		if ( $expires && $expires->getTimestamp() < time() ) {
			return null;
		}

		$limit = (int) $coupon->get_usage_limit();

		if ( $limit > 0 && (int) $coupon->get_usage_count() >= $limit ) {
			return null;
		}

		$emails = $coupon->get_email_restrictions();

		if ( is_array( $emails ) && array() !== $emails ) {
			$shopper = $this->shopper_email();

			if ( '' === $shopper || ! $this->email_allowed( $shopper, $emails ) ) {
				return null;
			}
		}

		$amount = (string) $coupon->get_amount();
		$type   = (string) $coupon->get_discount_type();
		$min    = (string) $coupon->get_minimum_amount();

		return array(
			'_schema'       => 'coupon_card.v1',
			'code'          => $code,
			'discount_type' => $type,
			'amount'        => $amount,
			'label'         => $this->label( $type, $amount, (bool) $coupon->get_free_shipping() ),
			'description'   => $this->sanitizer->sanitize( (string) $coupon->get_description(), 180 ),
			'minimum'       => '' !== $min && is_numeric( $min ) ? (float) $min : null,
			'expires'       => $expires ? $expires->date( 'Y-m-d' ) : '',
			'free_shipping' => (bool) $coupon->get_free_shipping(),
		);
	}

	/**
	 * Finds a published coupon by code.
	 *
	 * @since 1.0.9
	 *
	 * @param string $code Coupon code.
	 * @return \WC_Coupon|null
	 */
	public function find_published( string $code ): ?\WC_Coupon {
		$code = wc_format_coupon_code( $code );

		if ( '' === $code || ! class_exists( '\WC_Coupon' ) ) {
			return null;
		}

		$coupon = new \WC_Coupon( $code );

		if ( $coupon->get_id() < 1 || 'publish' !== get_post_status( $coupon->get_id() ) ) {
			return null;
		}

		return $coupon;
	}

	/**
	 * Human discount label from live coupon fields.
	 *
	 * @since 1.0.9
	 *
	 * @param string $type          Discount type.
	 * @param string $amount        Amount.
	 * @param bool   $free_shipping Free shipping flag.
	 * @return string
	 */
	private function label( string $type, string $amount, bool $free_shipping ): string {
		$label = '';

		if ( 'percent' === $type && is_numeric( $amount ) ) {
			$label = rtrim( rtrim( number_format( (float) $amount, 2, '.', '' ), '0' ), '.' ) . '% off';
		} elseif ( in_array( $type, array( 'fixed_cart', 'fixed_product' ), true ) && function_exists( 'wc_price' ) ) {
			$label = wp_strip_all_tags( html_entity_decode( wc_price( (float) $amount ), ENT_QUOTES, 'UTF-8' ) ) . ' off';
		}

		if ( $free_shipping ) {
			$label = '' !== $label ? $label . ' + free shipping' : 'Free shipping';
		}

		return '' !== $label ? $label : 'Coupon';
	}

	/**
	 * Current shopper email, if known.
	 *
	 * @since 1.0.9
	 *
	 * @return string
	 */
	private function shopper_email(): string {
		if ( is_user_logged_in() ) {
			$user = wp_get_current_user();

			if ( $user && is_email( $user->user_email ) ) {
				return strtolower( (string) $user->user_email );
			}
		}

		if ( function_exists( 'WC' ) && WC()->customer ) {
			$email = (string) WC()->customer->get_billing_email();

			if ( is_email( $email ) ) {
				return strtolower( $email );
			}
		}

		return '';
	}

	/**
	 * Whether an email matches WooCommerce coupon restrictions.
	 *
	 * @since 1.0.9
	 *
	 * @param string   $email  Shopper email.
	 * @param string[] $rules  Restriction rules.
	 * @return bool
	 */
	private function email_allowed( string $email, array $rules ): bool {
		foreach ( $rules as $rule ) {
			$rule = strtolower( trim( (string) $rule ) );

			if ( '' === $rule ) {
				continue;
			}

			if ( $rule === $email ) {
				return true;
			}

			if ( str_contains( $rule, '*' ) ) {
				$pattern = '/^' . str_replace( '\*', '.*', preg_quote( $rule, '/' ) ) . '$/i';

				if ( preg_match( $pattern, $email ) ) {
					return true;
				}
			}
		}

		return false;
	}
}
