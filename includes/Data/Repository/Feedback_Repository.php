<?php
/**
 * Answer feedback repository.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Stores thumbs-up and thumbs-down ratings for assistant answers.
 *
 * @since 1.0.12
 */
final class Feedback_Repository extends Abstract_Repository {

	public const RATING_UP   = 1;
	public const RATING_DOWN = -1;

	/**
	 * Returns this repository's table name.
	 *
	 * @since 1.0.12
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->feedback();
	}

	/**
	 * Saves or updates a rating for one assistant message.
	 *
	 * @since 1.0.12
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @param int $message_id      Assistant message ID.
	 * @param int $rating          1 or -1.
	 * @return array{id:int,conversation_id:int,message_id:int,rating:int}
	 */
	public function save( int $conversation_id, int $message_id, int $rating ): array {
		$existing = $this->for_message( $message_id );
		$rating   = $rating < 0 ? self::RATING_DOWN : self::RATING_UP;

		if ( null !== $existing ) {
			$db = $this->db();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$db->update(
				$this->table(),
				array(
					'rating'     => $rating,
					'created_at' => $this->now(),
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%d', '%s' ),
				array( '%d' )
			);

			$existing['rating'] = $rating;

			return $existing;
		}

		$id = $this->insert_row(
			array(
				'conversation_id' => $conversation_id,
				'message_id'      => $message_id,
				'rating'          => $rating,
				'reason'          => $rating < 0 ? 'thumbs_down' : 'thumbs_up',
				'note'            => '',
				'created_at'      => $this->now(),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s' )
		);

		return array(
			'id'              => $id,
			'conversation_id' => $conversation_id,
			'message_id'      => $message_id,
			'rating'          => $rating,
		);
	}

	/**
	 * Rating row for one message.
	 *
	 * @since 1.0.12
	 *
	 * @param int $message_id Message ID.
	 * @return array{id:int,conversation_id:int,message_id:int,rating:int}|null
	 */
	public function for_message( int $message_id ): ?array {
		if ( $message_id < 1 ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$row = $db->get_row(
			$db->prepare(
				'SELECT id, conversation_id, message_id, rating FROM %i WHERE message_id = %d ORDER BY id DESC LIMIT 1',
				$this->table(),
				$message_id
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		return array(
			'id'              => (int) $row['id'],
			'conversation_id' => (int) $row['conversation_id'],
			'message_id'      => (int) $row['message_id'],
			'rating'          => (int) $row['rating'],
		);
	}

	/**
	 * Ratings keyed by message ID.
	 *
	 * @since 1.0.12
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @return array<int,int>
	 */
	public function map_for_conversation( int $conversation_id ): array {
		if ( $conversation_id < 1 ) {
			return array();
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT message_id, rating FROM %i WHERE conversation_id = %d ORDER BY id ASC',
				$this->table(),
				$conversation_id
			),
			ARRAY_A
		);

		$out = array();

		foreach ( (array) $rows as $row ) {
			$out[ (int) ( $row['message_id'] ?? 0 ) ] = (int) ( $row['rating'] ?? 0 );
		}

		unset( $out[0] );

		return $out;
	}
}
