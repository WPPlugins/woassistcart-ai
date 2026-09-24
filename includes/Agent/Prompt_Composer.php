<?php
/**
 * Prompt composer.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Prompt_Fragment_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Concatenates ordered prompt fragments.
 *
 * @since 0.3.0
 */
final class Prompt_Composer {

	/**
	 * Fragments.
	 *
	 * @since 0.3.0
	 * @var Prompt_Fragment_Interface[]
	 */
	private array $fragments;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Prompt_Fragment_Interface[] $fragments Fragments.
	 */
	public function __construct( array $fragments ) {
		$this->fragments = array_values(
			array_filter(
				$fragments,
				static fn( $fragment ): bool => $fragment instanceof Prompt_Fragment_Interface
			)
		);
	}

	/**
	 * Composes the system prompt.
	 *
	 * @since 0.3.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @return string
	 */
	public function compose( Agent_Context_Interface $context ): string {
		$fragments = $this->fragments;

		/**
		 * Filters the prompt fragments for a turn.
		 *
		 * @since 0.3.0
		 *
		 * @param Prompt_Fragment_Interface[] $fragments Fragments.
		 * @param Agent_Context_Interface       $context   Context.
		 */
		$filtered = apply_filters( 'woassistcart_ai_prompt_fragments', $fragments, $context );

		if ( is_array( $filtered ) ) {
			$fragments = array_values(
				array_filter(
					$filtered,
					static fn( $fragment ): bool => $fragment instanceof Prompt_Fragment_Interface
				)
			);
		}

		usort(
			$fragments,
			static fn( Prompt_Fragment_Interface $left, Prompt_Fragment_Interface $right ): int => $left->get_order() <=> $right->get_order()
		);

		$parts = array();

		foreach ( $fragments as $fragment ) {
			$rendered = trim( $fragment->render( $context ) );

			if ( '' !== $rendered ) {
				$parts[] = $rendered;
			}
		}

		return implode( "\n\n", $parts );
	}
}
