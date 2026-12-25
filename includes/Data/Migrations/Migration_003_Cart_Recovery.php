<?php
/**
 * Cart recovery table migration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Migrations;

use WoassistcartAi\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the abandoned-cart table used by recovery emails.
 *
 * @since 1.0.11
 */
final class Migration_003_Cart_Recovery implements Migration_Interface {

	/**
	 * Returns this migration's version number.
	 *
	 * @since 1.0.11
	 *
	 * @return int
	 */
	public function get_version(): int {
		return 3;
	}

	/**
	 * Returns a short description.
	 *
	 * @since 1.0.11
	 *
	 * @return string
	 */
	public function get_description(): string {
		return 'Create the cart recovery table.';
	}

	/**
	 * Applies the migration.
	 *
	 * @since 1.0.11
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
