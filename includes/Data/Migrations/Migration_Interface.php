<?php
/**
 * Migration contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data\Migrations;

use WoassistcartAi\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * One ordered, idempotent schema step.
 *
 * @since 0.2.0
 */
interface Migration_Interface {

	/**
	 * Returns this migration's version number.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function get_version(): int;

	/**
	 * Returns a short description for logs and the system status report.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_description(): string;

	/**
	 * Applies the migration. Must be safe to run more than once.
	 *
	 * @since 0.2.0
	 *
	 * @param Schema $schema Schema definitions.
	 * @return void
	 */
	public function up( Schema $schema ): void;
}
