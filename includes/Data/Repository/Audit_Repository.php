<?php
/**
 * Audit repository.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

use WoassistcartAi\Logging\Trace;

defined( 'ABSPATH' ) || exit;

/**
 * Append-only security and mutation audit trail.
 *
 * No code path in this plugin updates or deletes an audit row except the
 * retention purge, and audit retention can be raised but never lowered below a
 * year, because this table is the compliance artifact a store owner will be
 * asked for.
 *
 * @since 0.2.0
 */
final class Audit_Repository extends Abstract_Repository {

	public const OUTCOME_ALLOWED = 'allowed';
	public const OUTCOME_DENIED  = 'denied';
	public const OUTCOME_FAILED  = 'failed';

	/**
	 * Returns this repository's table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->audit();
	}

	/**
	 * Records one audit entry.
	 *
	 * @since 0.2.0
	 *
	 * @param array<string,mixed> $entry Audit values.
	 * @return int New row ID.
	 * @throws \WoassistcartAi\Exceptions\Data_Exception When the row cannot be written.
	 */
	public function record( array $entry ): int {
		$payload = isset( $entry['payload'] ) && is_array( $entry['payload'] ) ? $entry['payload'] : array();

		return $this->insert_row(
			array(
				'trace_id'     => isset( $entry['trace_id'] ) ? (string) $entry['trace_id'] : Trace::id(),
				'actor_type'   => isset( $entry['actor_type'] ) ? (string) $entry['actor_type'] : 'system',
				'actor_id'     => isset( $entry['actor_id'] ) ? max( 0, (int) $entry['actor_id'] ) : 0,
				'ip_hash'      => isset( $entry['ip_hash'] ) ? (string) $entry['ip_hash'] : '',
				'event'        => isset( $entry['event'] ) ? substr( (string) $entry['event'], 0, 64 ) : '',
				'object_type'  => isset( $entry['object_type'] ) ? substr( (string) $entry['object_type'], 0, 30 ) : '',
				'object_id'    => isset( $entry['object_id'] ) ? max( 0, (int) $entry['object_id'] ) : 0,
				'payload_json' => $this->to_json( $payload ),
				'outcome'      => isset( $entry['outcome'] ) ? (string) $entry['outcome'] : self::OUTCOME_ALLOWED,
				'created_at'   => $this->now(),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Returns recent audit entries for the admin viewer.
	 *
	 * @since 0.2.0
	 *
	 * @param int    $limit Maximum rows.
	 * @param string $event Event name to filter by, or an empty string.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_recent( int $limit = 100, string $event = '' ): array {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		if ( '' === $event ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT * FROM %i ORDER BY id DESC LIMIT %d',
					$this->table(),
					$limit
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT * FROM %i WHERE event = %s ORDER BY id DESC LIMIT %d',
					$this->table(),
					$event,
					$limit
				),
				ARRAY_A
			);
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts entries for an event since a timestamp.
	 *
	 * @since 0.2.0
	 *
	 * @param string $event    Event name.
	 * @param int    $since_ts Unix timestamp.
	 * @return int
	 */
	public function count_since( string $event, int $since_ts ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		return (int) $db->get_var(
			$db->prepare(
				'SELECT COUNT(*) FROM %i WHERE event = %s AND created_at >= %s',
				$this->table(),
				$event,
				gmdate( 'Y-m-d H:i:s', $since_ts )
			)
		);
	}

	/**
	 * Deletes entries older than a timestamp.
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
}
