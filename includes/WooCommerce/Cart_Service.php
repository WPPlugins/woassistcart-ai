<?php
/**
 * WooCommerce cart service.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\Cart\Cart_Guard;
use WoassistcartAi\Contracts\Cart_Service_Interface;
use WoassistcartAi\DTO\Cart_DTO;
use WoassistcartAi\DTO\Cart_Item_DTO;
use WoassistcartAi\DTO\Cart_Preview;
use WoassistcartAi\DTO\Cart_Product_Snapshot;
use WoassistcartAi\DTO\Cart_Totals_DTO;
use WoassistcartAi\DTO\Money;
use WoassistcartAi\Exceptions\Cart_Exception;
use WoassistcartAi\Settings;
use WoassistcartAi\Cart\Budget_Meter;
use WoassistcartAi\Shipping\Free_Shipping_Meter;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Validates then mutates the cart through WooCommerce APIs only.
 *
 * @since 0.5.0
 */
final class Cart_Service implements Cart_Service_Interface {

	/**
	 * Session bootstrapper.
	 *
	 * @since 0.5.0
	 * @var Cart_Session_Bootstrapper
	 */
	private Cart_Session_Bootstrapper $bootstrapper;

	/**
	 * Projector.
	 *
	 * @since 0.5.0
	 * @var Product_Projector
	 */
	private Product_Projector $projector;

	/**
	 * Guard.
	 *
	 * @since 0.5.0
	 * @var Cart_Guard
	 */
	private Cart_Guard $guard;

	/**
	 * Sanitizer.
	 *
	 * @since 0.5.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Free-shipping remaining meter.
	 *
	 * @since 1.0.26
	 * @var Free_Shipping_Meter|null
	 */
	private ?Free_Shipping_Meter $free_shipping;

	/**
	 * Settings.
	 *
	 * @since 1.0.26
	 * @var Settings|null
	 */
	private ?Settings $settings;

