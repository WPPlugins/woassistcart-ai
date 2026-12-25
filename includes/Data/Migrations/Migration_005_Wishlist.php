<?php
/**
 * Wishlist table migration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Migrations;

use WoassistcartAi\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the shopper wishlist and price-drop watch table.
 *
 * @since 1.0.23
 */
final class Migration_005_Wishlist implements Migration_Interface {

	/**
	 * Returns this migration's version number.
	 *
	 * @since 1.0.23
	 *
	 * @return int
	 */
	public function get_version(): int {
		return 5;
	}

	/**
	 * Returns a short description.
	 *
	 * @since 1.0.23
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Create the wishlist table.';
	}

	/**
	 * Applies the migration.
	 *
	 * @since 1.0.23
	 *
	 * @param Schema $schema Schema definitions.
	 * @return void
	 */
	public function up( Schema $schema ): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( $schema->get_ddl() as $ddl ) {
			dbDelta( $ddl );
		}
	}
}
