<?php
/**
 * Base exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Root of the plugin's exception hierarchy.
 *
 * Internal code throws; boundaries convert. Every exception carries two
 * messages: a technical one for the log, and a short translated one that is
 * safe to show a customer. Customers never see provider names, model names,
 * HTTP statuses, stack traces, SQL or file paths.
 *
 * @since 0.2.0
 */
abstract class WoassistcartAi_Exception extends \RuntimeException {

	/**
	 * Machine-readable error code used in REST responses.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_error';

	/**
	 * HTTP status this exception maps to at the REST boundary.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	protected int $status = 500;

	/**
	 * Whether retrying the same operation could succeed.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	protected bool $retryable = false;

	/**
	 * Customer-safe message, or null to use the generic fallback.
	 *
	 * @since 0.2.0
	 * @var string|null
	 */
	private ?string $user_message;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param string          $message      Technical message for logs.
	 * @param string|null     $user_message Translated, customer-safe message.
	 * @param \Throwable|null $previous     Previous exception.
	 */
	public function __construct( string $message = '', ?string $user_message = null, ?\Throwable $previous = null ) {
		parent::__construct( $message, 0, $previous );

		$this->user_message = $user_message;
	}

	/**
	 * Returns the machine-readable error code.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->error_code;
	}

	/**
	 * Returns the HTTP status for this exception.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function get_status(): int {
		return $this->status;
	}

	/**
	 * Whether retrying could succeed.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_retryable(): bool {
		return $this->retryable;
	}

	/**
	 * Returns a message that is safe to show a customer.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_user_message(): string {
		if ( null !== $this->user_message && '' !== $this->user_message ) {
			return $this->user_message;
		}

		return __( 'Something went wrong. Please try again.', 'woassistcart-ai' );
	}
}
