<?php
/**
 * Cart service contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\DTO\Cart_DTO;
use WoassistcartAi\DTO\Cart_Preview;

defined( 'ABSPATH' ) || exit;

/**
 * Cart mutations. Implementations must re-load WooCommerce state; never trust the model.
 *
 * @since 0.5.0
 */
interface Cart_Service_Interface {

	/**
	 * Current session cart.
	 *
	 * @since 0.5.0
	 *
	 * @return Cart_DTO
	 */
	public function get_cart(): Cart_DTO;

	/**
	 * Validates an add without mutating. Prices come from WooCommerce.
	 *
	 * @since 0.5.0
	 *
	 * @param int                  $product_id   Parent or simple product ID.
	 * @param int                  $quantity     Quantity.
	 * @param int                  $variation_id Variation ID, or 0.
	 * @param array<string,string> $attributes   Requested attributes.
	 * @return Cart_Preview
	 */
	public function preview_add( int $product_id, int $quantity, int $variation_id = 0, array $attributes = array() ): Cart_Preview;

	/**
	 * Adds an item through WooCommerce APIs after the full validation pipeline.
	 *
	 * @since 0.5.0
	 *
	 * @param int                  $product_id   Product ID.
	 * @param int                  $quantity     Quantity.
	 * @param int                  $variation_id Variation ID, or 0.
	 * @param array<string,string> $attributes   Requested attributes.
	 * @return Cart_DTO
	 */
	public function add_item( int $product_id, int $quantity, int $variation_id = 0, array $attributes = array() ): Cart_DTO;

	/**
	 * Validates a quantity change.
	 *
	 * @since 0.5.0
	 *
	 * @param string $cart_item_key Cart item key.
	 * @param int    $quantity      Quantity.
	 * @return Cart_Preview
	 */
	public function preview_update( string $cart_item_key, int $quantity ): Cart_Preview;

	/**
	 * Updates quantity through WooCommerce.
	 *
	 * @since 0.5.0
	 *
	 * @param string $cart_item_key Cart item key.
	 * @param int    $quantity      Quantity.
	 * @return Cart_DTO
	 */
	public function update_quantity( string $cart_item_key, int $quantity ): Cart_DTO;

	/**
	 * Validates a removal.
	 *
	 * @since 0.5.0
	 *
	 * @param string $cart_item_key Cart item key.
	 * @return Cart_Preview
	 */
	public function preview_remove( string $cart_item_key ): Cart_Preview;

	/**
	 * Removes a line through WooCommerce.
	 *
	 * @since 0.5.0
	 *
	 * @param string $cart_item_key Cart item key.
	 * @return Cart_DTO
	 */
	public function remove_item( string $cart_item_key ): Cart_DTO;

	/**
	 * Validates emptying the cart.
	 *
	 * @since 0.5.0
	 *
	 * @return Cart_Preview
	 */
	public function preview_clear(): Cart_Preview;

	/**
	 * Empties the cart through WooCommerce.
	 *
	 * @since 0.5.0
	 *
	 * @return Cart_DTO
	 */
	public function clear(): Cart_DTO;

	/**
	 * Validates a coupon apply without mutating.
	 *
	 * @since 1.0.9
	 *
	 * @param string $code Coupon code.
	 * @return Cart_Preview
	 */
	public function preview_apply_coupon( string $code ): Cart_Preview;

	/**
	 * Applies an existing WooCommerce coupon.
	 *
	 * @since 1.0.9
	 *
	 * @param string $code Coupon code.
	 * @return Cart_DTO
	 */
	public function apply_coupon( string $code ): Cart_DTO;

	/**
	 * Removes an applied WooCommerce coupon.
	 *
	 * @since 1.0.36
	 *
	 * @param string $code Coupon code.
	 * @return Cart_DTO
	 */
	public function remove_coupon( string $code ): Cart_DTO;
}
