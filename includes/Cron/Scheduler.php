<?php
/**
 * Scheduled-event registration.
 *
 * @package WoassistcartAi
 */

declare( strict_types=1 );

namespace WoassistcartAi\Cron;

defined( 'ABSPATH' ) || exit;

/**
 * Owns every WP-Cron event name the plugin uses.
 *
 * Scheduling is self-healing: `register()` re-schedules a missing event on a
 * normal request, because cron entries are routinely lost when a store is
 * migrated, cloned into staging, or has its options table restored from a
 * partial backup.
 *
 * @since 0.2.0
 */
final class Scheduler {

	/**
	 * Purges expired conversations, intents, idempotency keys and old rows.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const EVENT_DAILY_CLEANUP = 'woassistcart_ai_daily_cleanup';

	/**
	 * Aggregates raw usage rows into the daily rollup table. Phase 3.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const EVENT_USAGE_ROLLUP = 'woassistcart_ai_usage_rollup';

	/**
	 * Clears a leftover embedding queue hook from older installs.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const EVENT_EMBED_QUEUE = 'woassistcart_ai_embed_queue';

	/**
	 * Clears a leftover cart-recovery hook from older installs.
	 *
	 * This free package does not send recovery email. The name is kept only
	 * so uninstall can remove a schedule created by a previous build.
	 *
	 * @since 0.12.0
	 * @var string
	 */
	public const EVENT_CART_RECOVERY = 'woassistcart_ai_cart_recovery';

	/**
	 * Returns every event name the plugin owns, including those whose handlers
	 * ship in a later phase, so teardown always clears all of them.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	public static function all_events(): array {
		return array(
			self::EVENT_DAILY_CLEANUP,
			self::EVENT_USAGE_ROLLUP,
			self::EVENT_EMBED_QUEUE,
			self::EVENT_CART_RECOVERY,
		);
	}

	/**
	 * Returns the events that have a handler in this release.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,string> Event name => recurrence.
	 */
	public static function active_events(): array {
		return array(
			self::EVENT_DAILY_CLEANUP => 'daily',
		);
	}

	/**
	 * Hooks the self-healing check onto a normal request.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'schedules' ) );
		add_action( 'init', array( $this, 'schedule' ), 20 );
	}

	/**
	 * Kept so older schedules can be cleared. This build adds no custom interval.
	 *
	 * @since 0.12.0
	 *
	 * @param array<string,array<string,mixed>> $schedules Schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public function schedules( array $schedules ): array {
		return $schedules;
	}

	/**
	 * Schedules every active event that is not already scheduled.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function schedule(): void {
		wp_clear_scheduled_hook( self::EVENT_CART_RECOVERY );
		wp_clear_scheduled_hook( self::EVENT_EMBED_QUEUE );

		foreach ( self::active_events() as $event => $recurrence ) {
			if ( false !== wp_next_scheduled( $event ) ) {
				continue;
			}

			wp_schedule_event( time() + wp_rand( 300, 3600 ), $recurrence, $event );
		}
	}

	/**
	 * Clears every scheduled event the plugin owns.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function unschedule(): void {
		foreach ( self::all_events() as $event ) {
			wp_clear_scheduled_hook( $event );
		}
	}

	/**
	 * Whether the daily cleanup event is scheduled.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public static function is_scheduled(): bool {
		return false !== wp_next_scheduled( self::EVENT_DAILY_CLEANUP );
	}

	/**
	 * Returns the next daily-cleanup timestamp, or 0 when none is scheduled.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public static function next_run(): int {
		$next = wp_next_scheduled( self::EVENT_DAILY_CLEANUP );

		return is_int( $next ) ? $next : 0;
	}
}
