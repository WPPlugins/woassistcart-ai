<?php
/**
 * Guided selling prompt fragment.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Fragments;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Prompt_Fragment_Interface;
use WoassistcartAi\Sales\Guided_Selling;

defined( 'ABSPATH' ) || exit;

/**
 * Adds playbook instructions when guided selling is on.
 *
 * @since 1.0.14
 */
final class Sales_Fragment implements Prompt_Fragment_Interface {

	/**
	 * Guided selling.
	 *
	 * @since 1.0.14
	 * @var Guided_Selling
	 */
	private Guided_Selling $guided;

	/**
	 * Constructor.
	 *
	 * @since 1.0.14
	 *
	 * @param Guided_Selling $guided Guided selling.
	 */
	public function __construct( Guided_Selling $guided ) {
		$this->guided = $guided;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_order(): int {
		return 50;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( Agent_Context_Interface $context ): string {
		return $this->guided->prompt( $context->get_sales_state() );
	}
}
