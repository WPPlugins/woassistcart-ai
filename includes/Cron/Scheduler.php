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
	 * Sends due abandoned-cart recovery emails.
	 *
	 * @since 0.12.0
	 * @var string
	 */
	public const EVENT_CART_RECOVERY = 'woassistcart_ai_cart_recovery';

	/**
	 * Sends due back-in-stock alert emails.
	 *
	 * @since 1.0.12
	 * @var string
	 */
	public const EVENT_STOCK_ALERTS = 'woassistcart_ai_stock_alerts';

	/**
	 * Sends due wishlist price-drop emails.
	 *
	 * @since 1.0.23
	 * @var string
	 */
	public const EVENT_WISHLIST = 'woassistcart_ai_wishlist';

	/**
	 * Fifteen-minute recurrence used by cart recovery.
	 *
	 * @since 1.0.11
	 * @var string
	 */
	public const INTERVAL_FIFTEEN = 'woassistcart_ai_fifteen_minutes';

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
			self::EVENT_STOCK_ALERTS,
			self::EVENT_WISHLIST,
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
			self::EVENT_DAILY_CLEANUP  => 'daily',
			self::EVENT_CART_RECOVERY  => self::INTERVAL_FIFTEEN,
			self::EVENT_STOCK_ALERTS   => self::INTERVAL_FIFTEEN,
			self::EVENT_WISHLIST       => self::INTERVAL_FIFTEEN,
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
	 * Adds the fifteen-minute recovery interval.
	 *
	 * @since 0.12.0
	 *
	 * @param array<string,array<string,mixed>> $schedules Schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public function schedules( array $schedules ): array {
		$schedules[ self::INTERVAL_FIFTEEN ] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 minutes', 'woassistcart-ai' ),
		);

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
