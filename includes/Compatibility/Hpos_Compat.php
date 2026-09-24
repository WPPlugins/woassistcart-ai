<?php
/**
 * HPOS compatibility helpers.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Compatibility;

defined( 'ABSPATH' ) || exit;

/**
 * Runtime view of WooCommerce's order storage.
 *
 * The compatibility *declaration* lives in the main plugin file, because
 * `FeaturesUtil::declare_compatibility()` must run inside a
 * `before_woocommerce_init` handler and WooCommerce registers HPOS with a
 * default plugin compatibility of INCOMPATIBLE — a plugin that stays silent is
 * listed as incompatible and can block HPOS for the entire store. This class
 * covers everything after that point: reporting which storage is active, so the
 * system status screen and the order services can adapt.
 *
 * The rules the rest of the plugin follows: never query `wp_posts` or
 * `wp_postmeta` for orders, never call `get_post_meta()` on an order ID, always
 * go through `wc_get_orders()`, `$order->get_meta()` and `$order->save()`, and
 * never assume an order ID is a post ID. The plugin's own tables therefore store
 * `order_id` as a plain unsigned bigint with no foreign-key assumption about
 * `wp_posts`.
 *
 * @since 0.2.0
 */
final class Hpos_Compat {

	/**
	 * WooCommerce feature slug for High-Performance Order Storage.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const FEATURE_HPOS = 'custom_order_tables';

	/**
	 * WooCommerce feature slug for the Cart and Checkout blocks.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const FEATURE_BLOCKS = 'cart_checkout_blocks';

	/**
	 * Whether HPOS is the active order store.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			return false;
		}

		if ( ! method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' ) ) {
			return false;
		}

		return (bool) \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Whether the feature-declaration API is available at all.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public static function can_declare(): bool {
		return class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' );
	}

	/**
	 * Returns a human-readable label for the active order storage.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public static function get_storage_label(): string {
		return self::is_enabled()
			? __( 'High-Performance Order Storage (custom tables)', 'woassistcart-ai' )
			: __( 'Legacy post storage', 'woassistcart-ai' );
	}
}
