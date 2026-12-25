<?php
/**
 * Assistant analytics and revenue attribution.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Analytics;

use WoassistcartAi\Agent\Agent_Turn;
use WoassistcartAi\Data\Repository\Analytics_Event_Repository;
use WoassistcartAi\Data\Table_Names;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Records grounded assistant actions and builds the admin report.
 *
 * Counts come from stored conversations, messages, tool calls and analytics
 * events. Revenue is attributed only when a logged-in shopper places a
 * WooCommerce order after chatting, inside the configured window.
 *
 * @since 1.0.10
 */
final class Analytics_Service {

	public const EVENT_TURN        = 'turn';
	public const EVENT_SEARCH      = 'search';
	public const EVENT_RECOMMEND   = 'recommend';
	public const EVENT_CART        = 'cart';
	public const EVENT_ORDER       = 'order';
	public const EVENT_POLICY      = 'policy';
	public const EVENT_KNOWLEDGE   = 'knowledge';
	public const EVENT_HANDOFF     = 'handoff';
	public const EVENT_UNANSWERED  = 'unanswered';

	private const BACKFILL_OPTION = 'woassistcart_ai_analytics_backfilled';

	/**
	 * Settings.
	 *
	 * @since 1.0.10
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Event store.
	 *
	 * @since 1.0.10
	 * @var Analytics_Event_Repository
	 */
	private Analytics_Event_Repository $events;

	/**
	 * Table names.
	 *
	 * @since 1.0.10
	 * @var Table_Names
	 */
	private Table_Names $tables;

	/**
	 * Constructor.
	 *
	 * @since 1.0.10
	 *
	 * @param Settings                   $settings Settings.
	 * @param Analytics_Event_Repository $events   Event store.
	 * @param Table_Names                $tables   Tables.
	 */
	public function __construct( Settings $settings, Analytics_Event_Repository $events, Table_Names $tables ) {
		$this->settings = $settings;
		$this->events   = $events;
		$this->tables   = $tables;
	}

