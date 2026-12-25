<?php
/**
 * Cart mutation exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a cart mutation fails validation or WooCommerce refuses it.
 *
 * @since 0.5.0
 */
final class Cart_Exception extends WoassistcartAi_Exception {

	public const INVALID_PRODUCT    = 'invalid_product';
	public const INVALID_TYPE       = 'invalid_type';
	public const INVALID_VARIATION  = 'invalid_variation';
	public const INVALID_ATTRIBUTES = 'invalid_attributes';
	public const OUT_OF_STOCK       = 'out_of_stock';
	public const INVALID_QUANTITY   = 'invalid_quantity';
	public const ITEM_NOT_FOUND     = 'cart_item_not_found';
	public const UNAVAILABLE        = 'cart_unavailable';
	public const INVALID_COUPON     = 'invalid_coupon';

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_cart_error';

	/**
	 * HTTP status.
	 *
	 * @since 0.5.0
	 * @var int
	 */
	protected int $status = 400;

	/**
	 * Cart reason code.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	private string $reason;

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param string      $reason       One of the class constants.
	 * @param string      $message      Technical message.
	 * @param string|null $user_message Customer-safe message.
	 */
	public function __construct( string $reason, string $message, ?string $user_message = null ) {
		$this->reason     = sanitize_key( $reason );
		$this->error_code = 'woassistcart_ai_cart_' . $this->reason;

		parent::__construct( $message, $user_message );
	}

	/**
	 * Cart-specific reason.
	 *
	 * @since 0.5.0
	 *
	 * @return string
	 */
	public function get_reason(): string {
		return $this->reason;
	}

	/**
	 * Invalid or hidden product ID.
	 *
	 * @since 0.5.0
	 *
	 * @return self
	 */
	public static function invalid_product(): self {
		return new self(
			self::INVALID_PRODUCT,
			'Product ID is missing, unpublished, hidden or not a catalog parent.',
			__( 'That product is not available to add to the cart.', 'woassistcart-ai' )
		);
	}

	/**
	 * Product type cannot be added this way.
	 *
	 * @since 0.5.0
	 *
	 * @return self
	 */
	public static function invalid_type(): self {
		return new self(
			self::INVALID_TYPE,
			'Product type is not addable as a simple or resolved variable item.',
			__( 'That product type cannot be added to the cart.', 'woassistcart-ai' )
		);
	}

	/**
	 * Variation missing or not a child of the parent.
	 *
	 * @since 0.5.0
	 *
	 * @return self
	 */
	public static function invalid_variation(): self {
		return new self(
			self::INVALID_VARIATION,
			'Variation ID is missing, mismatched or not purchasable.',
			__( 'Choose a valid product option before adding it to the cart.', 'woassistcart-ai' )
		);
	}

	/**
	 * Requested attributes do not match the variation.
	 *
	 * @since 0.5.0
	 *
	 * @return self
	 */
	public static function invalid_attributes(): self {
		return new self(
			self::INVALID_ATTRIBUTES,
			'Requested variation attributes do not match WooCommerce.',
			__( 'Those options do not match a product variation.', 'woassistcart-ai' )
		);
	}

	/**
	 * Stock check failed.
	 *
	 * @since 0.5.0
	 *
	 * @return self
	 */
	public static function out_of_stock(): self {
		return new self(
			self::OUT_OF_STOCK,
			'WooCommerce reports the product is not in stock for the requested quantity.',
			__( 'That item is out of stock.', 'woassistcart-ai' )
		);
	}

	/**
	 * Quantity failed the cap or sold-individually rule.
	 *
	 * @since 0.5.0
	 *
	 * @return self
	 */
	public static function invalid_quantity(): self {
		return new self(
			self::INVALID_QUANTITY,
			'Quantity is below 1, above the cap, or incompatible with stock/sold-individually.',
			__( 'That quantity is not available.', 'woassistcart-ai' )
		);
	}

	/**
	 * Cart item key is not in this session's cart.
	 *
	 * @since 0.5.0
	 *
	 * @return self
	 */
	public static function item_not_found(): self {
		return new self(
			self::ITEM_NOT_FOUND,
			'Cart item key is not present in the current WooCommerce cart.',
			__( 'That cart item is no longer available.', 'woassistcart-ai' )
		);
	}

	/**
	 * Cart APIs are not bootstrapped.
	 *
	 * @since 0.5.0
	 *
	 * @return self
	 */
	public static function unavailable(): self {
		return new self(
			self::UNAVAILABLE,
			'WooCommerce cart is not available on this request.',
			__( 'The cart is unavailable right now.', 'woassistcart-ai' )
		);
	}

	/**
	 * Coupon code is missing, unpublished, or WooCommerce refused it.
	 *
	 * @since 1.0.9
	 *
	 * @param string $user_message Customer-safe message.
	 * @return self
	 */
	public static function invalid_coupon( string $user_message = '' ): self {
		return new self(
			self::INVALID_COUPON,
			'Coupon code is missing, unpublished, or was refused by WooCommerce.',
			'' !== $user_message ? $user_message : __( 'That coupon is not available.', 'woassistcart-ai' )
		);
	}
}
