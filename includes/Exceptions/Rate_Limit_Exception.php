<?php
/**
 * Rate limit exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * The actor exhausted a token bucket.
 *
 * @since 0.2.0
 */
class Rate_Limit_Exception extends WoassistcartAi_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_rate_limited';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 429;

	/**
	 * Seconds until the bucket refills.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	private int $retry_after;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string          $message      Technical message for logs.
	 * @param int             $retry_after  Seconds until the bucket refills.
	 * @param string|null     $user_message Translated, customer-safe message.
	 * @param \Throwable|null $previous     Previous exception.
	 */
	public function __construct(
		string $message = '',
		int $retry_after = 60,
		?string $user_message = null,
		?\Throwable $previous = null
	) {
		parent::__construct( $message, $user_message, $previous );

		$this->retry_after = max( 1, $retry_after );
	}

	/**
	 * Returns the retry delay in seconds.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function get_retry_after(): int {
		return $this->retry_after;
	}
}
