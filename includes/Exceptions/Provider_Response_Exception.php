<?php
/**
 * Provider response exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The vendor's body could not be parsed into a normalized response.
 *
 * Malformed provider output is an expected operational condition, not a bug, so
 * it degrades to a friendly message rather than a fatal error.
 *
 * @since 0.2.0
 */
class Provider_Response_Exception extends Provider_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_provider_bad_response';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 502;
}
