<?php
/**
 * Order lookup exception.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when an order cannot be shown to the current actor.
 *
 * Missing orders and someone else's orders use the same customer-facing
 * message so the tool cannot be used as an enumeration oracle.
 *
 * @since 0.7.0
 */
final class Order_Exception extends WoassistcartAi_Exception {

	public const NOT_FOUND      = 'not_found';
	public const NOT_PERMITTED  = 'not_permitted';
	public const RATE_LIMITED   = 'rate_limited';
	public const INVALID        = 'invalid';

	/**
	 * Machine-readable error code.
	 *
	 * @since 0.7.0
	 * @var string
	 */
	protected string $error_code = 'woassistcart_ai_order_error';

	/**
	 * HTTP status.
	 *
	 * @since 0.7.0
	 * @var int
	 */
	protected int $status = 404;

	/**
	 * Order reason code.
	 *
	 * @since 0.7.0
	 * @var string
	 */
	private string $reason;

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param string      $reason       One of the class constants.
	 * @param string      $message      Technical message.
	 * @param string|null $user_message Customer-safe message.
	 * @param int         $status       HTTP status.
	 */
	public function __construct( string $reason, string $message, ?string $user_message = null, int $status = 404 ) {
		$this->reason     = sanitize_key( $reason );
		$this->error_code = 'woassistcart_ai_order_' . $this->reason;
		$this->status     = $status;

		parent::__construct( $message, $user_message );
	}

	/**
	 * Order-specific reason.
	 *
	 * @since 0.7.0
	 *
	 * @return string
	 */
	public function get_reason(): string {
		return $this->reason;
	}

	/**
	 * Identical not-found used for missing and unauthorized orders.
	 *
	 * @since 0.7.0
	 *
	 * @return self
	 */
	public static function not_found(): self {
		return new self(
			self::NOT_FOUND,
			'Order is missing or not owned by the current actor.',
			__( 'No matching order was found.', 'woassistcart-ai' )
		);
	}

	/**
	 * Guest has not proven ownership yet.
	 *
	 * @since 0.7.0
	 *
	 * @return self
	 */
	public static function verification_required(): self {
		return new self(
			self::NOT_PERMITTED,
			'Guest order lookup requires a verified grant on this conversation.',
			__( 'Ask the shopper for the billing email used at checkout, then call verify_guest_order with that email and the order number they quoted. Do not invent order status and do not ask for a different order ID.', 'woassistcart-ai' ),
			403
		);
	}

	/**
	 * Tool is not available for this actor type.
	 *
	 * @since 0.7.0
	 *
	 * @return self
	 */
	public static function not_permitted(): self {
		return new self(
			self::NOT_PERMITTED,
			'Order tool is not available for this actor.',
			__( 'That action is not available.', 'woassistcart-ai' ),
			403
		);
	}

	/**
	 * Verify attempts exceeded the rate limit.
	 *
	 * @since 0.7.0
	 *
	 * @return self
	 */
	public static function rate_limited(): self {
		return new self(
			self::RATE_LIMITED,
			'Guest order verification is rate limited.',
			__( 'Please wait a moment before trying again.', 'woassistcart-ai' ),
			429
		);
	}

	/**
	 * Arguments failed local validation.
	 *
	 * @since 0.7.0
	 *
	 * @param string $user_message Customer-safe message.
	 * @return self
	 */
	public static function invalid( string $user_message ): self {
		return new self(
			self::INVALID,
			'Order arguments failed validation.',
			$user_message,
			400
		);
	}
}
