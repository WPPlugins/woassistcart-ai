<?php
/**
 * Provider exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Base class for failures that occur at the outbound LLM boundary.
 *
 * Provider errors are logged server-side and surfaced to customers as a generic
 * failure, so the plugin cannot be used as a read oracle for whatever the
 * provider host returned.
 *
 * @since 0.2.0
 */
class Provider_Exception extends WoassistcartAi_Exception {

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_provider_error';

	/**
	 * HTTP status.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 502;

	/**
	 * Provider ID this failure came from.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private string $provider_id;

	/**
	 * Seconds the vendor asked us to wait, when it said so.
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
	 * @param string          $provider_id  Provider ID, e.g. `openai`.
	 * @param int             $retry_after  Seconds to wait before retrying, 0 when unknown.
	 * @param string|null     $user_message Translated, customer-safe message.
	 * @param \Throwable|null $previous     Previous exception.
	 */
	public function __construct(
		string $message = '',
		string $provider_id = '',
		int $retry_after = 0,
		?string $user_message = null,
		?\Throwable $previous = null
	) {
		parent::__construct( $message, $user_message, $previous );

		$this->provider_id = $provider_id;
		$this->retry_after = max( 0, $retry_after );
	}

	/**
	 * Returns the provider ID.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_provider_id(): string {
		return $this->provider_id;
	}

	/**
	 * Returns the requested retry delay in seconds.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function get_retry_after(): int {
		return $this->retry_after;
	}
}