	/**
	 * Whether recording and the admin report are on.
	 *
	 * @since 1.0.10
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'analytics_enabled', true );
	}

	/**
	 * Records events for one persisted assistant turn.
	 *
	 * @since 1.0.10
	 *
	 * @param Conversation $conversation Conversation.
	 * @param Agent_Turn   $turn         Turn.
	 * @return void
	 */
	public function record_turn( Conversation $conversation, Agent_Turn $turn ): void {
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->analytics() ) ) {
			return;
		}

		try {
			$this->write( $conversation->id, $conversation->user_id, self::EVENT_TURN );

			foreach ( $this->events_from_turn( $turn ) as $event ) {
				$this->write( $conversation->id, $conversation->user_id, $event );
			}
		} catch ( \Throwable $exception ) {
			unset( $exception );
		}
	}

	/**
	 * Records a confirmed cart mutation.
	 *
	 * @since 1.0.10
	 *
	 * @param int    $conversation_id Conversation row ID.
	 * @param int    $user_id         Shopper user ID.
	 * @param string $tool            Tool name.
	 * @param int    $product_id      Product ID when known.
	 * @return void
	 */
	public function record_cart( int $conversation_id, int $user_id, string $tool, int $product_id = 0 ): void {
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->analytics() ) ) {
			return;
		}

		$tool = sanitize_key( $tool );

		if ( ! in_array( $tool, array( 'add_to_cart', 'update_quantity', 'remove_from_cart', 'clear_cart' ), true ) ) {
			return;
		}

		try {
			$this->events->record(
				array(
					'conversation_id' => $conversation_id,
					'user_id'         => $user_id,
					'event'           => self::EVENT_CART,
					'object_id'       => $product_id,
				)
			);
		} catch ( \Throwable $exception ) {
			unset( $exception );
		}
	}

	/**
	 * Builds the admin report for a day window.
	 *
	 * @since 1.0.10
	 *
	 * @param int $days Window length in days.
	 * @return array<string,mixed>
	 */
	public function report( int $days = 7 ): array {
		$days  = max( 1, min( 90, $days ) );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$this->maybe_backfill();

		$counts = $this->tables->exists( $this->tables->analytics() ) ? $this->events->counts_since( $since ) : array();
		$attr   = $this->attribution( $since );

		return array(
			'days'            => $days,
			'since'           => $since,
			'enabled'         => $this->is_enabled(),
			'conversations'   => $this->count_conversations( $since ),
			'messages'        => $this->count_user_messages( $since ),
			'turns'           => (int) ( $counts[ self::EVENT_TURN ] ?? 0 ),
			'searches'        => (int) ( $counts[ self::EVENT_SEARCH ] ?? 0 ),
			'recommendations' => (int) ( $counts[ self::EVENT_RECOMMEND ] ?? 0 ),
			'cart'            => (int) ( $counts[ self::EVENT_CART ] ?? 0 ),
			'orders'          => (int) ( $counts[ self::EVENT_ORDER ] ?? 0 ),
			'policy'          => (int) ( $counts[ self::EVENT_POLICY ] ?? 0 ),
			'knowledge'       => (int) ( $counts[ self::EVENT_KNOWLEDGE ] ?? 0 ),
			'handoffs'        => (int) ( $counts[ self::EVENT_HANDOFF ] ?? 0 ),
			'unanswered'      => (int) ( $counts[ self::EVENT_UNANSWERED ] ?? 0 ),
			'attributed'      => $attr['orders'],
			'revenue'         => $attr['revenue'],
			'revenue_html'    => $attr['revenue_html'],
			'daily'           => $this->daily_series( $days, $since ),
		);
	}

	/**
	 * Lifetime event counts after the one-time backfill.
	 *
	 * @since 1.0.10
	 *
	 * @return array<string,int>
	 */
	public function lifetime_counts(): array {
		$this->maybe_backfill();

		if ( ! $this->tables->exists( $this->tables->analytics() ) ) {
			return array();
		}

		return $this->events->counts_since( '1970-01-01 00:00:00' );
	}

	/**
	 * Deletes analytics rows older than the retention window.
	 *
	 * @since 1.0.10
	 *
	 * @param int $limit Maximum rows.
	 * @return int Rows removed.
	 */
	public function purge_expired( int $limit = 500 ): int {
		if ( ! $this->tables->exists( $this->tables->analytics() ) ) {
			return 0;
		}

		$days = max( 7, min( 365, $this->settings->get_int( 'analytics_retention_days', 90 ) ) );

		return $this->events->purge_older_than( time() - ( $days * DAY_IN_SECONDS ), $limit );
	}

	/**
	 * Classifies one turn into analytics events.
	 *
	 * @since 1.0.10
	 *
	 * @param Agent_Turn $turn Turn.
	 * @return string[]
	 */
	private function events_from_turn( Agent_Turn $turn ): array {
		$events   = array();
		$followup = isset( $turn->meta['search']['followup'] ) ? (string) $turn->meta['search']['followup'] : '';

		if ( ! empty( $turn->meta['handoff'] ) ) {
			$events[] = self::EVENT_HANDOFF;
		}

		if ( ! empty( $turn->meta['recommend'] ) ) {
			$events[] = self::EVENT_RECOMMEND;
		} elseif ( 'search' === $followup || ( '' === $followup && array() !== $turn->products ) ) {
			$events[] = array() === $turn->products ? self::EVENT_UNANSWERED : self::EVENT_SEARCH;
		}

		if ( in_array( $followup, array( 'order', 'order_status' ), true ) || isset( $turn->meta['order'] ) || $this->refs_have_prefix( $turn->refs, 'O:' ) ) {
			$events[] = self::EVENT_ORDER;
		}

		if ( 'policy' === $followup || $this->refs_have_prefix( $turn->refs, 'S:' ) ) {
			$events[] = self::EVENT_POLICY;
		}

		if ( 'knowledge' === $followup || $this->refs_have_prefix( $turn->refs, 'K:' ) ) {
			$events[] = self::EVENT_KNOWLEDGE;
		}

		if ( 'search' === $followup && array() === $turn->products && ! in_array( self::EVENT_UNANSWERED, $events, true ) ) {
			$events[] = self::EVENT_UNANSWERED;
		}

		return array_values( array_unique( $events ) );
	}

	/**
	 * Writes one event row.
	 *
	 * @since 1.0.10
	 *
	 * @param int    $conversation_id Conversation row ID.
	 * @param int    $user_id         User ID.
	 * @param string $event           Event name.
	 * @return void
	 */
	private function write( int $conversation_id, int $user_id, string $event ): void {
		$this->events->record(
			array(
				'conversation_id' => $conversation_id,
				'user_id'         => $user_id,
				'event'           => $event,
			)
		);
	}

	/**
	 * Whether any ref starts with a prefix.
	 *
	 * @since 1.0.10
	 *
	 * @param string[] $refs   Refs.
	 * @param string   $prefix Prefix.
	 * @return bool
	 */
	private function refs_have_prefix( array $refs, string $prefix ): bool {
		foreach ( $refs as $ref ) {
			if ( is_string( $ref ) && str_starts_with( $ref, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Backfills events from stored chats once.
	 *
	 * @since 1.0.10
	 *
	 * @return void
	 */
	private function maybe_backfill(): void {
		if ( get_option( self::BACKFILL_OPTION ) || ! $this->tables->exists( $this->tables->analytics() ) ) {
			return;
		}

		if ( ! $this->tables->exists( $this->tables->messages() ) ) {
			update_option( self::BACKFILL_OPTION, 1, false );
			return;
		}

		global $wpdb;

		$messages      = $this->tables->messages();
		$conversations = $this->tables->conversations();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time backfill from plugin-owned tables.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT m.conversation_id, m.content, m.refs_json, m.created_at, c.user_id FROM %i m LEFT JOIN %i c ON c.id = m.conversation_id WHERE m.role = %s ORDER BY m.id ASC LIMIT %d',
				$messages,
				$conversations,
				'assistant',
				2000
			),
			ARRAY_A
		);

		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$conversation_id = (int) ( $row['conversation_id'] ?? 0 );
			$user_id         = (int) ( $row['user_id'] ?? 0 );
			$created         = isset( $row['created_at'] ) ? (string) $row['created_at'] : $this->now_utc();
			$refs            = json_decode( (string) ( $row['refs_json'] ?? '' ), true );
			$refs            = is_array( $refs ) ? $refs : array();
			$content         = strtolower( (string) ( $row['content'] ?? '' ) );

			$this->events->record(
				array(
					'conversation_id' => $conversation_id,
					'user_id'         => $user_id,
					'event'           => self::EVENT_TURN,
					'created_at'      => $created,
				)
			);

			if ( $this->refs_have_prefix( $refs, 'P:' ) ) {
				$event = str_contains( $content, 'recommend' ) ? self::EVENT_RECOMMEND : self::EVENT_SEARCH;
				$this->events->record(
					array(
						'conversation_id' => $conversation_id,
						'user_id'         => $user_id,
						'event'           => $event,
						'created_at'      => $created,
					)
				);
			} elseif ( str_contains( $content, "couldn't find" ) || str_contains( $content, 'could not find' ) || str_contains( $content, 'no matching' ) ) {
				$this->events->record(
					array(
						'conversation_id' => $conversation_id,
						'user_id'         => $user_id,
						'event'           => self::EVENT_UNANSWERED,
						'created_at'      => $created,
					)
				);
			}

			if ( $this->refs_have_prefix( $refs, 'O:' ) || str_contains( $content, 'order #' ) ) {
				$this->events->record(
					array(
						'conversation_id' => $conversation_id,
						'user_id'         => $user_id,
						'event'           => self::EVENT_ORDER,
						'created_at'      => $created,
					)
				);
			}

			if ( $this->refs_have_prefix( $refs, 'S:' ) ) {
				$this->events->record(
					array(
						'conversation_id' => $conversation_id,
						'user_id'         => $user_id,
						'event'           => self::EVENT_POLICY,
						'created_at'      => $created,
					)
				);
			}

			if ( $this->refs_have_prefix( $refs, 'K:' ) ) {
				$this->events->record(
					array(
						'conversation_id' => $conversation_id,
						'user_id'         => $user_id,
						'event'           => self::EVENT_KNOWLEDGE,
						'created_at'      => $created,
					)
				);
			}

			if ( str_contains( $content, 'leave your name, email' ) ) {
				$this->events->record(
					array(
						'conversation_id' => $conversation_id,
						'user_id'         => $user_id,
						'event'           => self::EVENT_HANDOFF,
						'created_at'      => $created,
					)
				);
			}
		}

		if ( $this->tables->exists( $this->tables->tool_calls() ) ) {
			$tool_calls = $this->tables->tool_calls();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time backfill from plugin-owned tables.
			$carts = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT conversation_id, created_at FROM %i WHERE tool_name IN (%s,%s,%s,%s) AND status = %s ORDER BY id ASC LIMIT %d',
					$tool_calls,
					'add_to_cart',
					'update_quantity',
					'remove_from_cart',
					'clear_cart',
					'ok',
					500
				),
				ARRAY_A
			);

			foreach ( (array) $carts as $cart ) {
				if ( ! is_array( $cart ) ) {
					continue;
				}

				$this->events->record(
					array(
						'conversation_id' => (int) ( $cart['conversation_id'] ?? 0 ),
						'event'           => self::EVENT_CART,
						'created_at'      => isset( $cart['created_at'] ) ? (string) $cart['created_at'] : $this->now_utc(),
					)
				);
			}
		}

		update_option( self::BACKFILL_OPTION, 1, false );
	}

	/**
	 * Counts conversations active in the window.
	 *
	 * @since 1.0.10
	 *
	 * @param string $since UTC datetime.
	 * @return int
	 */
	private function count_conversations( string $since ): int {
		if ( ! $this->tables->exists( $this->tables->conversations() ) ) {
			return 0;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE status <> %s AND turn_count > 0 AND last_activity_at >= %s',
				$this->tables->conversations(),
				'erased',
				$since
			)
		);
	}

	/**
	 * Counts shopper messages in the window.
	 *
	 * @since 1.0.10
	 *
	 * @param string $since UTC datetime.
	 * @return int
	 */
	private function count_user_messages( string $since ): int {
		if ( ! $this->tables->exists( $this->tables->messages() ) ) {
			return 0;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE role = %s AND created_at >= %s',
				$this->tables->messages(),
				'user',
				$since
			)
		);
	}

	/**
	 * Daily conversation totals for the chart.
	 *
	 * @since 1.0.10
	 *
	 * @param int    $days  Window days.
	 * @param string $since UTC datetime.
	 * @return array<int,array{date:string,label:string,total:int}>
	 */
	private function daily_series( int $days, string $since ): array {
		$by_date = $this->tables->exists( $this->tables->analytics() )
			? $this->events->daily_since( self::EVENT_TURN, $since )
			: array();

		$out = array();

		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$date  = gmdate( 'Y-m-d', time() - ( $i * DAY_IN_SECONDS ) );
			$out[] = array(
				'date'  => $date,
				'label' => gmdate( 'M j', strtotime( $date . ' UTC' ) ),
				'total' => (int) ( $by_date[ $date ] ?? 0 ),
			);
		}

		return $out;
	}

	/**
	 * Attributes WooCommerce orders to logged-in assistant chats.
	 *
	 * @since 1.0.10
	 *
	 * @param string $since UTC datetime.
	 * @return array{orders:int,revenue:float,revenue_html:string}
	 */
	private function attribution( string $since ): array {
		$empty = array(
			'orders'       => 0,
			'revenue'      => 0.0,
			'revenue_html' => function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( 0 ) ) : '0',
		);

		if ( ! $this->settings->get_bool( 'analytics_attribution', true ) || ! function_exists( 'wc_get_orders' ) ) {
			return $empty;
		}

		if ( ! $this->tables->exists( $this->tables->conversations() ) ) {
			return $empty;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table owned by this plugin.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT user_id, started_at, last_activity_at FROM %i WHERE user_id > 0 AND status <> %s AND turn_count > 0 AND last_activity_at >= %s ORDER BY last_activity_at ASC LIMIT %d',
				$this->tables->conversations(),
				'erased',
				$since,
				200
			),
			ARRAY_A
		);

		$window  = max( 1, min( 30, $this->settings->get_int( 'analytics_window_days', 7 ) ) );
		$seen    = array();
		$revenue = 0.0;

		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$user_id = (int) ( $row['user_id'] ?? 0 );
			$started = isset( $row['started_at'] ) ? strtotime( (string) $row['started_at'] . ' UTC' ) : 0;
			$last    = isset( $row['last_activity_at'] ) ? strtotime( (string) $row['last_activity_at'] . ' UTC' ) : 0;

			if ( $user_id < 1 || $started < 1 || $last < 1 ) {
				continue;
			}

			$orders = wc_get_orders(
				array(
					'customer_id'  => $user_id,
					'status'       => array( 'processing', 'completed', 'on-hold' ),
					'limit'        => 20,
					'orderby'      => 'date',
					'order'        => 'ASC',
					'date_created' => '>=' . $started,
					'return'       => 'objects',
				)
			);

			foreach ( $orders as $order ) {
				if ( ! $order instanceof \WC_Order ) {
					continue;
				}

				$order_id = $order->get_id();
				$created  = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0;

				if ( isset( $seen[ $order_id ] ) || $created < $started || $created > ( $last + ( $window * DAY_IN_SECONDS ) ) ) {
					continue;
				}

				$seen[ $order_id ] = true;
				$revenue          += (float) $order->get_total();
			}
		}

		return array(
			'orders'       => count( $seen ),
			'revenue'      => $revenue,
			'revenue_html' => html_entity_decode( wp_strip_all_tags( wc_price( $revenue ) ), ENT_QUOTES, 'UTF-8' ),
		);
	}

	/**
	 * Current UTC datetime.
	 *
	 * @since 1.0.10
	 *
	 * @return string
	 */
	private function now_utc(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
