<?php
/**
 * Asset registration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi;

use WoassistcartAi\Admin\Menu;
use WoassistcartAi\Admin\Settings_Page;
use WoassistcartAi\REST\Abstract_Controller;
use WoassistcartAi\Security\Nonce_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and enqueues the plugin's assets.
 *
 * Admin CSS loads only on the plugin screen. Storefront CSS/JS load only when
 * the shortcode renders or the floating launcher is enabled.
 *
 * @since 0.2.0
 */
final class Assets {

	/**
	 * Admin stylesheet handle.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const ADMIN_STYLE = 'woassistcart-ai-admin';

	/**
	 * Admin script handle.
	 *
	 * @since 0.6.1
	 * @var string
	 */
	public const ADMIN_SCRIPT = 'woassistcart-ai-admin';

	/**
	 * Storefront stylesheet handle.
	 *
	 * @since 0.9.0
	 * @var string
	 */
	public const WIDGET_STYLE = 'woassistcart-ai-widget';

	/**
	 * Storefront script handle.
	 *
	 * @since 0.9.0
	 * @var string
	 */
	public const WIDGET_SCRIPT = 'woassistcart-ai-widget';

	/**
	 * Settings page, used to localize provider metadata without secrets.
	 *
	 * @since 0.6.1
	 * @var Settings_Page
	 */
	private Settings_Page $page;

	/**
	 * Settings.
	 *
	 * @since 0.9.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Whether frontend handles have been registered.
	 *
	 * @since 0.9.0
	 * @var bool
	 */
	private bool $frontend_registered = false;

	/**
	 * REST nonce manager.
	 *
	 * @since 0.9.1
	 * @var Nonce_Manager
	 */
	private Nonce_Manager $nonces;

	/**
	 * Constructor.
	 *
	 * @since 0.6.1
	 *
	 * @param Settings_Page $page     Settings page.
	 * @param Settings      $settings Settings.
	 * @param Nonce_Manager $nonces   REST nonce manager.
	 */
	public function __construct( Settings_Page $page, Settings $settings, Nonce_Manager $nonces ) {
		$this->page     = $page;
		$this->settings = $settings;
		$this->nonces   = $nonces;
	}

	/**
	 * Registers admin asset hooks.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
	}

	/**
	 * Registers storefront handles and optionally enqueues the floating widget.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function register_frontend(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'on_wp_enqueue_scripts' ) );
	}

	/**
	 * Registers widget assets and enqueues them when the floating launcher is on.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function on_wp_enqueue_scripts(): void {
		$this->register_widget_handles();

		if ( is_admin() ) {
			return;
		}

		$appearance = $this->settings->widget_appearance();

		if ( $this->settings->is_enabled( 'widget' ) && ! empty( $appearance['floating'] ) ) {
			$this->enqueue_widget();
		}
	}

	/**
	 * Enqueues the storefront widget. Safe to call from a shortcode after wp_head.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function enqueue_widget(): void {
		$this->register_widget_handles();

		if ( is_readable( WOASSISTCART_AI_PLUGIN_DIR . 'assets/css/widget.css' ) ) {
			wp_enqueue_style( self::WIDGET_STYLE );
		}

		if ( is_readable( WOASSISTCART_AI_PLUGIN_DIR . 'assets/js/widget.js' ) ) {
			wp_enqueue_script( self::WIDGET_SCRIPT );
		}
	}

	/**
	 * Enqueues admin assets on the plugin's screen only.
	 *
	 * @since 0.2.0
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_admin( string $hook_suffix ): void {
		if ( ! Menu::is_plugin_screen( $hook_suffix ) ) {
			return;
		}

		$style = 'assets/css/admin.css';

		if ( is_readable( WOASSISTCART_AI_PLUGIN_DIR . $style ) ) {
			wp_enqueue_style(
				self::ADMIN_STYLE,
				WOASSISTCART_AI_PLUGIN_URL . $style,
				array(),
				$this->version( $style )
			);
		}

		wp_enqueue_media();

		$script = 'assets/js/admin.js';

		if ( is_readable( WOASSISTCART_AI_PLUGIN_DIR . $script ) ) {
			wp_enqueue_script(
				self::ADMIN_SCRIPT,
				WOASSISTCART_AI_PLUGIN_URL . $script,
				array( 'jquery' ),
				$this->version( $script ),
				true
			);

			wp_localize_script( self::ADMIN_SCRIPT, 'woassistcartAiAdmin', $this->page->script_data() );
		}
	}

	/**
	 * Registers widget style and script handles once.
	 *
	 * Localized data is the REST root plus, for logged-in shoppers, a fresh
	 * `wp_rest` nonce. Guest HTML stays nonce-free so a page cache cannot
	 * freeze a stale value; guests still fetch one from `/config`.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	private function register_widget_handles(): void {
		if ( $this->frontend_registered ) {
			return;
		}

		$this->frontend_registered = true;

		$style = 'assets/css/widget.css';

		if ( is_readable( WOASSISTCART_AI_PLUGIN_DIR . $style ) ) {
			wp_register_style(
				self::WIDGET_STYLE,
				WOASSISTCART_AI_PLUGIN_URL . $style,
				array(),
				$this->version( $style )
			);
		}

		$script = 'assets/js/widget.js';

		if ( is_readable( WOASSISTCART_AI_PLUGIN_DIR . $script ) ) {
			wp_register_script(
				self::WIDGET_SCRIPT,
				WOASSISTCART_AI_PLUGIN_URL . $script,
				array(),
				$this->version( $script ),
				true
			);

			wp_script_add_data( self::WIDGET_SCRIPT, 'strategy', 'defer' );

			$boot = array(
				'restRoot' => esc_url_raw( rest_url( Abstract_Controller::namespace_name() ) ),
			);

			if ( is_user_logged_in() ) {
				$boot['nonce'] = $this->nonces->create();
			}

			wp_localize_script( self::WIDGET_SCRIPT, 'woassistcartAiBoot', $boot );
		}
	}

	/**
	 * Returns a cache-busting version for an asset.
	 *
	 * Uses the file's modification time while debugging so a developer never
	 * chases a stale stylesheet, and the plugin version in production so a
	 * store's CDN can cache it.
	 *
	 * @since 0.2.0
	 *
	 * @param string $relative Path relative to the plugin directory.
	 * @return string
	 */
	private function version( string $relative ): string {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) {
			$mtime = filemtime( WOASSISTCART_AI_PLUGIN_DIR . $relative );

			if ( false !== $mtime ) {
				return (string) $mtime;
			}
		}

		return defined( 'WOASSISTCART_AI_VERSION' ) ? WOASSISTCART_AI_VERSION : '0';
	}
}
