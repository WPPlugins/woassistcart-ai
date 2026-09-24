<?php
/**
 * Log levels.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Logging;

defined( 'ABSPATH' ) || exit;

/**
 * PSR-3 level names, which are also the names WooCommerce's logger accepts.
 *
 * @since 0.2.0
 */
final class Log_Level {

	public const EMERGENCY = 'emergency';
	public const ALERT     = 'alert';
	public const CRITICAL  = 'critical';
	public const ERROR     = 'error';
	public const WARNING   = 'warning';
	public const NOTICE    = 'notice';
	public const INFO      = 'info';
	public const DEBUG     = 'debug';

	/**
	 * Severity ranking; higher is more severe.
	 *
	 * @since 0.2.0
	 * @var array<string,int>
	 */
	private const SEVERITY = array(
		self::DEBUG     => 100,
		self::INFO      => 200,
		self::NOTICE    => 250,
		self::WARNING   => 300,
		self::ERROR     => 400,
		self::CRITICAL  => 500,
		self::ALERT     => 550,
		self::EMERGENCY => 600,
	);

	/**
	 * Whether a record at `$level` should be written given `$threshold`.
	 *
	 * @since 0.2.0
	 *
	 * @param string $level     Record level.
	 * @param string $threshold Minimum level to write.
	 * @return bool
	 */
	public static function is_loggable( string $level, string $threshold ): bool {
		$level_severity     = self::SEVERITY[ $level ] ?? self::SEVERITY[ self::INFO ];
		$threshold_severity = self::SEVERITY[ $threshold ] ?? self::SEVERITY[ self::WARNING ];

		return $level_severity >= $threshold_severity;
	}

	/**
	 * Whether a string is a known level name.
	 *
	 * @since 0.2.0
	 *
	 * @param string $level Candidate level.
	 * @return bool
	 */
	public static function is_valid( string $level ): bool {
		return isset( self::SEVERITY[ $level ] );
	}

	/**
	 * Returns every level name, most severe first.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	public static function all(): array {
		$levels = array_keys( self::SEVERITY );

		return array_reverse( $levels );
	}
}
