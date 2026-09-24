<?php
/**
 * Bundled PSR-4 autoloader.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi;

defined( 'ABSPATH' ) || exit;

/**
 * Maps the `WoassistcartAi\` namespace onto `includes/` without requiring Composer.
 *
 * Distributed builds may ship without a `vendor/` directory, so the plugin
 * cannot assume a Composer autoloader exists. The mapping is identical to the
 * PSR-4 rule declared in `composer.json`, which keeps development and
 * production resolution behaviour the same.
 *
 * @since 0.2.0
 */
final class Autoloader {

	/**
	 * Namespace prefix handled by this autoloader.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const PREFIX = 'WoassistcartAi\\';

	/**
	 * Absolute path to the directory the prefix maps to, with a trailing slash.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private static string $base_dir = '';

	/**
	 * Registers the autoloader on the SPL stack.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public static function register(): void {
		self::$base_dir = __DIR__ . '/';

		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Resolves and includes the file for a class name.
	 *
	 * @since 0.2.0
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( self::PREFIX ) );

		// Reject anything that could escape the plugin directory.
		if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
			return;
		}

		$path = self::$base_dir . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
}
