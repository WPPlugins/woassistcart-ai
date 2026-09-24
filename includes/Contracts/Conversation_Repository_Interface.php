<?php
/**
 * Conversation repository contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Session\Conversation_Draft;

defined( 'ABSPATH' ) || exit;

/**
 * Conversation persistence, including the ownership-checked lookup that is the
 * root of the horizontal-access defence.
 *
 * @since 0.2.0
 */
interface Conversation_Repository_Interface {

	/**
	 * Creates a conversation.
	 *
	 * @since 0.2.0
	 *
	 * @param Conversation_Draft $draft New conversation values.
	 * @return Conversation
	 * @throws \WoassistcartAi\Exceptions\Data_Exception When the row cannot be written.
	 */
	public function create( Conversation_Draft $draft ): Conversation;

	/**
	 * Finds a conversation by UUID without any ownership check.
	 *
	 * For administrative and cron use only. Customer-facing code paths must use
	 * {@see self::find_for_actor()}.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return Conversation|null
	 */
	public function find( string $conversation_uuid ): ?Conversation;

	/**
	 * Finds a conversation belonging to the given actor.
	 *
	 * Returns null on any mismatch — a missing conversation and someone else's
	 * conversation are indistinguishable to the caller, so the endpoint cannot
	 * be used as an enumeration oracle.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param Actor  $actor             Server-resolved actor.
	 * @return Conversation|null
	 */
	public function find_for_actor( string $conversation_uuid, Actor $actor ): ?Conversation;

	/**
	 * Merges values into the conversation meta payload.
	 *
	 * Existing keys are overwritten. Used for guest order grants bound to this
	 * conversation UUID.
	 *
	 * @since 0.7.0
	 *
	 * @param string              $conversation_uuid Conversation UUID.
	 * @param array<string,mixed> $values            Meta values to merge.
	 * @return bool
	 */
	public function merge_meta( string $conversation_uuid, array $values ): bool;

	/**
	 * Updates the activity and expiry timestamps.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param int    $ttl               Activity TTL in seconds.
	 * @return void
	 */
	public function touch( string $conversation_uuid, int $ttl = DAY_IN_SECONDS ): void;

	/**
	 * Increments the turn counter and accumulates usage totals.
	 *
	 * @since 0.6.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param int    $tokens            Tokens consumed by the turn.
	 * @param int    $cost_micros       Cost of the turn in micro-currency.
	 * @return void
	 */
	public function record_turn( string $conversation_uuid, int $tokens = 0, int $cost_micros = 0 ): void;

	/**
	 * Marks a conversation as expired.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return void
	 */
	public function mark_expired( string $conversation_uuid ): void;

	/**
	 * Attaches a user ID to a conversation that started as a guest.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param int    $user_id           Newly logged-in user ID.
	 * @return bool
	 */
	public function promote_guest( string $conversation_uuid, int $user_id ): bool;

	/**
	 * Marks a conversation as erased and removes its messages.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param string $reason            Machine-readable reason, e.g. `customer_request`.
	 * @return bool
	 */
	public function erase( string $conversation_uuid, string $reason ): bool;

	/**
	 * Deletes conversations whose retention period has elapsed.
	 *
	 * @since 0.2.0
	 *
	 * @param int $older_than_ts Unix timestamp; rows older than this are removed.
	 * @param int $limit         Maximum rows per batch, to stay inside one request.
	 * @return int Number of conversations deleted.
	 */
	public function purge_expired( int $older_than_ts, int $limit = 500 ): int;
}
