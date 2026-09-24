<?php
/**
 * Guardrail contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * One inspection step on inbound user text or model output.
 *
 * @since 0.3.0
 */
interface Guardrail_Interface {

	/**
	 * Unique machine name.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function get_name(): string;

	/**
	 * Inspects inbound user text. Returning null means continue; a string is a canned refusal.
	 *
	 * @since 0.3.0
	 *
	 * @param string                   $text    User message.
	 * @param Agent_Context_Interface $context Turn context.
	 * @return string|null
	 */
	public function inspect_input( string $text, Agent_Context_Interface $context ): ?string;

	/**
	 * Inspects outbound assistant text and returns the (possibly rewritten) text.
	 *
	 * @since 0.3.0
	 *
	 * @param string                   $text    Assistant text.
	 * @param Agent_Context_Interface $context Turn context.
	 * @return string
	 */
	public function inspect_output( string $text, Agent_Context_Interface $context ): string;
}
