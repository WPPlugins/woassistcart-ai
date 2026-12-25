<?php
/**
 * Abandoned cart recovery.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recovery;

use WoassistcartAi\Data\Repository\Cart_Recovery_Repository;
use WoassistcartAi\Data\Table_Names;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Captures live WooCommerce carts, emails a restore link, and rebuilds the cart.
 *
 * Product names and prices in the email come from the current catalog. The
 * restore link adds those same product IDs back to the shopper cart.
 *
 * @since 1.0.11
 */
final class Cart_Recovery_Service {

	/**
	 * Settings.
	 *
	 * @since 1.0.11
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Cart rows.
	 *
	 * @since 1.0.11
	 * @var Cart_Recovery_Repository
	 */
	private Cart_Recovery_Repository $carts;

	/**
	 * Tables.
	 *
	 * @since 1.0.11
	 * @var Table_Names
	 */
	private Table_Names $tables;

	/**
	 * Constructor.
	 *
	 * @since 1.0.11
	 *
	 * @param Settings                 $settings Settings.
	 * @param Cart_Recovery_Repository $carts    Cart rows.
	 * @param Table_Names              $tables   Tables.
	 */
	public function __construct( Settings $settings, Cart_Recovery_Repository $carts, Table_Names $tables ) {
		$this->settings = $settings;
		$this->carts    = $carts;
		$this->tables   = $tables;
	}

