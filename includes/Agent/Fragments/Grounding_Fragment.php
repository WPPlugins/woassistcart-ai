<?php
/**
 * Grounding prompt fragment.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Fragments;

use WoassistcartAi\Agent\Grounding_Builder;
use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Prompt_Fragment_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Evidence block for the current turn.
 *
 * @since 0.3.0
 */
final class Grounding_Fragment implements Prompt_Fragment_Interface {

	/**
	 * Builder.
	 *
	 * @since 0.3.0
	 * @var Grounding_Builder
	 */
	private Grounding_Builder $builder;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Grounding_Builder $builder Builder.
	 */
	public function __construct( Grounding_Builder $builder ) {
		$this->builder = $builder;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_order(): int {
		return 70;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( Agent_Context_Interface $context ): string {
		return $this->builder->build( $context );
	}
}
