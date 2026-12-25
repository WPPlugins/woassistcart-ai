<?php
/**
 * WhatsApp and Telegram shopper channels.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Channels;

use WoassistcartAi\Agent\Turn_Handler;
use WoassistcartAi\Data\Repository\Conversation_Repository;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\LiveChat\Live_Chat;
use WoassistcartAi\Search\Followup_Intent;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Session\Session_Manager;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Continues storefront chats on WhatsApp or Telegram, and answers inbound bot messages.
 *
 * Click-to-chat links work with a phone number or bot username. Inbound bots
 * reuse the same assistant turn as the widget. WooCommerce stays the source of
 * truth for prices and stock.
 *
 * @since 1.0.20
 */
final class Channel_Desk {

	public const CHANNEL_WHATSAPP = 'whatsapp';
	public const CHANNEL_TELEGRAM = 'telegram';

	/**
	 * Settings.
	 *
	 * @since 1.0.20
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Sessions.
	 *
	 * @since 1.0.20
	 * @var Session_Manager
	 */
	private Session_Manager $sessions;

	/**
	 * Conversations.
	 *
	 * @since 1.0.20
	 * @var Conversation_Repository
	 */
	private Conversation_Repository $conversations;

	/**
	 * Turns.
	 *
	 * @since 1.0.20
	 * @var Turn_Handler
	 */
	private Turn_Handler $turns;

	/**
	 * Gateway.
	 *
	 * @since 1.0.20
	 * @var Channel_Gateway
	 */
	private Channel_Gateway $gateway;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.20
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Live chat.
	 *
	 * @since 1.0.20
	 * @var Live_Chat|null
	 */
	private ?Live_Chat $live_chat;

	/**
	 * Constructor.
	 *
	 * @since 1.0.20
	 *
	 * @param Settings                $settings      Settings.
	 * @param Session_Manager         $sessions      Sessions.
	 * @param Conversation_Repository $conversations Conversations.
	 * @param Turn_Handler            $turns         Turns.
	 * @param Channel_Gateway         $gateway       Gateway.
	 * @param Content_Sanitizer       $sanitizer     Sanitizer.
	 * @param Live_Chat|null          $live_chat     Live chat.
	 */
	public function __construct(
		Settings $settings,
		Session_Manager $sessions,
		Conversation_Repository $conversations,
		Turn_Handler $turns,
		Channel_Gateway $gateway,
		Content_Sanitizer $sanitizer,
		?Live_Chat $live_chat = null
	) {
		$this->settings      = $settings;
		$this->sessions      = $sessions;
		$this->conversations = $conversations;
		$this->turns         = $turns;
		$this->gateway       = $gateway;
		$this->sanitizer     = $sanitizer;
		$this->live_chat     = $live_chat;
	}

	/**
	 * Public click-to-chat links for the widget.
	 *
	 * @since 1.0.20
	 *
	 * @param string $prefill Optional first message.
	 * @return array{whatsapp:string,telegram:string}
	 */
	public function widget_links( string $prefill = '' ): array {
		return array(
			'whatsapp' => $this->whatsapp_link( $prefill ),
			'telegram' => $this->telegram_link( $prefill ),
		);
	}

	/**
	 * Handles one inbound shopper message and returns the reply text.
	 *
	 * @since 1.0.20
	 *
	 * @param string $channel Channel ID.
	 * @param string $peer    Channel peer ID.
	 * @param string $message Shopper message.
	 * @return array{uuid:string,reply:string,sent:bool}
	 */
	public function handle_inbound( string $channel, string $peer, string $message ): array {
		$channel = sanitize_key( $channel );
		$peer    = $this->clean_peer( $channel, $peer );
		$message = $this->sanitizer->sanitize( $message, 1000 );

		if ( ! $this->bot_enabled( $channel ) || '' === $peer || '' === $message ) {
			return array(
				'uuid'  => '',
				'reply' => '',
				'sent'  => false,
			);
		}

		$actor        = $this->actor_for( $channel, $peer );
		$conversation = $this->conversation_for( $actor, $channel, $peer );
		$reply        = $this->reply_for( $conversation, $actor, $message );
		$sent         = $this->deliver( $conversation, $reply );

		return array(
			'uuid'  => $conversation->uuid,
			'reply' => $reply,
			'sent'  => $sent,
		);
	}

