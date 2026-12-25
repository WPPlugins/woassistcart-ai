<?php
/**
 * Ask about this product entry points.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Frontend;

use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Product-page button and shortcode that open the assistant on the current product.
 *
 * @since 1.0.8
 */
final class Product_Ask {

	public const TAG       = 'woassistcart-ai-ask';
	public const TAG_ALIAS = 'woassistcart_ai_ask';

	/**
	 * Settings.
	 *
	 * @since 1.0.8
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Renderer.
	 *
	 * @since 1.0.8
	 * @var Widget_Renderer
	 */
	private Widget_Renderer $renderer;

	/**
	 * Floating launcher.
	 *
	 * @since 1.0.8
	 * @var Floating_Launcher
	 */
	private Floating_Launcher $launcher;

	/**
	 * Assets.
	 *
	 * @since 1.0.8
	 * @var \WoassistcartAi\Assets
	 */
	private \WoassistcartAi\Assets $assets;

	/**
	 * Whether a button or shortcode asked for a widget mount this request.
	 *
	 * @since 1.0.8
	 * @var bool
	 */
	private bool $needs_mount = false;

	/**
	 * Constructor.
	 *
	 * @since 1.0.8
	 *
	 * @param Settings          $settings Settings.
	 * @param Widget_Renderer   $renderer Renderer.
	 * @param Floating_Launcher $launcher Launcher.
	 * @param \WoassistcartAi\Assets     $assets   Assets.
	 */
	public function __construct(
		Settings $settings,
		Widget_Renderer $renderer,
		Floating_Launcher $launcher,
		\WoassistcartAi\Assets $assets
	) {
		$this->settings = $settings;
		$this->renderer = $renderer;
		$this->launcher = $launcher;
		$this->assets   = $assets;
	}

	/**
	 * Registers hooks.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render_shortcode' ) );
		add_shortcode( self::TAG_ALIAS, array( $this, 'render_shortcode' ) );
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'render_button' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue' ) );
		add_action( 'wp_footer', array( $this, 'maybe_print_mount' ), 21 );
	}

	/**
	 * Product-page button under Add to cart.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	public function render_button(): void {
		if ( ! $this->enabled() || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product();

		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$this->needs_mount = true;
		$this->assets->enqueue_widget();

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button() escapes every attribute.
		echo $this->button( (int) $product->get_id() );
	}

	/**
	 * Shortcode button.
	 *
	 * @since 1.0.8
	 *
	 * @param array<string,mixed>|string $atts Attributes.
	 * @return string
	 */
	public function render_shortcode( $atts = array() ): string {
		if ( ! $this->enabled() ) {
			return '';
		}

		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		$product_id = absint( $atts['id'] );

		if ( $product_id < 1 && function_exists( 'is_product' ) && is_product() && function_exists( 'wc_get_product' ) ) {
			$product    = wc_get_product();
			$product_id = $product instanceof \WC_Product ? (int) $product->get_id() : 0;
		}

		if ( $product_id < 1 || ! $this->is_visible_product( $product_id ) ) {
			return '';
		}

		$this->needs_mount = true;
		$this->assets->enqueue_widget();

		return $this->button( $product_id );
	}

	/**
	 * Enqueues the widget on product pages when the button is enabled.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	public function maybe_enqueue(): void {
		if ( is_admin() || ! $this->enabled() ) {
			return;
		}

		if ( function_exists( 'is_product' ) && is_product() ) {
			$this->assets->enqueue_widget();
		}
	}

	/**
	 * Prints a floating mount when the launcher itself is off.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	public function maybe_print_mount(): void {
		if ( is_admin() || ! $this->needs_mount ) {
			return;
		}

		if ( $this->launcher->should_render() || Widget_Renderer::inline_rendered() ) {
			return;
		}

		$this->assets->enqueue_widget();

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup() escapes every attribute.
		echo $this->renderer->markup( 'product', 'floating', Widget_Renderer::page_overrides() );
	}

	/**
	 * Whether the ask button is enabled.
	 *
	 * @since 1.0.8
	 *
	 * @return bool
	 */
	private function enabled(): bool {
		return $this->settings->is_enabled( 'widget' ) && $this->settings->get_bool( 'ask_product_enabled', true );
	}

	/**
	 * Button markup.
	 *
	 * @since 1.0.8
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private function button( int $product_id ): string {
		return sprintf(
			'<button type="button" class="woassistcart-ai-ask" data-woassistcart-ai-ask data-product-id="%1$s">%2$s</button>',
			esc_attr( (string) $product_id ),
			esc_html__( 'Ask about this product', 'woassistcart-ai' )
		);
	}

	/**
	 * Whether a product may be discussed.
	 *
	 * @since 1.0.8
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	private function is_visible_product( int $product_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );

		return $product instanceof \WC_Product && 'publish' === $product->get_status();
	}
}
