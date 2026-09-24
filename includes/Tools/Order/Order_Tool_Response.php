<?php
/**
 * Shared order tool responses.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Order;

use WoassistcartAi\DTO\Order_DTO;
use WoassistcartAi\Exceptions\Order_Exception;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Maps order outcomes into tool results.
 *
 * @since 0.7.0
 */
final class Order_Tool_Response {

	/**
	 * Successful single-order payload.
	 *
	 * @since 0.7.0
	 *
	 * @param Order_DTO   $order   Order.
	 * @param string|null $message Message.
	 * @return Tool_Result
	 */
	public static function order( Order_DTO $order, ?string $message = null ): Tool_Result {
		return Tool_Result::ok(
			array( 'order' => $order->to_array() ),
			$order->refs(),
			array( 'order_id' => $order->id ),
			$message ?? 'The shopper already sees an order card for this payload. Write at most two short sentences. Do not paste status, dates, items, totals, payment or shipping. This is only this order. If they quote a different order number, call get_order again with that order_number. Do not invent order data.'
		);
	}

	/**
	 * Successful list payload.
	 *
	 * @since 0.7.0
	 *
	 * @param Order_DTO[] $orders Orders.
	 * @return Tool_Result
	 */
	public static function list( array $orders ): Tool_Result {
		if ( array() === $orders ) {
			return Tool_Result::empty(
				array( 'orders' => array() ),
				array( 'count' => 0 ),
				'No orders were found for this shopper. Do not invent orders.'
			);
		}

		$refs = array();
		$data = array();

		foreach ( $orders as $order ) {
			$data[] = $order->to_array();
			$refs   = array_merge( $refs, $order->refs() );
		}

		return Tool_Result::ok(
			array( 'orders' => $data ),
			array_values( array_unique( $refs ) ),
			array( 'count' => count( $data ) ),
			'The shopper already sees an order card for each result. Write at most two short sentences. Do not paste order facts. Do not invent orders, statuses or totals.'
		);
	}

	/**
	 * Converts an order exception.
	 *
	 * @since 0.7.0
	 *
	 * @param Order_Exception $exception Exception.
	 * @return Tool_Result
	 */
	public static function from_exception( Order_Exception $exception ): Tool_Result {
		if ( Order_Exception::NOT_FOUND === $exception->get_reason() ) {
			return Tool_Result::not_found( $exception->get_user_message() );
		}

		if ( Order_Exception::INVALID === $exception->get_reason() ) {
			return Tool_Result::invalid_arguments( array( $exception->get_user_message() ) );
		}

		return Tool_Result::not_permitted( $exception->get_user_message() );
	}
}
