<?php
/**
 * In-chat checkout against WooCommerce.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Checkout;

use WoassistcartAi\Contracts\Cart_Service_Interface;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a checkout snapshot and places an order through WooCommerce.
 *
 * Prices, shipping, taxes and payment methods come from WooCommerce. Card
 * numbers are never collected here.
 *
 * @since 1.0.22
 */
final class Checkout_Desk {

	/**
	 * Settings.
	 *
	 * @since 1.0.22
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Cart.
	 *
	 * @since 1.0.22
	 * @var Cart_Service_Interface
	 */
	private Cart_Service_Interface $cart;

	/**
	 * Constructor.
	 *
	 * @since 1.0.22
	 *
	 * @param Settings               $settings Settings.
	 * @param Cart_Service_Interface $cart     Cart.
	 */
	public function __construct( Settings $settings, Cart_Service_Interface $cart ) {
		$this->settings = $settings;
		$this->cart     = $cart;
	}

	/**
	 * Whether shoppers may check out inside the assistant.
	 *
	 * @since 1.0.22
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->settings->get_bool( 'in_chat_checkout_enabled', false )
			&& $this->settings->is_tool_enabled( 'get_cart' );
	}

	/**
	 * Checkout form payload for the current cart.
	 *
	 * @since 1.0.22
	 *
	 * @return array<string,mixed>
	 */
	public function snapshot(): array {
		$this->boot_cart();

		$cart     = $this->cart->get_cart()->to_array();
		$total    = $cart['totals']['total']['formatted'] ?? '';
		$cart['total'] = is_string( $total ) ? html_entity_decode( wp_strip_all_tags( $total ), ENT_QUOTES, 'UTF-8' ) : '';
		$customer = ( function_exists( 'WC' ) && WC()->customer ) ? WC()->customer : null;
		$country  = $customer ? (string) $customer->get_billing_country() : '';

		if ( '' === $country && function_exists( 'WC' ) && WC()->countries ) {
			$country = (string) WC()->countries->get_base_country();
		}

		return array(
			'enabled'        => $this->enabled(),
			'cart'           => $cart,
			'needs_shipping' => ! empty( $cart['needs_shipping'] ),
			'guest_allowed'  => 'yes' === get_option( 'woocommerce_enable_guest_checkout', 'yes' ) || is_user_logged_in(),
			'needs_login'    => 'yes' !== get_option( 'woocommerce_enable_guest_checkout', 'yes' ) && ! is_user_logged_in(),
			'terms'          => $this->terms_required(),
			'checkout_url'   => function_exists( 'wc_get_checkout_url' ) ? (string) wc_get_checkout_url() : '',
			'fields'         => $this->fields( $customer, $country ),
			'countries'      => $this->countries(),
			'gateways'       => $this->gateways(),
			'shipping'       => $this->shipping_rates(),
		);
	}

