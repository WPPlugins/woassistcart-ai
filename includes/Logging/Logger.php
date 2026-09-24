<?php
/**
 * Logger.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Logging;

use WoassistcartAi\Contracts\Log_Handler_Interface;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Security\Redactor;

defined( 'ABSPATH' ) || exit;

/**
 * Level-filtered, redacted logging fanned out to every available handler.
 *
 * @since 0.2.0
 */
final class Logger implements Logger_Interface {

	/**
	 * Available handlers.
	 *
	 * @since 0.2.0
	 * @var Log_Handler_Interface[]
	 */
	private array $handlers;

	/**
	 * Redactor applied to every record.
	 *
	 * @since 0.2.0
	 * @var Redactor
	 */
	private Redactor $redactor;

	/**
	 * Configured minimum level.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private string $threshold;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Log_Handler_Interface[] $handlers  Handlers to write to.
	 * @param Redactor                $redactor  Redactor.
	 * @param string                  $threshold Minimum level to write.
	 */
	public function __construct( array $handlers, Redactor $redactor, string $threshold = Log_Level::WARNING ) {
		$this->handlers = array_values(
			array_filter(
				$handlers,
				static fn( $handler ): bool => $handler instanceof Log_Handler_Interface && $handler->is_available()
			)
		);

		$this->redactor  = $redactor;
		$this->threshold = Log_Level::is_valid( $threshold ) ? $threshold : Log_Level::WARNING;
	}

	/**
	 * Logs a message at an arbitrary level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $level   Level name.
	 * @param string              $message Human-readable message.
	 * @param array<string,mixed> $context Structured context.
	 * @return void
	 */
	public function log( string $level, string $message, array $context = array() ): void {
		if ( ! Log_Level::is_valid( $level ) ) {
			$level = Log_Level::INFO;
		}

		if ( ! Log_Level::is_loggable( $level, $this->threshold() ) ) {
			return;
		}

		if ( ! isset( $context['trace_id'] ) ) {
			$context['trace_id'] = Trace::id();
		}

		/**
		 * Filters the context attached to a log record, before redaction.
		 *
		 * @since 0.2.0
		 *
		 * @param array<string,mixed> $context Log context.
		 * @param string              $level   Level name.
		 * @param string              $message Log message.
		 */
		$context = apply_filters( 'woassistcart_ai_log_context', $context, $level, $message );

		if ( ! is_array( $context ) ) {
			$context = array();
		}

		$safe_message = $this->redactor->redact( $message );
		$safe_context = $this->redactor->redact_context( $context );

		foreach ( $this->handlers as $handler ) {
			$handler->handle( $level, $safe_message, $safe_context );
		}
	}

	/**
	 * Logs at debug level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 * @return void
	 */
	public function debug( string $message, array $context = array() ): void {
		$this->log( Log_Level::DEBUG, $message, $context );
	}

	/**
	 * Logs at info level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 * @return void
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( Log_Level::INFO, $message, $context );
	}

	/**
	 * Logs at warning level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 * @return void
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( Log_Level::WARNING, $message, $context );
	}

	/**
	 * Logs at error level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 * @return void
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( Log_Level::ERROR, $message, $context );
	}

	/**
	 * Logs at critical level.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $message Message.
	 * @param array<string,mixed> $context Context.
	 * @return void
	 */
	public function critical( string $message, array $context = array() ): void {
		$this->log( Log_Level::CRITICAL, $message, $context );
	}

	/**
	 * Records a structured event.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $event_name Dot-namespaced event name.
	 * @param array<string,mixed> $payload    Event payload.
	 * @param string|null         $trace_id   Trace ID, or null for the current one.
	 * @return void
	 */
	public function event( string $event_name, array $payload, ?string $trace_id = null ): void {
		$this->log(
			Log_Level::INFO,
			sprintf( 'event %s', $event_name ),
			array(
				'event'    => $event_name,
				'payload'  => $payload,
				'trace_id' => $trace_id ?? Trace::id(),
			)
		);
	}

	/**
	 * Returns the effective minimum level.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	private function threshold(): string {
		$threshold = $this->threshold;

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$threshold = Log_Level::DEBUG;
		}

		/**
		 * Filters the minimum log level.
		 *
		 * @since 0.2.0
		 *
		 * @param string $threshold Level name.
		 */
		$filtered = apply_filters( 'woassistcart_ai_log_level', $threshold );

		return is_string( $filtered ) && Log_Level::is_valid( $filtered ) ? $filtered : $threshold;
	}
}
