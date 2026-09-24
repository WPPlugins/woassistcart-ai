<?php
/**
 * Storefront UI bootstrap.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Registers shortcode, floating launcher and frontend asset hooks.
 *
 * Independent of Elementor, Divi and the active theme.
 *
 * @since 0.9.0
 */
final class Storefront {

	/**
	 * Shortcode.
	 *
	 * @since 0.9.0
	 * @var Shortcode
	 */
	private Shortcode $shortcode;

	/**
	 * Floating launcher.
	 *
	 * @since 0.9.0
	 * @var Floating_Launcher
	 */
	private Floating_Launcher $launcher;

	/**
	 * Assets.
	 *
	 * @since 0.9.0
	 * @var \WoassistcartAi\Assets
	 */
	private \WoassistcartAi\Assets $assets;

	/**
	 * Constructor.
	 *
	 * @since 0.9.0
	 *
	 * @param Shortcode         $shortcode Shortcode.
	 * @param Floating_Launcher $launcher  Launcher.
	 * @param \WoassistcartAi\Assets     $assets    Assets.
	 */
	public function __construct( Shortcode $shortcode, Floating_Launcher $launcher, \WoassistcartAi\Assets $assets ) {
		$this->shortcode = $shortcode;
		$this->launcher  = $launcher;
		$this->assets    = $assets;
	}

	/**
	 * Registers storefront hooks.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function register(): void {
		$this->assets->register_frontend();
		$this->shortcode->register();
		$this->launcher->register();
	}
}
