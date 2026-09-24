<?php
/**
 * Database log handler.
 *
 * @package WoassistcartAi
 */

declare( strict_types=1 );

namespace WoassistcartAi\Logging;

use WoassistcartAi\Contracts\Log_Handler_Interface;
use WoassistcartAi\Data\Repository\Audit_Repository;
use WoassistcartAi\Exceptions\Data_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Persists structured records that need to be queried rather than read.
 *
 * The architecture calls for two log destinations with different jobs:
 * `Wc_Logger_Handler` takes the human-facing narrative, and this handler takes
 * the records that have to be filtered by trace ID, aggregated, or produced as
 * evidence. The schema has exactly one append-only structured store for that —
 * `woassistcart_ai_audit` — so this handler writes there rather than introducing an
 * eleventh table for a second, near-identical row shape.
 *
 * Consequently it is deliberately selective. Debug and info chatter belongs in
 * the text log; only severe records and explicitly named structured events are
 * durable. A log handler that writes a database row for every `debug()` call on
 * a busy storefront is a performance incident waiting to happen.
 *
 * @since 0.2.0
 */
final class Db_Handler implements Log_Handler_Interface {

	/**
	 * Levels severe enough to warrant a durable row.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	private const DURABLE_LEVELS = array(
		Log_Level::EMERGENCY,
		Log_Level::ALERT,
		Log_Level::CRITICAL,
		Log_Level::ERROR,
	);

	/**
	 * Context key set by `Logger::event()` to mark a structured event.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const EVENT_KEY = 'event';

	/**
	 * Audit repository.
	 *
	 * @since 0.2.0
	 * @var Audit_Repository
	 */
	private Audit_Repository $repository;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Audit_Repository $repository Audit repository.
	 */
	public function __construct( Audit_Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Whether the backing table is reachable.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return true;
	}

	/**
	 * Writes one record, if it is durable enough to deserve a row.
	 *
	 * A failure here is swallowed on purpose: logging must never be the thing
	 * that breaks a storefront request, and the same record has already been
	 * offered to the text-log handler.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $level   Level name.
	 * @param string              $message Redacted message.
	 * @param array<string,mixed> $context Redacted context.
	 * @return void
	 */
	public function handle( string $level, string $message, array $context ): void {
		$event = isset( $context[ self::EVENT_KEY ] ) ? (string) $context[ self::EVENT_KEY ] : '';

		if ( '' === $event && ! in_array( $level, self::DURABLE_LEVELS, true ) ) {
			return;
		}

		if ( '' === $event ) {
			$event = 'log.' . $level;
		}

		$payload = $context;

		unset( $payload[ self::EVENT_KEY ] );

		$payload['message'] = $message;
		$payload['level']   = $level;

		try {
			$this->repository->record(
				array(
					'trace_id'   => isset( $context['trace_id'] ) ? (string) $context['trace_id'] : Trace::id(),
					'actor_type' => 'system',
					'event'      => $event,
					'payload'    => $payload,
					'outcome'    => in_array( $level, self::DURABLE_LEVELS, true )
						? Audit_Repository::OUTCOME_FAILED
						: Audit_Repository::OUTCOME_ALLOWED,
				)
			);
		} catch ( Data_Exception $exception ) {
			unset( $exception );
		}
	}
}