	/**
	 * Remaining-budget meter.
	 *
	 * @since 1.0.44
	 * @var Budget_Meter|null
	 */
	private ?Budget_Meter $budget;

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Session_Bootstrapper $bootstrapper Bootstrapper.
	 * @param Product_Projector          $projector    Projector.
	 * @param Cart_Guard                 $guard        Guard.
	 * @param Content_Sanitizer          $sanitizer    Sanitizer.
	 * @param Free_Shipping_Meter|null   $free_shipping Free-shipping meter.
	 * @param Settings|null              $settings     Settings.
	 */
	public function __construct(
		Cart_Session_Bootstrapper $bootstrapper,
		Product_Projector $projector,
		Cart_Guard $guard,
		Content_Sanitizer $sanitizer,
		?Free_Shipping_Meter $free_shipping = null,
		?Settings $settings = null,
		?Budget_Meter $budget = null
	) {
		$this->bootstrapper  = $bootstrapper;
		$this->projector     = $projector;
		$this->guard         = $guard;
		$this->sanitizer     = $sanitizer;
		$this->free_shipping = $free_shipping;
		$this->settings      = $settings;
		$this->budget        = $budget;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_cart(): Cart_DTO {
		$this->require_cart();

		return $this->project();
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview_add( int $product_id, int $quantity, int $variation_id = 0, array $attributes = array() ): Cart_Preview {
		$resolved = $this->resolve_add( $product_id, $quantity, $variation_id, $attributes );
		$target   = $resolved['variation'] ?? $resolved['product'];

		return new Cart_Preview(
			'add_to_cart',
			$resolved['args'],
			$this->card_from_snapshot( $target, $resolved['args']['quantity'] ),
			sprintf(
				'Add %1$d × %2$s to the cart.',
				$resolved['args']['quantity'],
				$target->name
			),
			array( $this->ref_for( $target ) ),
			$this->availability_from_snapshot( $target )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function add_item( int $product_id, int $quantity, int $variation_id = 0, array $attributes = array() ): Cart_DTO {
		$resolved = $this->resolve_add( $product_id, $quantity, $variation_id, $attributes );
		$args     = $resolved['args'];

		$key = WC()->cart->add_to_cart(
			$args['product_id'],
			$args['quantity'],
			$args['variation_id'],
			$args['variation']
		);

		if ( ! $key ) {
			throw Cart_Exception::unavailable();
		}

		WC()->cart->calculate_totals();

		return $this->project();
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview_update( string $cart_item_key, int $quantity ): Cart_Preview {
		$line = $this->require_line( $cart_item_key );
		$this->guard->assert_update( $line['snapshot'], $quantity );

		return new Cart_Preview(
			'update_quantity',
			array(
				'cart_item_key' => $cart_item_key,
				'quantity'      => $quantity,
			),
			$this->card_from_snapshot( $line['snapshot'], $quantity ),
			sprintf( 'Change quantity of %1$s to %2$d.', $line['snapshot']->name, $quantity ),
			array( $this->ref_for( $line['snapshot'] ) ),
			$this->availability_from_snapshot( $line['snapshot'] )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function update_quantity( string $cart_item_key, int $quantity ): Cart_DTO {
		$line = $this->require_line( $cart_item_key );
		$this->guard->assert_update( $line['snapshot'], $quantity );

		WC()->cart->set_quantity( $cart_item_key, $quantity, true );
		WC()->cart->calculate_totals();

		return $this->project();
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview_remove( string $cart_item_key ): Cart_Preview {
		$line = $this->require_line( $cart_item_key );

		return new Cart_Preview(
			'remove_from_cart',
			array( 'cart_item_key' => $cart_item_key ),
			$this->card_from_snapshot( $line['snapshot'], $line['quantity'] ),
			sprintf( 'Remove %s from the cart.', $line['snapshot']->name ),
			array( $this->ref_for( $line['snapshot'] ) )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function remove_item( string $cart_item_key ): Cart_DTO {
		$this->require_line( $cart_item_key );

		WC()->cart->remove_cart_item( $cart_item_key );
		WC()->cart->calculate_totals();

		return $this->project();
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview_clear(): Cart_Preview {
		$this->require_cart();

		return new Cart_Preview(
			'clear_cart',
			array(),
			array(),
			'Empty the cart.',
			array()
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function clear(): Cart_DTO {
		$this->require_cart();

		WC()->cart->empty_cart();
		WC()->cart->calculate_totals();

		return $this->project();
	}

	/**
	 * Loads, types, variation-resolves, stock-checks an add request.
	 *
	 * @since 0.5.0
	 *
	 * @param int                  $product_id   Product ID.
	 * @param int                  $quantity     Quantity.
	 * @param int                  $variation_id Variation ID.
	 * @param array<string,string> $attributes   Attributes.
	 * @return array{product: Cart_Product_Snapshot, variation: ?Cart_Product_Snapshot, args: array<string,mixed>}
	 */
	private function resolve_add( int $product_id, int $quantity, int $variation_id, array $attributes ): array {
		$this->require_cart();

		$product_id   = absint( $product_id );
		$quantity     = absint( $quantity );
		$variation_id = absint( $variation_id );
		$attributes   = $this->sanitize_attributes( $attributes );
		$chosen       = $attributes;

		$parent = $this->snapshot( $product_id );

		if ( $parent && $parent->is_variation() ) {
			throw Cart_Exception::invalid_type();
		}

		$variation = null;

		if ( $parent && $parent->is_variable() ) {
			$variation = $this->resolve_variation_snapshot( $parent, $variation_id, $attributes );

			if ( $variation ) {
				$variation_id = $variation->id;
				$attributes   = $variation->attributes;

				foreach ( $chosen as $key => $value ) {
					if ( '' !== (string) $value ) {
						$attributes[ sanitize_key( (string) $key ) ] = (string) $value;
					}
				}
			}
		}

		$this->guard->assert_add( $parent, $variation, $quantity, $variation_id, $attributes );

		$wc_variation = array();

		foreach ( $attributes as $key => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}

			$attr_key = 0 === strpos( (string) $key, 'attribute_' ) ? (string) $key : 'attribute_' . sanitize_key( (string) $key );
			$wc_variation[ $attr_key ] = (string) $value;
		}

		return array(
			'product'   => $parent,
			'variation' => $variation,
			'args'      => array(
				'product_id'   => $product_id,
				'quantity'     => $quantity,
				'variation_id' => $variation_id,
				'variation'    => $wc_variation,
			),
		);
	}

	/**
	 * Resolves a variation snapshot from ID or attributes.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Product_Snapshot $parent      Parent.
	 * @param int                   $variation_id Variation ID.
	 * @param array<string,string>  $attributes   Attributes.
	 * @return Cart_Product_Snapshot|null
	 */
	private function resolve_variation_snapshot( Cart_Product_Snapshot $parent, int $variation_id, array $attributes ): ?Cart_Product_Snapshot {
		if ( 0 < $variation_id ) {
			$snapshot = $this->snapshot( $variation_id );

			return $snapshot && $snapshot->is_variation() ? $snapshot : null;
		}

		if ( array() === $attributes || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$parent_product = wc_get_product( $parent->id );

		if ( ! $parent_product instanceof \WC_Product_Variable ) {
			return null;
		}

		$data_store = \WC_Data_Store::load( 'product' );

		if ( ! is_callable( array( $data_store, 'find_matching_product_variation' ) ) ) {
			return null;
		}

		$normalized = array();

		foreach ( $attributes as $key => $value ) {
			$attr_key = 0 === strpos( (string) $key, 'attribute_' ) ? (string) $key : 'attribute_' . sanitize_key( (string) $key );
			$normalized[ $attr_key ] = sanitize_title( (string) $value );
		}

		$found = (int) $data_store->find_matching_product_variation( $parent_product, $normalized );

		return 0 < $found ? $this->snapshot( $found ) : null;
	}

	/**
	 * Loads a cart line and re-reads the product from WooCommerce.
	 *
	 * @since 0.5.0
	 *
	 * @param string $cart_item_key Key.
	 * @return array{snapshot: Cart_Product_Snapshot, quantity: int}
	 */
	private function require_line( string $cart_item_key ): array {
		$this->require_cart();

		if ( ! $this->guard->is_cart_item_key( $cart_item_key ) ) {
			throw Cart_Exception::item_not_found();
		}

		$cart = WC()->cart->get_cart();

		if ( ! isset( $cart[ $cart_item_key ] ) || ! is_array( $cart[ $cart_item_key ] ) ) {
			throw Cart_Exception::item_not_found();
		}

		$row          = $cart[ $cart_item_key ];
		$variation_id = isset( $row['variation_id'] ) ? absint( $row['variation_id'] ) : 0;
		$product_id   = isset( $row['product_id'] ) ? absint( $row['product_id'] ) : 0;
		$target_id    = 0 < $variation_id ? $variation_id : $product_id;
		$snapshot     = $this->snapshot( $target_id );

		if ( ! $snapshot ) {
			throw Cart_Exception::item_not_found();
		}

		return array(
			'snapshot' => $snapshot,
			'quantity' => isset( $row['quantity'] ) ? absint( $row['quantity'] ) : 1,
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function preview_apply_coupon( string $code ): Cart_Preview {
		$coupon = $this->require_coupon( $code );

		return new Cart_Preview(
			'apply_coupon',
			array( 'code' => $coupon['code'] ),
			array(),
			sprintf( 'Apply coupon %s to the cart.', $coupon['code'] ),
			array(),
			array(
				'code'  => $coupon['code'],
				'label' => $coupon['label'],
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function apply_coupon( string $code ): Cart_DTO {
		$coupon = $this->require_coupon( $code );

		wc_clear_notices();
		$applied = WC()->cart->apply_coupon( $coupon['code'] );

		if ( ! $applied ) {
			$notices = wc_get_notices( 'error' );
			$message = '';

			if ( isset( $notices[0]['notice'] ) ) {
				$message = wp_strip_all_tags( (string) $notices[0]['notice'] );
			}

			wc_clear_notices();
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw Cart_Exception::invalid_coupon( $message );
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		WC()->cart->calculate_totals();
		wc_clear_notices();

		return $this->project();
	}

	/**
	 * {@inheritDoc}
	 */
	public function remove_coupon( string $code ): Cart_DTO {
		$this->require_cart();

		$code = function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( $code ) : strtolower( trim( $code ) );

		if ( '' === $code || ! WC()->cart->has_discount( $code ) ) {
			throw Cart_Exception::invalid_coupon();
		}

		wc_clear_notices();
		$removed = WC()->cart->remove_coupon( $code );

		if ( ! $removed ) {
			$notices = wc_get_notices( 'error' );
			$message = '';

			if ( isset( $notices[0]['notice'] ) ) {
				$message = wp_strip_all_tags( (string) $notices[0]['notice'] );
			}

			wc_clear_notices();
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw Cart_Exception::invalid_coupon( $message );
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		WC()->cart->calculate_totals();
		wc_clear_notices();

		return $this->project();
	}

	/**
	 * Ensures WC cart is hydrated.
	 *
	 * @since 0.5.0
	 *
	 * @return void
	 */
	private function require_cart(): void {
		if ( ! $this->bootstrapper->boot() ) {
			throw Cart_Exception::unavailable();
		}
	}

	/**
	 * Loads a published coupon the shopper asked to apply.
	 *
	 * @since 1.0.9
	 *
	 * @param string $code Raw code.
	 * @return array{code:string,label:string}
	 */
	private function require_coupon( string $code ): array {
		$this->require_cart();

		$code = function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( $code ) : strtolower( trim( $code ) );

		if ( '' === $code || ! class_exists( '\WC_Coupon' ) ) {
			throw Cart_Exception::invalid_coupon();
		}

		$coupon = new \WC_Coupon( $code );

		if ( $coupon->get_id() < 1 || 'publish' !== get_post_status( $coupon->get_id() ) ) {
			throw Cart_Exception::invalid_coupon();
		}

		$label = (string) $coupon->get_code();

		return array(
			'code'  => wc_format_coupon_code( (string) $coupon->get_code() ),
			'label' => $label,
		);
	}

	/**
	 * Builds a snapshot from WooCommerce. Never from model input.
	 *
	 * @since 0.5.0
	 *
	 * @param int $product_id Product ID.
	 * @return Cart_Product_Snapshot|null
	 */
	private function snapshot( int $product_id ): ?Cart_Product_Snapshot {
		if ( 1 > $product_id || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		$visible = $this->projector->is_catalog_visible( $product );
		$attributes = array();

		if ( $product->is_type( 'variation' ) ) {
			foreach ( $product->get_attributes() as $key => $value ) {
				$attributes[ sanitize_title( (string) $key ) ] = is_string( $value ) ? $value : '';
			}
		}

		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		$image_id = $product->get_image_id();
		$image    = $image_id ? wp_get_attachment_image_url( (int) $image_id, 'woocommerce_thumbnail' ) : '';

		return new Cart_Product_Snapshot(
			$product->get_id(),
			(int) $product->get_parent_id(),
			$product->get_type(),
			(string) $product->get_status(),
			$visible,
			$product->is_purchasable(),
			$product->is_in_stock(),
			$product->is_on_backorder(),
			$product->managing_stock(),
			$product->managing_stock() ? $product->get_stock_quantity() : null,
			$product->is_sold_individually(),
			$attributes,
			$this->sanitizer->sanitize( $product->get_name(), 180 ),
			(string) $product->get_permalink(),
			is_string( $image ) ? esc_url_raw( $image ) : '',
			Money::from_decimal( (string) $product->get_price(), $currency ),
			(string) $product->get_stock_status()
		);
	}

	/**
	 * Projects the live cart.
	 *
	 * @since 0.5.0
	 *
	 * @return Cart_DTO
	 */
	private function project(): Cart_DTO {
		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		$items    = array();
		$count    = 0;

		foreach ( WC()->cart->get_cart() as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$product = isset( $row['data'] ) && $row['data'] instanceof \WC_Product ? $row['data'] : null;

			if ( ! $product ) {
				continue;
			}

			$qty          = isset( $row['quantity'] ) ? absint( $row['quantity'] ) : 0;
			$product_id   = isset( $row['product_id'] ) ? absint( $row['product_id'] ) : $product->get_id();
			$variation_id = isset( $row['variation_id'] ) ? absint( $row['variation_id'] ) : 0;
			$attributes   = array();

			if ( isset( $row['variation'] ) && is_array( $row['variation'] ) ) {
				foreach ( $row['variation'] as $attr_key => $attr_value ) {
					$attributes[ sanitize_title( (string) $attr_key ) ] = $this->sanitizer->sanitize( (string) $attr_value, 80 );
				}
			}

			$image_id = $product->get_image_id();
			$image    = $image_id ? wp_get_attachment_image_url( (int) $image_id, 'woocommerce_thumbnail' ) : '';
			$ref      = 0 < $variation_id ? 'V:' . $variation_id : 'P:' . $product_id;

			$items[] = new Cart_Item_DTO(
				(string) $key,
				$product_id,
				$variation_id,
				$ref,
				$this->sanitizer->sanitize( $product->get_name(), 180 ),
				$qty,
				Money::from_decimal( (string) $product->get_price(), $currency ),
				(string) $product->get_stock_status(),
				(string) $product->get_permalink(),
				is_string( $image ) ? esc_url_raw( $image ) : '',
				$attributes
			);

			$count += $qty;
		}

		$checkout = function_exists( 'wc_get_checkout_url' ) ? (string) wc_get_checkout_url() : '';
		$cart_url = function_exists( 'wc_get_cart_url' ) ? (string) wc_get_cart_url() : '';
		$meter    = null;
		$budget   = null;
		$language = $this->settings instanceof Settings
			? (string) $this->settings->get( 'ai_language', 'auto' )
			: 'en';
		$language = 'auto' === $language || '' === $language ? 'en' : $language;

		if ( $this->free_shipping instanceof Free_Shipping_Meter ) {
			$meter = $this->free_shipping->snapshot();

			if ( is_array( $meter ) ) {
				$meter['message'] = $this->free_shipping->message( $meter, $language );
			}
		}

		if ( $this->budget instanceof Budget_Meter ) {
			$budget = $this->budget->snapshot();

			if ( is_array( $budget ) ) {
				$budget['message'] = $this->budget->message( $budget, $language );
			}
		}

		return new Cart_DTO(
			$items,
			new Cart_Totals_DTO(
				Money::from_decimal( (string) WC()->cart->get_subtotal(), $currency ),
				Money::from_decimal( (string) WC()->cart->get_discount_total(), $currency ),
				Money::from_decimal( (string) WC()->cart->get_shipping_total(), $currency ),
				Money::from_decimal( (string) WC()->cart->get_total_tax(), $currency ),
				Money::from_decimal( (string) WC()->cart->get_total( 'edit' ), $currency )
			),
			$count,
			$currency,
			$checkout,
			(bool) WC()->cart->needs_shipping(),
			$cart_url,
			$meter,
			$this->applied_coupons( $currency ),
			$budget
		);
	}

	/**
	 * Applied coupons from the live WooCommerce cart.
	 *
	 * @since 1.0.36
	 *
	 * @param string $currency Currency code.
	 * @return array<int,array<string,string>>
	 */
	private function applied_coupons( string $currency ): array {
		$out = array();

		foreach ( WC()->cart->get_applied_coupons() as $code ) {
			$code = function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( (string) $code ) : strtolower( trim( (string) $code ) );

			if ( '' === $code ) {
				continue;
			}

			$amount = (string) WC()->cart->get_coupon_discount_amount( $code );
			$money  = Money::from_decimal( $amount, $currency );
			$label  = $money ? $money->formatted : $amount;

			$out[] = array(
				'code'     => $code,
				'discount' => html_entity_decode( wp_strip_all_tags( $label ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			);
		}

		return $out;
	}

	/**
	 * Confirmation card from a snapshot.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Product_Snapshot $product  Product.
	 * @param int                   $quantity Quantity.
	 * @return array<string,mixed>
	 */
	private function card_from_snapshot( Cart_Product_Snapshot $product, int $quantity ): array {
		return array(
			'_schema'      => 'product_card.v1',
			'ref'          => $this->ref_for( $product ),
			'id'           => $product->id,
			'name'         => $product->name,
			'permalink'    => $product->permalink,
			'image_url'    => $product->image_url,
			'price'        => $product->price ? $product->price->formatted : null,
			'stock_status' => $product->stock_status,
			'in_stock'     => $product->in_stock,
			'quantity'     => $quantity,
		);
	}

	/**
	 * Live availability block.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Product_Snapshot $product Product.
	 * @return array<string,mixed>
	 */
	private function availability_from_snapshot( Cart_Product_Snapshot $product ): array {
		return array(
			'stock_status'    => $product->stock_status,
			'in_stock'        => $product->in_stock,
			'stock_quantity'  => $product->stock_quantity,
			'purchasable'     => $product->purchasable,
			'price'           => $product->price ? $product->price->to_array() : null,
		);
	}

	/**
	 * Grounding ref.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Product_Snapshot $product Product.
	 * @return string
	 */
	private function ref_for( Cart_Product_Snapshot $product ): string {
		return $product->is_variation() ? 'V:' . $product->id : 'P:' . $product->id;
	}

	/**
	 * Sanitizes attribute maps from tool args.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string,string> $attributes Attributes.
	 * @return array<string,string>
	 */
	private function sanitize_attributes( array $attributes ): array {
		$out = array();

		foreach ( $attributes as $key => $value ) {
			$slug = sanitize_key( (string) $key );
			$term = sanitize_title( (string) $value );

			if ( '' !== $slug && '' !== $term ) {
				$out[ $slug ] = $term;
			}

			if ( 8 <= count( $out ) ) {
				break;
			}
		}

		return $out;
	}
}
