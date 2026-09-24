<?php
/**
 * Provider timeout exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The vendor did not respond within the configured timeout. Retryable.
 *
 * @since 0.2.0
 */
class Provider_Timeout_Exception extends Provider_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_provider_timeout';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 504;

	/**
	 * Retrying may succeed.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	protected bool $retryable = true;
}
