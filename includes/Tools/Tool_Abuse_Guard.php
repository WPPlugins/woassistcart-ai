<?php
/**
 * Per-turn tool abuse counters.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Caps how often the model may invoke tools in one shopper turn.
 *
 * @since 0.8.0
 */
final class Tool_Abuse_Guard {

	/**
	 * Maximum tool invocations per turn.
	 *
	 * @since 0.8.0
	 * @var int
	 */
	private const MAX_CALLS = 8;

	/**
	 * Maximum mutating tools per turn.
	 *
	 * @since 0.8.0
	 * @var int
	 */
	private const MAX_MUTATIONS = 1;

	/**
	 * Maximum times the same tool may run per turn.
	 *
	 * @since 0.8.0
	 * @var int
	 */
	private const MAX_PER_TOOL = 3;

	/**
	 * Calls this turn.
	 *
	 * @since 0.8.0
	 * @var int
	 */
	private int $calls = 0;

	/**
	 * Mutating calls this turn.
	 *
	 * @since 0.8.0
	 * @var int
	 */
	private int $mutations = 0;

	/**
	 * Calls by tool name.
	 *
	 * @since 0.8.0
	 * @var array<string,int>
	 */
	private array $by_name = array();

	/**
	 * Resets counters for a new shopper message.
	 *
	 * @since 0.8.0
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->calls     = 0;
		$this->mutations = 0;
		$this->by_name   = array();
	}

	/**
	 * Returns a refusal, or null when the call is within caps.
	 *
	 * @since 0.8.0
	 *
	 * @param string    $name Tool name.
	 * @param Tool_Kind $kind Tool kind.
	 * @return Tool_Result|null
	 */
	public function refuse( string $name, Tool_Kind $kind ): ?Tool_Result {
		if ( self::MAX_CALLS <= $this->calls ) {
			return Tool_Result::error( 'tool_limit', 'Tool call limit for this turn was reached. Answer the shopper with the evidence you already have.' );
		}

		$used = $this->by_name[ $name ] ?? 0;

		if ( self::MAX_PER_TOOL <= $used ) {
			return Tool_Result::error( 'repeated_call', 'That tool was called too many times this turn. Use the previous result. Do not invent products.' );
		}

		if ( Tool_Kind::MUTATE === $kind && self::MAX_MUTATIONS <= $this->mutations ) {
			return Tool_Result::not_permitted( 'Only one cart change can be staged per turn.' );
		}

		return null;
	}

	/**
	 * Records a call that was allowed to reach the executor.
	 *
	 * @since 0.8.0
	 *
	 * @param string    $name Tool name.
	 * @param Tool_Kind $kind Tool kind.
	 * @return void
	 */
	public function record( string $name, Tool_Kind $kind ): void {
		++$this->calls;
		$this->by_name[ $name ] = ( $this->by_name[ $name ] ?? 0 ) + 1;

		if ( Tool_Kind::MUTATE === $kind ) {
			++$this->mutations;
		}
	}
}
