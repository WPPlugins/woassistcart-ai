<?php
/**
 * Price-change hooks and unsubscribe links for the wishlist.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Wishlist;

defined( 'ABSPATH' ) || exit;

/**
 * Sends price-drop emails when WooCommerce changes a product price.
 *
 * @since 1.0.23
 */
final class Wishlist_Tracker {

	/**
	 * Wishlist service.
	 *
	 * @since 1.0.23
	 * @var Wishlist_Service
	 */
	private Wishlist_Service $wishlist;

	/**
	 * Constructor.
	 *
	 * @since 1.0.23
	 *
	 * @param Wishlist_Service $wishlist Wishlist.
	 */
	public function __construct( Wishlist_Service $wishlist ) {
		$this->wishlist = $wishlist;
	}

	/**
	 * Registers storefront and catalog hooks.
	 *
	 * @since 1.0.23
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_update_product', array( $this, 'on_product_update' ), 20, 1 );
		add_action( 'woocommerce_update_product_variation', array( $this, 'on_variation_update' ), 20, 1 );
		add_action( 'woocommerce_scheduled_sales', array( $this, 'on_scheduled_sales' ) );
		add_action( 'template_redirect', array( $this, 'handle_unsubscribe' ) );
		add_action( 'woassistcart_ai_wishlist', array( $this->wishlist, 'process_due' ) );
	}

	/**
	 * Handles a parent product save.
	 *
	 * @since 1.0.23
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public function on_product_update( $product_id ): void {
		$this->wishlist->notify_product( (int) $product_id );
	}

	/**
	 * Handles a variation save.
	 *
	 * @since 1.0.23
	 *
	 * @param int $variation_id Variation ID.
	 * @return void
	 */
	public function on_variation_update( $variation_id ): void {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$variation = wc_get_product( (int) $variation_id );

		if ( $variation instanceof \WC_Product ) {
			$this->wishlist->notify_product( (int) $variation->get_parent_id() );
		}
	}

	/**
	 * Rechecks watched products after scheduled sales change.
	 *
	 * @since 1.0.23
	 *
	 * @return void
	 */
	public function on_scheduled_sales(): void {
		$this->wishlist->process_due();
	}

	/**
	 * Handles unsubscribe links.
	 *
	 * @since 1.0.23
	 *
	 * @return void
	 */
	public function handle_unsubscribe(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token is the secret; no cookie auth is involved.
		$token = isset( $_GET['woassistcart_ai_wishlist_unsubscribe'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['woassistcart_ai_wishlist_unsubscribe'] ) ) : '';

		if ( '' === $token ) {
			return;
		}

		$this->wishlist->unsubscribe( $token );
		wp_die( esc_html__( 'You will not receive more price-drop emails for this product.', 'woassistcart-ai' ) );
	}
}
