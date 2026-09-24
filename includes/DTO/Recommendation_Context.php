<?php
/**
 * Recommendation request context.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Seed product, cart IDs and shopper intent for upsell/cross-sell.
 *
 * @since 0.14.0
 */
final class Recommendation_Context {

	/**
	 * Constructor.
	 *
	 * @since 0.14.0
	 *
	 * @param int    $seed_id  Current or last-shown product ID.
	 * @param int[]  $cart_ids Cart parent product IDs.
	 * @param string $intent   upsell|cross_sell|smart.
	 * @param string $source   product|cart|chat.
	 * @param string $query    Leftover shopper keywords.
	 */
	public function __construct(
		public readonly int $seed_id = 0,
		public readonly array $cart_ids = array(),
		public readonly string $intent = 'smart',
		public readonly string $source = 'chat',
		public readonly string $query = ''
	) {}

	/**
	 * IDs that must never be recommended.
	 *
	 * @since 0.14.0
	 *
	 * @return int[]
	 */
	public function exclude_ids(): array {
		$ids = $this->cart_ids;

		if ( 0 < $this->seed_id ) {
			$ids[] = $this->seed_id;
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}

	/**
	 * Product IDs used as relationship seeds.
	 *
	 * @since 0.14.0
	 *
	 * @return int[]
	 */
	public function seed_ids(): array {
		if ( 0 < $this->seed_id ) {
			return array( $this->seed_id );
		}

		return array_slice( $this->cart_ids, 0, 8 );
	}
}
