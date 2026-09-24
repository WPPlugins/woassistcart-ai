<?php
/**
 * WooCommerce log handler.
 *
 * This is one of only two files outside `includes/WooCommerce/` that is allowed
 * to reference a `wc_*` function, and the CI layer check in `bin/check-layers.php`
 * names it explicitly. Routing operational text into WooCommerce's own logger is
 * the whole point of the class, and there is no L3 service that could own it
 * without inverting the dependency.
 *
 * @package WoassistcartAi
 */

declare( strict_types=1 );

namespace WoassistcartAi\Logging;

use WoassistcartAi\Contracts\Log_Handler_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Writes human-facing operational text to WooCommerce's own log.
 *
 * Records land under WooCommerce → Status → Logs with the source `woassistcart-ai`, which
 * is where store support staff already look, and WooCommerce handles rotation
 * and log-directory hardening for us.
 *
 * @since 0.2.0
 */
final class Wc_Logger_Handler implements Log_Handler_Interface {

	/**
	 * Log source shown in the WooCommerce logs screen.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const SOURCE = 'woassistcart-ai';

	/**
	 * Whether WooCommerce's logger is loaded.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return function_exists( 'wc_get_logger' );
	}

	/**
	 * Writes one record.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $level   Level name.
	 * @param string              $message Redacted message.
	 * @param array<string,mixed> $context Redacted context.
	 * @return void
	 */
	public function handle( string $level, string $message, array $context ): void {
		if ( ! $this->is_available() ) {
			return;
		}

		$encoded = wp_json_encode( $context );

		if ( ! is_string( $encoded ) || '{}' === $encoded ) {
			$encoded = '';
		}

		wc_get_logger()->log(
			$level,
			'' === $encoded ? $message : $message . ' ' . $encoded,
			array( 'source' => self::SOURCE )
		);
	}

	/**
	 * Deletes this plugin's WooCommerce log files.
	 *
	 * Called only from the uninstall path, and only when the store owner opted
	 * into full data removal. Other plugins' logs share the directory, so the
	 * glob is anchored to this plugin's source prefix.
	 *
	 * @since 0.2.0
	 *
	 * @return int Number of files removed.
	 */
	public static function delete_log_files(): int {
		$directory = self::log_directory();

		if ( '' === $directory || ! is_dir( $directory ) ) {
			return 0;
		}

		$files = glob( trailingslashit( $directory ) . self::SOURCE . '-*.log' );

		if ( ! is_array( $files ) ) {
			return 0;
		}

		$removed = 0;

		foreach ( $files as $file ) {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );

				++$removed;
			}
		}

		return $removed;
	}

	/**
	 * Resolves WooCommerce's log directory.
	 *
	 * @since 0.2.0
	 *
	 * @return string Trailing-slashed path, or an empty string when unknown.
	 */
	private static function log_directory(): string {
		if ( defined( 'WC_LOG_DIR' ) ) {
			return (string) WC_LOG_DIR;
		}

		$uploads = wp_upload_dir( null, false );

		if ( ! is_array( $uploads ) || empty( $uploads['basedir'] ) ) {
			return '';
		}

		return trailingslashit( (string) $uploads['basedir'] ) . 'wc-logs/';
	}
}
