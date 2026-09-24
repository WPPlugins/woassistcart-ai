<?php
/**
 * Log handler contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * One log destination. Receives records that are already level-filtered and
 * already redacted.
 *
 * @since 0.2.0
 */
interface Log_Handler_Interface {

	/**
	 * Writes one record.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $level   One of the \WoassistcartAi\Logging\Log_Level constants.
	 * @param string              $message Redacted message.
	 * @param array<string,mixed> $context Redacted context.
	 * @return void
	 */
	public function handle( string $level, string $message, array $context ): void;

	/**
	 * Whether this handler can be used in the current environment.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_available(): bool;
}
