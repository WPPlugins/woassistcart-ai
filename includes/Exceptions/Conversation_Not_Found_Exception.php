<?php
/**
 * Conversation not found exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The conversation does not exist, or does not belong to this actor.
 *
 * Both cases deliberately raise the same exception with the same message, so
 * the endpoint gives an attacker no way to tell one from the other.
 *
 * @since 0.2.0
 */
class Conversation_Not_Found_Exception extends Conversation_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_conversation_not_found';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 404;
}