	/**
	 * Sends a store-team reply back to WhatsApp or Telegram.
	 *
	 * @since 1.0.20
	 *
	 * @param string $uuid Conversation UUID.
	 * @param string $text Reply text.
	 * @return bool
	 */
	public function deliver_to_conversation( string $uuid, string $text ): bool {
		$conversation = $this->conversations->find( $uuid );

		if ( null === $conversation ) {
			return false;
		}

		return $this->deliver( $conversation, $text );
	}

	/**
	 * Whether inbound bot handling is on for a channel.
	 *
	 * @since 1.0.20
	 *
	 * @param string $channel Channel ID.
	 * @return bool
	 */
	public function bot_enabled( string $channel ): bool {
		if ( self::CHANNEL_TELEGRAM === $channel ) {
			return $this->settings->get_bool( 'telegram_enabled', false )
				&& $this->settings->get_bool( 'telegram_bot_enabled', false );
		}

		if ( self::CHANNEL_WHATSAPP === $channel ) {
			return $this->settings->get_bool( 'whatsapp_enabled', false )
				&& $this->settings->get_bool( 'whatsapp_api_enabled', false );
		}

		return false;
	}

	/**
	 * WhatsApp click-to-chat URL.
	 *
	 * @since 1.0.20
	 *
	 * @param string $prefill Optional first message.
	 * @return string
	 */
	public function whatsapp_link( string $prefill = '' ): string {
		if ( ! $this->settings->get_bool( 'whatsapp_enabled', false ) ) {
			return '';
		}

		$number = preg_replace( '/\D+/', '', $this->settings->get_string( 'whatsapp_number', '' ) );

		if ( ! is_string( $number ) || strlen( $number ) < 8 ) {
			return '';
		}

		$text = $this->prefill_text( $prefill, 'whatsapp_prefill' );

		return 'https://wa.me/' . $number . ( '' !== $text ? '?text=' . rawurlencode( $text ) : '' );
	}

	/**
	 * Telegram click-to-chat URL.
	 *
	 * @since 1.0.20
	 *
	 * @param string $prefill Optional first message.
	 * @return string
	 */
	public function telegram_link( string $prefill = '' ): string {
		if ( ! $this->settings->get_bool( 'telegram_enabled', false ) ) {
			return '';
		}

		$username = ltrim( $this->settings->get_string( 'telegram_username', '' ), '@' );

		if ( 1 !== preg_match( '/^[A-Za-z0-9_]{5,32}$/', $username ) ) {
			return '';
		}

		$text = $this->prefill_text( $prefill, 'telegram_prefill' );

		return 'https://t.me/' . $username . ( '' !== $text ? '?text=' . rawurlencode( $text ) : '' );
	}

	/**
	 * Builds the assistant or live-chat reply for one inbound message.
	 *
	 * @since 1.0.20
	 *
	 * @param Conversation $conversation Conversation.
	 * @param Actor        $actor        Actor.
	 * @param string       $message      Shopper message.
	 * @return string
	 */
	private function reply_for( Conversation $conversation, Actor $actor, string $message ): string {
		$fresh = $this->conversations->find( $conversation->uuid ) ?? $conversation;

		if ( $this->live_chat && $this->live_chat->enabled() && $this->live_chat->is_open( $fresh ) ) {
			$turn = $this->live_chat->shopper_message( $fresh, $message );

			return '' !== $turn->text ? $turn->text : Shopper_Copy::get( 'en', 'live_chat_sent' );
		}

		if ( $this->live_chat && $this->live_chat->enabled() && Followup_Intent::from_message( $message )->is_handoff() ) {
			$turn = $this->live_chat->start( $fresh, $actor, $message );

			return $turn->text;
		}

		$turn = $this->turns->handle( $fresh, $actor, $message );

		return $this->format_turn( $turn->text, $turn->products );
	}

