<?php
/**
 * Guardrail chain.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Guardrail;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Guardrail_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Ordered input and output inspections.
 *
 * @since 0.3.0
 */
final class Guardrail_Chain {

	/**
	 * Guardrails.
	 *
	 * @since 0.3.0
	 * @var Guardrail_Interface[]
	 */
	private array $guardrails;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Guardrail_Interface[] $guardrails Guardrails.
	 */
	public function __construct( array $guardrails ) {
		$this->guardrails = array_values(
			array_filter(
				$guardrails,
				static fn( $guardrail ): bool => $guardrail instanceof Guardrail_Interface
			)
		);
	}

	/**
	 * Inspects inbound user text.
	 *
	 * @since 0.3.0
	 *
	 * @param string                   $text    User text.
	 * @param Agent_Context_Interface $context Context.
	 * @return string|null Refusal text.
	 */
	public function inspect_input( string $text, Agent_Context_Interface $context ): ?string {
		foreach ( $this->guardrails as $guardrail ) {
			$refusal = $guardrail->inspect_input( $text, $context );

			if ( null !== $refusal ) {
				return $refusal;
			}
		}

		return null;
	}

	/**
	 * Inspects outbound assistant text.
	 *
	 * @since 0.3.0
	 *
	 * @param string                   $text    Assistant text.
	 * @param Agent_Context_Interface $context Context.
	 * @return string
	 */
	public function inspect_output( string $text, Agent_Context_Interface $context ): string {
		foreach ( $this->guardrails as $guardrail ) {
			$text = $guardrail->inspect_output( $text, $context );
		}

		return $text;
	}
}
