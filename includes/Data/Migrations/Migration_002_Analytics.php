<?php
/**
 * Analytics events table migration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Migrations;

use WoassistcartAi\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the analytics events table used by the admin report.
 *
 * `dbDelta` is idempotent, so re-running this migration is a no-op.
 *
 * @since 1.0.10
 */
final class Migration_002_Analytics implements Migration_Interface {

	/**
	 * Returns this migration's version number.
	 *
	 * @since 1.0.10
	 *
	 * @return int
	 */
	public function get_version(): int {
		return 2;
	}

	/**
	 * Returns a short description.
	 *
	 * @since 1.0.10
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Create the analytics events table.';
	}

	/**
	 * Applies the migration.
	 *
	 * @since 1.0.10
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
