<?php
/**
 * Catalog query runner contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Executes a WooCommerce product query and returns IDs only.
 *
 * @since 0.3.0
 */
interface Catalog_Query_Interface {

	/**
	 * Runs a product query.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,mixed> $args Query arguments understood by this adapter.
	 * @return array{ids: int[], total: int}
	 */
	public function query( array $args ): array;
}
