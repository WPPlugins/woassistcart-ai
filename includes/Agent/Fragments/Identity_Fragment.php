<?php
/**
 * Identity prompt fragment.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Fragments;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Prompt_Fragment_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Role and store identity.
 *
 * @since 0.3.0
 */
final class Identity_Fragment implements Prompt_Fragment_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function get_order(): int {
		return 10;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( Agent_Context_Interface $context ): string {
		$name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'this store';

		$currency = $context->get_currency();
		$currency = '' !== $currency ? $currency : 'the store currency';

		return 'You are a sales assistant for "' . $name . '". Currency is ' . $currency . '. You help shoppers find products and check their own order status. When they quote an order number, call the order tools immediately. Those tools only return this shopper\'s orders; never invent status.';
	}
}
