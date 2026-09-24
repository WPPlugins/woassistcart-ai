<?php
/**
 * Logger contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * PSR-3-shaped logging with redaction applied inside the implementation.
 *
 * Call sites never redact. Redaction that has to be remembered at the call site
 * is forgotten exactly once, and then it is a data breach.
 *
 * @since 0.2.0
 */
interface Logger_Interface {

	/**
	 * Logs a message at an arbitrary level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $level   One of the \WoassistcartAi\Logging\Log_Level constants.
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Structured context; redacted by the implementation.
	 * @return void
	 */
	public function log( string $level, string $message, array $context = array() ): void;

	/**
	 * Logs at debug level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Structured context.
	 * @return void
	 */
	public function debug( string $message, array $context = array() ): void;

	/**
	 * Logs at info level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Structured context.
	 * @return void
	 */
	public function info( string $message, array $context = array() ): void;

	/**
	 * Logs at warning level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Structured context.
	 * @return void
	 */
	public function warning( string $message, array $context = array() ): void;

	/**
	 * Logs at error level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Structured context.
	 * @return void
	 */
	public function error( string $message, array $context = array() ): void;

	/**
	 * Logs at critical level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Structured context.
	 * @return void
	 */
	public function critical( string $message, array $context = array() ): void;

	/**
	 * Records a structured event.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $event_name Dot-namespaced event name, e.g. `tool.executed`.
	 * @param array<string,mixed> $payload    Event payload; redacted by the implementation.
	 * @param string|null         $trace_id   Request trace ID, or null to use the current one.
	 * @return void
	 */
	public function event( string $event_name, array $payload, ?string $trace_id = null ): void;
}
