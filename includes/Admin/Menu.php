<?php
/**
 * Admin menu.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the plugin's screen under the WooCommerce menu.
 *
 * Living under WooCommerce rather than at the top level is deliberate: this is a
 * WooCommerce extension, and store owners look for it where the rest of their
 * commerce settings are.
 *
 * @since 0.2.0
 */
final class Menu {

	/**
	 * Menu slug.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const PAGE_SLUG = 'woassistcart-ai';

	/**
	 * Capability required to open the screen.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const CAPABILITY = 'manage_woocommerce';

	/**
	 * Settings page renderer.
	 *
	 * @since 0.2.0
	 * @var Settings_Page
	 */
	private Settings_Page $page;

	/**
	 * Resolved page hook suffix.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Settings_Page $page Settings page renderer.
	 */
	public function __construct( Settings_Page $page ) {
		$this->page = $page;
	}

	/**
	 * Registers the menu entry.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		$hook_suffix = add_submenu_page(
			'woocommerce',
			__( 'WoAssistCart AI', 'woassistcart-ai' ),
			__( 'WoAssistCart AI', 'woassistcart-ai' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this->page, 'render' )
		);

		$this->hook_suffix = is_string( $hook_suffix ) ? $hook_suffix : '';
	}

	/**
	 * Returns the page hook suffix, once the menu has been registered.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function get_hook_suffix(): string {
		return $this->hook_suffix;
	}

	/**
	 * Whether the current admin screen is the plugin's own.
	 *
	 * @since 0.2.0
	 *
	 * @param string $hook_suffix Hook suffix passed to `admin_enqueue_scripts`.
	 * @return bool
	 */
	public static function is_plugin_screen( string $hook_suffix ): bool {
		return false !== strpos( $hook_suffix, self::PAGE_SLUG );
	}
}
