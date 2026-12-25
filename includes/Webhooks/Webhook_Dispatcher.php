<?php
/**
 * Outbound Zapier, Make and n8n webhooks.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Webhooks;

use WoassistcartAi\Security\Url_Validator;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Posts signed JSON events to a merchant webhook URL.
 *
 * Failures stay in the delivery log. Shopper requests never fail because a
 * webhook endpoint is down.
 *
 * @since 1.0.24
 */
final class Webhook_Dispatcher {

	public const LOG_OPTION = 'woassistcart_ai_webhook_log';

	public const EVENT_TEST                 = 'webhook.test';
	public const EVENT_CONVERSATION_STARTED = 'conversation.started';
	public const EVENT_HANDOFF              = 'handoff.requested';
	public const EVENT_LEAD                 = 'lead.captured';
	public const EVENT_LIVE_CHAT            = 'live_chat.started';
	public const EVENT_CHECKOUT             = 'checkout.placed';
	public const EVENT_WISHLIST_SAVED       = 'wishlist.saved';
	public const EVENT_WISHLIST_WATCHED     = 'wishlist.watched';
	public const EVENT_PRICE_DROP           = 'wishlist.price_drop';
	public const EVENT_STOCK_ALERT          = 'stock_alert.subscribed';
	public const EVENT_FEEDBACK             = 'feedback.received';
	public const EVENT_UNANSWERED           = 'unanswered';
	public const EVENT_ORDER_REQUEST        = 'order_request.received';

	/**
	 * Settings.
	 *
	 * @since 1.0.24
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * URL guard.
	 *
	 * @since 1.0.24
	 * @var Url_Validator
	 */
	private Url_Validator $urls;

	/**
	 * Constructor.
	 *
	 * @since 1.0.24
	 *
	 * @param Settings      $settings Settings.
	 * @param Url_Validator $urls     URL validator.
	 */
	public function __construct( Settings $settings, Url_Validator $urls ) {
		$this->settings = $settings;
		$this->urls     = $urls;
	}

	/**
	 * Event labels for the settings screen.
	 *
	 * @since 1.0.24
	 *
	 * @return array<string,string>
	 */
	public static function event_labels(): array {
		return array(
			self::EVENT_CONVERSATION_STARTED => __( 'Conversation started', 'woassistcart-ai' ),
			self::EVENT_HANDOFF              => __( 'Shopper asked for a person', 'woassistcart-ai' ),
			self::EVENT_LEAD                 => __( 'Lead captured', 'woassistcart-ai' ),
			self::EVENT_LIVE_CHAT            => __( 'Live chat started', 'woassistcart-ai' ),
			self::EVENT_CHECKOUT             => __( 'In-chat order placed', 'woassistcart-ai' ),
			self::EVENT_WISHLIST_SAVED       => __( 'Product saved to wishlist', 'woassistcart-ai' ),
			self::EVENT_WISHLIST_WATCHED     => __( 'Price-drop watch started', 'woassistcart-ai' ),
			self::EVENT_PRICE_DROP           => __( 'Watched price dropped', 'woassistcart-ai' ),
			self::EVENT_STOCK_ALERT          => __( 'Back-in-stock alert saved', 'woassistcart-ai' ),
			self::EVENT_FEEDBACK             => __( 'Shopper rated an answer', 'woassistcart-ai' ),
			self::EVENT_UNANSWERED           => __( 'Question left unanswered', 'woassistcart-ai' ),
			self::EVENT_ORDER_REQUEST        => __( 'Cancel or refund request', 'woassistcart-ai' ),
		);
	}

	/**
	 * Default events sent when the merchant has not chosen a list.
	 *
	 * @since 1.0.24
	 *
	 * @return string[]
	 */
	public static function default_events(): array {
		return array(
			self::EVENT_HANDOFF,
			self::EVENT_LEAD,
			self::EVENT_LIVE_CHAT,
			self::EVENT_CHECKOUT,
			self::EVENT_WISHLIST_SAVED,
			self::EVENT_WISHLIST_WATCHED,
			self::EVENT_PRICE_DROP,
			self::EVENT_STOCK_ALERT,
			self::EVENT_FEEDBACK,
			self::EVENT_UNANSWERED,
			self::EVENT_ORDER_REQUEST,
		);
	}

	/**
	 * Whether outbound webhooks are on and a URL is saved.
	 *
	 * @since 1.0.24
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'webhook_enabled', false )
			&& '' !== $this->settings->get_string( 'webhook_url', '' );
	}

	/**
	 * Sends one event when it is enabled.
	 *
	 * @since 1.0.24
	 *
	 * @param string               $event Event name.
	 * @param array<string,mixed>  $data  Event payload.
	 * @return bool Whether the endpoint accepted the delivery.
	 */
	public function emit( string $event, array $data = array() ): bool {
		$event = sanitize_text_field( $event );

		if ( self::EVENT_TEST !== $event && ( ! $this->is_enabled() || ! $this->event_enabled( $event ) ) ) {
			return false;
		}

		if ( self::EVENT_TEST === $event && ! $this->is_enabled() ) {
			return false;
		}

		return $this->deliver( $event, $data );
	}

