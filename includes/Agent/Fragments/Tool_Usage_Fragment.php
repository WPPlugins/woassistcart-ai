<?php
/**
 * Tool usage prompt fragment.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Fragments;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Prompt_Fragment_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * When to call which catalog tool.
 *
 * @since 0.3.0
 */
final class Tool_Usage_Fragment implements Prompt_Fragment_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function get_order(): int {
		return 60;
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( Agent_Context_Interface $context ): string {
		unset( $context );

		return implode(
			"\n",
			array(
				'Tool use:',
				'- For a broad need ("I need a laptop"), a budget helps ranking but must not block grocery or general catalog search. If they say budget is not a problem, search immediately.',
				'- search_products: browse or filter. Map "black shoes under $100" to query=shoes, attributes.pa_color=black, max_price=100. Map "comfortable black running shoes under $100" to query="running shoes", pa_color=black, max_price=100. Map "red shirt size L" to query=shirt, pa_color=red, pa_size=l. Map "laptop for video editing under $1500" to query="laptop video editing", max_price=1500. Map "what is on sale" to on_sale=true, "featured products" to featured=true, and a category name such as clothing to that live category. Need phrases such as "something to wear" or "a snack" still go through this tool. WooCommerce retrieves products. Never invent catalog rows.',
				'- list_categories: resolve a category word to a real slug.',
				'- get_product_details: after you have a product_id from search.',
				'- list_product_variations: sizes/colours of a variable product. Pass the parent product_id. Never pass a variation_id that was not returned.',
				'- check_availability: live price and stock.',
				'- recommend_products: extract requirements then let WooCommerce search and rank. For “is there a better version?” pass intent=upsell and seed_product_id. For “what else should I get?” pass intent=cross_sell. Narrate only the returned cards and reasons.',
				'- compare_products: pass 2 product_ids from prior tool results. Empty cells mean unavailable.',
				'- answer_from_store_pages: shipping, returns, refunds, warranty, payment, privacy or FAQ questions. Pass the shopper question. Answer only from returned excerpts. Do not invent a policy.',
				'- answer_from_knowledge_base: size charts, care instructions, manuals, assembly or compatibility. Pass the shopper question. Answer only from returned excerpts. Do not invent a specification.',
				'- get_cart: live cart lines and totals from WooCommerce.',
				'- add_to_cart: product_id from search; for "the black version" pass attributes or variation_id from list_product_variations; for "add 2" pass quantity=2. Do not send price. The shopper must confirm.',
				'- update_quantity: cart_item_key from get_cart plus quantity. Re-checks stock.',
				'- remove_from_cart: cart_item_key from get_cart.',
				'- clear_cart: empty the cart after confirmation.',
				'- list_available_coupons: when the shopper asks about coupons, promo codes or discounts to apply. Cite only returned codes. Never invent or create a coupon.',
				'- apply_coupon: pass an existing WooCommerce coupon code. The shopper must confirm. Never create a coupon.',
				'- list_my_orders: recent orders for the signed-in shopper. Do not pass customer_id. The shopper already sees an order card for each result; do not paste a list of order facts.',
				'- get_order: when the shopper quotes an order number or ID, pass it as order_number immediately — including when they ask about a second or older order. Do not reuse a previous order payload. Do not wait for list_my_orders. The shopper already sees an order card. Do not paste status, date, items, total, payment or shipping as a paragraph.',
				'- verify_guest_order: guests only. Requires order_number and billing email. If get_order asks for email, ask the shopper then call this. After success, get_order can read other orders that used the same billing email in this conversation when they quote those numbers.',
			)
		);
	}
}
