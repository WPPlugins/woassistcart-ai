<?php
/**
 * Agent context contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\Session\Actor;
use WoassistcartAi\Sales\Sales_State;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Per-turn facts the agent loop and tools share.
 *
 * @since 0.3.0
 */
interface Agent_Context_Interface {

	/**
	 * Internal conversation row ID.
	 *
	 * @since 0.3.0
	 *
	 * @return int
	 */
	public function get_conversation_id(): int;

	/**
	 * Public conversation UUID.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function get_conversation_uuid(): string;

	/**
	 * Server-resolved actor.
	 *
	 * @since 0.3.0
	 *
	 * @return Actor
	 */
	public function get_actor(): Actor;

	/**
	 * Whether the actor is logged in.
	 *
	 * @since 0.3.0
	 *
	 * @return bool
	 */
	public function is_logged_in(): bool;

	/**
	 * Whether mutating tools must be refused.
	 *
	 * @since 0.3.0
	 *
	 * @return bool
	 */
	public function is_read_only(): bool;

	/**
	 * Request trace ID.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function get_trace_id(): string;

	/**
	 * Surface the conversation started on.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function get_channel(): string;

	/**
	 * Store currency code.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function get_currency(): string;

	/**
	 * Locale for the current request.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function get_locale(): string;

	/**
	 * Allow-listed language the assistant should reply in.
	 *
	 * @since 0.16.0
	 *
	 * @return string
	 */
	public function get_response_language(): string;

	/**
	 * Product the shopper is viewing, or 0.
	 *
	 * @since 1.0.8
	 *
	 * @return int
	 */
	public function get_viewing_product_id(): int;

	/**
	 * Records a tool result as grounding evidence for this turn.
	 *
	 * @since 0.3.0
	 *
	 * @param Tool_Result $result Tool result.
	 * @return void
	 */
	public function add_evidence( Tool_Result $result ): void;

	/**
	 * Grounding handles accumulated this turn, e.g. `P:123`.
	 *
	 * @since 0.3.0
	 *
	 * @return string[]
	 */
	public function get_refs(): array;

	/**
	 * JSON-safe evidence payload for the grounding fragment.
	 *
	 * @since 0.3.0
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_evidence(): array;

	/**
	 * Server-owned sales-agent memory for this conversation.
	 *
	 * @since 0.8.0
	 *
	 * @return Sales_State
	 */
	public function get_sales_state(): Sales_State;
}
