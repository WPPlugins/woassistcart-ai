<?php
/**
 * Wishlist persistence.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Stores saved products and price-drop watches.
 *
 * @since 1.0.23
 */
final class Wishlist_Repository extends Abstract_Repository {

	/**
	 * Returns this repository's table name.
	 *
	 * @since 1.0.23
	 *
	 * @return string
	 */
	protected function table(): string {
		return $this->tables->wishlist();
	}

	/**
	 * Finds one saved row for this shopper and product.
	 *
	 * @since 1.0.23
	 *
	 * @param int    $user_id      User ID, or 0.
	 * @param string $session_key  Guest session key.
	 * @param int    $product_id   Product ID.
	 * @param int    $variation_id Variation ID.
	 * @return array<string,mixed>|null
	 */
	public function find_owned( int $user_id, string $session_key, int $product_id, int $variation_id ): ?array {
		if ( $product_id < 1 ) {
			return null;
		}

		$db = $this->db();

		if ( $user_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$row = $db->get_row(
				$db->prepare(
					'SELECT * FROM %i WHERE user_id = %d AND product_id = %d AND variation_id = %d AND status = %s LIMIT 1',
					$this->table(),
					$user_id,
					$product_id,
					$variation_id,
					'saved'
				),
				ARRAY_A
			);
		} elseif ( '' !== $session_key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$row = $db->get_row(
				$db->prepare(
					'SELECT * FROM %i WHERE session_key = %s AND user_id = 0 AND product_id = %d AND variation_id = %d AND status = %s LIMIT 1',
					$this->table(),
					$session_key,
					$product_id,
					$variation_id,
					'saved'
				),
				ARRAY_A
			);
		} else {
			return null;
		}

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Finds a saved row by ID if it belongs to this shopper.
	 *
	 * @since 1.0.23
	 *
	 * @param int    $id          Row ID.
	 * @param int    $user_id     User ID, or 0.
	 * @param string $session_key Guest session key.
	 * @return array<string,mixed>|null
	 */
	public function find_owned_id( int $id, int $user_id, string $session_key ): ?array {
		if ( $id < 1 ) {
			return null;
		}

		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$row = $db->get_row(
			$db->prepare(
				'SELECT * FROM %i WHERE id = %d AND status = %s LIMIT 1',
				$this->table(),
				$id,
				'saved'
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		if ( $user_id > 0 && (int) ( $row['user_id'] ?? 0 ) === $user_id ) {
			return $row;
		}

		if ( $user_id < 1 && '' !== $session_key && (string) ( $row['session_key'] ?? '' ) === $session_key && 0 === (int) ( $row['user_id'] ?? 0 ) ) {
			return $row;
		}

		return null;
	}

	/**
	 * Finds a row by unsubscribe token.
	 *
	 * @since 1.0.23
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
	 * Saved items for this shopper.
	 *
	 * @since 1.0.23
	 *
	 * @param int    $user_id     User ID, or 0.
	 * @param string $session_key Guest session key.
	 * @param int    $limit       Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function list_owned( int $user_id, string $session_key, int $limit = 30 ): array {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		if ( $user_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT * FROM %i WHERE user_id = %d AND status = %s ORDER BY id DESC LIMIT %d',
					$this->table(),
					$user_id,
					'saved',
					$limit
				),
				ARRAY_A
			);
		} elseif ( '' !== $session_key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$rows = $db->get_results(
				$db->prepare(
					'SELECT * FROM %i WHERE session_key = %s AND user_id = 0 AND status = %s ORDER BY id DESC LIMIT %d',
					$this->table(),
					$session_key,
					'saved',
					$limit
				),
				ARRAY_A
			);
		} else {
			return array();
		}

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Counts saved items for this shopper.
	 *
	 * @since 1.0.23
	 *
	 * @param int    $user_id     User ID, or 0.
	 * @param string $session_key Guest session key.
	 * @return int
	 */
	public function count_owned( int $user_id, string $session_key ): int {
		return count( $this->list_owned( $user_id, $session_key, 100 ) );
	}

	/**
	 * Inserts a saved item.
	 *
	 * @since 1.0.23
	 *
	 * @param array<string,mixed> $row Row values.
	 * @return int Row ID.
	 */
	public function insert_item( array $row ): int {
		return $this->insert_row(
			array(
				'token'        => isset( $row['token'] ) ? substr( (string) $row['token'], 0, 64 ) : '',
				'session_key'  => isset( $row['session_key'] ) ? substr( (string) $row['session_key'], 0, 64 ) : '',
				'user_id'      => isset( $row['user_id'] ) ? max( 0, (int) $row['user_id'] ) : 0,
				'product_id'   => isset( $row['product_id'] ) ? max( 0, (int) $row['product_id'] ) : 0,
				'variation_id' => isset( $row['variation_id'] ) ? max( 0, (int) $row['variation_id'] ) : 0,
				'email'        => isset( $row['email'] ) ? substr( sanitize_email( (string) $row['email'] ), 0, 190 ) : '',
				'watch_price'  => isset( $row['watch_price'] ) ? substr( (string) $row['watch_price'], 0, 32 ) : '0',
				'notify_drop'  => ! empty( $row['notify_drop'] ) ? 1 : 0,
				'status'       => 'saved',
				'created_at'   => isset( $row['created_at'] ) ? (string) $row['created_at'] : $this->now(),
				'notified_at'  => '0000-00-00 00:00:00',
			),
			array( '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Updates selected columns on one row.
	 *
	 * @since 1.0.23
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
	 * Watching rows for a product.
	 *
	 * @since 1.0.23
	 *
	 * @param int $product_id Product ID.
	 * @param int $limit      Maximum rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function watching_for_product( int $product_id, int $limit = 100 ): array {
		if ( $product_id < 1 ) {
			return array();
		}

		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $db->get_results(
			$db->prepare(
				'SELECT * FROM %i WHERE product_id = %d AND status = %s AND notify_drop = 1 ORDER BY id ASC LIMIT %d',
				$this->table(),
				$product_id,
				'saved',
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Distinct product IDs with an active price-drop watch.
	 *
	 * @since 1.0.23
	 *
	 * @param int $limit Maximum IDs.
	 * @return int[]
	 */
	public function watching_product_ids( int $limit = 50 ): array {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$ids = $db->get_col(
			$db->prepare(
				'SELECT DISTINCT product_id FROM %i WHERE status = %s AND notify_drop = 1 ORDER BY product_id ASC LIMIT %d',
				$this->table(),
				'saved',
				$limit
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Recent rows for admin.
	 *
	 * @since 1.0.23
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
				'SELECT * FROM %i ORDER BY id DESC LIMIT %d',
				$this->table(),
				$limit
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Deletes notified or removed rows older than a timestamp.
	 *
	 * @since 1.0.23
	 *
	 * @param int $before Unix timestamp.
	 * @param int $limit  Maximum rows.
	 * @return int
	 */
	public function purge_older_than( int $before, int $limit = 500 ): int {
		$db    = $this->db();
		$limit = $this->clamp_batch( $limit );
		$cut   = gmdate( 'Y-m-d H:i:s', $before );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$ids = $db->get_col(
			$db->prepare(
				'SELECT id FROM %i WHERE status <> %s AND created_at < %s ORDER BY id ASC LIMIT %d',
				$this->table(),
				'saved',
				$cut,
				$limit
			)
		);

		$removed = 0;

		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
			$removed += (int) $db->delete( $this->table(), array( 'id' => (int) $id ), array( '%d' ) );
		}

		return $removed;
	}
}
