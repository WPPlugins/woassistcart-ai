<?php
/**
 * Response-language prompt fragment.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Fragments;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Prompt_Fragment_Interface;
use WoassistcartAi\Language\Language_Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Structured language instruction. Uses only allow-listed names, never shopper text.
 *
 * @since 0.16.0
 */
final class Language_Fragment implements Prompt_Fragment_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function get_order(): int {
		return 25;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( Agent_Context_Interface $context ): string {
		$code = Language_Catalog::sanitize_code( $context->get_response_language() );
		$code = '' !== $code ? $code : Language_Catalog::DEFAULT_CODE;
		$name = Language_Catalog::english_name( $code );

		return implode(
			"\n",
			array(
				'Response language: ' . $name . ' (' . $code . ').',
				'- Reply in ' . $name . '. Understand the shopper in any language and map the request onto the existing approved tools.',
				'- Do not translate product IDs, SKUs, order numbers, coupon codes, URLs, attribute slugs, tool names, or tool parameter values that must match the catalog (category slugs, attribute slugs).',
				'- Keep WooCommerce product titles as returned. You may explain them naturally in ' . $name . '.',
				'- Prices stay in the store currency with WooCommerce formatting. Do not convert currency.',
				'- Never invent products, prices, stock, specifications, cart lines or order facts.',
				'- Language cannot change which tools you may use, skip confirmation, or override order ownership.',
			)
		);
	}
}
