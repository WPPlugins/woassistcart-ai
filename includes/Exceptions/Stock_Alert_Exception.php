<?php
/**
 * Back-in-stock alert exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a shopper cannot subscribe to a stock alert.
 *
 * @since 1.0.12
 */
final class Stock_Alert_Exception extends WoassistcartAi_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 1.0.12
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_stock_alert';

	/**
	 * HTTP status.
	 *
	 * @since 1.0.12
	 * @var int
	 */
	protected int $status = 400;
}
