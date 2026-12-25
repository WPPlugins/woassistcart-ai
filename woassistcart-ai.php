<?php
/**
 * Plugin Name:          WoAssistCart AI – AI Shopping Assistant & Live Chat for WooCommerce
 * Description:          AI shopping assistant for WooCommerce. The assistant understands customer intent and calls approved tools; WooCommerce remains the single source of truth for products, prices, stock, variations, carts and orders.
 * Version:              1.0.5
 * Requires at least:    6.2
 * Requires PHP:         8.1
 * Author:               wprobust
 * Author URI:           https://wooassistant.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          woassistcart-ai
 * Domain Path:          /languages
 * Requires Plugins:     woocommerce
 *
 * This bootstrap file is intentionally written in conservative PHP syntax so it
 * can be parsed by PHP versions below the plugin's own floor. It must be able to
 * run far enough to tell the site owner *why* the plugin cannot run.
 *
 * @package WoassistcartAi
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'WOASSISTCART_AI_VERSION' ) ) {
	return;
}

define( 'WOASSISTCART_AI_VERSION', '1.0.5' );
define( 'WOASSISTCART_AI_DB_VERSION', 5 );
define( 'WOASSISTCART_AI_PLUGIN_FILE', __FILE__ );
define( 'WOASSISTCART_AI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WOASSISTCART_AI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WOASSISTCART_AI_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WOASSISTCART_AI_MIN_PHP', '8.1' );
define( 'WOASSISTCART_AI_MIN_WP', '6.2' );
define( 'WOASSISTCART_AI_MIN_WC', '8.2' );

/**
 * Renders a plain admin notice before the autoloader is available.
 *
 * @since 0.2.0
 *
 * @param string $message Already-translated, unescaped message text.
 * @return void
 */
function woassistcart_ai_render_bootstrap_notice( $message ) {
	if ( ! is_admin() || ! function_exists( 'current_user_can' ) || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p></div>',
		esc_html__( 'WoAssistCart AI:', 'woassistcart-ai' ),
		esc_html( $message )
	);
}

/*
 * Hard PHP floor. Checked before anything modern is parsed so an unsupported
 * host gets an explanation instead of a fatal error.
 */
if ( version_compare( PHP_VERSION, WOASSISTCART_AI_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			woassistcart_ai_render_bootstrap_notice(
				sprintf(
					/* translators: 1: required PHP version, 2: current PHP version. */
					__( 'requires PHP %1$s or newer. This site runs PHP %2$s, so the plugin has not been loaded.', 'woassistcart-ai' ),
					WOASSISTCART_AI_MIN_PHP,
					PHP_VERSION
				)
			);
		}
	);

	return;
}

/*
 * Autoloading. A Composer autoloader is preferred when the plugin is installed
 * from source; distributed builds fall back to the bundled PSR-4 autoloader so
 * the plugin never depends on `composer install` having been run.
 */
if ( is_readable( WOASSISTCART_AI_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
	require_once WOASSISTCART_AI_PLUGIN_DIR . 'vendor/autoload.php';
}

if ( ! class_exists( 'WoassistcartAi\\Autoloader' ) ) {
	require_once WOASSISTCART_AI_PLUGIN_DIR . 'includes/Autoloader.php';
	WoassistcartAi\Autoloader::register();
}

/*
 * WooCommerce feature compatibility. This must run inside a
 * `before_woocommerce_init` handler or FeaturesUtil refuses the declaration, and
 * the handler has to be registered at include time because WooCommerce fires
 * that hook during its own init.
 *
 * `custom_order_tables` (HPOS) is mandatory: WooCommerce registers it with a
 * default plugin compatibility of INCOMPATIBLE, so silence would flag this
 * plugin as HPOS-incompatible and could block HPOS for the whole store.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WOASSISTCART_AI_PLUGIN_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', WOASSISTCART_AI_PLUGIN_FILE, true );
	}
);

register_activation_hook( WOASSISTCART_AI_PLUGIN_FILE, array( 'WoassistcartAi\\Activator', 'activate' ) );
register_deactivation_hook( WOASSISTCART_AI_PLUGIN_FILE, array( 'WoassistcartAi\\Deactivator', 'deactivate' ) );

/**
 * Boots the plugin once all plugins (including WooCommerce) are loaded.
 *
 * @since 0.2.0
 *
 * @return void
 */
function woassistcart_ai_bootstrap() {
	WoassistcartAi\Plugin::instance()->boot();
}

add_action( 'plugins_loaded', 'woassistcart_ai_bootstrap', 20 );
