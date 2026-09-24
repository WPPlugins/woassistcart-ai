<?php
/**
 * Request tracing.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Logging;

use WoassistcartAi\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * One trace ID per request, stamped on every log line, usage row and audit row.
 *
 * Support tickets for a paid plugin then start with a trace ID instead of a
 * screenshot, which is worth an enormous amount of engineering time.
 *
 * @since 0.2.0
 */
final class Trace {

	/**
	 * Response header carrying the trace ID.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const HEADER = 'X-WoassistcartAi-Trace-Id';

	/**
	 * Current request's trace ID.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private static string $id = '';

	/**
	 * Returns the current trace ID, minting one on first use.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public static function id(): string {
		if ( '' === self::$id ) {
			self::$id = Uuid::v4();
		}

		return self::$id;
	}

	/**
	 * Starts a new trace and returns its ID.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public static function start(): string {
		self::$id = Uuid::v4();

		return self::$id;
	}

	/**
	 * Clears the current trace. Intended for tests.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$id = '';
	}
}
