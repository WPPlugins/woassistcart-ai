<?php
/**
 * Tool-call persistence.
 *
 * @package WoassistcartAi
 */

declare( strict_types=1 );

namespace WoassistcartAi\Data\Repository;

use WoassistcartAi\Logging\Trace;

defined( 'ABSPATH' ) || exit;

/**
 * Records every tool invocation with its arguments, result, status and timing.
 *
 * This is the forensic record behind the admin conversation viewer and the
 * tool-error reports: when a shopper says "it added the wrong thing", the row
 * here is what settles it.
 *
 * @since 0.2.0
 */
final class Tool_Call_Repository extends Abstract_Repository {

	/**
	 * Returns this repository's table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->tool_calls();
	}

	/**
	 * Records one tool invocation.
	 *
	 * Arguments and results are stored as supplied by the tool layer, which has
	 * already validated and sanitized them; this repository does not redact,
	 * because the caller is expected to hand over a projection that is already
	 * safe to persist.
	 *
	 * @since 0.2.0
	 *
	 * @param array<string,mixed> $call Tool-call values.
	 * @return int New row ID.
	 * @throws \WoassistcartAi\Exceptions\Data_Exception When the row cannot be written.
	 */
	public function record( array $call ): int {
		$idempotency_key = isset( $call['idempotency_key'] ) ? (string) $call['idempotency_key'] : '';

		return $this->insert_row(
			array(
				'conversation_id' => isset( $call['conversation_id'] ) ? max( 0, (int) $call['conversation_id'] ) : 0,
				'message_id'      => isset( $call['message_id'] ) ? max( 0, (int) $call['message_id'] ) : 0,
				'tool_name'       => isset( $call['tool_name'] ) ? substr( sanitize_key( (string) $call['tool_name'] ), 0, 64 ) : '',
				'kind'            => isset( $call['kind'] ) ? substr( sanitize_key( (string) $call['kind'] ), 0, 10 ) : 'read',
				'args_json'       => $this->to_json( isset( $call['args'] ) && is_array( $call['args'] ) ? $call['args'] : array() ),
				'result_json'     => $this->to_json( isset( $call['result'] ) && is_array( $call['result'] ) ? $call['result'] : array() ),
				'status'          => isset( $call['status'] ) ? substr( sanitize_key( (string) $call['status'] ), 0, 30 ) : '',
				'duration_ms'     => isset( $call['duration_ms'] ) ? max( 0, (int) $call['duration_ms'] ) : 0,
				'idempotency_key' => '' === $idempotency_key ? null : substr( $idempotency_key, 0, 64 ),
				'trace_id'        => isset( $call['trace_id'] ) ? (string) $call['trace_id'] : Trace::id(),
				'created_at'      => $this->now(),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Returns the tool calls belonging to a conversation, oldest first.
	 *
	 * @since 0.2.0
	 *
	 * @param int $conversation_id Conversation row ID.
	 * @param int $limit           Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_for_conversation( int $conversation_id, int $limit = 200 ): array {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT * FROM %i WHERE conversation_id = %d ORDER BY id ASC LIMIT %d',
				$this->table(),
				max( 0, $conversation_id ),
				$this->clamp_batch( $limit )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Returns recent invocations of one tool, newest first.
	 *
	 * @since 0.13.0
	 *
	 * @param string $name  Tool name.
	 * @param int    $limit Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function recent_by_name( string $name, int $limit = 200 ): array {
		$name = sanitize_key( $name );

		if ( '' === $name ) {
			return array();
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT * FROM %i WHERE tool_name = %s ORDER BY id DESC LIMIT %d',
				$this->table(),
				$name,
				$this->clamp_batch( $limit )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts recorded invocations for the given tool names.
	 *
	 * @since 0.6.1
	 *
	 * @param string[] $names Tool names to count.
	 * @return array<string,int> Name => count. Missing names are omitted.
	 */
	public function count_by_names( array $names ): array {
		$names = array_values(
			array_unique(
				array_filter(
					array_map( static fn( $name ): string => sanitize_key( (string) $name ), $names )
				)
			)
		);

		if ( array() === $names ) {
			return array();
		}

		$db           = $this->db();
		$placeholders = implode( ',', array_fill( 0, count( $names ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT tool_name, COUNT(*) AS total FROM %i WHERE tool_name IN (' . $placeholders . ') GROUP BY tool_name', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Placeholders built from a counted list.
				array_merge( array( $this->table() ), $names )
			),
			ARRAY_A
		);

		$out = array();

		if ( ! is_array( $rows ) ) {
			return $out;
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$name = isset( $row['tool_name'] ) ? sanitize_key( (string) $row['tool_name'] ) : '';

			if ( '' === $name ) {
				continue;
			}

			$out[ $name ] = (int) ( $row['total'] ?? 0 );
		}

		return $out;
	}

	/**
	 * Deletes every tool call belonging to a conversation.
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
