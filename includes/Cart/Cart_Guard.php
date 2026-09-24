<?php
/**
 * Cart mutation validator.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Cart;

use WoassistcartAi\DTO\Cart_Product_Snapshot;
use WoassistcartAi\Exceptions\Cart_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Hard checks before any WooCommerce cart write. Does not trust model prices.
 *
 * @since 0.5.0
 */
final class Cart_Guard {

	/**
	 * Default quantity cap.
	 *
	 * @since 0.5.0
	 * @var int
	 */
	public const DEFAULT_MAX_QUANTITY = 99;

	/**
	 * Allowed parent types for add_to_cart.
	 *
	 * @since 0.5.0
	 * @var string[]
	 */
	private const ADDABLE_TYPES = array( 'simple', 'variable' );

	/**
	 * Validates an add request against WooCommerce-derived snapshots.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Product_Snapshot|null $product      Parent or simple product.
	 * @param Cart_Product_Snapshot|null $variation    Variation, when required.
	 * @param int                        $quantity     Requested quantity.
	 * @param int                        $variation_id Requested variation ID.
	 * @param array<string,string>       $attributes   Requested attributes.
	 * @return void
	 * @throws Cart_Exception When any check fails.
	 */
	public function assert_add(
		?Cart_Product_Snapshot $product,
		?Cart_Product_Snapshot $variation,
		int $quantity,
		int $variation_id,
		array $attributes
	): void {
		$this->assert_product( $product );

		if ( $product->is_variation() ) {
			throw Cart_Exception::invalid_type();
		}

		if ( ! in_array( $product->type, self::ADDABLE_TYPES, true ) ) {
			throw Cart_Exception::invalid_type();
		}

		if ( $product->is_simple() ) {
			if ( 0 < $variation_id ) {
				throw Cart_Exception::invalid_variation();
			}

			$this->assert_quantity( $quantity, $product );
			$this->assert_stock( $product, $quantity );

			return;
		}

		if ( ! $variation ) {
			throw Cart_Exception::invalid_variation();
		}

		$this->assert_variation( $product, $variation, $variation_id, $attributes );
		$this->assert_quantity( $quantity, $variation );
		$this->assert_stock( $variation, $quantity );
	}

	/**
	 * Validates a quantity change against the line's live product.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Product_Snapshot $target   Product that will remain in the cart.
	 * @param int                   $quantity New quantity.
	 * @return void
	 * @throws Cart_Exception When invalid.
	 */
	public function assert_update( Cart_Product_Snapshot $target, int $quantity ): void {
		if ( ! $target->purchasable || ! $target->catalog_visible || 'publish' !== $target->status ) {
			throw Cart_Exception::invalid_product();
		}

		$this->assert_quantity( $quantity, $target );
		$this->assert_stock( $target, $quantity );
	}

	/**
	 * Product ID loaded, published and catalog-visible.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Product_Snapshot|null $product Product.
	 * @return void
	 * @throws Cart_Exception When missing.
	 */
	public function assert_product( ?Cart_Product_Snapshot $product ): void {
		if ( ! $product || 1 > $product->id ) {
			throw Cart_Exception::invalid_product();
		}

		if ( 'publish' !== $product->status || ! $product->catalog_visible ) {
			throw Cart_Exception::invalid_product();
		}

		if ( ! $product->purchasable && ! $product->is_variable() ) {
			throw Cart_Exception::invalid_product();
		}
	}

	/**
	 * Variation belongs to the parent and attributes match.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Product_Snapshot $parent      Parent.
	 * @param Cart_Product_Snapshot $variation   Variation.
	 * @param int                   $variation_id Requested ID.
	 * @param array<string,string>  $attributes  Requested attributes.
	 * @return void
	 * @throws Cart_Exception When mismatched.
	 */
	public function assert_variation(
		Cart_Product_Snapshot $parent,
		Cart_Product_Snapshot $variation,
		int $variation_id,
		array $attributes
	): void {
		if ( ! $variation->is_variation() ) {
			throw Cart_Exception::invalid_variation();
		}

		if ( $variation->parent_id !== $parent->id ) {
			throw Cart_Exception::invalid_variation();
		}

		if ( 0 < $variation_id && $variation_id !== $variation->id ) {
			throw Cart_Exception::invalid_variation();
		}

		if ( 'publish' !== $variation->status || ! $variation->purchasable ) {
			throw Cart_Exception::invalid_variation();
		}

		if ( array() !== $attributes && ! $this->attributes_match( $variation->attributes, $attributes ) ) {
			throw Cart_Exception::invalid_attributes();
		}
	}

