<?php
/**
 * Conversation repository.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Session\Conversation_Draft;
use WoassistcartAi\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * Persists conversations and performs the ownership-checked lookup.
 *
 * @since 0.2.0
 */
final class Conversation_Repository extends Abstract_Repository implements Conversation_Repository_Interface {

	/**
	 * Returns this repository's table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->conversations();
	}

	/**
	 * Creates a conversation.
	 *
	 * @since 0.2.0
	 *
	 * @param Conversation_Draft $draft New conversation values.
	 * @return Conversation
	 * @throws \WoassistcartAi\Exceptions\Data_Exception When the row cannot be written.
	 */
	public function create( Conversation_Draft $draft ): Conversation {
		$uuid = Uuid::v4();
		$now  = $this->now();

		$row = array(
			'uuid'             => $uuid,
			'user_id'          => $draft->user_id,
			'guest_hash'       => '' === $draft->guest_hash ? null : $draft->guest_hash,
			'session_key'      => '' === $draft->session_key ? null : $draft->session_key,
			'status'           => Conversation::STATUS_ACTIVE,
			'channel'          => $draft->channel,
			'locale'           => $draft->locale,
			'currency'         => $draft->currency,
			'meta_json'        => $this->to_json( $draft->meta ),
			'started_at'       => $now,
			'last_activity_at' => $now,
			'expires_at'       => $this->now( $draft->ttl ),
		);

		$id = $this->insert_row(
			$row,
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		$conversation = Conversation::from_row(
			array_merge(
				$row,
				array(
					'id'         => $id,
					'guest_hash' => $draft->guest_hash,
					'meta_json'  => $this->to_json( $draft->meta ),
				)
			)
		);

		/**
		 * Fires when a conversation is created.
		 *
		 * @since 0.2.0
		 *
		 * @param Conversation $conversation The new conversation.
		 */
		do_action( 'woassistcart_ai_conversation_started', $conversation );

		return $conversation;
	}

	/**
	 * Finds a conversation by UUID, without any ownership check.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return Conversation|null
	 */
	public function find( string $conversation_uuid ): ?Conversation {
		if ( ! Uuid::is_valid( $conversation_uuid ) ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM %i WHERE uuid = %s LIMIT 1',
				$this->table(),
				$conversation_uuid
			),
			ARRAY_A
		);

		return is_array( $row ) ? Conversation::from_row( $row ) : null;
	}

	/**
	 * Finds the latest active conversation for a guest hash and channel.
	 *
	 * @since 1.0.20
	 *
	 * @param string $guest_hash Salted guest hash.
	 * @param string $channel    Channel ID.
	 * @return Conversation|null
	 */
	public function find_active_for_guest( string $guest_hash, string $channel ): ?Conversation {
		if ( '' === $guest_hash ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM %i WHERE guest_hash = %s AND channel = %s AND status = %s ORDER BY last_activity_at DESC LIMIT 1',
				$this->table(),
				$guest_hash,
				sanitize_key( $channel ),
				Conversation::STATUS_ACTIVE
			),
			ARRAY_A
		);

