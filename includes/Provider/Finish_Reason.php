<?php
/**
 * Normalized finish reasons.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Why a completion stopped, normalized across vendors.
 *
 * The distinction that matters operationally is transport versus semantics:
 * a CONTENT_FILTER or an invalid tool call must never trigger failover to
 * another vendor, because switching vendors will not fix it.
 *
 * @since 0.2.0
 */
enum Finish_Reason: string {

	case STOP           = 'stop';
	case TOOL_CALLS     = 'tool_calls';
	case LENGTH         = 'length';
	case CONTENT_FILTER = 'content_filter';
	case ERROR          = 'error';

	/**
	 * Maps a vendor-specific reason onto this enum.
	 *
	 * @since 0.2.0
	 *
	 * @param string|null $raw Vendor value.
	 * @return self
	 */
	public static function from_vendor( ?string $raw ): self {
		$normalized = strtolower( trim( (string) $raw ) );

		return match ( $normalized ) {
			'tool_calls', 'tool_use', 'function_call' => self::TOOL_CALLS,
			'length', 'max_tokens', 'max_output_tokens' => self::LENGTH,
			'content_filter', 'safety', 'recitation', 'blocklist' => self::CONTENT_FILTER,
			'error', 'failure' => self::ERROR,
			default => self::STOP,
		};
	}

	/**
	 * Whether the model asked for tools to run.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_tool_calls(): bool {
		return self::TOOL_CALLS === $this;
	}

	/**
	 * Whether this reason is semantic rather than a transport failure.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_semantic(): bool {
		return in_array( $this, array( self::CONTENT_FILTER, self::LENGTH ), true );
	}
}
