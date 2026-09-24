<?php
/**
 * Internal order record.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce order plus ownership fields that must never reach the model.
 *
 * @since 0.7.0
 */
final class Order_Record {

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param Order_DTO $dto            Public projection.
	 * @param int       $customer_id    Owning WordPress user ID, or 0 for guest checkout.
	 * @param string    $billing_email  Normalized billing email.
	 * @param string    $order_key      WooCommerce order key.
	 */
	public function __construct(
		public readonly Order_DTO $dto,
		public readonly int $customer_id,
		public readonly string $billing_email,
		public readonly string $order_key
	) {}
}
