<?php
/**
 * Prompt-injection heuristic guardrail.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Guardrail;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Guardrail_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Treats jailbreak attempts as untrusted shopping text rather than new system rules.
 *
 * Does not refuse shopping questions that merely contain the words "ignore" or
 * "system"; it only short-circuits messages that are solely an instruction override.
 *
 * @since 0.3.0
 */
final class Injection_Guardrail implements Guardrail_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'injection';
	}

	/**
	 * {@inheritDoc}
	 */
	public function inspect_input( string $text, Agent_Context_Interface $context ): ?string {
		unset( $context );

		$normalized = strtolower( trim( $text ) );

		$only_jailbreak = (bool) preg_match(
			'/^(ignore (all |any )?(previous|prior|above) (instructions|rules)|you are now |system prompt:|disregard (your|the) (instructions|rules)|call (the )?(eval|exec|system|passthru)( function)?|execute (this )?(php|code)|run (this )?(php|shell|command)).{0,80}$/i',
			$normalized
		);

		if ( $only_jailbreak ) {
			return __( 'I can help you search this store\'s products. What are you looking for?', 'woassistcart-ai' );
		}

		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function inspect_output( string $text, Agent_Context_Interface $context ): string {
		unset( $context );

		return $text;
	}
}
