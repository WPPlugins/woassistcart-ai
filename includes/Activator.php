<?php
/**
 * Activation handler.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi;

use WoassistcartAi\Cron\Scheduler;
use WoassistcartAi\Data\Migrator;
use WoassistcartAi\Data\Schema;
use WoassistcartAi\Data\Table_Names;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin activation.
 *
 * Activation runs in its own request, before `plugins_loaded` has fired for the
 * newly active plugin, so it cannot rely on {@see Plugin} having booted. It
 * builds the handful of services it needs directly and does nothing that could
 * fatal: a failed activation leaves a store with a white screen.
 *
 * @since 0.2.0
 */
final class Activator {

	/**
	 * Option holding the timestamp of the first activation.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const INSTALLED_AT_OPTION = 'woassistcart_ai_installed_at';

	/**
	 * Transient that triggers the post-activation welcome notice.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const WELCOME_TRANSIENT = 'woassistcart_ai_show_welcome';

	/**
	 * Option set when schema migration fails during activation.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const SCHEMA_ERROR_OPTION = 'woassistcart_ai_schema_error';

	/**
	 * Activation entry point.
	 *
	 * @since 0.2.0
	 *
	 * @param bool $network_wide Whether the plugin is being activated network-wide.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			foreach ( self::get_site_ids() as $site_id ) {
				switch_to_blog( $site_id );

				try {
					self::install();
				} finally {
					restore_current_blog();
				}
			}

			return;
		}

		self::install();
	}

	/**
	 * Installs the plugin on the current site.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function install(): void {
		$requirements = new Requirements(
			defined( 'WOASSISTCART_AI_MIN_PHP' ) ? WOASSISTCART_AI_MIN_PHP : '8.1',
			defined( 'WOASSISTCART_AI_MIN_WP' ) ? WOASSISTCART_AI_MIN_WP : '6.2',
			defined( 'WOASSISTCART_AI_MIN_WC' ) ? WOASSISTCART_AI_MIN_WC : '8.2'
		);

		/*
		 * Activation is deliberately allowed even when WooCommerce is missing or
		 * outdated: WordPress activates plugins in an order the store owner does
		 * not control, and refusing here would make a bulk activation fail. The
		 * plugin simply stays dormant and explains itself with an admin notice.
		 */
		try {
			$migrator = new Migrator( new Schema( new Table_Names() ) );
			$migrator->migrate();
			delete_option( self::SCHEMA_ERROR_OPTION );
		} catch ( \Throwable $exception ) {
			update_option( self::SCHEMA_ERROR_OPTION, $exception->getMessage(), false );

			if ( function_exists( 'error_log' ) ) {
				error_log( 'WoassistcartAi schema migration failed: ' . $exception->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Activation has no logger yet.
			}
		}

		Settings::install_defaults();

		if ( ! get_option( self::INSTALLED_AT_OPTION ) ) {
			add_option( self::INSTALLED_AT_OPTION, time(), '', false );
		}

		( new Scheduler() )->schedule();

		set_transient( self::WELCOME_TRANSIENT, 1, DAY_IN_SECONDS );

		if ( $requirements->is_satisfied() ) {
			/**
			 * Fires after a successful activation on a satisfied environment.
			 *
			 * @since 0.2.0
			 */
			do_action( 'woassistcart_ai_activated' );
		}

		// The widget and REST routes change the page output; drop stale caches.
		if ( function_exists( 'wp_cache_flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * Returns every site ID in the network, in batches safe for large networks.
	 *
	 * @since 0.2.0
	 *
	 * @return int[]
	 */
	private static function get_site_ids(): array {
		$ids = get_sites(
			array(
				'fields'                 => 'ids',
				'number'                 => 500,
				'update_site_meta_cache' => false,
			)
		);

		return array_map( 'intval', (array) $ids );
	}
}
