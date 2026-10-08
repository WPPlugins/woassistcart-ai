<?php
/**
 * Structured storefront UI payload.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Frontend;

use WoassistcartAi\Agent\Agent_Turn;
use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the widget contract from a turn. Never includes HTML.
 *
 * Assistant narrative is plain text. Product cards, order cards, comparison
 * tables and confirmation previews are copied from trusted catalog/cart/order
 * structures, then stripped of tags. The client must render with DOM APIs,
 * not innerHTML.
 *
 * @since 0.9.0
 */
final class Ui_Payload {

	public const SCHEMA = 'assistant_ui.v1';

	/**
	 * Maximum product cards returned to the widget.
	 *
	 * @since 0.9.0
	 * @var int
	 */
	private const MAX_CARDS = 12;

	/**
	 * Sanitizer.
	 *
	 * @since 0.9.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 0.9.0
	 *
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Content_Sanitizer $sanitizer ) {
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Structured UI for one assistant turn.
	 *
	 * @since 0.9.0
	 *
	 * @param Agent_Turn $turn Turn.
	 * @return array<string,mixed>
	 */
	public function from_turn( Agent_Turn $turn ): array {
		$meta = $turn->meta;
		$lang = isset( $meta['language'] ) ? Language_Catalog::sanitize_code( (string) $meta['language'] ) : '';
		$dir  = Language_Catalog::dir( $lang );

		$payload = $this->envelope(
			$turn->status,
			$turn->text,
			$turn->products,
			isset( $meta['comparison'] ) && is_array( $meta['comparison'] ) ? $meta['comparison'] : null,
			$this->confirmation_from_meta( $meta ),
			isset( $meta['cart'] ) && is_array( $meta['cart'] ) ? $meta['cart'] : null,
			$this->orders_from_meta( $meta ),
			$lang,
			$dir
		);

		$examples = $this->search_examples_from_meta( $meta );

		if ( array() !== $examples ) {
			$payload['searchExamples'] = $examples;
		}

		if ( isset( $meta['notice'] ) && 'ai_api' === $meta['notice'] ) {
			$payload['notice'] = 'ai_api';
		}

		return $payload;
	}

	/**
	 * Structured UI for a staged cart confirmation.
	 *
	 * @since 0.9.0
	 *
	 * @param array<string,mixed> $data Broker/tool payload.
	 * @return array<string,mixed>
	 */
	public function from_confirmation( array $data ): array {
		$text = isset( $data['summary'] ) ? (string) $data['summary'] : '';

		if ( '' === $text && isset( $data['message'] ) ) {
			$text = (string) $data['message'];
		}

		$card = isset( $data['card'] ) && is_array( $data['card'] ) ? $data['card'] : null;

		if ( ! $card && isset( $data['cards'][0] ) && is_array( $data['cards'][0] ) ) {
			$card = $data['cards'][0];
		}

		return $this->envelope(
			Agent_Turn::STATUS_AWAITING_CONFIRMATION,
			$text,
			$card ? array( $card ) : array(),
			null,
			$this->normalize_confirmation( $data ),
			null
		);
	}

	/**
	 * Structured cart status for the widget header.
	 *
	 * @since 0.9.0
	 *
	 * @param array<string,mixed> $cart Cart array.
	 * @return array<string,mixed>
	 */
	public function from_cart( array $cart ): array {
		return $this->envelope( 'cart', '', array(), null, null, $cart );
	}

	/**
	 * Comparison table for the widget.
	 *
	 * @since 0.9.0
	 *
	 * @param array<string,mixed> $comparison Comparer output.
	 * @return array<string,mixed>
	 */
	public function from_comparison( array $comparison ): array {
		$normalized = $this->normalize_comparison( $comparison );

		return $this->envelope(
			'comparison',
			'',
			isset( $comparison['cards'] ) && is_array( $comparison['cards'] ) ? $comparison['cards'] : array(),
			$normalized,
			null,
			null
		);
	}

