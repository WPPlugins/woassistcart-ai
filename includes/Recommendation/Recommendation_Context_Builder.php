<?php
/**
 * Builds recommendation context from product, cart and chat.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recommendation;

use WoassistcartAi\Contracts\Cart_Service_Interface;
use WoassistcartAi\DTO\Cart_Item_DTO;
use WoassistcartAi\DTO\Recommendation_Context;
use WoassistcartAi\DTO\Requirement_Set;
use WoassistcartAi\Exceptions\Cart_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Collects seed and cart IDs from existing WooCommerce services.
 *
 * @since 0.14.0
 */
final class Recommendation_Context_Builder {

	/**
	 * Optional cart reader.
	 *
	 * @since 0.14.0
	 * @var Cart_Service_Interface|null
	 */
	private ?Cart_Service_Interface $cart;

	/**
	 * Constructor.
	 *
	 * @since 0.14.0
	 *
	 * @param Cart_Service_Interface|null $cart Cart service.
	 */
	public function __construct( ?Cart_Service_Interface $cart = null ) {
		$this->cart = $cart;
	}

	/**
	 * Product-page context.
	 *
	 * @since 0.14.0
	 *
	 * @param int $product_id Current product.
	 * @return Recommendation_Context
	 */
	public function for_product( int $product_id ): Recommendation_Context {
		return new Recommendation_Context(
			max( 0, $product_id ),
			$this->cart_ids(),
			'smart',
			'product'
		);
	}

	/**
	 * Cart-page context.
	 *
	 * @since 0.14.0
	 *
	 * @return Recommendation_Context
	 */
	public function for_cart(): Recommendation_Context {
		$ids = $this->cart_ids();
		$seed = $ids[0] ?? 0;

		return new Recommendation_Context( $seed, $ids, 'smart', 'cart' );
	}

	/**
	 * Chat turn context.
	 *
	 * @since 0.14.0
	 *
	 * @param int    $seed_id Last shown or quoted product.
	 * @param string $intent  upsell|cross_sell|smart.
	 * @param string $query   Leftover keywords.
	 * @return Recommendation_Context
	 */
	public function for_chat( int $seed_id, string $intent = 'smart', string $query = '' ): Recommendation_Context {
		$intent = Requirement_Set::normalize_intent( $intent );
		$intent = '' !== $intent ? $intent : 'smart';

		return new Recommendation_Context(
			max( 0, $seed_id ),
			$this->cart_ids(),
			$intent,
			'chat',
			substr( sanitize_text_field( $query ), 0, 200 )
		);
	}

	/**
	 * Parent product IDs currently in the cart.
	 *
	 * @since 0.14.0
	 *
	 * @return int[]
	 */
	private function cart_ids(): array {
		if ( ! $this->cart ) {
			return array();
		}

		try {
			$cart = $this->cart->get_cart();
		} catch ( Cart_Exception $exception ) {
			unset( $exception );

			return array();
		} catch ( \Throwable $exception ) {
			unset( $exception );

			return array();
		}

		$ids = array();

		foreach ( $cart->items as $item ) {
			if ( $item instanceof Cart_Item_DTO && 0 < $item->product_id ) {
				$ids[] = $item->product_id;
			}
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}
}
