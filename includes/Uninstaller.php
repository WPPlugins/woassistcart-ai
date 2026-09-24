<?php
/**
 * Uninstall routine.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi;

use WoassistcartAi\Cron\Scheduler;
use WoassistcartAi\Data\Data_Eraser;
use WoassistcartAi\Logging\Wc_Logger_Handler;

defined( 'ABSPATH' ) || exit;

/**
 * Removes the plugin's footprint when it is deleted.
 *
 * Destroying data is opt-in, controlled by the "remove all data on uninstall"
 * setting. Deleting a plugin to test an alternative, or removing it during a
 * migration, must not silently destroy a store's conversation history or its
 * audit trail — and an audit trail that a plugin deletes on its own is not an
 * audit trail. Runtime artefacts (cron events, transients) are always removed.
 *
 * @since 0.2.0
 */
final class Uninstaller {

	/**
	 * Uninstall entry point.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::clean_site();

			return;
		}

		$site_ids = get_sites(
			array(
				'fields'                 => 'ids',
				'number'                 => 500,
				'update_site_meta_cache' => false,
			)
		);

		foreach ( (array) $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );

			try {
				self::clean_site();
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Cleans the current site.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	private static function clean_site(): void {
		( new Scheduler() )->unschedule();

		delete_transient( Activator::WELCOME_TRANSIENT );

		$eraser = new Data_Eraser();
		$eraser->delete_transients();

		if ( ! self::should_remove_data() ) {
			return;
		}

		$eraser->drop_tables();
		$eraser->delete_options();
		delete_option( Activator::INSTALLED_AT_OPTION );
		Wc_Logger_Handler::delete_log_files();
	}

	/**
	 * Whether the store owner opted into full data removal.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	private static function should_remove_data(): bool {
		$settings = get_option( Settings::OPTION_MAIN, array() );

		if ( ! is_array( $settings ) ) {
			return false;
		}

		return ! empty( $settings['remove_all_data_on_uninstall'] );
	}

}