	/**
	 * Places an order from posted checkout fields.
	 *
	 * @since 1.0.22
	 *
	 * @param array<string,mixed> $input Posted fields.
	 * @return array<string,mixed>|\WP_Error
	 */
	public function place( array $input ) {
		$this->boot_cart();

		if ( ! $this->enabled() ) {
			return new \WP_Error( 'woassistcart_ai_checkout_disabled', __( 'In-chat checkout is turned off.', 'woassistcart-ai' ), array( 'status' => 403 ) );
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return new \WP_Error( 'woassistcart_ai_checkout_empty', __( 'Your cart is empty.', 'woassistcart-ai' ), array( 'status' => 400 ) );
		}

		if ( 'yes' !== get_option( 'woocommerce_enable_guest_checkout', 'yes' ) && ! is_user_logged_in() ) {
			return new \WP_Error( 'woassistcart_ai_checkout_login', __( 'Please sign in to check out.', 'woassistcart-ai' ), array( 'status' => 401 ) );
		}

		$data = $this->posted( $input );

		if ( $this->terms_required() && empty( $input['terms'] ) ) {
			return new \WP_Error( 'woassistcart_ai_checkout_terms', __( 'Please accept the terms to place the order.', 'woassistcart-ai' ), array( 'status' => 400 ) );
		}

		$this->apply_customer( $data );
		$this->choose_shipping( isset( $input['shipping_method'] ) ? (string) $input['shipping_method'] : '' );
		WC()->cart->calculate_totals();

		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : array();
		$method   = $data['payment_method'];

		if ( array() === $gateways ) {
			return new \WP_Error(
				'woassistcart_ai_checkout_gateway',
				__( 'No payment method is available in chat. Continue on the checkout page.', 'woassistcart-ai' ),
				array(
					'status'       => 400,
					'checkout_url' => wc_get_checkout_url(),
				)
			);
		}

		if ( '' === $method || ! isset( $gateways[ $method ] ) ) {
			return new \WP_Error( 'woassistcart_ai_checkout_payment', __( 'Choose a payment method.', 'woassistcart-ai' ), array( 'status' => 400 ) );
		}

		WC()->session->set( 'chosen_payment_method', $method );

		$checkout = WC()->checkout();
		$errors   = new \WP_Error();
		$this->validate_with_woocommerce( $checkout, $data, $errors );

		if ( $errors->has_errors() ) {
			return new \WP_Error(
				'woassistcart_ai_checkout_invalid',
				implode( ' ', $errors->get_error_messages() ),
				array( 'status' => 400 )
			);
		}

		$order_id = $checkout->create_order( $data );

		if ( is_wp_error( $order_id ) ) {
			return $order_id;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return new \WP_Error( 'woassistcart_ai_checkout_failed', __( 'The order could not be created.', 'woassistcart-ai' ), array( 'status' => 500 ) );
		}

		$result = $gateways[ $method ]->process_payment( $order_id );

		if ( ! is_array( $result ) || 'success' !== ( $result['result'] ?? '' ) ) {
			return new \WP_Error( 'woassistcart_ai_checkout_payment_failed', __( 'Payment could not be completed. Continue on the checkout page.', 'woassistcart-ai' ), array( 'status' => 400, 'checkout_url' => wc_get_checkout_url() ) );
		}

		$redirect = isset( $result['redirect'] ) ? (string) $result['redirect'] : '';
		$thankyou = $order->get_checkout_order_received_url();
		$needs_pay = '' !== $redirect && ! str_contains( $redirect, 'order-received' );

		$result = array(
			'order_id'     => $order->get_id(),
			'order_number' => $order->get_order_number(),
			'status'       => $order->get_status(),
			'total'        => html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ),
			'thankyou_url' => $thankyou,
			'pay_url'      => $needs_pay ? $redirect : '',
			'needs_pay'    => $needs_pay,
		);

		do_action( 'woassistcart_ai_checkout_placed', $result );

