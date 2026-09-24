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
