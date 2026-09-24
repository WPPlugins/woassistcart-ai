<?php
/**
 * WooCommerce order reader.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\Contracts\Order_Reader_Interface;
use WoassistcartAi\DTO\Money;
use WoassistcartAi\DTO\Order_DTO;
use WoassistcartAi\DTO\Order_Item_DTO;
use WoassistcartAi\DTO\Order_Record;
use WoassistcartAi\DTO\Order_Shipping_DTO;
use WoassistcartAi\DTO\Order_Tracking_DTO;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * The only class that calls WooCommerce order APIs.
 *
 * Never queries wp_posts or post meta for orders. HPOS-safe via wc_get_order()
 * and wc_get_orders().
 *
 * @since 0.7.0
 */
final class Wc_Order_Reader implements Order_Reader_Interface {

	/**
	 * Maximum list size.
	 *
	 * @since 0.7.0
	 * @var int
	 */
	private const MAX_LIST = 10;

	/**
	 * Sanitizer.
	 *
	 * @since 0.7.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Content_Sanitizer $sanitizer ) {
		$this->sanitizer = $sanitizer;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_by_id( int $order_id ): ?Order_Record {
		return $this->load_shop_order( $order_id, 0 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_by_number( string $number ): ?Order_Record {
		$number = ltrim( trim( $number ), '#' );

		if ( '' === $number || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}

		if ( function_exists( 'wc_get_order_id_by_order_key' ) && 0 === strpos( $number, 'wc_order_' ) ) {
			$id = absint( wc_get_order_id_by_order_key( $number ) );

			return 0 < $id ? $this->get_by_id( $id ) : null;
		}

		$id = absint( $number );

		if ( 0 < $id && (string) $id === $number ) {
			$record = $this->get_by_id( $id );

			if ( null !== $record ) {
				return $record;
			}
		}

		$from_meta = $this->get_by_number_meta( $number );

		if ( null !== $from_meta ) {
			return $from_meta;
		}

		/**
		 * Resolves a shopper-facing order number to an order ID.
		 *
		 * Use this when a sequential-order-number plugin stores a number that
		 * is not the WooCommerce order ID. Do not resolve by email.
		 *
		 * @since 0.7.0
		 *
		 * @param int    $order_id Order ID, or 0.
		 * @param string $number   Requested number.
		 */
		$resolved = absint( apply_filters( 'woassistcart_ai_resolve_order_number', 0, $number ) );

		return 0 < $resolved ? $this->get_by_id( $resolved ) : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_for_customer( int $customer_id, int $limit = 5 ): array {
		$customer_id = absint( $customer_id );
		$limit       = max( 1, min( self::MAX_LIST, $limit ) );

		if ( 0 === $customer_id || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$ids = wc_get_orders(
			array(
				'customer_id' => $customer_id,
				'limit'       => $limit,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'return'      => 'ids',
				'type'        => 'shop_order',
			)
		);

		if ( ! is_array( $ids ) ) {
			return array();
		}

		$out = array();

		foreach ( $ids as $id ) {
			$record = $this->get_by_id( (int) $id );

			if ( null !== $record && $record->customer_id === $customer_id ) {
				$out[] = $record;
			}
		}

		return $out;
	}

	/**
	 * Loads a shop order, following refund rows to their parent.
	 *
	 * @since 0.8.1
	 *
	 * @param int $order_id Order or refund ID.
	 * @param int $depth    Recursion guard.
	 * @return Order_Record|null
	 */
	private function load_shop_order( int $order_id, int $depth ): ?Order_Record {
		$order_id = absint( $order_id );

		if ( 0 === $order_id || $depth > 2 || ! function_exists( 'wc_get_order' ) ) {
			return null;
		}

		$order = wc_get_order( $order_id );

		if ( class_exists( '\WC_Order_Refund' ) && $order instanceof \WC_Order_Refund ) {
			return $this->load_shop_order( absint( $order->get_parent_id() ), $depth + 1 );
		}

		return $this->to_record( $order );
	}

	/**
	 * Resolves a sequential order number stored as order meta.
	 *
	 * @since 0.8.1
	 *
	 * @param string $number Shopper-facing number.
	 * @return Order_Record|null
	 */
	private function get_by_number_meta( string $number ): ?Order_Record {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}

		foreach ( array( '_order_number', '_order_number_formatted' ) as $meta_key ) {
			$ids = wc_get_orders(
				array(
					'limit'      => 1,
					'return'     => 'ids',
					'type'       => 'shop_order',
					'meta_key'   => $meta_key,
					'meta_value' => $number,
				)
			);

			if ( is_array( $ids ) && isset( $ids[0] ) ) {
				$record = $this->get_by_id( (int) $ids[0] );

				if ( null !== $record ) {
					return $record;
				}
			}
		}

		return null;
	}

