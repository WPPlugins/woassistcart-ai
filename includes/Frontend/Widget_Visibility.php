<?php
/**
 * Storefront widget page targeting.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Frontend;

use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether the floating assistant may appear on the current page.
 *
 * Shortcodes still render when a merchant places them on a hidden page.
 *
 * @since 1.0.14
 */
final class Widget_Visibility {

	public const MODE_ALL     = 'all';
	public const MODE_SHOP    = 'shop';
	public const MODE_EXCLUDE = 'exclude';

	/**
	 * Settings.
	 *
	 * @since 1.0.14
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.14
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Allowed page modes.
	 *
	 * @since 1.0.14
	 *
	 * @return string[]
	 */
	public static function modes(): array {
		return array( self::MODE_ALL, self::MODE_SHOP, self::MODE_EXCLUDE );
	}

	/**
	 * Sanitizes a stored or submitted mode.
	 *
	 * @since 1.0.14
	 *
	 * @param mixed $value Raw mode.
	 * @return string
	 */
	public static function sanitize_mode( mixed $value ): string {
		$mode = sanitize_key( (string) $value );

		return in_array( $mode, self::modes(), true ) ? $mode : self::MODE_ALL;
	}

	/**
	 * Whether the floating launcher may appear on this request.
	 *
	 * @since 1.0.14
	 *
	 * @return bool
	 */
	public function allows_floating(): bool {
		if ( $this->settings->get_bool( 'widget_hide_checkout', false ) && $this->is_checkout_surface() ) {
			return false;
		}

		$mode = self::sanitize_mode( $this->settings->get( 'widget_pages', self::MODE_ALL ) );

		if ( self::MODE_SHOP === $mode ) {
			return $this->is_shop_surface();
		}

		if ( self::MODE_EXCLUDE === $mode ) {
			return ! $this->is_excluded_page();
		}

		return true;
	}

	/**
	 * WooCommerce checkout and order-received pages.
	 *
	 * @since 1.0.40
	 *
	 * @return bool
	 */
	public function is_checkout_surface(): bool {
		return function_exists( 'is_checkout' ) && is_checkout();
	}

	/**
	 * WooCommerce catalog and product pages.
	 *
	 * @since 1.0.14
	 *
	 * @return bool
	 */
	public function is_shop_surface(): bool {
		if ( function_exists( 'is_shop' ) && is_shop() ) {
			return true;
		}

		if ( function_exists( 'is_product' ) && is_product() ) {
			return true;
		}

		if ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether the current page ID is on the exclude list.
	 *
	 * @since 1.0.14
	 *
	 * @return bool
	 */
	public function is_excluded_page(): bool {
		$ids = $this->settings->get( 'widget_exclude_page_ids', array() );
		$ids = is_array( $ids ) ? array_map( 'absint', $ids ) : array();
		$id  = $this->current_page_id();

		return $id > 0 && in_array( $id, $ids, true );
	}

	/**
	 * Current WordPress or WooCommerce page ID.
	 *
	 * @since 1.0.14
	 *
	 * @return int
	 */
	private function current_page_id(): int {
		if ( function_exists( 'is_shop' ) && is_shop() && function_exists( 'wc_get_page_id' ) ) {
			return absint( wc_get_page_id( 'shop' ) );
		}

		if ( function_exists( 'is_cart' ) && is_cart() && function_exists( 'wc_get_page_id' ) ) {
			return absint( wc_get_page_id( 'cart' ) );
		}

		if ( function_exists( 'is_checkout' ) && is_checkout() && function_exists( 'wc_get_page_id' ) ) {
			return absint( wc_get_page_id( 'checkout' ) );
		}

		if ( function_exists( 'is_account_page' ) && is_account_page() && function_exists( 'wc_get_page_id' ) ) {
			return absint( wc_get_page_id( 'myaccount' ) );
		}

		if ( function_exists( 'is_front_page' ) && is_front_page() ) {
			$front = absint( get_option( 'page_on_front' ) );

			if ( $front > 0 ) {
				return $front;
			}
		}

		if ( function_exists( 'is_page' ) && is_page() ) {
			return absint( get_queried_object_id() );
		}

		return 0;
	}
}
