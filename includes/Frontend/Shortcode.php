<?php
/**
 * Storefront shortcode.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * `[woassistcart-ai]` inline chat. `[woassistcart_ai_chat]` is an alias.
 *
 * @since 0.9.0
 */
final class Shortcode {

	public const TAG       = 'woassistcart-ai';
	public const TAG_ALIAS = 'woassistcart_ai_chat';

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
	 * @param Widget_Renderer $renderer Renderer.
	 * @param \WoassistcartAi\Assets   $assets   Assets.
	 */
	public function __construct( Widget_Renderer $renderer, \WoassistcartAi\Assets $assets ) {
		$this->renderer = $renderer;
		$this->assets   = $assets;
	}

	/**
	 * Registers the shortcodes.
	 *
	 * @since 0.9.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
		add_shortcode( self::TAG_ALIAS, array( $this, 'render' ) );
	}

	/**
	 * Renders the inline assistant.
	 *
	 * @since 0.9.0
	 *
	 * @param array<string,mixed>|string $atts Attributes.
	 * @return string
	 */
	public function render( $atts = array() ): string {
		unset( $atts );

		$this->assets->enqueue_widget();

		return $this->renderer->markup( 'shortcode', 'inline', Widget_Renderer::page_overrides() );
	}
}