		return is_array( $row ) ? Conversation::from_row( $row ) : null;
	}

	/**
	 * Finds a conversation belonging to the given actor.
	 *
	 * A missing conversation and someone else's conversation both return null,
	 * so the caller cannot tell them apart and the route is not an enumeration
	 * oracle.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param Actor  $actor             Server-resolved actor.
	 * @return Conversation|null
	 */
	public function find_for_actor( string $conversation_uuid, Actor $actor ): ?Conversation {
		$conversation = $this->find( $conversation_uuid );

		if ( null === $conversation ) {
			return null;
		}

		if ( Conversation::STATUS_ERASED === $conversation->status ) {
			return null;
		}

		if ( $actor->is_logged_in() ) {
			return $conversation->user_id === $actor->user_id ? $conversation : null;
		}

		if ( 0 !== $conversation->user_id ) {
			return null;
		}

		if ( '' === $actor->guest_hash || '' === $conversation->guest_hash ) {
			return null;
		}

		return hash_equals( $conversation->guest_hash, $actor->guest_hash ) ? $conversation : null;
	}

	/**
	 * Merges values into the conversation meta payload.
	 *
	 * @since 0.7.0
	 *
	 * @param string              $conversation_uuid Conversation UUID.
	 * @param array<string,mixed> $values            Meta values to merge.
	 * @return bool
	 */
	public function merge_meta( string $conversation_uuid, array $values ): bool {
		if ( ! Uuid::is_valid( $conversation_uuid ) || array() === $values ) {
			return false;
		}

		$conversation = $this->find( $conversation_uuid );

		if ( null === $conversation || Conversation::STATUS_ERASED === $conversation->status ) {
			return false;
		}

		$meta = array_merge( $conversation->meta, $values );
		$db   = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$updated = $db->update(
			$this->table(),
			array( 'meta_json' => $this->to_json( $meta ) ),
			array( 'uuid' => $conversation_uuid ),
			array( '%s' ),
			array( '%s' )
		);

		return false !== $updated;
	}

	/**
	 * Updates the activity and expiry timestamps.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param int    $ttl               Activity TTL in seconds.
	 * @return void
	 */
	public function touch( string $conversation_uuid, int $ttl = DAY_IN_SECONDS ): void {
		if ( ! Uuid::is_valid( $conversation_uuid ) ) {
			return;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$db->update(
			$this->table(),
			array(
				'last_activity_at' => $this->now(),
				'expires_at'       => $this->now( max( 60, $ttl ) ),
			),
			array( 'uuid' => $conversation_uuid ),
			array( '%s', '%s' ),
			array( '%s' )
		);
	}

	/**
	 * Increments the turn counter and accumulates usage totals.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param int    $tokens            Tokens consumed by the turn.
	 * @param int    $cost_micros       Cost of the turn in micro-currency.
	 * @return void
	 */
	public function record_turn( string $conversation_uuid, int $tokens = 0, int $cost_micros = 0 ): void {
		if ( ! Uuid::is_valid( $conversation_uuid ) ) {
			return;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately below.
		$db->query(
			$db->prepare(
				'UPDATE %i SET turn_count = turn_count + 1, token_total = token_total + %d, cost_micros = cost_micros + %d WHERE uuid = %s',
				$this->table(),
				max( 0, $tokens ),
				max( 0, $cost_micros ),
				$conversation_uuid
			)
		);
	}

	/**
	 * Marks a conversation as expired.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @return void
	 */
	public function mark_expired( string $conversation_uuid ): void {
		if ( ! Uuid::is_valid( $conversation_uuid ) ) {
			return;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$db->update(
			$this->table(),
			array( 'status' => Conversation::STATUS_EXPIRED ),
			array( 'uuid' => $conversation_uuid ),
			array( '%s' ),
			array( '%s' )
		);

		/**
		 * Fires when a conversation expires.
		 *
		 * @since 0.2.0
		 *
		 * @param string $conversation_uuid Conversation UUID.
		 */
		do_action( 'woassistcart_ai_conversation_expired', $conversation_uuid );
	}

	/**
	 * Erases a conversation's content while keeping its aggregate row.
	 *
	 * Anonymisation rather than deletion keeps analytics honest without keeping
	 * anything that identifies a person.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param string $reason            Machine-readable reason.
	 * @return bool
	 */
	public function erase( string $conversation_uuid, string $reason ): bool {
		$conversation = $this->find( $conversation_uuid );

		if ( null === $conversation ) {
			return false;
		}

		$db = $this->db();

		foreach ( array( $this->tables->messages(), $this->tables->tool_calls(), $this->tables->feedback(), $this->tables->analytics() ) as $table ) {
			if ( ! $this->tables->exists( $table ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$db->delete( $table, array( 'conversation_id' => $conversation->id ), array( '%d' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$updated = $db->update(
			$this->table(),
			array(
				'status'      => Conversation::STATUS_ERASED,
				'user_id'     => 0,
				'guest_hash'  => null,
				'session_key' => null,
				'meta_json'   => '',
			),
			array( 'uuid' => $conversation_uuid ),
			array( '%s', '%d', '%s', '%s', '%s' ),
			array( '%s' )
		);

		/**
		 * Fires when a conversation is erased.
		 *
		 * @since 0.2.0
		 *
		 * @param string $conversation_uuid Conversation UUID.
		 * @param string $reason            Machine-readable reason.
		 */
		do_action( 'woassistcart_ai_conversation_erased', $conversation_uuid, $reason );

		return false !== $updated;
	}

	/**
	 * Lists conversations owned by a logged-in user (paginated).
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id WordPress user ID.
	 * @param int $page    1-based page.
	 * @param int $per_page Rows per page.
	 * @return array<int,array<string,mixed>>
	 */
	public function list_for_user( int $user_id, int $page = 1, int $per_page = 5 ): array {
		$user_id  = max( 0, $user_id );
		$page     = max( 1, $page );
		$per_page = max( 1, min( 50, $per_page ) );

		if ( 0 === $user_id ) {
			return array();
		}

		$db     = $this->db();
		$offset = ( $page - 1 ) * $per_page;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT id, uuid, started_at, last_activity_at, status FROM %i WHERE user_id = %d AND status <> %s ORDER BY id DESC LIMIT %d OFFSET %d',
				$this->table(),
				$user_id,
				Conversation::STATUS_ERASED,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Erases up to `$limit` conversations for a user (messages and tool calls included).
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id WordPress user ID.
	 * @param int $limit   Max conversations per call.
	 * @return int Number of conversations erased.
	 */
	public function delete_for_user( int $user_id, int $limit = 5 ): int {
		$removed = 0;

		foreach ( $this->list_for_user( $user_id, 1, $limit ) as $row ) {
			$uuid = isset( $row['uuid'] ) ? (string) $row['uuid'] : '';

			if ( '' === $uuid ) {
				continue;
			}

			if ( $this->erase( $uuid, 'privacy_erase' ) ) {
				++$removed;
			}
		}

		return $removed;
	}

	/**
	 * Deletes conversations whose retention period has elapsed.
	 *
	 * @since 0.2.0
	 *
	 * @param int $older_than_ts Unix timestamp; rows last active before this are removed.
	 * @param int $limit         Maximum rows per batch.
	 * @return int
	 */
	public function purge_expired( int $older_than_ts, int $limit = 500 ): int {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$ids = $db->get_col(
			$db->prepare(
				'SELECT id FROM %i WHERE last_activity_at < %s ORDER BY id ASC LIMIT %d',
				$this->table(),
				gmdate( 'Y-m-d H:i:s', $older_than_ts ),
				$limit
			)
		);

		$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );

		if ( array() === $ids ) {
			return 0;
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		foreach ( array( $this->tables->messages(), $this->tables->tool_calls(), $this->tables->feedback(), $this->tables->intents(), $this->tables->analytics() ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are generated from a count of integers.
			$db->query(
				$db->prepare(
					"DELETE FROM %i WHERE conversation_id IN ( {$placeholders} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only %d placeholders are interpolated.
					array_merge( array( $table ), $ids )
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Placeholders are generated from a count of integers.
		$deleted = $db->query(
			$db->prepare(
				"DELETE FROM %i WHERE id IN ( {$placeholders} )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only %d placeholders are interpolated.
				array_merge( array( $this->table() ), $ids )
			)
		);

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Attaches a user ID to a conversation started as a guest.
	 *
	 * The guest hash is kept so the transcript survives login, which is safe
	 * because no order data was ever exposed to the pre-login actor.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param int    $user_id           Newly logged-in user ID.
	 * @return bool
	 */
	public function promote_guest( string $conversation_uuid, int $user_id ): bool {
		if ( ! Uuid::is_valid( $conversation_uuid ) || 0 >= $user_id ) {
			return false;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$updated = $db->update(
			$this->table(),
			array( 'user_id' => $user_id ),
			array(
				'uuid'    => $conversation_uuid,
				'user_id' => 0,
			),
			array( '%d' ),
			array( '%s', '%d' )
		);

		if ( false !== $updated && 0 < $updated ) {
			/**
			 * Fires when a guest conversation is attached to a user account.
			 *
			 * @since 0.2.0
			 *
			 * @param string $conversation_uuid Conversation UUID.
			 * @param int    $user_id           User ID.
			 */
			do_action( 'woassistcart_ai_guest_promoted', $conversation_uuid, $user_id );

			return true;
		}

		return false;
	}

	/**
	 * Lists conversations for the admin inbox.
	 *
	 * @since 1.0.8
	 *
	 * @param int  $page         1-based page.
	 * @param int  $per_page     Rows per page.
	 * @param bool $needs_review Only conversations flagged for review.
	 * @return array<int,array<string,mixed>>
	 */
	public function list_admin( int $page = 1, int $per_page = 20, bool $needs_review = false, bool $live = false ): array {
		$page     = max( 1, $page );
		$per_page = max( 1, min( 50, $per_page ) );
		$offset   = ( $page - 1 ) * $per_page;
		$db       = $this->db();

		if ( $live ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT id, uuid, user_id, status, channel, turn_count, started_at, last_activity_at, meta_json FROM %i WHERE status <> %s AND channel <> %s AND turn_count > 0 AND ( meta_json LIKE %s OR meta_json LIKE %s ) ORDER BY last_activity_at DESC LIMIT %d OFFSET %d',
					$this->table(),
					Conversation::STATUS_ERASED,
					'admin_test',
					'%"live_chat":"waiting"%',
					'%"live_chat":"active"%',
					$per_page,
					$offset
				),
				ARRAY_A
			);

			return is_array( $rows ) ? $rows : array();
		}

		if ( $needs_review ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT id, uuid, user_id, status, channel, turn_count, started_at, last_activity_at, meta_json FROM %i WHERE status <> %s AND channel <> %s AND turn_count > 0 AND ( meta_json LIKE %s OR ( meta_json LIKE %s AND meta_json NOT LIKE %s ) ) ORDER BY last_activity_at DESC LIMIT %d OFFSET %d',
					$this->table(),
					Conversation::STATUS_ERASED,
					'admin_test',
					'%"needs_review":true%',
					'%"handoff_at":%',
					'%"needs_review":false%',
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT id, uuid, user_id, status, channel, turn_count, started_at, last_activity_at, meta_json FROM %i WHERE status <> %s AND channel <> %s AND turn_count > 0 ORDER BY last_activity_at DESC LIMIT %d OFFSET %d',
					$this->table(),
					Conversation::STATUS_ERASED,
					'admin_test',
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Lists conversations for a CSV export, newest first.
	 *
	 * @since 1.0.11
	 *
	 * @param bool $needs_review Only conversations flagged for review.
	 * @param int  $limit        Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function list_admin_export( bool $needs_review = false, int $limit = 5000 ): array {
		$limit = max( 1, min( 5000, $limit ) );
		$db    = $this->db();

		if ( $needs_review ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT id, uuid, user_id, status, channel, turn_count, started_at, last_activity_at, meta_json FROM %i WHERE status <> %s AND channel <> %s AND turn_count > 0 AND ( meta_json LIKE %s OR ( meta_json LIKE %s AND meta_json NOT LIKE %s ) ) ORDER BY last_activity_at DESC LIMIT %d',
					$this->table(),
					Conversation::STATUS_ERASED,
					'admin_test',
					'%"needs_review":true%',
					'%"handoff_at":%',
					'%"needs_review":false%',
					$limit
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT id, uuid, user_id, status, channel, turn_count, started_at, last_activity_at, meta_json FROM %i WHERE status <> %s AND channel <> %s AND turn_count > 0 ORDER BY last_activity_at DESC LIMIT %d',
					$this->table(),
					Conversation::STATUS_ERASED,
					'admin_test',
					$limit
				),
				ARRAY_A
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts admin inbox rows.
	 *
	 * @since 1.0.8
	 *
	 * @param bool $needs_review Only conversations flagged for review.
	 * @return int
	 */
	public function count_admin( bool $needs_review = false, bool $live = false ): int {
		if ( $live ) {
			$db = $this->db();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			return (int) $db->get_var(
				$db->prepare(
					'SELECT COUNT(*) FROM %i WHERE status <> %s AND channel <> %s AND turn_count > 0 AND ( meta_json LIKE %s OR meta_json LIKE %s )',
					$this->table(),
					Conversation::STATUS_ERASED,
					'admin_test',
					'%"live_chat":"waiting"%',
					'%"live_chat":"active"%'
				)
			);
		}

		$db = $this->db();

		if ( $needs_review ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			return (int) $db->get_var(
				$db->prepare(
					'SELECT COUNT(*) FROM %i WHERE status <> %s AND channel <> %s AND turn_count > 0 AND ( meta_json LIKE %s OR ( meta_json LIKE %s AND meta_json NOT LIKE %s ) )',
					$this->table(),
					Conversation::STATUS_ERASED,
					'admin_test',
					'%"needs_review":true%',
					'%"handoff_at":%',
					'%"needs_review":false%'
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		return (int) $db->get_var(
			$db->prepare(
				'SELECT COUNT(*) FROM %i WHERE status <> %s AND channel <> %s AND turn_count > 0',
				$this->table(),
				Conversation::STATUS_ERASED,
				'admin_test'
			)
		);
	}

	/**
	 * Counts conversations, optionally filtered by status.
	 *
	 * @since 0.2.0
	 *
	 * @param string $status Status to filter by, or an empty string for all.
	 * @return int
	 */
	public function count( string $status = '' ): int {
		$db = $this->db();

		if ( '' === $status ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			return (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i', $this->table() ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		return (int) $db->get_var(
			$db->prepare(
				'SELECT COUNT(*) FROM %i WHERE status = %s',
				$this->table(),
				$status
			)
		);
	}
}
