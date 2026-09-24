<?php
/**
 * Order reader contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\DTO\Order_Record;

defined( 'ABSPATH' ) || exit;

/**
 * Loads WooCommerce orders. Ownership checks belong in Order_Service, not here.
 *
 * @since 0.7.0
 */
interface Order_Reader_Interface {

	/**
	 * Loads one order by ID.
	 *
	 * @since 0.7.0
	 *
	 * @param int $order_id Order ID.
	 * @return Order_Record|null
	 */
	public function get_by_id( int $order_id ): ?Order_Record;

	/**
	 * Loads one order by shopper-facing number or order key.
	 *
	 * Must not search by email. Resolve the order first, then let the caller
	 * compare ownership fields.
	 *
	 * @since 0.7.0
	 *
	 * @param string $number Order number, ID string, or order key.
	 * @return Order_Record|null
	 */
	public function get_by_number( string $number ): ?Order_Record;

	/**
	 * Lists recent orders for a logged-in customer ID.
	 *
	 * @since 0.7.0
	 *
	 * @param int $customer_id WordPress user ID.
	 * @param int $limit       Maximum rows.
	 * @return Order_Record[]
	 */
	public function list_for_customer( int $customer_id, int $limit = 5 ): array;
}
