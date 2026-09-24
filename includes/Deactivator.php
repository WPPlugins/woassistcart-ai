<?php
/**
 * Deactivation handler.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi;

use WoassistcartAi\Cron\Scheduler;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin deactivation.
 *
 * Deactivation is reversible by definition, so it removes only runtime
 * artefacts: scheduled events and caches. Tables, settings and conversation
 * history survive, because a store owner who deactivates to debug a conflict
 * expects to find their configuration intact afterwards.
 *
 * @since 0.2.0
 */
final class Deactivator {

	/**
	 * Deactivation entry point.
	 *
	 * @since 0.2.0
	 *
	 * @param bool $network_wide Whether the plugin is being deactivated network-wide.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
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
					self::tear_down();
				} finally {
					restore_current_blog();
				}
			}

			return;
		}

		self::tear_down();
	}

	/**
	 * Removes runtime artefacts on the current site.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	private static function tear_down(): void {
		( new Scheduler() )->unschedule();

		delete_transient( Activator::WELCOME_TRANSIENT );

		/**
		 * Fires after the plugin has been deactivated on a site.
		 *
		 * @since 0.2.0
		 */
		do_action( 'woassistcart_ai_deactivated' );
	}
}