	/**
	 * Shared envelope. There is no `html` key on purpose.
	 *
	 * @since 0.9.0
	 *
	 * @param string                    $status       Status.
	 * @param string                    $text         Assistant text.
	 * @param array<int,mixed>          $products     Product-like rows.
	 * @param array<string,mixed>|null  $comparison   Comparison.
	 * @param array<string,mixed>|null  $confirmation Confirmation.
	 * @param array<string,mixed>|null  $cart         Cart.
	 * @param array<int,mixed>          $orders       Orders.
	 * @param string                    $lang         Allow-listed response language.
	 * @param string                    $dir          ltr or rtl.
	 * @return array<string,mixed>
	 */
	private function envelope(
		string $status,
		string $text,
		array $products,
		?array $comparison,
		?array $confirmation,
		?array $cart,
		array $orders = array(),
		string $lang = '',
		string $dir = 'ltr'
	): array {
		$lang    = Language_Catalog::sanitize_code( $lang );
		$dir     = 'rtl' === $dir ? 'rtl' : 'ltr';
		$payload = array(
			'_schema'      => self::SCHEMA,
			'status'       => $this->sanitizer->sanitize( $status, 40 ),
			'text'         => $this->plain_text( $text, 4000 ),
			'lang'         => $lang,
			'dir'          => $dir,
			'products'     => $this->product_cards( $products ),
			'orders'       => $this->order_cards( $orders ),
			'comparison'   => $comparison ? $this->normalize_comparison( $comparison ) : null,
			'confirmation' => $confirmation,
			'cart'         => $cart ? $this->normalize_cart( $cart ) : null,
		);

		unset( $payload['html'] );

		return $payload;
	}

