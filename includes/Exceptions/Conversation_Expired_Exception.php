<?php
/**
 * Conversation expired exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The conversation's activity TTL has elapsed and the widget should start fresh.
 *
 * @since 0.2.0
 */
class Conversation_Expired_Exception extends Conversation_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_conversation_expired';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 409;
}
