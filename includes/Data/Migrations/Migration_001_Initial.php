<?php
/**
 * Initial schema migration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Migrations;

use WoassistcartAi\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Creates every table the plugin owns.
 *
 * `dbDelta` compares the requested definition against what exists and issues
 * only the differences, so re-running this migration is a no-op.
 *
 * @since 0.2.0
 */
final class Migration_001_Initial implements Migration_Interface {

	/**
	 * Returns this migration's version number.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function get_version(): int {
		return 1;
	}

	/**
	 * Returns a short description.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Create conversation, message, tool call, intent, idempotency, usage, audit and feedback tables.';
	}

	/**
	 * Applies the migration.
	 *
	 * @since 0.2.0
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