	/**
	 * Clickable catalog search example phrases from turn meta.
	 *
	 * @since 0.16.2
	 *
	 * @param array<string,mixed> $meta Turn meta.
	 * @return string[]
	 */
	private function search_examples_from_meta( array $meta ): array {
		if ( empty( $meta['search_examples'] ) || ! is_array( $meta['search_examples'] ) ) {
			return array();
		}

		$out = array();

		foreach ( $meta['search_examples'] as $example ) {
			$text = $this->plain_text( is_string( $example ) ? $example : '', 120 );

			if ( '' === $text ) {
				continue;
			}

			$out[] = $text;

			if ( count( $out ) >= 4 ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Confirmation from turn meta.
	 *
	 * @since 0.9.0
	 *
	 * @param array<string,mixed> $meta Meta.
	 * @return array<string,mixed>|null
	 */
	private function confirmation_from_meta( array $meta ): ?array {
		$source = array();

		if ( isset( $meta['confirmation'] ) && is_array( $meta['confirmation'] ) ) {
			$source = $meta['confirmation'];
		}

		if ( isset( $meta['intent_uuid'] ) ) {
			$source['intent_uuid'] = $meta['intent_uuid'];
		}

		$normalized = $this->normalize_confirmation( $source );

		return $normalized;
	}

	/**
	 * Display-only confirmation. Tool arguments stay on the server.
	 *
	 * @since 0.9.0
	 *
	 * @param array<string,mixed> $data Raw confirmation.
	 * @return array<string,mixed>|null
	 */
	private function normalize_confirmation( array $data ): ?array {
		$uuid = isset( $data['intent_uuid'] ) ? strtolower( (string) $data['intent_uuid'] ) : '';

		if ( '' === $uuid || ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid ) ) {
			return null;
		}

		$card = isset( $data['card'] ) && is_array( $data['card'] ) ? $this->normalize_card( $data['card'] ) : null;

		if ( ! $card && isset( $data['cards'][0] ) && is_array( $data['cards'][0] ) ) {
			$card = $this->normalize_card( $data['cards'][0] );
		}

		$summary = isset( $data['summary'] ) ? $this->plain_text( (string) $data['summary'], 240 ) : '';

		if ( '' === $summary && isset( $data['message'] ) ) {
			$summary = $this->plain_text( (string) $data['message'], 240 );
		}

		return array(
			'intent_uuid' => $uuid,
			'tool'        => $this->sanitizer->sanitize( isset( $data['tool'] ) ? (string) $data['tool'] : 'add_to_cart', 40 ),
			'summary'     => $summary,
			'expires_in'  => isset( $data['expires_in'] ) ? max( 0, (int) $data['expires_in'] ) : 0,
			'card'        => $card,
		);
	}

	/**
	 * Product cards from mixed tool evidence.
	 *
	 * @since 0.9.0
	 *
	 * @param array<int,mixed> $products Products.
	 * @return array<int,array<string,mixed>>
	 */
	private function product_cards( array $products ): array {
		$out  = array();
		$seen = array();

		foreach ( $products as $product ) {
			if ( ! is_array( $product ) ) {
				continue;
			}

			$card = $this->normalize_card( $product );

			if ( ! $card ) {
				continue;
			}

			$id = (int) $card['id'];

			if ( isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;
			$out[]       = $card;

			if ( self::MAX_CARDS <= count( $out ) ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Public product-card sanitizer for recommendation REST blocks.
	 *
	 * @since 0.14.0
	 *
	 * @param mixed $products Product rows.
	 * @return array<int,array<string,mixed>>
	 */
	public function cards_from_products( mixed $products ): array {
		return is_array( $products ) ? $this->product_cards( $products ) : array();
	}

	/**
	 * One trusted product card. No HTML fields.
	 *
	 * @since 0.9.0
	 *
	 * @param array<string,mixed> $product Product-like row.
	 * @return array<string,mixed>|null
	 */
	private function normalize_card( array $product ): ?array {
		$id = 0;

		if ( isset( $product['id'] ) ) {
			$id = (int) $product['id'];
		} elseif ( isset( $product['product_id'] ) ) {
			$id = (int) $product['product_id'];
		}

		if ( 1 > $id ) {
			return null;
		}

		$name = isset( $product['name'] ) ? $this->plain_text( (string) $product['name'], 160 ) : '';

		if ( '' === $name ) {
			return null;
		}

		$price = $this->plain_price( $product['price'] ?? null );
		$type  = isset( $product['type'] ) ? $this->sanitizer->sanitize( (string) $product['type'], 32 ) : '';

		$card = array(
			'_schema'      => 'product_card.v1',
			'id'           => $id,
			'product_id'   => isset( $product['product_id'] ) ? (int) $product['product_id'] : $id,
			'variation_id' => isset( $product['variation_id'] ) ? (int) $product['variation_id'] : 0,
			'ref'          => $this->sanitizer->sanitize( isset( $product['ref'] ) ? (string) $product['ref'] : '', 64 ),
			'name'         => $name,
			'type'         => $type,
			'permalink'    => $this->safe_url( isset( $product['permalink'] ) ? (string) $product['permalink'] : '' ),
			'image_url'    => $this->safe_url( isset( $product['image_url'] ) ? (string) $product['image_url'] : '' ),
			'price'        => $price,
			'stock_status' => $this->sanitizer->sanitize( isset( $product['stock_status'] ) ? (string) $product['stock_status'] : '', 32 ),
			'in_stock'     => ! empty( $product['in_stock'] ) || ( isset( $product['stock_status'] ) && 'instock' === $product['stock_status'] ),
			'on_sale'      => ! empty( $product['on_sale'] ),
			'purchasable'  => ! array_key_exists( 'purchasable', $product ) || ! empty( $product['purchasable'] ),
		);

		if ( isset( $product['stock_quantity'] ) && is_numeric( $product['stock_quantity'] ) ) {
			$card['stock_quantity'] = max( 0, (int) $product['stock_quantity'] );
		}

		if ( isset( $product['reason'] ) && is_string( $product['reason'] ) && '' !== $product['reason'] ) {
			$card['reason'] = $this->plain_text( $product['reason'], 160 );
		}

		$kind = isset( $product['recommendation_kind'] ) ? sanitize_key( (string) $product['recommendation_kind'] ) : '';

		if ( in_array( $kind, array( 'upsell', 'cross_sell', 'smart' ), true ) ) {
			$card['recommendation_kind'] = $kind;
		}

		if ( isset( $product['quantity'] ) ) {
			$card['quantity'] = max( 0, (int) $product['quantity'] );
		}

		if ( isset( $product['cart_item_key'] ) && is_string( $product['cart_item_key'] ) && 1 === preg_match( '/^[a-zA-Z0-9]{16,64}$/', $product['cart_item_key'] ) ) {
			$card['cart_item_key'] = $product['cart_item_key'];
		}

		if ( isset( $product['attributes'] ) && is_array( $product['attributes'] ) ) {
			$labels = array();

			foreach ( $product['attributes'] as $attribute ) {
				if ( ! is_scalar( $attribute ) ) {
					continue;
				}

				$label = $this->plain_text( (string) $attribute, 80 );

				if ( '' === $label ) {
					continue;
				}

				$labels[] = $label;

				if ( 6 <= count( $labels ) ) {
					break;
				}
			}

			if ( array() !== $labels ) {
				$card['attribute_labels'] = $labels;
			}
		}

		if ( isset( $product['regular_price'] ) ) {
			$regular = $this->plain_price( $product['regular_price'] );

			if ( '' !== $regular ) {
				$card['regular_price'] = $regular;
			}
		}

		return $card;
	}

	/**
	 * Comparison table from catalog fields only.
	 *
	 * @since 0.9.0
	 *
	 * @param array<string,mixed> $comparison Raw comparison.
	 * @return array<string,mixed>|null
	 */
	private function normalize_comparison( array $comparison ): ?array {
		$cards = array();

		if ( isset( $comparison['cards'] ) && is_array( $comparison['cards'] ) ) {
			foreach ( $comparison['cards'] as $card ) {
				if ( is_array( $card ) ) {
					$normalized = $this->normalize_card( $card );

					if ( $normalized ) {
						$cards[] = $normalized;
					}
				}
			}
		}

		$rows = array();

		if ( isset( $comparison['rows'] ) && is_array( $comparison['rows'] ) ) {
			foreach ( $comparison['rows'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}

				$values = array();

				if ( isset( $row['values'] ) && is_array( $row['values'] ) ) {
					foreach ( $row['values'] as $value ) {
						$values[] = $this->plain_text( (string) $value, 160 );
					}
				}

				$rows[] = array(
					'key'         => $this->sanitizer->sanitize( isset( $row['key'] ) ? (string) $row['key'] : '', 40 ),
					'label'       => $this->plain_text( isset( $row['label'] ) ? (string) $row['label'] : '', 80 ),
					'values'      => $values,
					'differs'     => ! empty( $row['differs'] ),
					'unavailable' => ! empty( $row['unavailable'] ),
				);
			}
		}

		if ( array() === $cards && array() === $rows ) {
			return null;
		}

		return array(
			'cards'       => $cards,
			'rows'        => $rows,
			'omitted'     => isset( $comparison['omitted'] ) ? max( 0, (int) $comparison['omitted'] ) : 0,
			'unavailable' => isset( $comparison['unavailable'] ) && is_array( $comparison['unavailable'] )
				? array_values(
					array_map(
						fn( $key ): string => $this->sanitizer->sanitize( (string) $key, 40 ),
						$comparison['unavailable']
					)
				)
				: array(),
		);
	}

	/**
	 * Cart status for the widget.
	 *
	 * @since 0.9.0
	 *
	 * @param array<string,mixed> $cart Raw cart.
	 * @return array<string,mixed>|null
	 */
	private function normalize_cart( array $cart ): ?array {
		if ( ! isset( $cart['item_count'] ) && ! isset( $cart['totals'] ) && ! isset( $cart['cards'] ) ) {
			return null;
		}

		$cards = array();

		if ( isset( $cart['cards'] ) && is_array( $cart['cards'] ) ) {
			foreach ( $cart['cards'] as $card ) {
				if ( is_array( $card ) ) {
					$normalized = $this->normalize_card( $card );

					if ( $normalized ) {
						$cards[] = $normalized;
					}
				}
			}
		}

		$total = $this->formatted_total( $cart['totals']['total'] ?? null );
		$subtotal = $this->formatted_total( $cart['totals']['subtotal'] ?? null );

		return array(
			'item_count'   => isset( $cart['item_count'] ) ? max( 0, (int) $cart['item_count'] ) : 0,
			'subtotal'     => $subtotal,
			'total'        => $total,
			'checkout_url' => $this->safe_url( isset( $cart['checkout_url'] ) ? (string) $cart['checkout_url'] : '' ),
			'cart_url'     => $this->safe_url( isset( $cart['cart_url'] ) ? (string) $cart['cart_url'] : '' ),
			'cards'        => $cards,
		);
	}

	/**
	 * Formatted money from a totals row.
	 *
	 * @since 0.15.0
	 *
	 * @param mixed $value Totals field.
	 * @return string
	 */
	private function formatted_total( mixed $value ): string {
		if ( is_array( $value ) && isset( $value['formatted'] ) ) {
			return $this->plain_text( (string) $value['formatted'], 40 );
		}

		if ( is_string( $value ) ) {
			return $this->plain_text( $value, 40 );
		}

		return '';
	}

	/**
	 * Orders from turn meta. Accepts one order or a list.
	 *
	 * @since 0.10.1
	 *
	 * @param array<string,mixed> $meta Meta.
	 * @return array<int,array<string,mixed>>
	 */
	private function orders_from_meta( array $meta ): array {
		$rows = array();

		if ( isset( $meta['order'] ) && is_array( $meta['order'] ) ) {
			$rows[] = $meta['order'];
		}

		if ( isset( $meta['orders'] ) && is_array( $meta['orders'] ) ) {
			foreach ( $meta['orders'] as $row ) {
				if ( is_array( $row ) ) {
					$rows[] = $row;
				}
			}
		}

		return $rows;
	}

	/**
	 * Display-only order cards. No billing PII.
	 *
	 * @since 0.10.1
	 *
	 * @param array<int,mixed> $orders Orders.
	 * @return array<int,array<string,mixed>>
	 */
	private function order_cards( array $orders ): array {
		$out  = array();
		$seen = array();

		foreach ( $orders as $order ) {
			if ( ! is_array( $order ) ) {
				continue;
			}

			$card = $this->normalize_order( $order );

			if ( ! $card ) {
				continue;
			}

			$id = (int) $card['id'];

			if ( isset( $seen[ $id ] ) ) {
				continue;
			}

			$seen[ $id ] = true;
			$out[]       = $card;

			if ( 8 <= count( $out ) ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * One trusted order card.
	 *
	 * @since 0.10.1
	 *
	 * @param array<string,mixed> $order Order-like row.
	 * @return array<string,mixed>|null
	 */
	private function normalize_order( array $order ): ?array {
		$id = isset( $order['id'] ) ? (int) $order['id'] : 0;

		if ( 1 > $id ) {
			return null;
		}

		$number = isset( $order['number'] ) ? $this->plain_text( (string) $order['number'], 40 ) : '';

		if ( '' === $number ) {
			$number = (string) $id;
		}

		$items = array();

		if ( isset( $order['items'] ) && is_array( $order['items'] ) ) {
			foreach ( $order['items'] as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$name = isset( $item['name'] ) ? $this->plain_text( (string) $item['name'], 160 ) : '';

				if ( '' === $name ) {
					continue;
				}

				$line = array(
					'name'     => $name,
					'quantity' => isset( $item['quantity'] ) ? max( 1, (int) $item['quantity'] ) : 1,
					'total'    => $this->plain_price( $item['total'] ?? null ),
				);

				$items[] = $line;

				if ( 20 <= count( $items ) ) {
					break;
				}
			}
		}

		$shipping = null;

		if ( isset( $order['shipping'] ) && is_array( $order['shipping'] ) ) {
			$ship = $order['shipping'];
			$shipping = array(
				'method'   => $this->plain_text( isset( $ship['method'] ) ? (string) $ship['method'] : '', 80 ),
				'city'     => $this->plain_text( isset( $ship['city'] ) ? (string) $ship['city'] : '', 80 ),
				'state'    => $this->plain_text( isset( $ship['state'] ) ? (string) $ship['state'] : '', 40 ),
				'postcode' => $this->plain_text( isset( $ship['postcode'] ) ? (string) $ship['postcode'] : '', 24 ),
				'country'  => $this->plain_text( isset( $ship['country'] ) ? (string) $ship['country'] : '', 40 ),
			);
		}

		$tracking = null;

		if ( isset( $order['tracking'] ) && is_array( $order['tracking'] ) ) {
			$track = $order['tracking'];
			$url   = $this->safe_url( isset( $track['url'] ) ? (string) $track['url'] : '' );
			$tracking = array(
				'provider' => $this->plain_text( isset( $track['provider'] ) ? (string) $track['provider'] : '', 80 ),
				'number'   => $this->plain_text( isset( $track['number'] ) ? (string) $track['number'] : '', 80 ),
				'url'      => $url,
			);

			if ( '' === $tracking['provider'] && '' === $tracking['number'] && '' === $tracking['url'] ) {
				$tracking = null;
			}
		}

		return array(
			'_schema'        => 'order_card.v1',
			'id'             => $id,
			'number'         => $number,
			'status'         => $this->sanitizer->sanitize( isset( $order['status'] ) ? (string) $order['status'] : '', 40 ),
			'status_label'   => $this->plain_text( isset( $order['status_label'] ) ? (string) $order['status_label'] : '', 80 ),
			'date_created'   => $this->plain_text( isset( $order['date_created'] ) ? (string) $order['date_created'] : '', 40 ),
			'payment_status' => $this->sanitizer->sanitize( isset( $order['payment_status'] ) ? (string) $order['payment_status'] : '', 32 ),
			'payment_method' => $this->plain_text( isset( $order['payment_method'] ) ? (string) $order['payment_method'] : '', 80 ),
			'total'          => $this->plain_price( $order['total'] ?? null ),
			'items'          => $items,
			'shipping'       => $shipping,
			'tracking'       => $tracking,
		);
	}

	/**
	 * Strips tags and control characters from assistant or catalog text.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text  Text.
	 * @param int    $limit Cap.
	 * @return string
	 */
	private function plain_text( string $text, int $limit ): string {
		$text = $this->sanitizer->strip_controls( $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = (string) preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = trim( $text );

		if ( mb_strlen( $text ) > $limit ) {
			$text = rtrim( mb_substr( $text, 0, $limit - 1 ) ) . '…';
		}

		return $text;
	}

	/**
	 * Formatted price from a string or Money array.
	 *
	 * @since 0.9.0
	 *
	 * @param mixed $price Price.
	 * @return string|null
	 */
	private function plain_price( mixed $price ): ?string {
		if ( is_string( $price ) && '' !== $price ) {
			$clean = $this->plain_text( $price, 40 );

			return '' === $clean ? null : $clean;
		}

		if ( is_array( $price ) && isset( $price['formatted'] ) ) {
			$clean = $this->plain_text( (string) $price['formatted'], 40 );

			return '' === $clean ? null : $clean;
		}

		return null;
	}

	/**
	 * Allows only http(s) URLs.
	 *
	 * @since 0.9.0
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function safe_url( string $url ): string {
		$url = esc_url_raw( $url );

		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}

		return $url;
	}
}
