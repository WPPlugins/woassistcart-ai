<?php
/**
 * Optional floating assistant.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Frontend;

use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Prints a floating launcher in the footer when enabled and no inline chat exists.
 *
 * @since 0.9.0
 */
final class Floating_Launcher {

	/**
	 * Settings.
	 *
	 * @since 0.9.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Renderer.
	 *
	 * @since 0.9.0
	 * @var Widget_Renderer
	 */
	private Widget_Renderer $renderer;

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
	 * @param Settings        $settings Settings.
	 * @param Widget_Renderer $renderer Renderer.
	 * @param \WoassistcartAi\Assets   $assets   Assets.
	 */
	public function __construct( Settings $settings, Widget_Renderer $renderer, \WoassistcartAi\Assets $assets ) {
		$this->settings = $settings;
		$this->renderer = $renderer;
		$this->assets   = $assets;
	}

	/**
	 * Registers footer output.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_footer', array( $this, 'render' ), 20 );
	}

	/**
	 * Prints the floating mount when appropriate.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function render(): void {
		if ( is_admin() || ! $this->should_render() ) {
			return;
		}

		$this->assets->enqueue_widget();

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup() escapes every attribute.
		echo $this->renderer->markup( 'widget', 'floating', Widget_Renderer::page_overrides() );
	}

	/**
	 * Whether the floating bubble should appear.
	 *
	 * @since 0.9.0
	 *
	 * @return bool
	 */
	public function should_render(): bool {
		if ( Widget_Renderer::inline_rendered() ) {
			return false;
		}

		if ( ! $this->settings->is_enabled( 'widget' ) ) {
			return false;
		}

		$appearance = $this->settings->widget_appearance();

		if ( empty( $appearance['floating'] ) ) {
			return false;
		}

		return ( new Widget_Visibility( $this->settings ) )->allows_floating();
	}
}
