<?php
/**
 * Back-in-stock alert subscriptions and emails.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Stock;

use WoassistcartAi\Data\Repository\Stock_Alert_Repository;
use WoassistcartAi\Data\Table_Names;
use WoassistcartAi\Exceptions\Stock_Alert_Exception;
use WoassistcartAi\Settings;
use WoassistcartAi\WooCommerce\Product_Projector;

defined( 'ABSPATH' ) || exit;

/**
 * Lets shoppers ask for an email when an out-of-stock product returns.
 *
 * Product names, prices and stock come from WooCommerce at send time.
 *
 * @since 1.0.12
 */
final class Stock_Alert_Service {

	/**
	 * Settings.
	 *
	 * @since 1.0.12
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Alert rows.
	 *
	 * @since 1.0.12
	 * @var Stock_Alert_Repository
	 */
	private Stock_Alert_Repository $alerts;

	/**
	 * Tables.
	 *
	 * @since 1.0.12
	 * @var Table_Names
	 */
	private Table_Names $tables;

	/**
	 * Catalog visibility.
	 *
	 * @since 1.0.12
	 * @var Product_Projector
	 */
	private Product_Projector $projector;

	/**
	 * Constructor.
	 *
	 * @since 1.0.12
	 *
	 * @param Settings               $settings  Settings.
	 * @param Stock_Alert_Repository $alerts    Repository.
	 * @param Table_Names            $tables    Tables.
	 * @param Product_Projector      $projector Projector.
	 */
	public function __construct(
		Settings $settings,
		Stock_Alert_Repository $alerts,
		Table_Names $tables,
		Product_Projector $projector
	) {
		$this->settings  = $settings;
		$this->alerts    = $alerts;
		$this->tables    = $tables;
		$this->projector = $projector;
	}

