<?php
/**
 * Catalog grounding policy.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Sales;

use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Stops compare and add-to-cart from using product IDs this conversation has not seen.
 *
 * The model chooses a tool name. This class only refuses ungrounded IDs. It
 * does not search, upsell, or change the cart.
 *
 * @since 0.8.0
 */
final class Sales_Playbook {

	/**
	 * Returns a refusal, or null when the call may proceed.
	 *
	 * @since 0.8.0
	 *
	 * @param string       $tool  Approved tool name.
	 * @param array<mixed> $args  Untrusted arguments.
	 * @param Sales_State  $state Conversation catalog state.
	 * @return Tool_Result|null
	 */
	public function refuse( string $tool, array $args, Sales_State $state ): ?Tool_Result {
		if ( 'compare_products' === $tool ) {
			return $this->refuse_ungrounded_compare( $args, $state );
		}

		if ( 'add_to_cart' === $tool ) {
			return $this->refuse_ungrounded_add( $args, $state );
		}

		return null;
	}

	/**
	 * Compare may only use IDs catalog tools already returned.
	 *
	 * @since 0.8.0
	 *
	 * @param array<mixed> $args  Args.
	 * @param Sales_State  $state State.
	 * @return Tool_Result|null
	 */
	private function refuse_ungrounded_compare( array $args, Sales_State $state ): ?Tool_Result {
		$ids = isset( $args['product_ids'] ) && is_array( $args['product_ids'] ) ? $args['product_ids'] : array();

		if ( count( $ids ) < 2 ) {
			return Tool_Result::not_permitted( 'compare_products requires two product_ids returned by search_products or recommend_products.' );
		}

		foreach ( $ids as $id ) {
			if ( ! $state->has_product( (int) $id ) ) {
				return Tool_Result::not_permitted(
					'Those product_ids are not in this conversation\'s catalog results. Search or recommend first, then compare those IDs.'
				);
			}
		}

		return null;
	}

	/**
	 * Add-to-cart may only target a product the shopper has already seen from tools.
	 *
	 * WooCommerce still validates purchasability, variation and stock.
	 *
	 * @since 0.8.0
	 *
	 * @param array<mixed> $args  Args.
	 * @param Sales_State  $state State.
	 * @return Tool_Result|null
	 */
	private function refuse_ungrounded_add( array $args, Sales_State $state ): ?Tool_Result {
		$product_id = isset( $args['product_id'] ) ? (int) $args['product_id'] : 0;

		if ( ! $state->has_product( $product_id ) ) {
			return Tool_Result::not_permitted(
				'add_to_cart requires a product_id from search_products, recommend_products, or get_product_details in this conversation. WooCommerce will still validate the product and variation.'
			);
		}

		$variation_id = isset( $args['variation_id'] ) ? (int) $args['variation_id'] : 0;

		if ( 0 < $variation_id && ! $state->has_variation( $variation_id ) ) {
			return Tool_Result::not_permitted(
				'variation_id must come from list_product_variations for a product already in this conversation. Call that tool first.'
			);
		}

		return null;
	}
}
