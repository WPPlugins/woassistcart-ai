<?php
/**
 * Provider health status.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Result of the admin "Test connection" probe.
 *
 * The message here is admin-facing, so unlike anything a customer sees it may
 * name the real failure: a rejected key, a blocked host, a missing model.
 *
 * @since 0.2.0
 */
final class Health_Status {

	/**
	 * Whether the provider is reachable and authenticated.
	 *
	 * @since 0.2.0
	 * @var bool
	 */
	public readonly bool $ok;

	/**
	 * Admin-facing message.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public readonly string $message;

	/**
	 * Round-trip latency in milliseconds.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	public readonly int $latency_ms;

	/**
	 * Extra detail for the settings screen.
	 *
	 * @since 0.2.0
	 * @var array<string,mixed>
	 */
	public readonly array $details;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param bool                $ok         Whether the probe succeeded.
	 * @param string              $message    Admin-facing message.
	 * @param int                 $latency_ms Latency in milliseconds.
	 * @param array<string,mixed> $details    Extra detail.
	 */
	public function __construct( bool $ok, string $message = '', int $latency_ms = 0, array $details = array() ) {
		$this->ok         = $ok;
		$this->message    = $message;
		$this->latency_ms = max( 0, $latency_ms );
		$this->details    = $details;
	}

	/**
	 * Builds a success status.
	 *
	 * @since 0.2.0
	 *
	 * @param int                 $latency_ms Latency in milliseconds.
	 * @param array<string,mixed> $details    Extra detail.
	 * @return self
	 */
	public static function ok( int $latency_ms = 0, array $details = array() ): self {
		return new self(
			true,
			__( 'Connection successful.', 'woassistcart-ai' ),
			$latency_ms,
			$details
		);
	}

	/**
	 * Builds a failure status.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Admin-facing message.
	 * @param array<string,mixed> $details Extra detail.
	 * @return self
	 */
	public static function failed( string $message, array $details = array() ): self {
		return new self( false, $message, 0, $details );
	}

	/**
	 * Returns the array form for REST responses.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'ok'         => $this->ok,
			'message'    => $this->message,
			'latency_ms' => $this->latency_ms,
			'details'    => $this->details,
		);
	}
}
