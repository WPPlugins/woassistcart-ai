<?php
/**
 * Current product prompt fragment.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Fragments;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Prompt_Fragment_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the model which product the shopper is viewing.
 *
 * @since 1.0.8
 */
final class Current_Product_Fragment implements Prompt_Fragment_Interface {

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
		$product_id = $context->get_viewing_product_id();

		if ( $product_id < 1 ) {
			return '';
		}

		return sprintf(
			'The shopper is viewing product_id %1$d. Prefer get_product_details or answer_from_product_content for that ID unless they clearly search for a different product. Never invent facts about this product.',
			$product_id
		);
	}
}
