<?php
/**
 * Idempotency-key persistence.
 *
 * @package WoassistcartAi
 */

declare( strict_types=1 );

namespace WoassistcartAi\Data\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the `woassistcart_ai_idempotency` table.
 *
 * Phase 2 implements only retention. The lookup-and-replay behaviour this
 * table exists for lands in Phase 5 alongside `Idempotency_Store`, because it
 * is only meaningful once there is a mutating tool to protect.
 *
 * @since 0.2.0
 */
final class Idempotency_Repository extends Abstract_Repository implements \WoassistcartAi\Contracts\Idempotency_Store_Interface {

	/**
	 * Returns this repository's table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->idempotency();
	}

	/**
	 * Deletes keys older than a timestamp.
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
	 * {@inheritDoc}
	 */
	public function get( string $key ): ?array {
		$key = substr( $key, 0, 64 );

		if ( '' === $key ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately below.
		$row = $db->get_row(
			$db->prepare(
				'SELECT result_json FROM %i WHERE idempotency_key = %s LIMIT 1',
				$this->table(),
				$key
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) || empty( $row['result_json'] ) ) {
			return null;
		}

		$decoded = json_decode( (string) $row['result_json'], true );

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function put( string $key, string $tool, array $result ): void {
		$key  = substr( $key, 0, 64 );
		$tool = substr( sanitize_key( $tool ), 0, 64 );
		$json = $this->to_json( $result );

		if ( '' === $key ) {
			return;
		}

		if ( null !== $this->get( $key ) ) {
			return;
		}

		try {
			$this->insert_row(
				array(
					'idempotency_key' => $key,
					'tool_name'       => $tool,
					'result_json'     => $json,
					'created_at'      => $this->now(),
				),
				array( '%s', '%s', '%s', '%s' )
			);
		} catch ( \WoassistcartAi\Exceptions\Data_Exception $exception ) {
			unset( $exception );
		}
	}
}
