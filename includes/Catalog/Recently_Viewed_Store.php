<?php
/**
 * Session recently viewed products.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Catalog;

use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Settings;
use WoassistcartAi\WooCommerce\Cart_Session_Bootstrapper;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers catalog-visible products the shopper opened in this session.
 *
 * @since 1.0.28
 */
final class Recently_Viewed_Store {

	private const SESSION_KEY = 'woassistcart_ai_recently_viewed';
	private const MAX         = 8;

	/**
	 * Settings.
	 *
	 * @since 1.0.28
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Products.
	 *
	 * @since 1.0.28
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Session bootstrapper.
	 *
	 * @since 1.0.28
	 * @var Cart_Session_Bootstrapper
	 */
	private Cart_Session_Bootstrapper $bootstrapper;

	/**
	 * Constructor.
	 *
	 * @since 1.0.28
	 *
	 * @param Settings                   $settings     Settings.
	 * @param Product_Service_Interface  $products     Products.
	 * @param Cart_Session_Bootstrapper  $bootstrapper Session bootstrapper.
	 */
	public function __construct( Settings $settings, Product_Service_Interface $products, Cart_Session_Bootstrapper $bootstrapper ) {
		$this->settings     = $settings;
		$this->products     = $products;
		$this->bootstrapper = $bootstrapper;
	}

	/**
	 * Whether recently viewed is on.
	 *
	 * @since 1.0.28
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'recently_viewed_enabled', false );
	}

	/**
	 * Records the current product page view.
	 *
	 * @since 1.0.28
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'record_current_product' ), 20 );
	}

	/**
	 * Stores the product being viewed.
	 *
	 * @since 1.0.28
	 *
	 * @return void
	 */
	public function record_current_product(): void {
		if ( ! $this->is_enabled() || ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$product_id = get_queried_object_id();

		if ( $product_id > 0 ) {
			$this->remember( $product_id );
		}
	}

	/**
	 * Remembers one catalog-visible product.
	 *
	 * @since 1.0.28
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public function remember( int $product_id ): bool {
		if ( ! $this->is_enabled() || $product_id < 1 ) {
			return false;
		}

		$product = $this->products->get_product( $product_id );

		if ( ! $product ) {
			return false;
		}

		if ( ! $this->bootstrapper->boot() || ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}

		$ids = $this->ids();
		$ids = array_values( array_diff( $ids, array( $product_id ) ) );
		array_unshift( $ids, $product_id );
		$ids = array_slice( $ids, 0, self::MAX );

		WC()->session->set( self::SESSION_KEY, $ids );

		return true;
	}

	/**
	 * Recently viewed product IDs, newest first.
	 *
	 * @since 1.0.28
	 *
	 * @return int[]
	 */
	public function ids(): array {
		if ( ! $this->is_enabled() ) {
			return array();
		}

		if ( ! $this->bootstrapper->boot() || ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}

		$raw = WC()->session->get( self::SESSION_KEY, array() );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$ids = array();

		foreach ( $raw as $id ) {
			$id = absint( $id );

			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}

		return array_slice( array_values( array_unique( $ids ) ), 0, self::MAX );
	}

	/**
	 * Live product cards for the remembered IDs.
	 *
	 * @since 1.0.28
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function cards(): array {
		$ids      = $this->ids();
		$products = $this->products->get_products( $ids );
		$cards    = array();

		foreach ( $ids as $id ) {
			if ( isset( $products[ $id ] ) ) {
				$cards[] = $products[ $id ]->to_card();
			}
		}

		return $cards;
	}
}
