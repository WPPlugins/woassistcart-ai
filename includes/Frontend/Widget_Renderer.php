<?php
/**
 * Storefront widget mount markup.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Frontend;

use WoassistcartAi\REST\Abstract_Controller;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Emits a namespaced mount point with no nonce and no product HTML.
 *
 * Page caches may store this markup. The widget fetches a fresh nonce from
 * `GET /woassistcart-ai/v1/config` before any authenticated call.
 *
 * @since 0.9.0
 */
final class Widget_Renderer {

	/**
	 * Whether an inline (shortcode) instance was printed this request.
	 *
	 * @since 0.9.0
	 * @var bool
	 */
	private static bool $inline_rendered = false;

	/**
	 * Settings.
	 *
	 * @since 0.9.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 0.9.0
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Whether a shortcode instance already printed.
	 *
	 * @since 0.9.0
	 *
	 * @return bool
	 */
	public static function inline_rendered(): bool {
		return self::$inline_rendered;
	}

	/**
	 * Widget mount HTML. Contains no nonce, no secrets, and no AI HTML.
	 *
	 * @since 0.9.0
	 *
	 * @param string               $channel   widget|shortcode|product.
	 * @param string               $mode      floating|inline.
	 * @param array<string,mixed>  $overrides Optional rest_root / appearance.
	 * @return string
	 */
	public function markup( string $channel, string $mode = 'inline', array $overrides = array() ): string {
		$channel = in_array( $channel, array( 'widget', 'shortcode', 'product', 'block' ), true ) ? $channel : 'widget';
		$mode    = 'floating' === $mode ? 'floating' : 'inline';

		if ( 'inline' === $mode ) {
			self::$inline_rendered = true;
		}

		$appearance = $this->settings->widget_appearance();

		if ( isset( $overrides['appearance'] ) && is_array( $overrides['appearance'] ) ) {
			$appearance = array_merge( $appearance, $overrides['appearance'] );
		}

		$rest = isset( $overrides['rest_root'] ) && is_string( $overrides['rest_root'] )
			? $overrides['rest_root']
			: rest_url( Abstract_Controller::namespace_name() );

		$accent   = isset( $appearance['accent'] ) ? (string) $appearance['accent'] : '#0073ee';
		$position = isset( $appearance['position'] ) ? (string) $appearance['position'] : 'bottom-right';
		$title    = isset( $appearance['title'] ) ? (string) $appearance['title'] : '';

		if ( ! preg_match( '/^#[0-9a-fA-F]{6}$/', $accent ) ) {
			$accent = '#0073ee';
		}

		if ( 'bottom-left' !== $position ) {
			$position = 'bottom-right';
		}

		$classes = array( 'woassistcart-ai' );

		if ( 'floating' === $mode ) {
			$classes[] = 'woassistcart-ai--floating';
			$classes[] = 'bottom-left' === $position ? 'woassistcart-ai--pos-bottom-left' : 'woassistcart-ai--pos-bottom-right';

			if ( $this->settings->get_bool( 'widget_hide_mobile', false ) ) {
				$classes[] = 'woassistcart-ai--hide-mobile';
			}
		} else {
			$classes[] = 'woassistcart-ai--inline';
		}

		if ( 'on' === ( $appearance['darkMode'] ?? 'off' ) ) {
			$classes[] = 'woassistcart-ai--dark';
		}

		$attrs = sprintf(
			'class="%1$s" data-woassistcart-ai-root data-woassistcart-ai-channel="%2$s" data-woassistcart-ai-mode="%3$s" data-woassistcart-ai-rest="%4$s" data-woassistcart-ai-title="%5$s" style="%6$s"',
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $channel ),
			esc_attr( $mode ),
			esc_url( $rest ),
			esc_attr( $title ),
			esc_attr( self::appearance_style( $appearance, $accent ) )
		);

		$product_id = isset( $overrides['product_id'] ) ? absint( $overrides['product_id'] ) : 0;

		if ( 0 < $product_id ) {
			$attrs .= ' data-woassistcart-ai-product-id="' . esc_attr( (string) $product_id ) . '"';
		}

		$page = isset( $overrides['page'] ) ? sanitize_key( (string) $overrides['page'] ) : '';

		if ( in_array( $page, array( 'product', 'cart' ), true ) ) {
			$attrs .= ' data-woassistcart-ai-page="' . esc_attr( $page ) . '"';
		}

		return '<div ' . $attrs . '></div>';
	}

	/**
	 * Product or cart page hints for the widget mount.
	 *
	 * @since 0.14.0
	 *
	 * @return array<string,mixed>
	 */
	public static function page_overrides(): array {
		$overrides = array();

		if ( function_exists( 'is_product' ) && is_product() && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product();

			if ( $product && is_object( $product ) && method_exists( $product, 'get_id' ) ) {
				$overrides['product_id'] = (int) $product->get_id();
				$overrides['page']       = 'product';
			}
		} elseif ( function_exists( 'is_cart' ) && is_cart() ) {
			$overrides['page'] = 'cart';
		} elseif ( function_exists( 'is_checkout' ) && is_checkout() ) {
			$overrides['page'] = 'cart';
		}

		return $overrides;
	}

	/**
	 * Safe CSS custom properties from appearance colors.
	 *
	 * @since 0.11.0
	 *
	 * @param array<string,mixed> $appearance Appearance.
	 * @param string              $accent     Fallback accent.
	 * @return string
	 */
	private static function appearance_style( array $appearance, string $accent ): string {
		$map = array(
			'--woassistcart-ai-accent'         => $accent,
			'--woassistcart-ai-user'           => $appearance['user'] ?? $accent,
			'--woassistcart-ai-user-text'      => $appearance['userText'] ?? '#ffffff',
			'--woassistcart-ai-assistant'      => $appearance['assistant'] ?? '#ffffff',
			'--woassistcart-ai-assistant-text' => $appearance['assistantText'] ?? '#111111',
			'--woassistcart-ai-send'           => $appearance['send'] ?? $accent,
			'--woassistcart-ai-send-text'      => $appearance['sendText'] ?? '#ffffff',
			'--woassistcart-ai-launcher'       => $appearance['launcher'] ?? $accent,
			'--woassistcart-ai-launcher-icon'  => $appearance['launcherIcon'] ?? '#ffffff',
		);

		$parts = array();

		$dark = 'on' === ( $appearance['darkMode'] ?? 'off' );

		foreach ( $map as $prop => $value ) {
			if ( $dark && '--woassistcart-ai-assistant' === $prop && empty( $appearance['assistantCustom'] ) ) {
				continue;
			}
			if ( $dark && '--woassistcart-ai-assistant-text' === $prop && empty( $appearance['assistantTextCustom'] ) ) {
				continue;
			}

			$hex = Settings::hex_color( $value, '' );
			if ( '' !== $hex ) {
				$parts[] = $prop . ':' . $hex;
			}
		}

		return implode( ';', $parts );
	}
}
