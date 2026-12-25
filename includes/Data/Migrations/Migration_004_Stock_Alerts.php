<?php
/**
 * Stock alerts table migration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Migrations;

use WoassistcartAi\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the back-in-stock subscriber table.
 *
 * @since 1.0.12
 */
final class Migration_004_Stock_Alerts implements Migration_Interface {

	/**
	 * Returns this migration's version number.
	 *
	 * @since 1.0.12
	 *
	 * @return int
	 */
	public function get_version(): int {
		return 4;
	}

	/**
	 * Returns a short description.
	 *
	 * @since 1.0.12
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Create the stock alerts table.';
	}

	/**
	 * Applies the migration.
	 *
	 * @since 1.0.12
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