	/**
	 * Recent delivery rows, newest first.
	 *
	 * @since 1.0.24
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function recent(): array {
		$rows = get_option( self::LOG_OPTION, array() );

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	/**
	 * Whether this event is selected.
	 *
	 * @since 1.0.24
	 *
	 * @param string $event Event name.
	 * @return bool
	 */
	private function event_enabled( string $event ): bool {
		$selected = $this->settings->get( 'webhook_events', self::default_events() );

		if ( ! is_array( $selected ) ) {
			$selected = self::default_events();
		}

		return in_array( $event, $selected, true );
	}

	/**
	 * Posts the signed payload.
	 *
	 * @since 1.0.24
	 *
	 * @param string              $event Event name.
	 * @param array<string,mixed> $data  Event payload.
	 * @return bool
	 */
	private function deliver( string $event, array $data ): bool {
		$url = $this->validated_url( $this->settings->get_string( 'webhook_url', '' ) );

		if ( '' === $url ) {
			$this->remember( $event, 0, false, 'Webhook URL is not allowed.' );
			return false;
		}

		$delivery = wp_generate_uuid4();
		$body     = wp_json_encode(
			array(
				'id'         => $delivery,
				'event'      => $event,
				'created_at' => gmdate( 'c' ),
				'site'       => home_url( '/' ),
				'data'       => $data,
			)
		);

		if ( ! is_string( $body ) ) {
			$this->remember( $event, 0, false, 'Webhook payload could not be encoded.' );
			return false;
		}

		$headers = array(
			'Content-Type'                 => 'application/json; charset=UTF-8',
			'X-Woassistcart-Ai-Event'      => $event,
			'X-Woassistcart-Ai-Delivery'   => $delivery,
			'User-Agent'                   => 'WoAssistCart-AI/' . WOASSISTCART_AI_VERSION,
		);

		$secret = $this->settings->get_string( 'webhook_secret', '' );

		if ( '' !== $secret ) {
			$headers['X-Woassistcart-Ai-Signature'] = 'sha256=' . hash_hmac( 'sha256', $body, $secret );
		}

		$args = array(
			'timeout'     => 8,
			'redirection' => 0,
			'sslverify'   => true,
			'headers'     => $headers,
			'body'        => $body,
		);

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		if ( ! $this->settings->get_bool( 'webhook_allow_local', false ) || ! $this->urls->is_local_host( $host ) ) {
			$args['reject_unsafe_urls'] = true;
		}

		$response = wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			$this->remember( $event, 0, false, $response->get_error_message() );
			return false;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$ok     = $status >= 200 && $status < 300;

		$this->remember( $event, $status, $ok, $ok ? '' : 'Webhook endpoint returned HTTP ' . $status );

		return $ok;
	}

	/**
	 * Accepts a public HTTPS URL, or a local URL when the merchant opted in.
	 *
	 * @since 1.0.24
	 *
	 * @param string $url Saved URL.
	 * @return string
	 */
	private function validated_url( string $url ): string {
		$url = esc_url_raw( trim( $url ) );

		if ( '' === $url || 1 === preg_match( '/[\s\x00-\x1F\x7F]/', $url ) ) {
			return '';
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = strtolower( trim( (string) $parts['host'], '.' ) );
		$local  = $this->urls->is_local_host( $host );

		if ( $local ) {
			if ( ! $this->settings->get_bool( 'webhook_allow_local', false ) ) {
				return '';
			}

			return in_array( $scheme, array( 'http', 'https' ), true ) ? $url : '';
		}

		return 'https' === $scheme ? $url : '';
	}

	/**
	 * Stores one delivery result.
	 *
	 * @since 1.0.24
	 *
	 * @param string $event  Event name.
	 * @param int    $status HTTP status.
	 * @param bool   $ok     Whether delivery succeeded.
	 * @param string $error  Error text.
	 * @return void
	 */
	private function remember( string $event, int $status, bool $ok, string $error ): void {
		$rows   = $this->recent();
		$rows[] = array(
			'event'      => $event,
			'status'     => $status,
			'ok'         => $ok,
			'error'      => substr( $error, 0, 180 ),
			'created_at' => gmdate( 'Y-m-d H:i:s' ),
		);

		if ( count( $rows ) > 20 ) {
			$rows = array_slice( $rows, -20 );
		}

		update_option( self::LOG_OPTION, array_values( $rows ), false );
	}
}
