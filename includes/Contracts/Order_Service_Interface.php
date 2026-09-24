<?php
/**
 * Order service contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\DTO\Order_DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Ownership-checked order reads. Implementations must ignore client identity.
 *
 * @since 0.7.0
 */
interface Order_Service_Interface {

	/**
	 * Lists recent orders the current actor is allowed to see.
	 *
	 * @since 0.7.0
	 *
	 * @param Agent_Context_Interface $context Turn context with server-resolved actor.
	 * @param int                     $limit   Maximum rows.
	 * @return Order_DTO[]
	 * @throws \WoassistcartAi\Exceptions\Order_Exception When the actor cannot list orders.
	 */
	public function list_for_actor( Agent_Context_Interface $context, int $limit = 5 ): array;

	/**
	 * Returns one owned order, or the latest owned order when no locator is given.
	 *
	 * @since 0.7.0
	 *
	 * @param Agent_Context_Interface $context      Turn context with server-resolved actor.
	 * @param int                     $order_id     Order ID from a prior owned result, or 0.
	 * @param string                  $order_number Shopper-facing order number, or empty.
	 * @return Order_DTO
	 * @throws \WoassistcartAi\Exceptions\Order_Exception When the order is missing or not owned.
	 */
	public function get_for_actor( Agent_Context_Interface $context, int $order_id = 0, string $order_number = '' ): Order_DTO;

	/**
	 * Proves guest ownership with order number and billing email, then grants access.
	 *
	 * @since 0.7.0
	 *
	 * @param Agent_Context_Interface $context      Turn context with server-resolved actor.
	 * @param string                  $order_number Order number or ID string.
	 * @param string                  $email        Billing email from checkout.
	 * @param string                  $order_key    Optional WooCommerce order key.
	 * @return Order_DTO
	 * @throws \WoassistcartAi\Exceptions\Order_Exception When verification fails.
	 */
	public function verify_guest_order( Agent_Context_Interface $context, string $order_number, string $email, string $order_key = '' ): Order_DTO;
}
