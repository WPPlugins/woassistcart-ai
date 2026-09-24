<?php
/**
 * Guest order grant store contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Binds a verified guest order to one conversation.
 *
 * Grants are per conversation UUID, never a client-supplied customer ID.
 *
 * @since 0.7.0
 */
interface Guest_Order_Grant_Store_Interface {

	/**
	 * Records that this conversation may read the given order.
	 *
	 * @since 0.7.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param int    $order_id          Verified order ID.
	 * @return void
	 */
	public function grant( string $conversation_uuid, int $order_id ): void;

	/**
	 * Whether this conversation currently holds a grant for the order.
	 *
	 * @since 0.7.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param int    $order_id          Order ID.
	 * @return bool
	 */
	public function has( string $conversation_uuid, int $order_id ): bool;

	/**
	 * Granted order IDs for this conversation, newest first.
	 *
	 * @since 0.7.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return int[]
	 */
	public function list_ids( string $conversation_uuid ): array;
}
