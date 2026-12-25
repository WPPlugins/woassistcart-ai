<?php
/**
 * Shopper wishlist and price-drop watches.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Wishlist;

use WoassistcartAi\Data\Repository\Wishlist_Repository;
use WoassistcartAi\Data\Table_Names;
use WoassistcartAi\Exceptions\Wishlist_Exception;
use WoassistcartAi\Settings;
use WoassistcartAi\WooCommerce\Product_Projector;

defined( 'ABSPATH' ) || exit;

/**
 * Saves products for the current shopper and emails when a watched price drops.
 *
 * Prices come from WooCommerce at save time and again at send time.
 *
 * @since 1.0.23
 */
final class Wishlist_Service {

	/**
	 * Maximum saved products per shopper.
	 *
	 * @since 1.0.23
	 * @var int
	 */
	private const MAX_ITEMS = 30;

	/**
	 * Settings.
	 *
	 * @since 1.0.23
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Rows.
	 *
	 * @since 1.0.23
	 * @var Wishlist_Repository
	 */
	private Wishlist_Repository $items;

	/**
	 * Tables.
	 *
	 * @since 1.0.23
	 * @var Table_Names
	 */
	private Table_Names $tables;

	/**
	 * Catalog visibility.
	 *
	 * @since 1.0.23
	 * @var Product_Projector
	 */
	private Product_Projector $projector;

	/**
	 * Constructor.
	 *
	 * @since 1.0.23
	 *
	 * @param Settings            $settings  Settings.
	 * @param Wishlist_Repository $items     Repository.
	 * @param Table_Names         $tables    Tables.
	 * @param Product_Projector   $projector Projector.
	 */
	public function __construct(
		Settings $settings,
		Wishlist_Repository $items,
		Table_Names $tables,
		Product_Projector $projector
	) {
		$this->settings  = $settings;
		$this->items     = $items;
		$this->tables    = $tables;
		$this->projector = $projector;
	}

	/**
	 * Whether shoppers may use the wishlist.
	 *
	 * @since 1.0.23
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'wishlist_enabled', false );
	}

	/**
	 * Current shopper wishlist with live WooCommerce prices.
	 *
	 * @since 1.0.23
	 *
	 * @return array{enabled:bool,count:int,items:array<int,array<string,mixed>>}
	 */
	public function snapshot(): array {
		if ( ! $this->is_enabled() ) {
			return array(
				'enabled' => false,
				'count'   => 0,
				'items'   => array(),
			);
		}

		$this->boot();
		$owner = $this->owner();
		$items = array();

		foreach ( $this->items->list_owned( $owner['user_id'], $owner['session_key'] ) as $row ) {
			$card = $this->card( $row );

			if ( null !== $card ) {
				$items[] = $card;
			}
		}

		return array(
			'enabled' => true,
			'count'   => count( $items ),
			'items'   => $items,
		);
	}

