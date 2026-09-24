<?php
/**
 * Prompt fragment contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * One ordered piece of the system prompt.
 *
 * @since 0.3.0
 */
interface Prompt_Fragment_Interface {

	/**
	 * Sort order. Lower runs first.
	 *
	 * @since 0.3.0
	 *
	 * @return int
	 */
	public function get_order(): int;

	/**
	 * Renders this fragment, or an empty string to skip it.
	 *
	 * @since 0.3.0
	 *
	 * @param Agent_Context_Interface $context Turn context.
	 * @return string
	 */
	public function render( Agent_Context_Interface $context ): string;
}
