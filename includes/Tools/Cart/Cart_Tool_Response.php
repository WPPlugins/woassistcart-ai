<?php
/**
 * Shared cart tool responses.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Cart;

use WoassistcartAi\DTO\Cart_DTO;
use WoassistcartAi\DTO\Cart_Preview;
use WoassistcartAi\Exceptions\Cart_Exception;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Maps cart outcomes into tool results.
 *
 * @since 0.5.0
 */
final class Cart_Tool_Response {

	/**
	 * Successful cart snapshot.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_DTO    $cart    Cart.
	 * @param string|null $message Message.
	 * @return Tool_Result
	 */
	public static function cart( Cart_DTO $cart, ?string $message = null ): Tool_Result {
		return Tool_Result::ok(
			$cart->to_array(),
			$cart->refs(),
			array( 'item_count' => $cart->item_count ),
			$message ?? 'Copy prices and stock from this cart payload. Do not invent totals.'
		);
	}

	/**
	 * Confirmation preview.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Preview $preview Preview.
	 * @return Tool_Result
	 */
	public static function preview( Cart_Preview $preview ): Tool_Result {
		$data = $preview->to_array();

		if ( array() !== $preview->card ) {
			$data['cards'] = array( $preview->card );
		}

		return Tool_Result::ok(
			$data,
			$preview->refs,
			array( 'preview' => true ),
			$preview->summary . ' Prices and stock are from WooCommerce.'
		);
	}

	/**
	 * Converts a cart exception.
	 *
	 * @since 0.5.0
	 *
	 * @param Cart_Exception $exception Exception.
	 * @return Tool_Result
	 */
	public static function from_exception( Cart_Exception $exception ): Tool_Result {
		$not_found = array(
			Cart_Exception::INVALID_PRODUCT,
			Cart_Exception::INVALID_VARIATION,
			Cart_Exception::INVALID_ATTRIBUTES,
			Cart_Exception::ITEM_NOT_FOUND,
			Cart_Exception::INVALID_COUPON,
		);

		if ( in_array( $exception->get_reason(), $not_found, true ) ) {
			return Tool_Result::not_found( $exception->get_user_message() );
		}

		return Tool_Result::error( $exception->get_reason(), $exception->get_user_message() );
	}
}