	/**
	 * Quantity bounds, independent of any price the model claimed.
	 *
	 * @since 0.5.0
	 *
	 * @param int                   $quantity Quantity.
	 * @param Cart_Product_Snapshot $product  Target product.
	 * @return void
	 * @throws Cart_Exception When invalid.
	 */
	public function assert_quantity( int $quantity, Cart_Product_Snapshot $product ): void {
		$max = $this->max_quantity( $product->id );

		if ( 1 > $quantity || $quantity > $max ) {
			throw Cart_Exception::invalid_quantity();
		}

		if ( $product->sold_individually && 1 < $quantity ) {
			throw Cart_Exception::invalid_quantity();
		}
	}

	/**
	 * Live stock check. Ignores any availability the model asserted.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Product_Snapshot $product  Product.
	 * @param int                   $quantity Quantity.
	 * @return void
	 * @throws Cart_Exception When out of stock.
	 */
	public function assert_stock( Cart_Product_Snapshot $product, int $quantity ): void {
		if ( $product->backorder ) {
			return;
		}

		if ( ! $product->in_stock ) {
			throw Cart_Exception::out_of_stock();
		}

		if ( $product->managing_stock && null !== $product->stock_quantity && $quantity > $product->stock_quantity ) {
			throw Cart_Exception::out_of_stock();
		}
	}

	/**
	 * Whether a string looks like a WooCommerce cart item key.
	 *
	 * @since 0.5.0
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function is_cart_item_key( string $key ): bool {
		return 1 === preg_match( '/^[a-zA-Z0-9]{16,64}$/', $key );
	}

	/**
	 * Maximum add-to-cart quantity.
	 *
	 * @since 0.5.0
	 *
	 * @param int $product_id Product ID.
	 * @return int
	 */
	public function max_quantity( int $product_id ): int {
		$max = self::DEFAULT_MAX_QUANTITY;

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'woassistcart_ai_max_add_to_cart_quantity', $max, $product_id );
			$max      = is_numeric( $filtered ) ? (int) $filtered : $max;
		}

		return max( 1, min( 999, $max ) );
	}

	/**
	 * Requested attributes must be a subset of the variation's attributes.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string,string> $actual    Variation attributes.
	 * @param array<string,string> $requested Requested attributes.
	 * @return bool
	 */
	private function attributes_match( array $actual, array $requested ): bool {
		foreach ( $requested as $key => $value ) {
			$want_key   = $this->normalize_attr( (string) $key );
			$want_value = $this->normalize_attr( (string) $value );
			$matched    = false;

			foreach ( $actual as $actual_key => $actual_value ) {
				if ( $this->normalize_attr( (string) $actual_key ) !== $want_key ) {
					continue;
				}

				$have = $this->normalize_attr( (string) $actual_value );

				if ( '' === $have || $have === $want_value ) {
					$matched = true;
					break;
				}
			}

			if ( ! $matched ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Normalizes an attribute slug or option.
	 *
	 * @since 0.5.0
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function normalize_attr( string $value ): string {
		$value = strtolower( $value );
		$value = preg_replace( '/^attribute_/', '', $value ) ?? $value;
		$value = preg_replace( '/^pa_/', '', $value ) ?? $value;

		if ( function_exists( 'sanitize_title' ) ) {
			return sanitize_title( $value );
		}

		return preg_replace( '/[^a-z0-9]+/', '-', $value ) ?? $value;
	}
}
