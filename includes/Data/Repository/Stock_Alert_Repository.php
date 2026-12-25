<?php
/**
 * Back-in-stock alert persistence.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Stores shopper emails waiting for a product to return to stock.
 *
 * @since 1.0.12
 */
final class Stock_Alert_Repository extends Abstract_Repository {

	/**
	 * Returns this repository's table name.
	 *
	 * @since 1.0.12
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->stock_alerts();
	}

	/**
	 * Finds a pending subscription.
	 *
	 * @since 1.0.12
	 *
	 * @param string $email        Email.
	 * @param int    $product_id   Product ID.
	 * @param int    $variation_id Variation ID.
	 * @return array<string,mixed>|null
	 */
	public function find_pending( string $email, int $product_id, int $variation_id ): ?array {
		if ( '' === $email || $product_id < 1 ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM %i WHERE email = %s AND product_id = %d AND variation_id = %d AND status = %s LIMIT 1',
				$this->table(),
				$email,
				$product_id,
				$variation_id,
				'pending'
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Finds a row by unsubscribe token.
	 *
	 * @since 1.0.12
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
	 * Inserts a pending subscription.
	 *
	 * @since 1.0.12
	 *
	 * @param array<string,mixed> $row Row values.
	 * @return int Row ID.
	 */
	public function insert_alert( array $row ): int {
		return $this->insert_row(
			array(
				'token'        => isset( $row['token'] ) ? substr( (string) $row['token'], 0, 64 ) : '',
				'product_id'   => isset( $row['product_id'] ) ? max( 0, (int) $row['product_id'] ) : 0,
				'variation_id' => isset( $row['variation_id'] ) ? max( 0, (int) $row['variation_id'] ) : 0,
				'user_id'      => isset( $row['user_id'] ) ? max( 0, (int) $row['user_id'] ) : 0,
				'email'        => isset( $row['email'] ) ? substr( sanitize_email( (string) $row['email'] ), 0, 190 ) : '',
				'status'       => 'pending',
				'created_at'   => isset( $row['created_at'] ) ? (string) $row['created_at'] : $this->now(),
				'notified_at'  => '0000-00-00 00:00:00',
			),
			array( '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Updates selected columns on one row.
	 *
	 * @since 1.0.12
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
	 * Pending alerts for a product.
	 *
	 * @since 1.0.12
	 *
	 * @param int $product_id Product ID.
	 * @param int $limit      Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function pending_for_product( int $product_id, int $limit = 100 ): array {
		if ( $product_id < 1 ) {
			return array();
		}

		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT * FROM %i WHERE product_id = %d AND status = %s ORDER BY id ASC LIMIT %d',
				$this->table(),
				$product_id,
				'pending',
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Distinct product IDs that still have pending alerts.
	 *
	 * @since 1.0.12
	 *
	 * @param int $limit Maximum IDs.
	 * @return int[]
	 */
	public function pending_product_ids( int $limit = 50 ): array {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$ids = $db->get_col(
			$db->prepare(
				'SELECT DISTINCT product_id FROM %i WHERE status = %s ORDER BY product_id ASC LIMIT %d',
				$this->table(),
				'pending',
				$limit
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Recent alerts for admin.
	 *
	 * @since 1.0.12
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
				'SELECT * FROM %i ORDER BY created_at DESC LIMIT %d',
				$this->table(),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Pending demand grouped by product.
	 *
	 * @since 1.0.12
	 *
	 * @param int $limit Maximum products.
	 * @return array<int,array{product_id:int,waiting:int}>
	 */
	public function demand( int $limit = 20 ): array {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT product_id, COUNT(*) AS waiting FROM %i WHERE status = %s GROUP BY product_id ORDER BY waiting DESC LIMIT %d',
				$this->table(),
				'pending',
				$limit
			),
			ARRAY_A
		);

		$out = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'product_id' => (int) ( $row['product_id'] ?? 0 ),
				'waiting'    => (int) ( $row['waiting'] ?? 0 ),
			);
		}

		return $out;
	}

	/**
	 * Deletes a bounded batch of old rows.
	 *
	 * @since 1.0.12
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
