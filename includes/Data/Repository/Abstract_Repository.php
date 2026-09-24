<?php
/**
 * Repository base class.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Repository;

use WoassistcartAi\Data\Table_Names;
use WoassistcartAi\Exceptions\Data_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Shared plumbing for the plugin's custom-table repositories.
 *
 * Every query is either built with `$wpdb->prepare()` — including table names,
 * via the `%i` identifier placeholder available since WordPress 6.2 — or uses
 * `$wpdb->insert()`/`update()` with explicit format strings. No query in this
 * plugin ever interpolates caller-supplied data.
 *
 * @since 0.2.0
 */
abstract class Abstract_Repository {

	/**
	 * Table name resolver.
	 *
	 * @since 0.2.0
	 * @var Table_Names
	 */
	protected Table_Names $tables;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Table_Names $tables Table name resolver.
	 */
	public function __construct( Table_Names $tables ) {
		$this->tables = $tables;
	}

	/**
	 * Returns this repository's table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	abstract protected function table(): string;

	/**
	 * Returns the WordPress database handle.
	 *
	 * @since 0.2.0
	 *
	 * @return \wpdb
	 */
	protected function db(): \wpdb {
		global $wpdb;

		return $wpdb;
	}

	/**
	 * Returns the current UTC timestamp in MySQL format.
	 *
	 * @since 0.2.0
	 *
	 * @param int|null $offset_seconds Seconds to add, or null for now.
	 * @return string
	 */
	protected function now( ?int $offset_seconds = null ): string {
		return gmdate( 'Y-m-d H:i:s', time() + (int) $offset_seconds );
	}

	/**
	 * Inserts a row and returns its ID.
	 *
	 * @since 0.2.0
	 *
	 * @param array<string,mixed>  $data    Column => value.
	 * @param array<int,string>    $formats Positional printf formats matching $data.
	 * @return int
	 * @throws Data_Exception When the row cannot be written.
	 */
	protected function insert_row( array $data, array $formats ): int {
		$db = $this->db();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$result = $db->insert( $this->table(), $data, $formats );

		if ( false === $result ) {
			throw new Data_Exception(
				sprintf( 'Failed to insert into %s.', esc_html( $this->table() ) )
			);
		}

		return (int) $db->insert_id;
	}

	/**
	 * Encodes a value as JSON for storage.
	 *
	 * @since 0.2.0
	 *
	 * @param array<mixed> $value Value to encode.
	 * @return string
	 */
	protected function to_json( array $value ): string {
		if ( array() === $value ) {
			return '';
		}

		$encoded = wp_json_encode( $value );

		return is_string( $encoded ) ? $encoded : '';
	}

	/**
	 * Clamps a batch size to something a single request can finish.
	 *
	 * @since 0.2.0
	 *
	 * @param int $limit Requested batch size.
	 * @return int
	 */
	protected function clamp_batch( int $limit ): int {
		return max( 1, min( 1000, $limit ) );
	}
}
