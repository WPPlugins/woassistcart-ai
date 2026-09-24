<?php
/**
 * Staged-intent persistence.
 *
 * @package WoassistcartAi
 */

declare( strict_types=1 );

namespace WoassistcartAi\Data\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the `woassistcart_ai_intents` table.
 *
 * Phase 2 implements only the retention half of this repository, because the
 * confirmation flow it serves — staging, ownership-checked single-use
 * redemption, and expiry — is a Phase 5 deliverable that must be written
 * together with `Confirmation_Broker` and its security tests. Purging is
 * implemented now so that a partially built table can never accumulate rows
 * forever on a store that upgrades through several releases.
 *
 * @since 0.2.0
 */
final class Intent_Repository extends Abstract_Repository implements \WoassistcartAi\Contracts\Intent_Store_Interface {

	/**
	 * Pending intent, not yet confirmed by a human.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const STATUS_PENDING = 'pending';

	/**
	 * Intent redeemed exactly once.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const STATUS_REDEEMED = 'redeemed';

	/**
	 * Intent discarded by the customer.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const STATUS_CANCELLED = 'cancelled';

	/**
	 * Intent that passed its TTL without being redeemed.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const STATUS_EXPIRED = 'expired';

	/**
	 * Returns this repository's table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->intents();
	}

	/**
	 * Marks pending intents whose TTL has passed as expired.
	 *
	 * Expiry is a state transition rather than a delete so that a replayed
	 * confirmation can still be answered with "this expired" instead of an
	 * indistinguishable "unknown intent".
	 *
	 * @since 0.2.0
	 *
	 * @param int $limit Maximum rows per batch.
	 * @return int Rows transitioned.
	 */
	public function expire_stale( int $limit = 500 ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately below.
		$updated = $db->query(
			$db->prepare(
				'UPDATE %i SET status = %s WHERE status = %s AND expires_at < %s ORDER BY id ASC LIMIT %d',
				$this->table(),
				self::STATUS_EXPIRED,
				self::STATUS_PENDING,
				$this->now(),
				$this->clamp_batch( $limit )
			)
		);

		return is_int( $updated ) ? $updated : 0;
	}

	/**
	 * Deletes resolved intents older than a timestamp.
	 *
	 * @since 0.2.0
	 *
	 * @param int $older_than_ts Unix timestamp.
	 * @param int $limit         Maximum rows per batch.
	 * @return int Rows removed.
	 */
	public function purge_older_than( int $older_than_ts, int $limit = 500 ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately below.
		$deleted = $db->query(
			$db->prepare(
				'DELETE FROM %i WHERE created_at < %s ORDER BY id ASC LIMIT %d',
				$this->table(),
				gmdate( 'Y-m-d H:i:s', $older_than_ts ),
				$this->clamp_batch( $limit )
			)
		);

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Deletes every intent belonging to a conversation.
	 *
	 * @since 0.2.0
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @return int Rows removed.
	 */
	public function delete_for_conversation( int $conversation_id ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$deleted = $db->delete( $this->table(), array( 'conversation_id' => max( 0, $conversation_id ) ), array( '%d' ) );

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * {@inheritDoc}
	 */
	public function create_pending( array $row ): string {
		$uuid = \WoassistcartAi\Support\Uuid::v4();
		$args = isset( $row['payload'] ) && is_array( $row['payload'] ) ? $row['payload'] : array();
		$hash = hash( 'sha256', (string) wp_json_encode( $args ) );

		$this->insert_row(
			array(
				'uuid'            => $uuid,
				'conversation_id' => isset( $row['conversation_id'] ) ? max( 0, (int) $row['conversation_id'] ) : 0,
				'tool_name'       => isset( $row['tool_name'] ) ? substr( sanitize_key( (string) $row['tool_name'] ), 0, 64 ) : '',
				'args_json'       => $this->to_json( $args ),
				'args_hash'       => $hash,
				'idempotency_key' => isset( $row['idempotency_key'] ) ? substr( (string) $row['idempotency_key'], 0, 64 ) : '',
				'status'          => self::STATUS_PENDING,
				'expires_at'      => $this->now( isset( $row['ttl'] ) ? (int) $row['ttl'] : 300 ),
				'created_at'      => $this->now(),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $uuid;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_by_uuid( string $uuid ): ?array {
		if ( ! \WoassistcartAi\Support\Uuid::is_valid( $uuid ) ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately below.
		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM %i WHERE uuid = %s LIMIT 1',
				$this->table(),
				strtolower( $uuid )
			),
			ARRAY_A
		);

		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function mark_redeemed( string $uuid ): bool {
		return $this->transition( $uuid, self::STATUS_PENDING, self::STATUS_REDEEMED, true );
	}

	/**
	 * {@inheritDoc}
	 */
	public function mark_cancelled( string $uuid ): bool {
		return $this->transition( $uuid, self::STATUS_PENDING, self::STATUS_CANCELLED, false );
	}

	/**
	 * Status transition for a pending intent.
	 *
	 * @since 0.5.0
	 *
	 * @param string $uuid     UUID.
	 * @param string $from     From status.
	 * @param string $to       To status.
	 * @param bool   $redeemed Whether to stamp redeemed_at.
	 * @return bool
	 */
	private function transition( string $uuid, string $from, string $to, bool $redeemed ): bool {
		if ( ! \WoassistcartAi\Support\Uuid::is_valid( $uuid ) ) {
			return false;
		}

		$db = $this->db();

		if ( $redeemed ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately below.
			$updated = $db->query(
				$db->prepare(
					'UPDATE %i SET status = %s, redeemed_at = %s WHERE uuid = %s AND status = %s AND expires_at >= %s',
					$this->table(),
					$to,
					$this->now(),
					strtolower( $uuid ),
					$from,
					$this->now()
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately below.
			$updated = $db->query(
				$db->prepare(
					'UPDATE %i SET status = %s WHERE uuid = %s AND status = %s AND expires_at >= %s',
					$this->table(),
					$to,
					strtolower( $uuid ),
					$from,
					$this->now()
				)
			);
		}

		return is_int( $updated ) && 0 < $updated;
	}

	/**
	 * Decodes a stored row.
	 *
	 * @since 0.5.0
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>
	 */
	private function hydrate( array $row ): array {
		$payload = array();

		if ( ! empty( $row['args_json'] ) && is_string( $row['args_json'] ) ) {
			$decoded = json_decode( $row['args_json'], true );
			$payload = is_array( $decoded ) ? $decoded : array();
		}

		$row['payload'] = $payload;

		return $row;
	}
}
