<?php
/**
 * Wishlist exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a shopper cannot change the wishlist or price-drop watch.
 *
 * @since 1.0.23
 */
final class Wishlist_Exception extends WoassistcartAi_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 1.0.23
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_wishlist';

	/**
	 * HTTP status.
	 *
	 * @since 1.0.23
	 * @var int
	 */
	protected int $status = 400;
}
