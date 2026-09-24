<?php
/**
 * Provider rate limit exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The vendor rate-limited us. Retryable, honouring `Retry-After`.
 *
 * @since 0.2.0
 */
class Provider_Rate_Limited_Exception extends Provider_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_provider_rate_limited';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 429;

	/**
	 * Retrying may succeed.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	protected bool $retryable = true;
}