		return $result;
	}

	/**
	 * Loads the WooCommerce cart for this request.
	 *
	 * @since 1.0.22
	 *
	 * @return void
	 */
	private function boot_cart(): void {
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
	}

	/**
	 * Prefill fields from the current customer.
	 *
	 * @since 1.0.22
	 *
	 * @param \WC_Customer|null $customer Customer.
	 * @param string            $country  Country code.
	 * @return array<string,string>
	 */
	private function fields( $customer, string $country ): array {
		$get = static function ( $customer, string $method ): string {
			return ( $customer && is_callable( array( $customer, $method ) ) ) ? (string) $customer->{$method}() : '';
		};

		return array(
			'billing_first_name' => $get( $customer, 'get_billing_first_name' ),
			'billing_last_name'  => $get( $customer, 'get_billing_last_name' ),
			'billing_email'      => $get( $customer, 'get_billing_email' ) ?: ( is_user_logged_in() ? (string) wp_get_current_user()->user_email : '' ),
			'billing_phone'      => $get( $customer, 'get_billing_phone' ),
			'billing_country'    => $get( $customer, 'get_billing_country' ) ?: $country,
			'billing_address_1'  => $get( $customer, 'get_billing_address_1' ),
			'billing_city'       => $get( $customer, 'get_billing_city' ),
			'billing_state'      => $get( $customer, 'get_billing_state' ),
			'billing_postcode'   => $get( $customer, 'get_billing_postcode' ),
		);
	}

	/**
	 * Allowed selling countries.
	 *
	 * @since 1.0.22
	 *
	 * @return array<int,array{code:string,name:string}>
	 */
	private function countries(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array();
		}

		$out = array();

		foreach ( WC()->countries->get_allowed_countries() as $code => $name ) {
			$out[] = array(
				'code' => (string) $code,
				'name' => (string) $name,
			);
		}

		return $out;
	}

	/**
	 * Available payment gateways.
	 *
	 * @since 1.0.22
	 *
	 * @return array<int,array{id:string,title:string,description:string}>
	 */
	private function gateways(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}

		$out = array();

		foreach ( WC()->payment_gateways()->get_available_payment_gateways() as $id => $gateway ) {
			$out[] = array(
				'id'          => sanitize_key( (string) $id ),
				'title'       => wp_strip_all_tags( (string) $gateway->get_title() ),
				'description' => wp_strip_all_tags( (string) $gateway->get_description() ),
			);
		}

		return $out;
	}

	/**
	 * Available shipping rates for the current cart.
	 *
	 * @since 1.0.22
	 *
	 * @return array<int,array{id:string,label:string}>
	 */
	private function shipping_rates(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->needs_shipping() ) {
			return array();
		}

		WC()->cart->calculate_shipping();
		$out = array();

		foreach ( WC()->shipping()->get_packages() as $package ) {
			$rates = isset( $package['rates'] ) && is_array( $package['rates'] ) ? $package['rates'] : array();
			foreach ( $rates as $rate_id => $rate ) {
				$out[] = array(
					'id'    => (string) $rate_id,
					'label' => html_entity_decode( wp_strip_all_tags( (string) $rate->get_label() . ' ' . wc_price( $rate->get_cost() ) ), ENT_QUOTES, 'UTF-8' ),
				);
			}
		}

		return $out;
	}

	/**
	 * Sanitized checkout post data.
	 *
	 * @since 1.0.22
	 *
	 * @param array<string,mixed> $input Raw input.
	 * @return array<string,mixed>
	 */
	private function posted( array $input ): array {
		$country = strtoupper( sanitize_text_field( (string) ( $input['billing_country'] ?? '' ) ) );

		return array(
			'billing_first_name' => sanitize_text_field( (string) ( $input['billing_first_name'] ?? '' ) ),
			'billing_last_name'  => sanitize_text_field( (string) ( $input['billing_last_name'] ?? '' ) ),
			'billing_email'      => sanitize_email( (string) ( $input['billing_email'] ?? '' ) ),
			'billing_phone'      => sanitize_text_field( (string) ( $input['billing_phone'] ?? '' ) ),
			'billing_country'    => $country,
			'billing_address_1'  => sanitize_text_field( (string) ( $input['billing_address_1'] ?? '' ) ),
			'billing_city'       => sanitize_text_field( (string) ( $input['billing_city'] ?? '' ) ),
			'billing_state'      => sanitize_text_field( (string) ( $input['billing_state'] ?? '' ) ),
			'billing_postcode'   => sanitize_text_field( (string) ( $input['billing_postcode'] ?? '' ) ),
			'shipping_first_name'=> sanitize_text_field( (string) ( $input['billing_first_name'] ?? '' ) ),
			'shipping_last_name' => sanitize_text_field( (string) ( $input['billing_last_name'] ?? '' ) ),
			'shipping_country'   => $country,
			'shipping_address_1' => sanitize_text_field( (string) ( $input['billing_address_1'] ?? '' ) ),
			'shipping_city'      => sanitize_text_field( (string) ( $input['billing_city'] ?? '' ) ),
			'shipping_state'     => sanitize_text_field( (string) ( $input['billing_state'] ?? '' ) ),
			'shipping_postcode'  => sanitize_text_field( (string) ( $input['billing_postcode'] ?? '' ) ),
			'payment_method'     => sanitize_key( (string) ( $input['payment_method'] ?? '' ) ),
			'ship_to_different_address' => 0,
			'terms'              => ! empty( $input['terms'] ) ? 1 : 0,
			'terms-field'        => $this->terms_required() ? 1 : 0,
		);
	}

	/**
	 * Runs WooCommerce checkout validation. The core method is protected.
	 *
	 * @since 1.0.22
	 *
	 * @param \WC_Checkout        $checkout Checkout.
	 * @param array<string,mixed> $data     Posted data.
	 * @param \WP_Error           $errors   Errors.
	 * @return void
	 */
	private function validate_with_woocommerce( \WC_Checkout $checkout, array $data, \WP_Error $errors ): void {
		$validate = \Closure::bind(
			function ( array $posted, \WP_Error $bag ): void {
				$this->validate_checkout( $posted, $bag );
			},
			$checkout,
			\WC_Checkout::class
		);

		if ( $validate instanceof \Closure ) {
			$validate( $data, $errors );
		}
	}

	/**
	 * Writes billing and shipping onto the WooCommerce customer.
	 *
	 * @since 1.0.22
	 *
	 * @param array<string,mixed> $data Posted data.
	 * @return void
	 */
	private function apply_customer( array $data ): void {
		if ( ! WC()->customer ) {
			return;
		}

		WC()->customer->set_billing_first_name( (string) $data['billing_first_name'] );
		WC()->customer->set_billing_last_name( (string) $data['billing_last_name'] );
		WC()->customer->set_billing_email( (string) $data['billing_email'] );
		WC()->customer->set_billing_phone( (string) $data['billing_phone'] );
		WC()->customer->set_billing_country( (string) $data['billing_country'] );
		WC()->customer->set_billing_address_1( (string) $data['billing_address_1'] );
		WC()->customer->set_billing_city( (string) $data['billing_city'] );
		WC()->customer->set_billing_state( (string) $data['billing_state'] );
		WC()->customer->set_billing_postcode( (string) $data['billing_postcode'] );
		WC()->customer->set_shipping_first_name( (string) $data['shipping_first_name'] );
		WC()->customer->set_shipping_last_name( (string) $data['shipping_last_name'] );
		WC()->customer->set_shipping_country( (string) $data['shipping_country'] );
		WC()->customer->set_shipping_address_1( (string) $data['shipping_address_1'] );
		WC()->customer->set_shipping_city( (string) $data['shipping_city'] );
		WC()->customer->set_shipping_state( (string) $data['shipping_state'] );
		WC()->customer->set_shipping_postcode( (string) $data['shipping_postcode'] );
		WC()->customer->save();
	}

	/**
	 * Chooses a shipping rate, or the first available rate.
	 *
	 * @since 1.0.22
	 *
	 * @param string $method Requested rate ID.
	 * @return void
	 */
	private function choose_shipping( string $method ): void {
		if ( ! WC()->cart || ! WC()->cart->needs_shipping() ) {
			return;
		}

		WC()->cart->calculate_shipping();
		$chosen = array();

		foreach ( WC()->shipping()->get_packages() as $index => $package ) {
			$rates = isset( $package['rates'] ) && is_array( $package['rates'] ) ? $package['rates'] : array();
			if ( '' !== $method && isset( $rates[ $method ] ) ) {
				$chosen[ $index ] = $method;
			} elseif ( array() !== $rates ) {
				$chosen[ $index ] = (string) array_key_first( $rates );
			}
		}

		if ( array() !== $chosen ) {
			WC()->session->set( 'chosen_shipping_methods', $chosen );
		}
	}

	/**
	 * Whether checkout terms must be accepted.
	 *
	 * @since 1.0.22
	 *
	 * @return bool
	 */
	private function terms_required(): bool {
		return function_exists( 'wc_terms_and_conditions_checkbox_enabled' ) && wc_terms_and_conditions_checkbox_enabled();
	}
}
