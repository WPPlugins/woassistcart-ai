<?php
/**
 * Abandoned cart persistence.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Stores cart snapshots that may receive a recovery email.
 *
 * @since 1.0.11
 */
final class Cart_Recovery_Repository extends Abstract_Repository {

	/**
	 * Returns this repository's table name.
	 *
	 * @since 1.0.11
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->cart_recovery();
	}

	/**
	 * Finds a row by WooCommerce session key.
	 *
	 * @since 1.0.11
	 *
	 * @param string $session_key Session key.
	 * @return array<string,mixed>|null
	 */
	public function find_by_session( string $session_key ): ?array {
		if ( '' === $session_key ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM %i WHERE session_key = %s LIMIT 1',
				$this->table(),
				$session_key
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Finds a row by recovery token.
	 *
	 * @since 1.0.11
	 *
	 * @param string $token Token.
	 * @return array<string,mixed>|null
	 */
	public function find_by_token( string $token ): ?array {
		if ( '' === $token ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM %i WHERE token = %s LIMIT 1',
				$this->table(),
				$token
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Inserts or updates a cart snapshot.
	 *
	 * @since 1.0.11
	 *
	 * @param array<string,mixed> $row Row values.
	 * @return int Row ID.
	 */
	public function upsert( array $row ): int {
		$existing = $this->find_by_session( (string) ( $row['session_key'] ?? '' ) );
		$data     = array(
			'token'            => isset( $row['token'] ) ? substr( (string) $row['token'], 0, 64 ) : '',
			'session_key'      => isset( $row['session_key'] ) ? substr( (string) $row['session_key'], 0, 64 ) : '',
			'user_id'          => isset( $row['user_id'] ) ? max( 0, (int) $row['user_id'] ) : 0,
			'email'            => isset( $row['email'] ) ? substr( sanitize_email( (string) $row['email'] ), 0, 190 ) : '',
			'cart_json'        => isset( $row['cart_json'] ) ? (string) $row['cart_json'] : '',
			'cart_total'       => isset( $row['cart_total'] ) ? (string) $row['cart_total'] : '0',
			'currency'         => isset( $row['currency'] ) ? substr( sanitize_text_field( (string) $row['currency'] ), 0, 3 ) : '',
			'status'           => isset( $row['status'] ) ? substr( sanitize_key( (string) $row['status'] ), 0, 20 ) : 'active',
			'consent'          => ! empty( $row['consent'] ) ? 1 : 0,
			'emails_sent'      => isset( $row['emails_sent'] ) ? max( 0, (int) $row['emails_sent'] ) : 0,
			'last_activity_at' => isset( $row['last_activity_at'] ) ? (string) $row['last_activity_at'] : $this->now(),
			'emailed_at'       => isset( $row['emailed_at'] ) ? (string) $row['emailed_at'] : '0000-00-00 00:00:00',
			'recovered_at'     => isset( $row['recovered_at'] ) ? (string) $row['recovered_at'] : '0000-00-00 00:00:00',
			'created_at'       => isset( $row['created_at'] ) ? (string) $row['created_at'] : $this->now(),
		);

		if ( is_array( $existing ) ) {
			$db = $this->db();
			unset( $data['created_at'] );

			if ( '' === $data['token'] ) {
				$data['token'] = (string) ( $existing['token'] ?? '' );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$db->update(
				$this->table(),
				$data,
				array( 'id' => (int) $existing['id'] ),
				array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);

			return (int) $existing['id'];
		}

		return $this->insert_row(
			$data,
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Updates selected columns on one row.
	 *
	 * @since 1.0.11
	 *
	 * @param int                 $id   Row ID.
	 * @param array<string,mixed> $data Columns.
	 * @return void
	 */
	public function update_row( int $id, array $data ): void {
		if ( $id < 1 || array() === $data ) {
			return;
		}

		$db      = $this->db();
		$formats = array();

		foreach ( $data as $value ) {
			$formats[] = is_int( $value ) ? '%d' : '%s';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$db->update( $this->table(), $data, array( 'id' => $id ), $formats, array( '%d' ) );
	}

	/**
	 * Carts that may be due for a recovery email.
	 *
	 * @since 1.0.11
	 *
	 * @param string $idle_before UTC datetime.
	 * @param int    $limit       Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function due( string $idle_before, int $limit ): array {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT * FROM %i WHERE status IN (%s,%s) AND email <> %s AND last_activity_at <= %s ORDER BY last_activity_at ASC LIMIT %d',
				$this->table(),
				'active',
				'emailed',
				'',
				$idle_before,
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Recent rows for the admin list.
	 *
	 * @since 1.0.11
	 *
	 * @param int $limit Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function recent( int $limit = 30 ): array {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT * FROM %i ORDER BY last_activity_at DESC LIMIT %d',
				$this->table(),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Marks matching open carts recovered.
	 *
	 * @since 1.0.11
	 *
	 * @param string $email      Email.
	 * @param int    $user_id    User ID.
	 * @param string $session_key Session key.
	 * @return void
	 */
	public function mark_recovered( string $email, int $user_id, string $session_key ): void {
		$db  = $this->db();
		$now = $this->now();

		if ( '' !== $session_key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$db->query(
				$db->prepare(
					'UPDATE %i SET status = %s, recovered_at = %s WHERE session_key = %s AND status IN (%s,%s)',
					$this->table(),
					'recovered',
					$now,
					$session_key,
					'active',
					'emailed'
				)
			);
		}

		if ( $user_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$db->query(
				$db->prepare(
					'UPDATE %i SET status = %s, recovered_at = %s WHERE user_id = %d AND status IN (%s,%s)',
					$this->table(),
					'recovered',
					$now,
					$user_id,
					'active',
					'emailed'
				)
			);
		}

		if ( is_email( $email ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$db->query(
				$db->prepare(
					'UPDATE %i SET status = %s, recovered_at = %s WHERE email = %s AND status IN (%s,%s)',
					$this->table(),
					'recovered',
					$now,
					$email,
					'active',
					'emailed'
				)
			);
		}
	}

	/**
	 * Deletes a bounded batch of old rows.
	 *
	 * @since 1.0.11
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
				'DELETE FROM %i WHERE last_activity_at < %s LIMIT %d',
				$this->table(),
				gmdate( 'Y-m-d H:i:s', $older_than_ts ),
				$limit
			)
		);

		return is_int( $deleted ) ? $deleted : 0;
	}
}
