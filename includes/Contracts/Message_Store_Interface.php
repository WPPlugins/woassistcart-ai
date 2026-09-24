<?php
/**
 * Message store contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Append-only conversation messages.
 *
 * @since 0.6.0
 */
interface Message_Store_Interface {

	/**
	 * Appends a message.
	 *
	 * @since 0.6.0
	 *
	 * @param int                 $conversation_id Conversation row ID.
	 * @param string              $role            Role.
	 * @param string              $content         Body.
	 * @param array<string,mixed> $attributes      Optional metadata.
	 * @return int New message ID.
	 */
	public function append( int $conversation_id, string $role, string $content, array $attributes = array() ): int;

	/**
	 * Returns the most recent messages, oldest first.
	 *
	 * @since 0.6.0
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @param int $limit           Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_recent( int $conversation_id, int $limit = 50 ): array;
}
