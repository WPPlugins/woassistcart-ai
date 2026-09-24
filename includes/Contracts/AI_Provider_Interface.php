<?php
/**
 * AI provider contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\Provider\Chat_Request;
use WoassistcartAi\Provider\Chat_Response;
use WoassistcartAi\Provider\Health_Status;
use WoassistcartAi\Provider\Model_Descriptor;

defined( 'ABSPATH' ) || exit;

/**
 * One LLM vendor, normalized so the agent loop cannot tell vendors apart.
 *
 * Everything returned across this boundary is untrusted input that happens to
 * arrive from a remote API: tool names, argument values and prose alike are
 * validated and capability-checked downstream, never executed.
 *
 * @since 0.2.0
 */
interface AI_Provider_Interface {

	/**
	 * Stable machine ID, e.g. `openai`.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Human-readable label for admin screens.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Whether this provider can stream tokens.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function supports_streaming(): bool;

	/**
	 * Whether this provider supports tool/function calling.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function supports_tool_calling(): bool;

	/**
	 * Whether this provider can return several tool calls in one response.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function supports_parallel_tool_calls(): bool;

	/**
	 * Returns the models this provider exposes.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,Model_Descriptor> Keyed by model ID.
	 */
	public function get_models(): array;

	/**
	 * Performs a blocking completion.
	 *
	 * @since 0.2.0
	 *
	 * @param Chat_Request $request Normalized request.
	 * @return Chat_Response Normalized response regardless of vendor wire format.
	 * @throws \WoassistcartAi\Exceptions\Provider_Exception On transport or protocol failure.
	 */
	public function chat( Chat_Request $request ): Chat_Response;

	/**
	 * Performs a streaming completion.
	 *
	 * Invokes the callback for each delta and returns the assembled final
	 * response, including any tool calls, when the stream ends.
	 *
	 * @since 0.2.0
	 *
	 * @param Chat_Request $request  Normalized request.
	 * @param callable     $on_chunk Receives one \WoassistcartAi\Provider\Stream_Chunk per delta.
	 * @return Chat_Response
	 * @throws \WoassistcartAi\Exceptions\Provider_Exception On transport or protocol failure.
	 */
	public function stream( Chat_Request $request, callable $on_chunk ): Chat_Response;

	/**
	 * Cheap credential and reachability probe for the admin "Test connection" action.
	 *
	 * @since 0.2.0
	 *
	 * @return Health_Status
	 */
	public function health_check(): Health_Status;
}
