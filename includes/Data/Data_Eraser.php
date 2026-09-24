<?php
/**
 * Destructive data removal for uninstall.
 *
 * @package WoassistcartAi
 */

declare( strict_types=1 );

namespace WoassistcartAi\Data;

use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Removes every table, option and transient the plugin owns on one site.
 *
 * This class exists so that the only direct `$wpdb` access in the whole
 * uninstall path stays inside the data layer. `Uninstaller` owns the policy
 * decision — whether the store owner opted in — and this class owns the SQL.
 *
 * @since 0.2.0
 */
final class Data_Eraser {

	/**
	 * Prefix shared by every option and transient the plugin creates.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const OPTION_PREFIX = 'woassistcart_ai_';

	/**
	 * Drops every plugin table on the current site.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function drop_tables(): void {
		Migrator::drop_tables( new Table_Names() );
	}

	/**
	 * Deletes every option the plugin owns, including any added later that
	 * follows the shared prefix.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function delete_options(): void {
		foreach ( Settings::all_option_names() as $option ) {
			delete_option( $option );
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall-time sweep of prefixed options; there is no core API for prefix deletion.
		$option_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::OPTION_PREFIX ) . '%'
			)
		);

		foreach ( (array) $option_names as $option_name ) {
			delete_option( (string) $option_name );
		}
	}

	/**
	 * Deletes every transient the plugin owns, in both the single-site and the
	 * network option tables.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function delete_transients(): void {
		global $wpdb;

		$like = $wpdb->esc_like( self::OPTION_PREFIX ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall-time sweep; transient names are not enumerable through core APIs.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				'_transient_' . $like,
				'_transient_timeout_' . $like
			)
		);

		foreach ( (array) $names as $name ) {
			$transient = preg_replace( '/^_transient_(timeout_)?/', '', (string) $name );

			if ( is_string( $transient ) && '' !== $transient ) {
				delete_transient( $transient );
			}
		}

		if ( ! is_multisite() ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above, for network transients.
		$site_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
				'_site_transient_' . $like,
				'_site_transient_timeout_' . $like
			)
		);

		foreach ( (array) $site_names as $name ) {
			$transient = preg_replace( '/^_site_transient_(timeout_)?/', '', (string) $name );

			if ( is_string( $transient ) && '' !== $transient ) {
				delete_site_transient( $transient );
			}
		}
	}
}
