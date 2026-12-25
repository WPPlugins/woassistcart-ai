<?php
/**
 * Table name resolution.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the plugin's table names.
 *
 * Names are resolved on every call rather than memoized in a property, because
 * `switch_to_blog()` changes `$wpdb->prefix` underneath us and a cached name
 * would then point at another site's table. Tables are per-site
 * (`$wpdb->prefix`, never `$wpdb->base_prefix`): catalogs, conversations and API
 * spend all belong to one store.
 *
 * @since 0.2.0
 */
final class Table_Names {

	/**
	 * Shared table prefix, after the WordPress prefix.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const PREFIX = 'woassistcart_ai_';

	/**
	 * Unprefixed table slugs.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	private const SLUGS = array(
		'conversations',
		'messages',
		'tool_calls',
		'intents',
		'idempotency',
		'usage',
		'usage_daily',
		'audit',
		'feedback',
		'analytics',
		'cart_recovery',
		'stock_alerts',
		'wishlist',
	);

	/**
	 * Returns the conversations table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function conversations(): string {
		return $this->name( 'conversations' );
	}

	/**
	 * Returns the messages table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function messages(): string {
		return $this->name( 'messages' );
	}

	/**
	 * Returns the tool calls table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function tool_calls(): string {
		return $this->name( 'tool_calls' );
	}

	/**
	 * Returns the staged intents table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function intents(): string {
		return $this->name( 'intents' );
	}

	/**
	 * Returns the idempotency table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function idempotency(): string {
		return $this->name( 'idempotency' );
	}

	/**
	 * Returns the raw usage table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function usage(): string {
		return $this->name( 'usage' );
	}

	/**
	 * Returns the daily usage rollup table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function usage_daily(): string {
		return $this->name( 'usage_daily' );
	}

	/**
	 * Returns the audit table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function audit(): string {
		return $this->name( 'audit' );
	}

	/**
	 * Returns the feedback table name.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function feedback(): string {
		return $this->name( 'feedback' );
	}

	/**
	 * Returns the analytics events table name.
	 *
	 * @since 1.0.10
	 *
	 * @return string
	 */
	public function analytics(): string {
		return $this->name( 'analytics' );
	}

	/**
	 * Returns the cart recovery table name.
	 *
	 * @since 1.0.11
	 *
	 * @return string
	 */
	public function cart_recovery(): string {
		return $this->name( 'cart_recovery' );
	}

	/**
	 * Returns the stock alerts table name.
	 *
	 * @since 1.0.12
	 *
	 * @return string
	 */
	public function stock_alerts(): string {
		return $this->name( 'stock_alerts' );
	}

	/**
	 * Returns the wishlist table name.
	 *
	 * @since 1.0.23
	 *
	 * @return string
	 */
	public function wishlist(): string {
		return $this->name( 'wishlist' );
	}

	/**
	 * Returns every table name owned by the plugin.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	public function all(): array {
		return array_map( array( $this, 'name' ), self::SLUGS );
	}

	/**
	 * Whether a table exists in the database.
	 *
	 * @since 0.2.0
	 *
	 * @param string $table Fully prefixed table name.
	 * @return bool
	 */
	public function exists( string $table ): bool {
		global $wpdb;

		if ( ! in_array( $table, $this->all(), true ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema introspection on our own tables.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );

		return $table === $found;
	}

	/**
	 * Builds one fully prefixed table name.
	 *
	 * @since 0.2.0
	 *
	 * @param string $slug Unprefixed slug.
	 * @return string
	 */
	private function name( string $slug ): string {
		global $wpdb;

		return $wpdb->prefix . self::PREFIX . $slug;
	}
}
