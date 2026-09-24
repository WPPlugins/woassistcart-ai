<?php
/**
 * Usage repository.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

use WoassistcartAi\Logging\Trace;

defined( 'ABSPATH' ) || exit;

/**
 * Records token and cost accounting, one row per provider call.
 *
 * Cost is stored as integer micro-currency, never a float: a commercial plugin
 * that reports spend has to add up the same way twice.
 *
 * @since 0.2.0
 */
final class Usage_Repository extends Abstract_Repository {

	/**
	 * Returns this repository's table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->usage();
	}

	/**
	 * Records one provider call.
	 *
	 * @since 0.2.0
	 *
	 * @param array<string,mixed> $usage Usage values.
	 * @return int New row ID.
	 * @throws \WoassistcartAi\Exceptions\Data_Exception When the row cannot be written.
	 */
	public function record( array $usage ): int {
		$prompt_tokens     = isset( $usage['prompt_tokens'] ) ? max( 0, (int) $usage['prompt_tokens'] ) : 0;
		$completion_tokens = isset( $usage['completion_tokens'] ) ? max( 0, (int) $usage['completion_tokens'] ) : 0;
		$total_tokens      = isset( $usage['total_tokens'] )
			? max( 0, (int) $usage['total_tokens'] )
			: $prompt_tokens + $completion_tokens;

		return $this->insert_row(
			array(
				'conversation_id'   => isset( $usage['conversation_id'] ) ? max( 0, (int) $usage['conversation_id'] ) : 0,
				'trace_id'          => isset( $usage['trace_id'] ) ? (string) $usage['trace_id'] : Trace::id(),
				'provider_id'       => isset( $usage['provider_id'] ) ? (string) $usage['provider_id'] : '',
				'model'             => isset( $usage['model'] ) ? (string) $usage['model'] : '',
				'prompt_tokens'     => $prompt_tokens,
				'completion_tokens' => $completion_tokens,
				'total_tokens'      => $total_tokens,
				'cost_micros'       => isset( $usage['cost_micros'] ) ? max( 0, (int) $usage['cost_micros'] ) : 0,
				'latency_ms'        => isset( $usage['latency_ms'] ) ? max( 0, (int) $usage['latency_ms'] ) : 0,
				'was_fallback'      => ! empty( $usage['was_fallback'] ) ? 1 : 0,
				'created_at'        => $this->now(),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s' )
		);
	}

	/**
	 * Returns the total tokens consumed since a timestamp.
	 *
	 * Backs the daily spend circuit breaker, which is on by default because a
	 * plugin whose failure mode is an unbounded API bill is a support
	 * catastrophe.
	 *
	 * @since 0.2.0
	 *
	 * @param int $since_ts Unix timestamp to count from.
	 * @return int
	 */
	public function tokens_since( int $since_ts ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		return (int) $db->get_var(
			$db->prepare(
				'SELECT COALESCE( SUM( total_tokens ), 0 ) FROM %i WHERE created_at >= %s',
				$this->table(),
				gmdate( 'Y-m-d H:i:s', $since_ts )
			)
		);
	}

	/**
	 * Returns aggregate totals since a timestamp.
	 *
	 * @since 0.2.0
	 *
	 * @param int $since_ts Unix timestamp to aggregate from.
	 * @return array<string,int>
	 */
	public function totals_since( int $since_ts ): array {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$row = $db->get_row(
			$db->prepare(
				'SELECT COUNT(*) AS calls, COALESCE( SUM( total_tokens ), 0 ) AS tokens, COALESCE( SUM( cost_micros ), 0 ) AS cost_micros FROM %i WHERE created_at >= %s',
				$this->table(),
				gmdate( 'Y-m-d H:i:s', $since_ts )
			),
			ARRAY_A
		);

		return array(
			'calls'       => is_array( $row ) ? (int) ( $row['calls'] ?? 0 ) : 0,
			'tokens'      => is_array( $row ) ? (int) ( $row['tokens'] ?? 0 ) : 0,
			'cost_micros' => is_array( $row ) ? (int) ( $row['cost_micros'] ?? 0 ) : 0,
		);
	}

	/**
	 * Deletes rows older than a timestamp.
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