	/**
	 * Saves a product for the current shopper.
	 *
	 * @since 1.0.23
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID, or 0.
	 * @return array<string,mixed>
	 */
	public function add( int $product_id, int $variation_id = 0 ): array {
		$this->assert_ready();
		$this->boot();

		$target = $this->resolve_product( $product_id, $variation_id );
		$owner  = $this->owner();

		if ( $owner['user_id'] < 1 && '' === $owner['session_key'] ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Wishlist_Exception(
				'Wishlist session is missing.',
				__( 'Reload the page and try again.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$existing = $this->items->find_owned( $owner['user_id'], $owner['session_key'], $product_id, $variation_id );

		if ( is_array( $existing ) ) {
			return array(
				'ok'      => true,
				'already' => true,
				'message' => __( 'This product is already on your wishlist.', 'woassistcart-ai' ),
				'item'    => $this->card( $existing ),
				'wishlist'=> $this->snapshot(),
			);
		}

		if ( $this->items->count_owned( $owner['user_id'], $owner['session_key'] ) >= self::MAX_ITEMS ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Wishlist_Exception(
				'Wishlist is full.',
				__( 'Your wishlist is full. Remove a product and try again.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$id = $this->items->insert_item(
			array(
				'token'        => bin2hex( random_bytes( 32 ) ),
				'session_key'  => $owner['session_key'],
				'user_id'      => $owner['user_id'],
				'product_id'   => $product_id,
				'variation_id' => $variation_id,
				'watch_price'  => wc_format_decimal( (string) $target->get_price(), wc_get_price_decimals() ),
			)
		);

		$row = $this->items->find_owned_id( $id, $owner['user_id'], $owner['session_key'] );

		$card = is_array( $row ) ? $this->card( $row ) : null;

		if ( is_array( $card ) ) {
			do_action( 'woassistcart_ai_wishlist_saved', $card );
		}

		return array(
			'ok'       => true,
			'already'  => false,
			'message'  => __( 'Saved to your wishlist.', 'woassistcart-ai' ),
			'item'     => $card,
			'wishlist' => $this->snapshot(),
		);
	}

	/**
	 * Removes a saved product.
	 *
	 * @since 1.0.23
	 *
	 * @param int $id Row ID.
	 * @return array<string,mixed>
	 */
	public function remove( int $id ): array {
		$this->assert_ready();
		$this->boot();
		$owner = $this->owner();
		$row   = $this->items->find_owned_id( $id, $owner['user_id'], $owner['session_key'] );

		if ( ! is_array( $row ) ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Wishlist_Exception(
				'Wishlist item was not found.',
				__( 'That saved product could not be found.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$this->items->update_row( $id, array( 'status' => 'removed' ) );

		return array(
			'ok'       => true,
			'message'  => __( 'Removed from your wishlist.', 'woassistcart-ai' ),
			'wishlist' => $this->snapshot(),
		);
	}

	/**
	 * Starts a price-drop watch for a saved product.
	 *
	 * @since 1.0.23
	 *
	 * @param int    $id    Row ID.
	 * @param string $email Shopper email.
	 * @return array<string,mixed>
	 */
	public function watch( int $id, string $email ): array {
		$this->assert_ready();
		$this->boot();

		$email = sanitize_email( $email );

		if ( ! is_email( $email ) ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Wishlist_Exception(
				'Wishlist email is invalid.',
				__( 'Enter a valid email address.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$owner = $this->owner();
		$row   = $this->items->find_owned_id( $id, $owner['user_id'], $owner['session_key'] );

		if ( ! is_array( $row ) ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Wishlist_Exception(
				'Wishlist item was not found.',
				__( 'That saved product could not be found.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$target = $this->resolve_product( (int) $row['product_id'], (int) $row['variation_id'] );

		$this->items->update_row(
			$id,
			array(
				'email'       => $email,
				'notify_drop' => 1,
				'watch_price' => wc_format_decimal( (string) $target->get_price(), wc_get_price_decimals() ),
			)
		);

		$fresh = $this->items->find_owned_id( $id, $owner['user_id'], $owner['session_key'] );
		$card  = is_array( $fresh ) ? $this->card( $fresh ) : null;

		if ( is_array( $card ) ) {
			do_action( 'woassistcart_ai_wishlist_watched', $card );
		}

		return array(
			'ok'       => true,
			'message'  => __( 'We’ll email you if this price drops.', 'woassistcart-ai' ),
			'item'     => $card,
			'wishlist' => $this->snapshot(),
		);
	}

	/**
	 * Emails watchers when a product price is lower than the saved price.
	 *
	 * @since 1.0.23
	 *
	 * @param int $product_id Product ID.
	 * @return int Emails sent.
	 */
	public function notify_product( int $product_id ): int {
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->wishlist() ) || $product_id < 1 ) {
			return 0;
		}

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! $product instanceof \WC_Product ) {
			return 0;
		}

		$sent = 0;

		foreach ( $this->items->watching_for_product( $product_id ) as $row ) {
			$variation_id = (int) ( $row['variation_id'] ?? 0 );
			$target       = $variation_id > 0 ? wc_get_product( $variation_id ) : $product;

			if ( ! $target instanceof \WC_Product ) {
				continue;
			}

			$current = (float) $target->get_price();
			$watched = (float) ( $row['watch_price'] ?? 0 );

			if ( $current <= 0 || $watched <= 0 || $current + 0.0001 >= $watched ) {
				continue;
			}

			do_action(
				'woassistcart_ai_wishlist_price_drop',
				array(
					'product_id'   => $product_id,
					'variation_id' => $variation_id,
					'name'         => $target->get_name(),
					'email'        => (string) ( $row['email'] ?? '' ),
					'old_price'    => html_entity_decode( wp_strip_all_tags( wc_price( $watched ) ), ENT_QUOTES, 'UTF-8' ),
					'new_price'    => html_entity_decode( wp_strip_all_tags( wc_price( $current ) ), ENT_QUOTES, 'UTF-8' ),
				)
			);

			if ( $this->mail( (string) ( $row['email'] ?? '' ), $product, $target, $watched, $current, (string) ( $row['token'] ?? '' ) ) ) {
				$this->items->update_row(
					(int) $row['id'],
					array(
						'notify_drop' => 0,
						'watch_price' => wc_format_decimal( (string) $current, wc_get_price_decimals() ),
						'notified_at' => gmdate( 'Y-m-d H:i:s' ),
					)
				);
				++$sent;
			}
		}

		return $sent;
	}

	/**
	 * Checks watched products and sends any due price-drop emails.
	 *
	 * @since 1.0.23
	 *
	 * @return int Emails sent.
	 */
	public function process_due(): int {
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->wishlist() ) ) {
			return 0;
		}

		$sent = 0;

		foreach ( $this->items->watching_product_ids( 50 ) as $product_id ) {
			$sent += $this->notify_product( $product_id );
		}

		return $sent;
	}

	/**
	 * Stops price-drop emails for a token.
	 *
	 * @since 1.0.23
	 *
	 * @param string $token Token.
	 * @return bool
	 */
	public function unsubscribe( string $token ): bool {
		$row = $this->items->find_by_token( $token );

		if ( ! is_array( $row ) ) {
			return false;
		}

		$this->items->update_row(
			(int) $row['id'],
			array( 'notify_drop' => 0 )
		);

		return true;
	}

	/**
	 * Recent rows for admin.
	 *
	 * @since 1.0.23
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function recent(): array {
		if ( ! $this->tables->exists( $this->tables->wishlist() ) ) {
			return array();
		}

		return $this->items->recent( 30 );
	}

	/**
	 * Deletes old removed rows.
	 *
	 * @since 1.0.23
	 *
	 * @param int $limit Maximum rows.
	 * @return int
	 */
	public function purge_expired( int $limit = 500 ): int {
		if ( ! $this->tables->exists( $this->tables->wishlist() ) ) {
			return 0;
		}

		$days = max( 7, min( 365, $this->settings->get_int( 'wishlist_retention_days', 90 ) ) );

		return $this->items->purge_older_than( time() - ( $days * DAY_IN_SECONDS ), $limit );
	}

	/**
	 * Ensures the feature and table are available.
	 *
	 * @since 1.0.23
	 *
	 * @return void
	 */
	private function assert_ready(): void {
		if ( ! $this->is_enabled() || ! $this->tables->exists( $this->tables->wishlist() ) ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Wishlist_Exception(
				'Wishlist is disabled.',
				__( 'The wishlist is not available right now.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Loads the WooCommerce session.
	 *
	 * @since 1.0.23
	 *
	 * @return void
	 */
	private function boot(): void {
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
	}

	/**
	 * Current shopper identity.
	 *
	 * @since 1.0.23
	 *
	 * @return array{user_id:int,session_key:string}
	 */
	private function owner(): array {
		$session_key = '';

		if ( function_exists( 'WC' ) && WC()->session ) {
			$session_key = substr( (string) WC()->session->get_customer_id(), 0, 64 );
		}

		return array(
			'user_id'     => get_current_user_id(),
			'session_key' => $session_key,
		);
	}

	/**
	 * Loads a catalog-visible product or variation.
	 *
	 * @since 1.0.23
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID.
	 * @return \WC_Product
	 */
	private function resolve_product( int $product_id, int $variation_id ): \WC_Product {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! $product instanceof \WC_Product || $product->is_type( 'variation' ) || ! $this->projector->is_catalog_visible( $product ) ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Wishlist_Exception(
				'Wishlist product is not available.',
				__( 'That product cannot be saved.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		if ( $variation_id < 1 ) {
			return $product;
		}

		$variation = wc_get_product( $variation_id );

		if ( ! $variation instanceof \WC_Product || (int) $variation->get_parent_id() !== $product_id ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Wishlist_Exception(
				'Wishlist variation does not belong to the product.',
				__( 'That product cannot be saved.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		return $variation;
	}

	/**
	 * Public card for one saved row.
	 *
	 * @since 1.0.23
	 *
	 * @param array<string,mixed> $row Row.
	 * @return array<string,mixed>|null
	 */
	private function card( array $row ): ?array {
		$product_id   = (int) ( $row['product_id'] ?? 0 );
		$variation_id = (int) ( $row['variation_id'] ?? 0 );
		$product      = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		$target = $variation_id > 0 ? wc_get_product( $variation_id ) : $product;

		if ( ! $target instanceof \WC_Product ) {
			$target = $product;
		}

		$current = (float) $target->get_price();
		$watched = (float) ( $row['watch_price'] ?? 0 );

		return array(
			'id'           => (int) ( $row['id'] ?? 0 ),
			'product_id'   => $product_id,
			'variation_id' => $variation_id,
			'name'         => $target->get_name(),
			'permalink'    => $product->get_permalink(),
			'price'        => html_entity_decode( wp_strip_all_tags( wc_price( $current ) ), ENT_QUOTES, 'UTF-8' ),
			'watch_price'  => html_entity_decode( wp_strip_all_tags( wc_price( $watched ) ), ENT_QUOTES, 'UTF-8' ),
			'watching'     => ! empty( $row['notify_drop'] ),
			'dropped'      => $watched > 0 && $current > 0 && $current + 0.0001 < $watched,
			'email'        => (string) ( $row['email'] ?? '' ),
		);
	}

	/**
	 * Sends one price-drop email.
	 *
	 * @since 1.0.23
	 *
	 * @param string      $email   Recipient.
	 * @param \WC_Product $product Parent product.
	 * @param \WC_Product $target  Product or variation.
	 * @param float       $watched Previous watched price.
	 * @param float       $current Live price.
	 * @param string      $token   Unsubscribe token.
	 * @return bool
	 */
	private function mail( string $email, \WC_Product $product, \WC_Product $target, float $watched, float $current, string $token ): bool {
		$email = sanitize_email( $email );

		if ( ! is_email( $email ) ) {
			return false;
		}

		$subject = trim( (string) $this->settings->get( 'wishlist_subject', '' ) );

		if ( '' === $subject ) {
			$subject = __( 'Price drop', 'woassistcart-ai' );
		}

		$old   = html_entity_decode( wp_strip_all_tags( wc_price( $watched ) ), ENT_QUOTES, 'UTF-8' );
		$new   = html_entity_decode( wp_strip_all_tags( wc_price( $current ) ), ENT_QUOTES, 'UTF-8' );
		$link  = $product->get_permalink();
		$unsub = add_query_arg( 'woassistcart_ai_wishlist_unsubscribe', rawurlencode( $token ), home_url( '/' ) );
		$name  = $target->get_name();

		$html  = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;color:#222;">';
		$html .= '<h1 style="font-size:22px;">' . esc_html__( 'A saved product is now cheaper', 'woassistcart-ai' ) . '</h1>';
		$html .= '<p>' . esc_html( $name ) . ' — ' . esc_html( $old ) . ' → ' . esc_html( $new ) . '</p>';
		$html .= '<p><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:10px 16px;background:#0073ee;color:#fff;text-decoration:none;border-radius:4px;">' . esc_html__( 'View product', 'woassistcart-ai' ) . '</a></p>';
		$html .= '<p style="color:#666;font-size:13px;">' . esc_html__( 'If you did not ask for this alert, you can unsubscribe.', 'woassistcart-ai' ) . ' <a href="' . esc_url( $unsub ) . '">' . esc_html__( 'Unsubscribe', 'woassistcart-ai' ) . '</a></p>';
		$html .= '</div>';

		$from      = sanitize_email( (string) $this->settings->get( 'wishlist_from_email', '' ) );
		$from_name = sanitize_text_field( (string) $this->settings->get( 'wishlist_from_name', '' ) );
		$headers   = array( 'Content-Type: text/html; charset=UTF-8' );

		if ( is_email( $from ) ) {
			$headers[] = 'From: ' . ( '' !== $from_name ? $from_name . ' ' : '' ) . '<' . $from . '>';
		}

		return wp_mail( $email, $subject, $html, $headers );
	}
}
