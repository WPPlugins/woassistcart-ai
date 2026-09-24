<?php
/**
 * Provider server error exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The vendor returned a 5xx. Retryable.
 *
 * @since 0.2.0
 */
class Provider_Server_Exception extends Provider_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_provider_server_error';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 502;

	/**
	 * Retrying may succeed.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	protected bool $retryable = true;
}
