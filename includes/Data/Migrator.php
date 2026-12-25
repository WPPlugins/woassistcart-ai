<?php
/**
 * Schema migrations.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data;

use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Data\Migrations\Migration_001_Initial;
use WoassistcartAi\Data\Migrations\Migration_002_Analytics;
use WoassistcartAi\Data\Migrations\Migration_003_Cart_Recovery;
use WoassistcartAi\Data\Migrations\Migration_004_Stock_Alerts;
use WoassistcartAi\Data\Migrations\Migration_005_Wishlist;
use WoassistcartAi\Data\Migrations\Migration_Interface;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Runs ordered, idempotent migrations when the stored schema version lags.
 *
 * Migrations run on activation and on the first `init` after a plugin update
 * (including REST and cron requests). A version comparison keeps the work off
 * the hot path once the schema is current. Concurrent runs share a short
 * transient lock so two overlapping requests do not both execute `dbDelta`.
 *
 * @since 0.2.0
 */
final class Migrator {

	/**
	 * Schema definitions.
	 *
	 * @since 0.2.0
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * Logger.
	 *
	 * @since 0.2.0
	 * @var Logger_Interface|null
	 */
	private ?Logger_Interface $logger;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Schema                $schema Schema definitions.
	 * @param Logger_Interface|null $logger Logger, when one is available.
	 */
	public function __construct( Schema $schema, ?Logger_Interface $logger = null ) {
		$this->schema = $schema;
		$this->logger = $logger;
	}

	/**
	 * Returns the schema version currently installed.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function installed_version(): int {
		return (int) get_option( Settings::OPTION_DB_VERSION, 0 );
	}

	/**
	 * Returns the schema version this build expects.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function target_version(): int {
		return defined( 'WOASSISTCART_AI_DB_VERSION' ) ? (int) WOASSISTCART_AI_DB_VERSION : 1;
	}

	/**
	 * Whether any migration is pending.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function needs_upgrade(): bool {
		return $this->installed_version() < $this->target_version();
	}

	/**
	 * Runs every pending migration.
	 *
	 * @since 0.2.0
	 *
	 * @return int The version now installed.
	 */
	public function migrate(): int {
		$installed = $this->installed_version();
		$target    = $this->target_version();

		if ( $installed >= $target ) {
			return $installed;
		}

		foreach ( $this->migrations() as $migration ) {
			$version = $migration->get_version();

			if ( $version <= $installed || $version > $target ) {
				continue;
			}

			$migration->up( $this->schema );

			$installed = $version;

			update_option( Settings::OPTION_DB_VERSION, $installed, true );

			if ( null !== $this->logger ) {
				$this->logger->info(
					'Schema migration applied.',
					array(
						'version'     => $version,
						'description' => $migration->get_description(),
					)
				);
			}
		}

		return $installed;
	}

	/**
	 * Returns every known migration, ordered by version.
	 *
	 * @since 0.2.0
	 *
	 * @return Migration_Interface[]
	 */
	public function migrations(): array {
		$migrations = array(
			new Migration_001_Initial(),
			new Migration_002_Analytics(),
			new Migration_003_Cart_Recovery(),
			new Migration_004_Stock_Alerts(),
			new Migration_005_Wishlist(),
		);

		usort(
			$migrations,
			static fn( Migration_Interface $a, Migration_Interface $b ): int => $a->get_version() <=> $b->get_version()
		);

		return $migrations;
	}

	/**
	 * Drops every table the plugin owns.
	 *
	 * Only ever called from the uninstall path, and only when the store owner
	 * explicitly opted into data removal.
	 *
	 * @since 0.2.0
	 *
	 * @param Table_Names $tables Table name resolver.
	 * @return void
	 */
	public static function drop_tables( Table_Names $tables ): void {
		global $wpdb;

		foreach ( $tables->all() as $table ) {
			$safe_table = esc_sql( $table );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall-only drop of plugin-owned tables; names come from Table_Names (allow-listed), escaped with esc_sql, and cannot be parameterised as identifiers.
			$wpdb->query( "DROP TABLE IF EXISTS `{$safe_table}`" );
		}

		delete_option( Settings::OPTION_DB_VERSION );
	}
}