	/**
	 * Whether recovery is on.
	 *
	 * @since 1.0.11
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'cart_recovery_enabled', false );
	}

	/**
	 * Snapshots the current WooCommerce cart.
	 *
	 * @since 1.0.11
	 *
	 * @param string $email   Known email, if any.
	 * @param bool   $consent Whether the shopper agreed to a reminder.
	 * @return void
	 */
	public function capture( string $email = '', bool $consent = false ): void {
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->cart_recovery() ) ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->session ) {
			return;
		}

		$session_key = (string) WC()->session->get_customer_id();

		if ( '' === $session_key ) {
			return;
		}

		$items = $this->snapshot_items();
		$now   = gmdate( 'Y-m-d H:i:s' );
		$existing = $this->carts->find_by_session( $session_key );
		$user     = wp_get_current_user();
		$user_id  = $user instanceof \WP_User ? (int) $user->ID : 0;

		if ( '' === $email && $user_id > 0 ) {
			$email = (string) $user->user_email;
		}

		if ( '' === $email && is_array( $existing ) ) {
			$email = (string) ( $existing['email'] ?? '' );
		}

		if ( ! $consent && is_array( $existing ) ) {
			$consent = ! empty( $existing['consent'] );
		}

		if ( ! $this->settings->get_bool( 'cart_recovery_require_consent', true ) ) {
			$consent = true;
		}

		if ( array() === $items ) {
			if ( is_array( $existing ) && in_array( (string) ( $existing['status'] ?? '' ), array( 'active', 'emailed' ), true ) ) {
				$this->carts->update_row(
					(int) $existing['id'],
					array(
						'status'           => 'emptied',
						'cart_json'        => '',
						'cart_total'       => '0',
						'last_activity_at' => $now,
					)
				);
			}

			return;
		}

		$status = is_array( $existing ) ? (string) ( $existing['status'] ?? 'active' ) : 'active';

		if ( in_array( $status, array( 'recovered', 'emptied', 'unsubscribed' ), true ) ) {
			$status = 'active';
		}

		$this->carts->upsert(
			array(
				'token'            => is_array( $existing ) && '' !== (string) ( $existing['token'] ?? '' ) ? (string) $existing['token'] : $this->token(),
				'session_key'      => $session_key,
				'user_id'          => $user_id,
				'email'            => sanitize_email( $email ),
				'cart_json'        => wp_json_encode( $items ),
				'cart_total'       => (string) WC()->cart->get_total( 'edit' ),
				'currency'         => function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '',
				'status'           => $status,
				'consent'          => $consent ? 1 : 0,
				'emails_sent'      => is_array( $existing ) ? (int) ( $existing['emails_sent'] ?? 0 ) : 0,
				'last_activity_at' => $now,
				'emailed_at'       => is_array( $existing ) ? (string) ( $existing['emailed_at'] ?? '0000-00-00 00:00:00' ) : '0000-00-00 00:00:00',
				'recovered_at'     => '0000-00-00 00:00:00',
			)
		);
	}

	/**
	 * Marks open carts recovered after checkout.
	 *
	 * @since 1.0.11
	 *
	 * @param int $order_id Order ID.
	 * @return void
	 */
	public function mark_order_recovered( int $order_id ): void {
		if ( ! $this->tables->exists( $this->tables->cart_recovery() ) || $order_id < 1 || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$session_key = '';

		if ( function_exists( 'WC' ) && WC()->session ) {
			$session_key = (string) WC()->session->get_customer_id();
		}

		$this->carts->mark_recovered( (string) $order->get_billing_email(), (int) $order->get_customer_id(), $session_key );
	}

	/**
	 * Sends due recovery emails.
	 *
	 * @since 1.0.11
	 *
	 * @return int Emails sent.
	 */
	public function process_due(): int {
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->cart_recovery() ) ) {
			return 0;
		}

		$minutes = max( 5, min( 10080, $this->settings->get_int( 'cart_recovery_threshold_minutes', 60 ) ) );
		$batch   = max( 1, min( 100, $this->settings->get_int( 'cart_recovery_batch_size', 25 ) ) );
		$idle    = gmdate( 'Y-m-d H:i:s', time() - ( $minutes * MINUTE_IN_SECONDS ) );
		$sent    = 0;

		foreach ( $this->carts->due( $idle, $batch ) as $row ) {
			if ( $this->maybe_send( $row ) ) {
				++$sent;
			}
		}

		return $sent;
	}

	/**
	 * Restores a cart from a recovery token.
	 *
	 * @since 1.0.11
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public function restore( string $token ): bool {
		$row = $this->carts->find_by_token( $token );

		if ( ! is_array( $row ) || ! function_exists( 'WC' ) ) {
			return false;
		}

		if ( in_array( (string) ( $row['status'] ?? '' ), array( 'unsubscribed', 'recovered' ), true ) ) {
			return false;
		}

		$items = json_decode( (string) ( $row['cart_json'] ?? '' ), true );

		if ( ! is_array( $items ) || array() === $items ) {
			return false;
		}

		if ( null === WC()->cart ) {
			wc_load_cart();
		}

		if ( ! WC()->cart ) {
			return false;
		}

		WC()->cart->empty_cart();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$product_id   = (int) ( $item['product_id'] ?? 0 );
			$variation_id = (int) ( $item['variation_id'] ?? 0 );
			$quantity     = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			$variation    = isset( $item['variation'] ) && is_array( $item['variation'] ) ? $item['variation'] : array();
			$product      = wc_get_product( $variation_id > 0 ? $variation_id : $product_id );

			if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
				continue;
			}

			WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation );
		}

		return ! WC()->cart->is_empty();
	}

	/**
	 * Unsubscribes a recovery token.
	 *
	 * @since 1.0.11
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public function unsubscribe( string $token ): bool {
		$row = $this->carts->find_by_token( $token );

		if ( ! is_array( $row ) ) {
			return false;
		}

		$this->carts->update_row(
			(int) $row['id'],
			array( 'status' => 'unsubscribed' )
		);

		return true;
	}

	/**
	 * Sends a test email to an address.
	 *
	 * @since 1.0.11
	 *
	 * @param string $email Recipient.
	 * @return bool
	 */
	public function send_test( string $email ): bool {
		$email = sanitize_email( $email );

		if ( ! is_email( $email ) ) {
			return false;
		}

		$sample = $this->sample_row();

		return $this->mail( $email, $sample, true );
	}

	/**
	 * Preview subject and HTML.
	 *
	 * @since 1.0.11
	 *
	 * @return array{subject:string,html:string}
	 */
	public function preview(): array {
		$mail = $this->compose( $this->sample_row(), true );

		return array(
			'subject' => $mail['subject'],
			'html'    => $mail['html'],
		);
	}

	/**
	 * Recent carts for admin.
	 *
	 * @since 1.0.11
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function recent(): array {
		if ( ! $this->tables->exists( $this->tables->cart_recovery() ) ) {
			return array();
		}

		return $this->carts->recent( 30 );
	}

	/**
	 * Deletes rows older than the retention window.
	 *
	 * @since 1.0.11
	 *
	 * @param int $limit Maximum rows.
	 * @return int
	 */
	public function purge_expired( int $limit = 500 ): int {
		if ( ! $this->tables->exists( $this->tables->cart_recovery() ) ) {
			return 0;
		}

		$days = max( 7, min( 365, $this->settings->get_int( 'cart_recovery_retention_days', 90 ) ) );

		return $this->carts->purge_older_than( time() - ( $days * DAY_IN_SECONDS ), $limit );
	}

	/**
	 * Restore URL for a token.
	 *
	 * @since 1.0.11
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public function restore_url( string $token ): string {
		$redirect = (string) $this->settings->get( 'cart_recovery_redirect', 'cart' );
		$base     = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );

		if ( 'checkout' === $redirect && function_exists( 'wc_get_checkout_url' ) ) {
			$base = wc_get_checkout_url();
		} elseif ( 'custom' === $redirect ) {
			$custom = (string) $this->settings->get( 'cart_recovery_custom_url', '' );
			if ( '' !== $custom ) {
				$base = $custom;
			}
		}

		return add_query_arg( 'woassistcart_ai_recover', rawurlencode( $token ), $base );
	}

	/**
	 * Current cart lines.
	 *
	 * @since 1.0.11
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function snapshot_items(): array {
		$items = array();

		foreach ( WC()->cart->get_cart() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$product_id = (int) ( $row['product_id'] ?? 0 );

			if ( $product_id < 1 ) {
				continue;
			}

			$items[] = array(
				'product_id'   => $product_id,
				'variation_id' => (int) ( $row['variation_id'] ?? 0 ),
				'quantity'     => max( 1, (int) ( $row['quantity'] ?? 1 ) ),
				'variation'    => isset( $row['variation'] ) && is_array( $row['variation'] ) ? $row['variation'] : array(),
			);
		}

		return $items;
	}

	/**
	 * Sends one due email when the row qualifies.
	 *
	 * @since 1.0.11
	 *
	 * @param array<string,mixed> $row Cart row.
	 * @return bool
	 */
	private function maybe_send( array $row ): bool {
		$email = sanitize_email( (string) ( $row['email'] ?? '' ) );

		if ( ! is_email( $email ) ) {
			return false;
		}

		if ( $this->settings->get_bool( 'cart_recovery_require_consent', true ) && empty( $row['consent'] ) ) {
			return false;
		}

		$min = (float) $this->settings->get( 'cart_recovery_min_value', '0' );

		if ( (float) ( $row['cart_total'] ?? 0 ) < $min ) {
			return false;
		}

		$sent     = (int) ( $row['emails_sent'] ?? 0 );
		$allowed  = $this->allowed_emails();
		$campaign = max( 1, min( 30, $this->settings->get_int( 'cart_recovery_campaign_days', 7 ) ) );
		$created  = isset( $row['created_at'] ) ? strtotime( (string) $row['created_at'] . ' UTC' ) : 0;

		if ( $sent >= $allowed || ( $created > 0 && $created < ( time() - ( $campaign * DAY_IN_SECONDS ) ) ) ) {
			return false;
		}

		if ( $sent > 0 ) {
			$delay_hours = 1 === $sent
				? max( 1, $this->settings->get_int( 'cart_recovery_step2_delay_hours', 24 ) )
				: max( 1, $this->settings->get_int( 'cart_recovery_step3_delay_hours', 48 ) );
			$emailed     = isset( $row['emailed_at'] ) ? strtotime( (string) $row['emailed_at'] . ' UTC' ) : 0;

			if ( $emailed > 0 && $emailed > ( time() - ( $delay_hours * HOUR_IN_SECONDS ) ) ) {
				return false;
			}
		}

		if ( ! $this->mail( $email, $row, false ) ) {
			return false;
		}

		$this->carts->update_row(
			(int) $row['id'],
			array(
				'status'      => 'emailed',
				'emails_sent' => $sent + 1,
				'emailed_at'  => gmdate( 'Y-m-d H:i:s' ),
			)
		);

		return true;
	}

	/**
	 * How many emails this campaign may send.
	 *
	 * @since 1.0.11
	 *
	 * @return int
	 */
	private function allowed_emails(): int {
		$max = max( 1, min( 3, $this->settings->get_int( 'cart_recovery_max_emails', 1 ) ) );

		if ( $this->settings->get_bool( 'cart_recovery_step2_enabled', false ) ) {
			$max = max( $max, 2 );
		}

		if ( $this->settings->get_bool( 'cart_recovery_step3_enabled', false ) ) {
			$max = max( $max, 3 );
		}

		return $max;
	}

	/**
	 * Sends one recovery email.
	 *
	 * @since 1.0.11
	 *
	 * @param string              $email Recipient.
	 * @param array<string,mixed> $row   Cart row.
	 * @param bool                $test  Whether this is a test send.
	 * @return bool
	 */
	private function mail( string $email, array $row, bool $test ): bool {
		$mail    = $this->compose( $row, $test );
		$from    = sanitize_email( (string) $this->settings->get( 'cart_recovery_from_email', '' ) );
		$name    = sanitize_text_field( (string) $this->settings->get( 'cart_recovery_from_name', '' ) );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );

		if ( is_email( $from ) ) {
			$headers[] = 'From: ' . ( '' !== $name ? $name . ' ' : '' ) . '<' . $from . '>';
		}

		return wp_mail( $email, $mail['subject'], $mail['html'], $headers );
	}

	/**
	 * Builds subject and HTML from live catalog data.
	 *
	 * @since 1.0.11
	 *
	 * @param array<string,mixed> $row  Cart row.
	 * @param bool                $test Whether this is a preview.
	 * @return array{subject:string,html:string}
	 */
	private function compose( array $row, bool $test ): array {
		$subject = trim( (string) $this->settings->get( 'cart_recovery_subject', '' ) );

		if ( '' === $subject ) {
			$subject = __( 'You left items in your cart', 'woassistcart-ai' );
		}

		if ( $test ) {
			$subject = '[' . __( 'Test', 'woassistcart-ai' ) . '] ' . $subject;
		}

		$header = trim( (string) $this->settings->get( 'cart_recovery_header', '' ) );
		$body   = trim( (string) $this->settings->get( 'cart_recovery_body', '' ) );
		$cta    = trim( (string) $this->settings->get( 'cart_recovery_cta', '' ) );
		$footer = trim( (string) $this->settings->get( 'cart_recovery_footer', '' ) );
		$token  = (string) ( $row['token'] ?? 'preview' );
		$link   = $this->restore_url( $token );
		$unsub  = add_query_arg( 'woassistcart_ai_unsubscribe', rawurlencode( $token ), home_url( '/' ) );

		if ( '' === $header ) {
			$header = __( 'Your cart is waiting', 'woassistcart-ai' );
		}

		if ( '' === $body ) {
			$body = __( 'You added these products and did not finish checkout. Use the button below to restore the cart.', 'woassistcart-ai' );
		}

		if ( '' === $cta ) {
			$cta = __( 'Return to cart', 'woassistcart-ai' );
		}

		if ( '' === $footer ) {
			$footer = __( 'If you did not want this reminder, you can unsubscribe.', 'woassistcart-ai' );
		}

		$items_html = $this->items_html( $row );
		$html       = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#222;">';
		$html      .= '<h1 style="font-size:22px;">' . esc_html( $header ) . '</h1>';
		$html      .= '<p>' . esc_html( $body ) . '</p>';
		$html      .= $items_html;
		$html      .= '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:10px 16px;background:#0073ee;color:#fff;text-decoration:none;border-radius:4px;">' . esc_html( $cta ) . '</a></p>';
		$html      .= '<p style="color:#666;font-size:13px;">' . esc_html( $footer ) . ' <a href="' . esc_url( $unsub ) . '">' . esc_html__( 'Unsubscribe', 'woassistcart-ai' ) . '</a></p>';
		$html      .= '</div>';

		return array(
			'subject' => $subject,
			'html'    => $html,
		);
	}

	/**
	 * Product list HTML from live WooCommerce products.
	 *
	 * @since 1.0.11
	 *
	 * @param array<string,mixed> $row Cart row.
	 * @return string
	 */
	private function items_html( array $row ): string {
		$items = json_decode( (string) ( $row['cart_json'] ?? '' ), true );

		if ( ! is_array( $items ) || array() === $items ) {
			return '';
		}

		$html = '<ul>';

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$product_id   = (int) ( $item['product_id'] ?? 0 );
			$variation_id = (int) ( $item['variation_id'] ?? 0 );
			$quantity     = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			$product      = function_exists( 'wc_get_product' ) ? wc_get_product( $variation_id > 0 ? $variation_id : $product_id ) : null;

			if ( ! $product ) {
				continue;
			}

			$price = html_entity_decode( wp_strip_all_tags( wc_price( (float) $product->get_price() ) ), ENT_QUOTES, 'UTF-8' );
			$html .= '<li>' . esc_html( $product->get_name() ) . ' × ' . esc_html( (string) $quantity ) . ' — ' . esc_html( $price ) . '</li>';
		}

		$html .= '</ul>';

		return $html;
	}

	/**
	 * Sample cart used for preview and test email.
	 *
	 * @since 1.0.11
	 *
	 * @return array<string,mixed>
	 */
	private function sample_row(): array {
		$product_id = 0;
		$products   = function_exists( 'wc_get_products' )
			? wc_get_products(
				array(
					'status' => 'publish',
					'limit'  => 1,
					'return' => 'ids',
				)
			)
			: array();

		if ( isset( $products[0] ) ) {
			$product_id = (int) $products[0];
		}

		return array(
			'token'     => 'preview',
			'cart_json' => wp_json_encode(
				array(
					array(
						'product_id'   => $product_id,
						'variation_id' => 0,
						'quantity'     => 1,
						'variation'    => array(),
					),
				)
			),
		);
	}

	/**
	 * Random restore token.
	 *
	 * @since 1.0.11
	 *
	 * @return string
	 */
	private function token(): string {
		return bin2hex( random_bytes( 32 ) );
	}
}
