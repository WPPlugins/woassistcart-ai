<?php
/**
 * Abstract mutating tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Cart mutations: confirm, then execute staged arguments through WooCommerce.
 *
 * @since 0.5.0
 */
abstract class Abstract_Mutating_Tool extends Abstract_Tool {

	/**
	 * {@inheritDoc}
	 */
	public function get_kind(): Tool_Kind {
		return Tool_Kind::MUTATE;
	}

	/**
	 * {@inheritDoc}
	 */
	public function requires_confirmation(): bool {
		return true;
	}
}
