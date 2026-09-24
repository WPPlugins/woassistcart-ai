<?php
/**
 * Capability gate.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Tool_Interface;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Last check before a tool runs.
 *
 * @since 0.3.0
 */
final class Capability_Gate {

	/**
	 * Settings.
	 *
	 * @since 0.3.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Returns a refusal result, or null when the call may proceed.
	 *
	 * @since 0.3.0
	 *
	 * @param Tool_Interface           $tool    Tool.
	 * @param Agent_Context_Interface $context Context.
	 * @return Tool_Result|null
	 */
	public function assert( Tool_Interface $tool, Agent_Context_Interface $context ): ?Tool_Result {
		if ( ! Approved_Tool_Catalog::is_approved( $tool->get_name() ) ) {
			return Tool_Result::not_permitted( 'That tool is not on the approved catalog.' );
		}

		if ( Tool_Kind::MUTATE === $tool->get_kind() && $context->is_read_only() ) {
			return Tool_Result::not_permitted( 'Cart changes are not available in this view.' );
		}

		if ( ! $this->settings->is_tool_enabled( $tool->get_name() ) ) {
			return Tool_Result::not_permitted( 'That tool is disabled.' );
		}

		$capability = $tool->get_required_capability();

		if ( '' !== $capability && ! current_user_can( $capability ) ) {
			return Tool_Result::not_permitted();
		}

		unset( $context );

		return null;
	}
}
