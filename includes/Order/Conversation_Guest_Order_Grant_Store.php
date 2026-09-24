<?php
/**
 * Conversation-backed guest order grants.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Order;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Contracts\Guest_Order_Grant_Store_Interface;
use WoassistcartAi\Session\Conversation;

defined( 'ABSPATH' ) || exit;

/**
 * Stores verified guest order IDs on the conversation meta payload.
 *
 * @since 0.7.0
 */
final class Conversation_Guest_Order_Grant_Store implements Guest_Order_Grant_Store_Interface {

	/**
	 * Meta key.
	 *
	 * @since 0.7.0
	 * @var string
	 */
	private const META_KEY = 'guest_order_grants';

	/**
	 * Maximum grants kept per conversation.
	 *
	 * @since 0.7.0
	 * @var int
	 */
	private const MAX_GRANTS = 10;

	/**
	 * Grant TTL in seconds.
	 *
	 * @since 0.7.0
	 * @var int
	 */
	private const TTL = DAY_IN_SECONDS;

	/**
	 * Conversations.
	 *
	 * @since 0.7.0
	 * @var Conversation_Repository_Interface
	 */
	private Conversation_Repository_Interface $conversations;

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param Conversation_Repository_Interface $conversations Conversations.
	 */
	public function __construct( Conversation_Repository_Interface $conversations ) {
		$this->conversations = $conversations;
	}

	/**
	 * {@inheritDoc}
	 */
	public function grant( string $conversation_uuid, int $order_id ): void {
		$order_id = absint( $order_id );

		if ( 0 === $order_id || '' === $conversation_uuid ) {
			return;
		}

		$conversation = $this->conversations->find( $conversation_uuid );

		if ( null === $conversation || Conversation::STATUS_ERASED === $conversation->status ) {
			return;
		}

		$grants = $this->active_grants( $conversation->meta[ self::META_KEY ] ?? null );
		$grants[ (string) $order_id ] = array( 'at' => time() );
		$grants = $this->cap( $grants );

		$this->conversations->merge_meta(
			$conversation_uuid,
			array( self::META_KEY => $grants )
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function has( string $conversation_uuid, int $order_id ): bool {
		$order_id = absint( $order_id );

		if ( 0 === $order_id || '' === $conversation_uuid ) {
			return false;
		}

		$conversation = $this->conversations->find( $conversation_uuid );

		if ( null === $conversation || Conversation::STATUS_ERASED === $conversation->status ) {
			return false;
		}

		$grants = $this->active_grants( $conversation->meta[ self::META_KEY ] ?? null );

		return isset( $grants[ (string) $order_id ] );
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_ids( string $conversation_uuid ): array {
		if ( '' === $conversation_uuid ) {
			return array();
		}

		$conversation = $this->conversations->find( $conversation_uuid );

		if ( null === $conversation || Conversation::STATUS_ERASED === $conversation->status ) {
			return array();
		}

		$grants = $this->active_grants( $conversation->meta[ self::META_KEY ] ?? null );
		$grants = $this->sort_newest( $grants );

		return array_map( 'intval', array_keys( $grants ) );
	}

	/**
	 * Drops expired grants.
	 *
	 * @since 0.7.0
	 *
	 * @param mixed $stored Stored meta value.
	 * @return array<string,array{at:int}>
	 */
	private function active_grants( mixed $stored ): array {
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$now    = time();
		$active = array();

		foreach ( $stored as $id => $row ) {
			$order_id = absint( $id );
			$at       = is_array( $row ) && isset( $row['at'] ) ? (int) $row['at'] : 0;

			if ( 0 === $order_id || $at <= 0 || ( $now - $at ) > self::TTL ) {
				continue;
			}

			$active[ (string) $order_id ] = array( 'at' => $at );
		}

		return $active;
	}

	/**
	 * Keeps the newest grants only.
	 *
	 * @since 0.7.0
	 *
	 * @param array<string,array{at:int}> $grants Grants.
	 * @return array<string,array{at:int}>
	 */
	private function cap( array $grants ): array {
		$grants = $this->sort_newest( $grants );

		return array_slice( $grants, 0, self::MAX_GRANTS, true );
	}

	/**
	 * Sorts grants newest first.
	 *
	 * @since 0.7.0
	 *
	 * @param array<string,array{at:int}> $grants Grants.
	 * @return array<string,array{at:int}>
	 */
	private function sort_newest( array $grants ): array {
		uasort(
			$grants,
			static fn( array $left, array $right ): int => ( $right['at'] ?? 0 ) <=> ( $left['at'] ?? 0 )
		);

		return $grants;
	}
}
