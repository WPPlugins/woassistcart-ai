<?php
/**
 * Request rate limiting.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Contracts\Cache_Interface;
use WoassistcartAi\Contracts\Rate_Limiter_Interface;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Fixed-window counters per actor and per bucket.
 *
 * Counters are written through {@see Cache_Interface} with the persistent flag
 * set, so they survive on a store with no persistent object cache — a limiter
 * that silently stops counting is worse than none, because it reads as working.
 *
 * Buckets are separate on purpose: a customer browsing quickly should not
 * exhaust the allowance that protects cart mutations.
 *
 * @since 0.2.0
 */
final class Rate_Limiter implements Rate_Limiter_Interface {

	/**
	 * Cache group for limiter state.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const GROUP = 'ratelimit';

	/**
	 * Cache.
	 *
	 * @since 0.2.0
	 * @var Cache_Interface
	 */
	private Cache_Interface $cache;

	/**
	 * Settings.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Cache_Interface $cache    Cache.
	 * @param Settings        $settings Settings.
	 */
	public function __construct( Cache_Interface $cache, Settings $settings ) {
		$this->cache    = $cache;
		$this->settings = $settings;
	}

	/**
	 * Consumes one token, returning whether the request is admitted.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor  $actor  Server-resolved actor.
	 * @param string $bucket Bucket name.
	 * @return bool
	 */
	public function allow( Actor $actor, string $bucket ): bool {
		$limit = $this->limit_for( $actor, $bucket );

		if ( 0 >= $limit ) {
			return true;
		}

		$window = $this->window();
		$state  = $this->state( $actor, $bucket );
		$now    = time();

		if ( $state['reset'] <= $now ) {
			$state = array(
				'count' => 0,
				'reset' => $now + $window,
			);
		}

		if ( $state['count'] >= $limit ) {
			return false;
		}

		++$state['count'];

		$this->cache->set(
			self::GROUP,
			$this->key( $actor, $bucket ),
			$state,
			max( 1, $state['reset'] - $now ),
			true
		);

		return true;
	}

	/**
	 * Returns the tokens left without consuming one.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor  $actor  Server-resolved actor.
	 * @param string $bucket Bucket name.
	 * @return int
	 */
	public function remaining( Actor $actor, string $bucket ): int {
		$limit = $this->limit_for( $actor, $bucket );

		if ( 0 >= $limit ) {
			return PHP_INT_MAX;
		}

		$state = $this->state( $actor, $bucket );

		if ( $state['reset'] <= time() ) {
			return $limit;
		}

		return max( 0, $limit - $state['count'] );
	}

	/**
	 * Returns the seconds until the bucket refills.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor  $actor  Server-resolved actor.
	 * @param string $bucket Bucket name.
	 * @return int
	 */
	public function retry_after( Actor $actor, string $bucket ): int {
		$state = $this->state( $actor, $bucket );
		$delta = $state['reset'] - time();

		return 0 < $delta ? $delta : 1;
	}

	/**
	 * Returns the configured limits per bucket.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor $actor Server-resolved actor.
	 * @return array<string,int>
	 */
	public function limits( Actor $actor ): array {
		$limits = array(
			'config'  => 60,
			'message' => $this->settings->get_int( 'rate_limit_message', 20 ),
			'mutate'  => $this->settings->get_int( 'rate_limit_mutate', 10 ),
			'confirm' => $this->settings->get_int( 'rate_limit_confirm', 20 ),
			'session' => 10,
			'refresh'     => 60,
			'recommend'      => 30,
			'catalog_search' => 20,
			'cart'        => 60,
			'order'       => $this->settings->get_int( 'rate_limit_message', 20 ),
			'stock_alert' => 8,
			'image_search' => 8,
			'handoff'     => 5,
			'order_request' => 5,
			'live_chat'   => 90,
			'channel'     => 60,
			'mcp'         => 60,
			'checkout'    => 20,
			'wishlist'    => 30,
			'recent'      => 40,
			'lead'        => 8,
			'feedback'    => 20,
			'admin'       => 60,
			'analytics'   => 30,
		);

		/**
		 * Filters the rate limits for an actor.
		 *
		 * @since 0.2.0
		 *
		 * @param array<string,int> $limits Bucket name => requests per window.
		 * @param Actor             $actor  Server-resolved actor.
		 */
		$filtered = apply_filters( 'woassistcart_ai_rate_limits', $limits, $actor );

		return is_array( $filtered ) ? $filtered : $limits;
	}

	/**
	 * Returns the window length in seconds.
	 *
	 * @since 0.2.0
	 *
	 * @return int
	 */
	public function window(): int {
		return max( 30, $this->settings->get_int( 'rate_limit_window', 300 ) );
	}

	/**
	 * Returns the limit for one bucket.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor  $actor  Server-resolved actor.
	 * @param string $bucket Bucket name.
	 * @return int
	 */
	private function limit_for( Actor $actor, string $bucket ): int {
		$limits = $this->limits( $actor );

		if ( isset( $limits[ $bucket ] ) ) {
			$limit = (int) $limits[ $bucket ];
		} else {
			$limit = isset( $limits['message'] ) ? (int) $limits['message'] : 20;
		}

		// Zero used to mean "unlimited", which disabled the bucket if a filter
		// omitted a name or set 0. Unknown and non-positive limits now fall back
		// to a conservative default instead of admitting every request.
		return max( 1, $limit );
	}

	/**
	 * Reads the current counter state.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor  $actor  Server-resolved actor.
	 * @param string $bucket Bucket name.
	 * @return array{count:int,reset:int}
	 */
	private function state( Actor $actor, string $bucket ): array {
		$stored = $this->cache->get( self::GROUP, $this->key( $actor, $bucket ) );

		if ( ! is_array( $stored ) || ! isset( $stored['count'], $stored['reset'] ) ) {
			return array(
				'count' => 0,
				'reset' => time() + $this->window(),
			);
		}

		return array(
			'count' => (int) $stored['count'],
			'reset' => (int) $stored['reset'],
		);
	}

	/**
	 * Builds the cache key for an actor and bucket.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor  $actor  Server-resolved actor.
	 * @param string $bucket Bucket name.
	 * @return string
	 */
	private function key( Actor $actor, string $bucket ): string {
		return sanitize_key( $bucket ) . ':' . $actor->bucket_key();
	}
}
