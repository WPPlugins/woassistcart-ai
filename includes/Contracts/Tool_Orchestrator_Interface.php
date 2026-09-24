<?php
/**
 * Tool orchestration contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\Provider\Tool_Call;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * The only path from the agent loop to a tool.
 *
 * The model may propose a name from the approved catalog. This layer decides
 * whether that call is allowed to run. Callers must never invoke PHP functions
 * from a model-supplied string.
 *
 * @since 0.8.0
 */
interface Tool_Orchestrator_Interface {

	/**
	 * Resets per-turn abuse counters before a new shopper message.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public function begin_turn(): void;

	/**
	 * Validates, gates, and optionally executes one model-requested tool call.
	 *
	 * @since 0.8.0
	 *
	 * @param Tool_Call               $call    Untrusted call.
	 * @param Agent_Context_Interface $context Context.
	 * @return Tool_Result
	 */
	public function execute( Tool_Call $call, Agent_Context_Interface $context ): Tool_Result;
}
