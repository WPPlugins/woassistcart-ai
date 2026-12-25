<?php
/**
 * Restock hooks and unsubscribe links for stock alerts.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Stock;

defined( 'ABSPATH' ) || exit;

/**
 * Sends alerts when WooCommerce marks a product in stock.
 *
 * @since 1.0.12
 */
final class Stock_Alert_Tracker {

	/**
	 * Alert service.
	 *
	 * @since 1.0.12
	 * @var Stock_Alert_Service
	 */
	private Stock_Alert_Service $alerts;

	/**
	 * Constructor.
	 *
	 * @since 1.0.12
	 *
	 * @param Stock_Alert_Service $alerts Alerts.
	 */
	public function __construct( Stock_Alert_Service $alerts ) {
		$this->alerts = $alerts;
	}

	/**
	 * Registers storefront and catalog hooks.
	 *
	 * @since 1.0.12
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'on_product_status' ), 20, 2 );
		add_action( 'woocommerce_variation_set_stock_status', array( $this, 'on_variation_status' ), 20, 2 );
		add_action( 'template_redirect', array( $this, 'handle_unsubscribe' ) );
		add_action( 'woassistcart_ai_stock_alerts', array( $this->alerts, 'process_due' ) );
	}

	/**
	 * Handles a parent product stock-status change.
	 *
	 * @since 1.0.12
	 *
	 * @param int    $product_id Product ID.
	 * @param string $status     New status.
	 * @return void
	 */
	public function on_product_status( $product_id, $status ): void {
		if ( 'instock' === (string) $status ) {
			$this->alerts->notify_product( (int) $product_id );
		}
	}

	/**
	 * Handles a variation stock-status change.
	 *
	 * @since 1.0.12
	 *
	 * @param int    $variation_id Variation ID.
	 * @param string $status       New status.
	 * @return void
	 */
	public function on_variation_status( $variation_id, $status ): void {
		if ( 'instock' !== (string) $status || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$variation = wc_get_product( (int) $variation_id );

		if ( $variation instanceof \WC_Product ) {
			$this->alerts->notify_product( (int) $variation->get_parent_id() );
		}
	}

	/**
	 * Handles unsubscribe links.
	 *
	 * @since 1.0.12
	 *
	 * @return void
	 */
	public function handle_unsubscribe(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token is the secret; no cookie auth is involved.
		$token = isset( $_GET['woassistcart_ai_stock_unsubscribe'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['woassistcart_ai_stock_unsubscribe'] ) ) : '';

		if ( '' === $token ) {
			return;
		}

		$this->alerts->unsubscribe( $token );
		wp_die( esc_html__( 'You will not receive more stock alerts for this product.', 'woassistcart-ai' ) );
	}
}
