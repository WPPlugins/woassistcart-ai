<?php
/**
 * Message repository.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

use WoassistcartAi\Contracts\Message_Store_Interface;
use WoassistcartAi\Logging\Trace;

defined( 'ABSPATH' ) || exit;

/**
 * Appends and reads the sequenced messages of a conversation.
 *
 * The stored `system` message is a hash and fragment list rather than the full
 * prompt text: storing the composed prompt on every turn would triple the
 * table's size for no benefit, since it is reconstructible from the fragment
 * versions.
 *
 * @since 0.2.0
 */
final class Message_Repository extends Abstract_Repository implements Message_Store_Interface {

	public const ROLE_SYSTEM    = 'system';
	public const ROLE_USER      = 'user';
	public const ROLE_ASSISTANT = 'assistant';
	public const ROLE_AGENT     = 'agent';
	public const ROLE_TOOL      = 'tool';

	/**
	 * Returns this repository's table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->messages();
	}

	/**
	 * Appends a message.
	 *
	 * @since 0.2.0
	 *
	 * @param int                 $conversation_id Conversation row ID.
	 * @param string              $role            One of the ROLE_* constants.
	 * @param string              $content         Message body.
	 * @param array<string,mixed> $attributes      Optional refs, token counts and finish reason.
	 * @return int New message ID.
	 * @throws \WoassistcartAi\Exceptions\Data_Exception When the row cannot be written.
	 */
	public function append( int $conversation_id, string $role, string $content, array $attributes = array() ): int {
		$refs = isset( $attributes['refs'] ) && is_array( $attributes['refs'] ) ? $attributes['refs'] : array();

		return $this->insert_row(
			array(
				'conversation_id'   => $conversation_id,
				'seq'               => $this->next_seq( $conversation_id ),
				'role'              => $role,
				'content'           => $content,
				'content_hash'      => hash( 'sha256', $content ),
				'refs_json'         => $this->to_json( $refs ),
				'prompt_tokens'     => isset( $attributes['prompt_tokens'] ) ? max( 0, (int) $attributes['prompt_tokens'] ) : 0,
				'completion_tokens' => isset( $attributes['completion_tokens'] ) ? max( 0, (int) $attributes['completion_tokens'] ) : 0,
				'finish_reason'     => isset( $attributes['finish_reason'] ) ? (string) $attributes['finish_reason'] : '',
				'trace_id'          => isset( $attributes['trace_id'] ) ? (string) $attributes['trace_id'] : Trace::id(),
				'created_at'        => $this->now(),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Returns the most recent messages of a conversation, oldest first.
	 *
	 * @since 0.2.0
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @param int $limit           Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_recent( int $conversation_id, int $limit = 50 ): array {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT id, seq, role, content, refs_json, finish_reason, created_at FROM %i WHERE conversation_id = %d ORDER BY seq DESC LIMIT %d',
				$this->table(),
				$conversation_id,
				$this->clamp_batch( $limit )
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_reverse( $rows );
	}

	/**
	 * Messages after a sequence number, oldest first.
	 *
	 * @since 1.0.17
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @param int $after           Last seen sequence.
	 * @param int $limit           Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_after( int $conversation_id, int $after = 0, int $limit = 50 ): array {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT id, seq, role, content, created_at FROM %i WHERE conversation_id = %d AND seq > %d ORDER BY seq ASC LIMIT %d',
				$this->table(),
				$conversation_id,
				max( 0, $after ),
				$this->clamp_batch( $limit )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Shopper and assistant messages for CSV export, oldest first.
	 *
	 * @since 1.0.11
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @param int $limit           Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_transcript( int $conversation_id, int $limit = 500 ): array {
		$db    = $this->db();
		$limit = max( 1, min( 500, $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT seq, role, content, created_at FROM %i WHERE conversation_id = %d AND role IN (%s, %s, %s) ORDER BY seq ASC LIMIT %d',
				$this->table(),
				$conversation_id,
				self::ROLE_USER,
				self::ROLE_ASSISTANT,
				self::ROLE_AGENT,
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Latest message ID for one role.
	 *
	 * @since 1.0.12
	 *
	 * @param int    $conversation_id Conversation row ID.
	 * @param string $role            Message role.
	 * @return int
	 */
	public function last_id( int $conversation_id, string $role ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$id = $db->get_var(
			$db->prepare(
				'SELECT id FROM %i WHERE conversation_id = %d AND role = %s ORDER BY seq DESC LIMIT 1',
				$this->table(),
				$conversation_id,
				$role
			)
		);

		return (int) $id;
	}

	/**
	 * One message that belongs to a conversation.
	 *
	 * @since 1.0.12
	 *
	 * @param int $message_id      Message ID.
	 * @param int $conversation_id Conversation row ID.
	 * @return array<string,mixed>|null
	 */
	public function find_in_conversation( int $message_id, int $conversation_id ): ?array {
		if ( $message_id < 1 || $conversation_id < 1 ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$row = $db->get_row(
			$db->prepare(
				'SELECT id, seq, role, content, created_at FROM %i WHERE id = %d AND conversation_id = %d LIMIT 1',
				$this->table(),
				$message_id,
				$conversation_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Latest message body for one role.
	 *
	 * @since 1.0.8
	 *
	 * @param int    $conversation_id Conversation row ID.
	 * @param string $role            Message role.
	 * @return string
	 */
	public function last_content( int $conversation_id, string $role ): string {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$content = $db->get_var(
			$db->prepare(
				'SELECT content FROM %i WHERE conversation_id = %d AND role = %s ORDER BY seq DESC LIMIT 1',
				$this->table(),
				$conversation_id,
				$role
			)
		);

		return is_string( $content ) ? $content : '';
	}

	/**
	 * Counts the messages of a conversation.
	 *
	 * @since 0.2.0
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @return int
	 */
	public function count_for_conversation( int $conversation_id ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		return (int) $db->get_var(
			$db->prepare(
				'SELECT COUNT(*) FROM %i WHERE conversation_id = %d',
				$this->table(),
				$conversation_id
			)
		);
	}

	/**
	 * Deletes every message of a conversation.
	 *
	 * @since 0.2.0
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @return int Rows removed.
	 */
	public function delete_for_conversation( int $conversation_id ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$deleted = $db->delete( $this->table(), array( 'conversation_id' => $conversation_id ), array( '%d' ) );

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Returns the next sequence number for a conversation.
	 *
	 * @since 0.2.0
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @return int
	 */
	private function next_seq( int $conversation_id ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$max = $db->get_var(
			$db->prepare(
				'SELECT MAX(seq) FROM %i WHERE conversation_id = %d',
				$this->table(),
				$conversation_id
			)
		);

		return null === $max ? 1 : ( (int) $max ) + 1;
	}
}