	/**
	 * Finds or starts the channel conversation for this peer.
	 *
	 * @since 1.0.20
	 *
	 * @param Actor  $actor   Actor.
	 * @param string $channel Channel ID.
	 * @param string $peer    Peer ID.
	 * @return Conversation
	 */
	private function conversation_for( Actor $actor, string $channel, string $peer ): Conversation {
		$existing = $this->conversations->find_active_for_guest( $actor->guest_hash, $channel );

		if ( null !== $existing && ! $existing->is_expired() ) {
			return $existing;
		}

		return $this->sessions->start(
			$actor,
			$channel,
			array(
				'channel_peer' => $peer,
			),
			false
		);
	}

	/**
	 * Guest actor bound to one channel peer.
	 *
	 * @since 1.0.20
	 *
	 * @param string $channel Channel ID.
	 * @param string $peer    Peer ID.
	 * @return Actor
	 */
	private function actor_for( string $channel, string $peer ): Actor {
		return Actor::guest( hash_hmac( 'sha256', $channel . ':' . $peer, wp_salt( 'auth' ) ) );
	}

	/**
	 * Sends a reply on the conversation channel.
	 *
	 * @since 1.0.20
	 *
	 * @param Conversation $conversation Conversation.
	 * @param string       $text         Reply text.
	 * @return bool
	 */
	private function deliver( Conversation $conversation, string $text ): bool {
		$peer = isset( $conversation->meta['channel_peer'] ) ? (string) $conversation->meta['channel_peer'] : '';

		if ( self::CHANNEL_TELEGRAM === $conversation->channel ) {
			return $this->gateway->send_telegram( $peer, $text );
		}

		if ( self::CHANNEL_WHATSAPP === $conversation->channel ) {
			return $this->gateway->send_whatsapp( $peer, $text );
		}

		return false;
	}

	/**
	 * Adds catalog cards to a channel reply.
	 *
	 * @since 1.0.20
	 *
	 * @param string                             $text     Assistant text.
	 * @param array<int,array<string,mixed>>     $products Product rows.
	 * @return string
	 */
	private function format_turn( string $text, array $products ): string {
		$lines = array();

		if ( '' !== trim( $text ) ) {
			$lines[] = trim( $text );
		}

		foreach ( $products as $product ) {
			if ( ! is_array( $product ) ) {
				continue;
			}

			$name  = isset( $product['name'] ) ? wp_strip_all_tags( (string) $product['name'] ) : '';
			$price = isset( $product['price'] ) ? wp_strip_all_tags( html_entity_decode( (string) $product['price'] ) ) : '';
			$stock = isset( $product['stock_status'] ) ? sanitize_key( (string) $product['stock_status'] ) : '';
			$url   = isset( $product['permalink'] ) ? esc_url_raw( (string) $product['permalink'] ) : '';

			if ( '' === $name ) {
				continue;
			}

			$line = $name;
			if ( '' !== $price ) {
				$line .= ' — ' . $price;
			}
			if ( 'instock' === $stock ) {
				$line .= ' — In stock';
			} elseif ( 'outofstock' === $stock ) {
				$line .= ' — Out of stock';
			}
			if ( '' !== $url ) {
				$line .= "\n" . $url;
			}

			$lines[] = $line;
		}

		return implode( "\n\n", $lines );
	}

	/**
	 * Prefill text for a click-to-chat link.
	 *
	 * @since 1.0.20
	 *
	 * @param string $prefill Caller text.
	 * @param string $key     Settings key.
	 * @return string
	 */
	private function prefill_text( string $prefill, string $key ): string {
		$prefill = trim( $prefill );

		if ( '' !== $prefill ) {
			return $this->sanitizer->sanitize( $prefill, 200 );
		}

		$saved = trim( $this->settings->get_string( $key, '' ) );

		return '' !== $saved ? $saved : 'Hi, I need help with a product.';
	}

	/**
	 * Sanitizes a channel peer ID.
	 *
	 * @since 1.0.20
	 *
	 * @param string $channel Channel ID.
	 * @param string $peer    Raw peer ID.
	 * @return string
	 */
	private function clean_peer( string $channel, string $peer ): string {
		if ( self::CHANNEL_WHATSAPP === $channel ) {
			$digits = preg_replace( '/\D+/', '', $peer );

			return is_string( $digits ) ? $digits : '';
		}

		return preg_replace( '/[^0-9\-]/', '', $peer ) ?? '';
	}
}
