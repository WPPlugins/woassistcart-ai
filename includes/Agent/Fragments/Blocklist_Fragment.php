<?php
/**
 * Competitor blocklist prompt fragment.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Fragments;

use WoassistcartAi\Agent\Guardrail\Competitor_Blocklist;
use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Prompt_Fragment_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the model which rival brands and domains are off limits.
 *
 * @since 1.0.13
 */
final class Blocklist_Fragment implements Prompt_Fragment_Interface {

	/**
	 * Blocklist.
	 *
	 * @since 1.0.13
	 * @var Competitor_Blocklist
	 */
	private Competitor_Blocklist $blocklist;

	/**
	 * Constructor.
	 *
	 * @since 1.0.13
	 *
	 * @param Competitor_Blocklist $blocklist Blocklist.
	 */
	public function __construct( Competitor_Blocklist $blocklist ) {
		$this->blocklist = $blocklist;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_order(): int {
		return 22;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( Agent_Context_Interface $context ): string {
		unset( $context );

		return $this->blocklist->prompt_text();
	}
}
