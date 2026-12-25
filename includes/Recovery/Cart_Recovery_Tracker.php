<?php
/**
 * Storefront cart recovery hooks.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recovery;

use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Captures carts, checkout emails, restore links and unsubscribe requests.
 *
 * @since 1.0.11
 */
final class Cart_Recovery_Tracker {

	/**
	 * Recovery service.
	 *
	 * @since 1.0.11
	 * @var Cart_Recovery_Service
	 */
	private Cart_Recovery_Service $recovery;

	/**
	 * Settings.
	 *
	 * @since 1.0.11
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.11
	 *
	 * @param Cart_Recovery_Service $recovery Recovery.
	 * @param Settings              $settings Settings.
	 */
	public function __construct( Cart_Recovery_Service $recovery, Settings $settings ) {
		$this->recovery = $recovery;
		$this->settings = $settings;
	}

	/**
	 * Registers storefront hooks.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_add_to_cart', array( $this, 'capture_cart' ), 20 );
		add_action( 'woocommerce_cart_item_removed', array( $this, 'capture_cart' ), 20 );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( $this, 'capture_cart' ), 20 );
		add_action( 'woocommerce_cart_emptied', array( $this, 'capture_cart' ), 20 );
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'capture_checkout_email' ) );
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'render_consent' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'capture_order_email' ), 20, 1 );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'mark_recovered' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'mark_recovered_order' ), 20, 1 );
		add_action( 'template_redirect', array( $this, 'handle_links' ) );
		add_action( 'woassistcart_ai_cart_recovery', array( $this->recovery, 'process_due' ) );
	}

	/**
	 * Snapshots the current cart.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function capture_cart(): void {
		$this->recovery->capture();
	}

	/**
	 * Captures the checkout email from the classic checkout form.
	 *
	 * @since 1.0.11
	 *
	 * @param string $posted Posted checkout fields.
	 * @return void
	 */
	public function capture_checkout_email( string $posted ): void {
		parse_str( $posted, $fields );
		$email   = isset( $fields['billing_email'] ) ? sanitize_email( (string) $fields['billing_email'] ) : '';
		$consent = ! empty( $fields['woassistcart_ai_recovery_consent'] );
		$this->recovery->capture( $email, $consent );
	}

	/**
	 * Captures email and consent when the order is created.
	 *
	 * @since 1.0.11
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function capture_order_email( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$consent = ! empty( $_POST['woassistcart_ai_recovery_consent'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checkout nonce is verified by WooCommerce.
		$this->recovery->capture( (string) $order->get_billing_email(), $consent );
	}

	/**
	 * Marks the cart recovered after classic checkout.
	 *
	 * @since 1.0.11
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function mark_recovered( int $order_id ): void {
		$this->recovery->mark_order_recovered( $order_id );
	}

	/**
	 * Marks the cart recovered after Store API checkout.
	 *
	 * @since 1.0.11
	 *
	 * @param \WC_Order $order Order.
	 * @return void
	 */
	public function mark_recovered_order( $order ): void {
		if ( $order instanceof \WC_Order ) {
			$this->recovery->mark_order_recovered( $order->get_id() );
		}
	}

	/**
	 * Optional checkout consent checkbox.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function render_consent(): void {
		if ( ! $this->recovery->is_enabled() || ! $this->settings->get_bool( 'cart_recovery_require_consent', true ) ) {
			return;
		}

		woocommerce_form_field(
			'woassistcart_ai_recovery_consent',
			array(
				'type'  => 'checkbox',
				'label' => __( 'Email me a reminder if I leave items in my cart.', 'woassistcart-ai' ),
			),
			''
		);
	}

	/**
	 * Handles restore and unsubscribe links.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function handle_links(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token is the secret; no cookie auth is involved.
		$recover = isset( $_GET['woassistcart_ai_recover'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['woassistcart_ai_recover'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token is the secret; no cookie auth is involved.
		$unsub = isset( $_GET['woassistcart_ai_unsubscribe'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['woassistcart_ai_unsubscribe'] ) ) : '';

		if ( '' !== $unsub ) {
			$this->recovery->unsubscribe( $unsub );
			wp_die( esc_html__( 'You will not receive more cart reminder emails for this cart.', 'woassistcart-ai' ) );
		}

		if ( '' === $recover ) {
			return;
		}

		$this->recovery->restore( $recover );

		$redirect = (string) $this->settings->get( 'cart_recovery_redirect', 'cart' );
		$url      = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );

		if ( 'checkout' === $redirect && function_exists( 'wc_get_checkout_url' ) ) {
			$url = wc_get_checkout_url();
		} elseif ( 'custom' === $redirect ) {
			$custom = (string) $this->settings->get( 'cart_recovery_custom_url', '' );
			if ( '' !== $custom ) {
				$url = $custom;
			}
		}

		wp_safe_redirect( remove_query_arg( 'woassistcart_ai_recover', $url ) );
		exit;
	}
}
