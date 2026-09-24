<?php
/**
 * Provider authentication exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The vendor rejected our credentials (401/403).
 *
 * Not retryable, and worth an admin notice: a silently broken assistant is
 * worse for a paid product than a loud one.
 *
 * @since 0.2.0
 */
class Provider_Auth_Exception extends Provider_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_provider_auth_failed';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 502;
}
