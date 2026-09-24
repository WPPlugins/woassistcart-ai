<?php
/**
 * Provider content filter exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The vendor's content filter blocked the exchange.
 *
 * Deliberately not retryable and never a failover trigger: switching vendors
 * will not fix a semantic refusal.
 *
 * @since 0.2.0
 */
class Provider_Content_Filter_Exception extends Provider_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_provider_content_filtered';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 422;
}