	/**
	 * Whether shoppers may subscribe.
	 *
	 * @since 1.0.12
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'stock_alerts_enabled', false );
	}

	/**
	 * Saves a subscription for an out-of-stock product.
	 *
	 * @since 1.0.12
	 *
	 * @param int    $product_id   Product ID.
	 * @param int    $variation_id Variation ID, or 0.
	 * @param string $email        Shopper email.
	 * @return array{ok:bool,already:bool,message:string}
	 */
	public function subscribe( int $product_id, int $variation_id, string $email ): array {
		// Plain-text REST message; HTML escaping belongs at render boundaries.
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->stock_alerts() ) ) {
			throw new Stock_Alert_Exception(
				'Stock alerts are disabled.',
				__( 'Stock alerts are not available right now.', 'woassistcart-ai' )
			);
		}
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

		$email = sanitize_email( $email );

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		if ( ! is_email( $email ) ) {
			throw new Stock_Alert_Exception(
				'Stock alert email is invalid.',
				__( 'Enter a valid email address.', 'woassistcart-ai' )
			);
		}
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) || ! $this->projector->is_catalog_visible( $product ) ) {
			throw new Stock_Alert_Exception(
				'Stock alert product is not available.',
				__( 'That product cannot receive a stock alert.', 'woassistcart-ai' )
			);
		}
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

		$target = $product;

		if ( $variation_id > 0 ) {
			$variation = wc_get_product( $variation_id );

			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			if ( ! $variation instanceof \WC_Product || (int) $variation->get_parent_id() !== $product_id ) {
				throw new Stock_Alert_Exception(
					'Stock alert variation does not belong to the product.',
					__( 'That product cannot receive a stock alert.', 'woassistcart-ai' )
				);
			}
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

			$target = $variation;
		}

		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		if ( $target->is_in_stock() ) {
			throw new Stock_Alert_Exception(
				'Stock alert requested for an in-stock product.',
				__( 'This product is already in stock.', 'woassistcart-ai' )
			);
		}
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

		$existing = $this->alerts->find_pending( $email, $product_id, $variation_id );

		if ( is_array( $existing ) ) {
			return array(
				'ok'      => true,
				'already' => true,
				'message' => __( 'We’ll email you when this product is back in stock.', 'woassistcart-ai' ),
			);
		}

		$user_id = get_current_user_id();

		$this->alerts->insert_alert(
			array(
				'token'        => bin2hex( random_bytes( 32 ) ),
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'user_id'      => $user_id,
				'email'        => $email,
			)
		);

		do_action(
			'woassistcart_ai_stock_alert_subscribed',
			array(
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'email'        => $email,
			)
		);

		return array(
			'ok'      => true,
			'already' => false,
			'message' => __( 'We’ll email you when this product is back in stock.', 'woassistcart-ai' ),
		);
	}

	/**
	 * Emails pending subscribers when a product is available again.
	 *
	 * @since 1.0.12
	 *
	 * @param int $product_id Product ID.
	 * @return int Emails sent.
	 */
	public function notify_product( int $product_id ): int {
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->stock_alerts() ) || $product_id < 1 ) {
			return 0;
		}

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! $product instanceof \WC_Product ) {
			return 0;
		}

		$sent = 0;

		foreach ( $this->alerts->pending_for_product( $product_id ) as $row ) {
			$variation_id = (int) ( $row['variation_id'] ?? 0 );
			$target       = $variation_id > 0 ? wc_get_product( $variation_id ) : $product;

			if ( ! $target instanceof \WC_Product || ! $target->is_in_stock() ) {
				continue;
			}

			if ( $this->mail( (string) ( $row['email'] ?? '' ), $product, $target, (string) ( $row['token'] ?? '' ) ) ) {
				$this->alerts->update_row(
					(int) $row['id'],
					array(
						'status'      => 'notified',
						'notified_at' => gmdate( 'Y-m-d H:i:s' ),
					)
				);
				++$sent;
			}
		}

		return $sent;
	}

	/**
	 * Checks pending products and sends any due restock emails.
	 *
	 * @since 1.0.12
	 *
	 * @return int Emails sent.
	 */
	public function process_due(): int {
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->stock_alerts() ) ) {
			return 0;
		}

		$sent = 0;

		foreach ( $this->alerts->pending_product_ids( 50 ) as $product_id ) {
			$sent += $this->notify_product( $product_id );
		}

		return $sent;
	}

	/**
	 * Unsubscribes a token.
	 *
	 * @since 1.0.12
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public function unsubscribe( string $token ): bool {
		$row = $this->alerts->find_by_token( $token );

		if ( ! is_array( $row ) ) {
			return false;
		}

		$this->alerts->update_row(
			(int) $row['id'],
			array( 'status' => 'unsubscribed' )
		);

		return true;
	}

	/**
	 * Recent alerts for admin.
	 *
	 * @since 1.0.12
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function recent(): array {
		if ( ! $this->tables->exists( $this->tables->stock_alerts() ) ) {
			return array();
		}

		return $this->alerts->recent( 30 );
	}

	/**
	 * Pending demand for admin.
	 *
	 * @since 1.0.12
	 *
	 * @return array<int,array{product_id:int,waiting:int,name:string}>
	 */
	public function demand(): array {
		if ( ! $this->tables->exists( $this->tables->stock_alerts() ) ) {
			return array();
		}

		$out = array();

		foreach ( $this->alerts->demand( 20 ) as $row ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $row['product_id'] ) : null;
			$out[]   = array(
				'product_id' => $row['product_id'],
				'waiting'    => $row['waiting'],
				'name'       => $product instanceof \WC_Product ? $product->get_name() : (string) $row['product_id'],
			);
		}

		return $out;
	}

	/**
	 * Deletes rows older than the retention window.
	 *
	 * @since 1.0.12
	 *
	 * @param int $limit Maximum rows.
	 * @return int
	 */
	public function purge_expired( int $limit = 500 ): int {
		if ( ! $this->tables->exists( $this->tables->stock_alerts() ) ) {
			return 0;
		}

		$days = max( 7, min( 365, $this->settings->get_int( 'stock_alerts_retention_days', 90 ) ) );

		return $this->alerts->purge_older_than( time() - ( $days * DAY_IN_SECONDS ), $limit );
	}

	/**
	 * Sends one restock email.
	 *
	 * @since 1.0.12
	 *
	 * @param string      $email   Recipient.
	 * @param \WC_Product $product Parent product.
	 * @param \WC_Product $target  Product or variation now in stock.
	 * @param string      $token   Unsubscribe token.
	 * @return bool
	 */
	private function mail( string $email, \WC_Product $product, \WC_Product $target, string $token ): bool {
		$email = sanitize_email( $email );

		if ( ! is_email( $email ) ) {
			return false;
		}

		$subject = trim( (string) $this->settings->get( 'stock_alerts_subject', '' ) );

		if ( '' === $subject ) {
			$subject = __( 'Back in stock', 'woassistcart-ai' );
		}

		$price = html_entity_decode( wp_strip_all_tags( wc_price( (float) $target->get_price() ) ), ENT_QUOTES, 'UTF-8' );
		$link  = $product->get_permalink();
		$unsub = add_query_arg( 'woassistcart_ai_stock_unsubscribe', rawurlencode( $token ), home_url( '/' ) );
		$name  = $target->get_name();

		$html  = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#222;">';
		$html .= '<h1 style="font-size:22px;">' . esc_html__( 'This product is available again', 'woassistcart-ai' ) . '</h1>';
		$html .= '<p>' . esc_html( $name ) . ' — ' . esc_html( $price ) . '</p>';
		$html .= '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:10px 16px;background:#0073ee;color:#fff;text-decoration:none;border-radius:4px;">' . esc_html__( 'View product', 'woassistcart-ai' ) . '</a></p>';
		$html .= '<p style="color:#666;font-size:13px;">' . esc_html__( 'If you did not ask for this alert, you can unsubscribe.', 'woassistcart-ai' ) . ' <a href="' . esc_url( $unsub ) . '">' . esc_html__( 'Unsubscribe', 'woassistcart-ai' ) . '</a></p>';
		$html .= '</div>';

		$from    = sanitize_email( (string) $this->settings->get( 'stock_alerts_from_email', '' ) );
		$from_name = sanitize_text_field( (string) $this->settings->get( 'stock_alerts_from_name', '' ) );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		if ( is_email( $from ) ) {
			$headers[] = 'From: ' . ( '' !== $from_name ? $from_name . ' ' : '' ) . '<' . $from . '>';
		}

		return wp_mail( $email, $subject, $html, $headers );
	}
}