	/**
	 * Projects a WooCommerce order into an internal record.
	 *
	 * @since 0.7.0
	 *
	 * @param mixed $order Order object.
	 * @return Order_Record|null
	 */
	private function to_record( mixed $order ): ?Order_Record {
		if ( ! $order instanceof \WC_Order ) {
			return null;
		}

		if ( class_exists( '\WC_Order_Refund' ) && $order instanceof \WC_Order_Refund ) {
			return null;
		}

		$status = (string) $order->get_status();

		if ( in_array( $status, array( 'trash', 'auto-draft', 'checkout-draft' ), true ) ) {
			return null;
		}

		$id      = absint( $order->get_id() );
		$number  = $this->sanitizer->sanitize( (string) $order->get_order_number(), 64 );
		$created = $order->get_date_created();
		$email   = strtolower( trim( (string) $order->get_billing_email() ) );

		$dto = new Order_DTO(
			$id,
			'O:' . $id,
			'' !== $number ? $number : (string) $id,
			$status,
			$this->status_label( $status ),
			$created ? $created->date( 'c' ) : '',
			$this->payment_status( $order, $status ),
			$this->sanitizer->sanitize( (string) $order->get_payment_method_title(), 80 ),
			Money::from_decimal( (string) $order->get_total(), (string) $order->get_currency() ),
			$this->items( $order ),
			$this->shipping( $order ),
			$this->tracking( $order )
		);

		return new Order_Record(
			$dto,
			absint( $order->get_customer_id() ),
			$email,
			(string) $order->get_order_key()
		);
	}

	/**
	 * Line items.
	 *
	 * @since 0.7.0
	 *
	 * @param \WC_Order $order Order.
	 * @return Order_Item_DTO[]
	 */
	private function items( \WC_Order $order ): array {
		$items = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			$product_id = absint( $item->get_product_id() );
			$name       = $this->sanitizer->sanitize( (string) $item->get_name(), 200 );
			$quantity   = max( 0, (int) $item->get_quantity() );
			$total      = Money::from_decimal( (string) $item->get_total(), (string) $order->get_currency() );

			$items[] = new Order_Item_DTO(
				$name,
				$quantity,
				$total,
				$product_id,
				0 < $product_id ? 'P:' . $product_id : ''
			);
		}

		return $items;
	}

	/**
	 * Shipping method and destination region.
	 *
	 * @since 0.7.0
	 *
	 * @param \WC_Order $order Order.
	 * @return Order_Shipping_DTO|null
	 */
	private function shipping( \WC_Order $order ): ?Order_Shipping_DTO {
		$titles = array();

		foreach ( $order->get_shipping_methods() as $method ) {
			$title = $this->sanitizer->sanitize( (string) $method->get_method_title(), 120 );

			if ( '' !== $title ) {
				$titles[] = $title;
			}
		}

		$city     = $this->sanitizer->sanitize( (string) $order->get_shipping_city(), 80 );
		$state    = $this->sanitizer->sanitize( (string) $order->get_shipping_state(), 40 );
		$postcode = $this->sanitizer->sanitize( (string) $order->get_shipping_postcode(), 20 );
		$country  = $this->sanitizer->sanitize( (string) $order->get_shipping_country(), 8 );
		$method   = implode( ', ', $titles );

		if ( '' === $method && '' === $city && '' === $state && '' === $postcode && '' === $country ) {
			return null;
		}

		return new Order_Shipping_DTO( $method, $city, $state, $postcode, $country );
	}

	/**
	 * Tracking from common shipment-tracking meta keys.
	 *
	 * @since 0.7.0
	 *
	 * @param \WC_Order $order Order.
	 * @return Order_Tracking_DTO|null
	 */
	private function tracking( \WC_Order $order ): ?Order_Tracking_DTO {
		$provider = '';
		$number   = '';
		$url      = '';

		$items = $order->get_meta( '_wc_shipment_tracking_items' );

		if ( is_array( $items ) && array() !== $items ) {
			$first    = reset( $items );
			$first    = is_array( $first ) ? $first : array();
			$provider = isset( $first['tracking_provider'] ) ? (string) $first['tracking_provider'] : '';
			$number   = isset( $first['tracking_number'] ) ? (string) $first['tracking_number'] : '';
			$url      = isset( $first['custom_tracking_link'] ) ? (string) $first['custom_tracking_link'] : '';

			if ( '' === $url && isset( $first['tracking_link'] ) ) {
				$url = (string) $first['tracking_link'];
			}
		}

		if ( '' === $number ) {
			$number   = (string) $order->get_meta( '_tracking_number' );
			$provider = '' !== $provider ? $provider : (string) $order->get_meta( '_tracking_provider' );
			$url      = '' !== $url ? $url : (string) $order->get_meta( '_tracking_link' );
		}

		$tracking = null;

		if ( '' !== trim( $number ) ) {
			$tracking = new Order_Tracking_DTO(
				$this->sanitizer->sanitize( $provider, 80 ),
				$this->sanitizer->sanitize( $number, 80 ),
				esc_url_raw( $url )
			);
		}

		/**
		 * Filters the tracking projection for an order.
		 *
		 * @since 0.7.0
		 *
		 * @param Order_Tracking_DTO|null $tracking Tracking.
		 * @param \WC_Order               $order    Order.
		 */
		$filtered = apply_filters( 'woassistcart_ai_order_tracking', $tracking, $order );

		return $filtered instanceof Order_Tracking_DTO ? $filtered : null;
	}

	/**
	 * Payment status label.
	 *
	 * @since 0.7.0
	 *
	 * @param \WC_Order $order  Order.
	 * @param string    $status Status slug.
	 * @return string
	 */
	private function payment_status( \WC_Order $order, string $status ): string {
		if ( 'refunded' === $status ) {
			return 'refunded';
		}

		if ( $order->is_paid() ) {
			return 'paid';
		}

		return 'unpaid';
	}

	/**
	 * Human status label.
	 *
	 * @since 0.7.0
	 *
	 * @param string $status Status slug.
	 * @return string
	 */
	private function status_label( string $status ): string {
		$label = function_exists( 'wc_get_order_status_name' )
			? (string) wc_get_order_status_name( $status )
			: ucfirst( str_replace( '-', ' ', $status ) );

		return $this->sanitizer->sanitize( $label, 80 );
	}
}
