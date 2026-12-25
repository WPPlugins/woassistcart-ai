<?php
/**
 * Analytics event persistence.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Stores one row per assistant action used by the admin analytics report.
 *
 * Rows hold event names and conversation IDs only. Shopper emails, message
 * text and order addresses are never written here.
 *
 * @since 1.0.10
 */
final class Analytics_Event_Repository extends Abstract_Repository {

	/**
	 * Returns this repository's table name.
	 *
	 * @since 1.0.10
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->analytics();
	}

	/**
	 * Records one analytics event.
	 *
	 * @since 1.0.10
	 *
	 * @param array<string,mixed> $event Event values.
	 * @return int New row ID.
	 */
	public function record( array $event ): int {
		$created = isset( $event['created_at'] ) ? (string) $event['created_at'] : $this->now();

		return $this->insert_row(
			array(
				'conversation_id' => isset( $event['conversation_id'] ) ? max( 0, (int) $event['conversation_id'] ) : 0,
				'user_id'         => isset( $event['user_id'] ) ? max( 0, (int) $event['user_id'] ) : 0,
				'event'           => isset( $event['event'] ) ? substr( sanitize_key( (string) $event['event'] ), 0, 32 ) : '',
				'object_id'       => isset( $event['object_id'] ) ? max( 0, (int) $event['object_id'] ) : 0,
				'created_at'      => $created,
			),
			array( '%d', '%d', '%s', '%d', '%s' )
		);
	}

	/**
	 * Counts events by name since a UTC datetime.
	 *
	 * @since 1.0.10
	 *
	 * @param string $since UTC datetime.
	 * @return array<string,int>
	 */
	public function counts_since( string $since ): array {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT event, COUNT(*) AS total FROM %i WHERE created_at >= %s GROUP BY event',
				$this->table(),
				$since
			),
			ARRAY_A
		);

		$out = array();

		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$name = isset( $row['event'] ) ? sanitize_key( (string) $row['event'] ) : '';

			if ( '' === $name ) {
				continue;
			}

			$out[ $name ] = (int) ( $row['total'] ?? 0 );
		}

		return $out;
	}

	/**
	 * Daily totals for one event since a UTC datetime.
	 *
	 * @since 1.0.10
	 *
	 * @param string $event Event name.
	 * @param string $since UTC datetime.
	 * @return array<string,int> Date => count.
	 */
	public function daily_since( string $event, string $since ): array {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT DATE(created_at) AS stat_date, COUNT(*) AS total FROM %i WHERE event = %s AND created_at >= %s GROUP BY DATE(created_at) ORDER BY stat_date ASC',
				$this->table(),
				sanitize_key( $event ),
				$since
			),
			ARRAY_A
		);

		$out = array();

		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['stat_date'] ) ) {
				continue;
			}

			$out[ (string) $row['stat_date'] ] = (int) ( $row['total'] ?? 0 );
		}

		return $out;
	}

	/**
	 * Whether any analytics row exists.
	 *
	 * @since 1.0.10
	 *
	 * @return bool
	 */
	public function has_rows(): bool {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$found = $db->get_var( $db->prepare( 'SELECT id FROM %i LIMIT 1', $this->table() ) );

		return null !== $found;
	}

	/**
	 * Deletes events for one conversation.
	 *
	 * @since 1.0.10
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @return void
	 */
	public function delete_for_conversation( int $conversation_id ): void {
		if ( $conversation_id < 1 ) {
			return;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$db->delete( $this->table(), array( 'conversation_id' => $conversation_id ), array( '%d' ) );
	}

	/**
	 * Deletes a bounded batch of events older than a timestamp.
	 *
	 * @since 1.0.10
	 *
	 * @param int $older_than_ts Unix timestamp.
	 * @param int $limit         Maximum rows.
	 * @return int Rows removed.
	 */
	public function purge_older_than( int $older_than_ts, int $limit ): int {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$deleted = $db->query(
			$db->prepare(
				'DELETE FROM %i WHERE created_at < %s LIMIT %d',
				$this->table(),
				gmdate( 'Y-m-d H:i:s', $older_than_ts ),
				$limit
			)
		);

		return is_int( $deleted ) ? $deleted : 0;
	}
}
