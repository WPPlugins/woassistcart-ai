<?php
/**
 * Maps assistant events onto outbound webhooks.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Webhooks;

use WoassistcartAi\Agent\Agent_Turn;
use WoassistcartAi\Session\Conversation;

defined( 'ABSPATH' ) || exit;

/**
 * Listens for store events and asks the dispatcher to deliver them.
 *
 * @since 1.0.24
 */
final class Webhook_Tracker {

	/**
	 * Dispatcher.
	 *
	 * @since 1.0.24
	 * @var Webhook_Dispatcher
	 */
	private Webhook_Dispatcher $webhooks;

	/**
	 * Constructor.
	 *
	 * @since 1.0.24
	 *
	 * @param Webhook_Dispatcher $webhooks Dispatcher.
	 */
	public function __construct( Webhook_Dispatcher $webhooks ) {
		$this->webhooks = $webhooks;
	}

	/**
	 * Registers event listeners.
	 *
	 * @since 1.0.24
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woassistcart_ai_conversation_started', array( $this, 'on_conversation_started' ), 20, 1 );
		add_action( 'woassistcart_ai_handoff_requested', array( $this, 'on_handoff' ), 20, 4 );
		add_action( 'woassistcart_ai_order_request_received', array( $this, 'on_order_request' ), 20, 2 );
		add_action( 'woassistcart_ai_lead_captured', array( $this, 'on_lead' ), 20, 1 );
		add_action( 'woassistcart_ai_live_chat_started', array( $this, 'on_live_chat' ), 20, 2 );
		add_action( 'woassistcart_ai_checkout_placed', array( $this, 'on_checkout' ), 20, 1 );
		add_action( 'woassistcart_ai_wishlist_saved', array( $this, 'on_wishlist_saved' ), 20, 1 );
		add_action( 'woassistcart_ai_wishlist_watched', array( $this, 'on_wishlist_watched' ), 20, 1 );
		add_action( 'woassistcart_ai_wishlist_price_drop', array( $this, 'on_price_drop' ), 20, 1 );
		add_action( 'woassistcart_ai_stock_alert_subscribed', array( $this, 'on_stock_alert' ), 20, 1 );
		add_action( 'woassistcart_ai_feedback_received', array( $this, 'on_feedback' ), 20, 1 );
		add_action( 'woassistcart_ai_turn_completed', array( $this, 'on_turn' ), 20, 2 );
	}

	/**
	 * @param mixed $conversation Conversation.
	 * @return void
	 */
	public function on_conversation_started( $conversation ): void {
		if ( ! $conversation instanceof Conversation ) {
			return;
		}

		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_CONVERSATION_STARTED,
			array(
				'conversation' => $conversation->uuid,
				'channel'      => $conversation->channel,
			)
		);
	}

	/**
	 * @param mixed $conversation Conversation.
	 * @param mixed $row          Request row.
	 * @return void
	 */
	public function on_order_request( $conversation, $row = array() ): void {
		if ( ! is_array( $row ) ) {
			$row = array();
		}

		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_ORDER_REQUEST,
			array(
				'conversation' => $conversation instanceof Conversation ? $conversation->uuid : (string) ( $row['conversation'] ?? '' ),
				'type'         => (string) ( $row['type'] ?? '' ),
				'order_number' => (string) ( $row['order_number'] ?? '' ),
				'status'       => (string) ( $row['status'] ?? '' ),
				'name'         => (string) ( $row['name'] ?? '' ),
				'email'        => (string) ( $row['email'] ?? '' ),
				'reason'       => (string) ( $row['reason'] ?? '' ),
			)
		);
	}

	/**
	 * @param mixed  $conversation Conversation.
	 * @param string $name         Shopper name.
	 * @param string $email        Shopper email.
	 * @param string $question     Question.
	 * @return void
	 */
	public function on_handoff( $conversation, $name = '', $email = '', $question = '' ): void {
		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_HANDOFF,
			array(
				'conversation' => $conversation instanceof Conversation ? $conversation->uuid : '',
				'name'         => (string) $name,
				'email'        => (string) $email,
				'question'     => (string) $question,
			)
		);
	}

	/**
	 * @param mixed $lead Lead row.
	 * @return void
	 */
	public function on_lead( $lead ): void {
		if ( ! is_array( $lead ) ) {
			return;
		}

		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_LEAD,
			array(
				'id'      => (string) ( $lead['id'] ?? '' ),
				'name'    => (string) ( $lead['name'] ?? '' ),
				'email'   => (string) ( $lead['email'] ?? '' ),
				'consent' => ! empty( $lead['consent'] ),
			)
		);
	}

	/**
	 * @param mixed  $conversation Conversation.
	 * @param string $message      First shopper message.
	 * @return void
	 */
	public function on_live_chat( $conversation, $message = '' ): void {
		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_LIVE_CHAT,
			array(
				'conversation' => $conversation instanceof Conversation ? $conversation->uuid : '',
				'message'      => (string) $message,
			)
		);
	}

	/**
	 * @param mixed $order Order payload.
	 * @return void
	 */
	public function on_checkout( $order ): void {
		if ( ! is_array( $order ) ) {
			return;
		}

		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_CHECKOUT,
			array(
				'order_id'     => (int) ( $order['order_id'] ?? 0 ),
				'order_number' => (string) ( $order['order_number'] ?? '' ),
				'status'       => (string) ( $order['status'] ?? '' ),
				'total'        => (string) ( $order['total'] ?? '' ),
			)
		);
	}

	/**
	 * @param mixed $item Wishlist card.
	 * @return void
	 */
	public function on_wishlist_saved( $item ): void {
		$this->webhooks->emit( Webhook_Dispatcher::EVENT_WISHLIST_SAVED, $this->product_payload( $item ) );
	}

	/**
	 * @param mixed $item Wishlist card.
	 * @return void
	 */
	public function on_wishlist_watched( $item ): void {
		$payload          = $this->product_payload( $item );
		$payload['email'] = is_array( $item ) ? (string) ( $item['email'] ?? '' ) : '';
		$this->webhooks->emit( Webhook_Dispatcher::EVENT_WISHLIST_WATCHED, $payload );
	}

	/**
	 * @param mixed $item Price-drop payload.
	 * @return void
	 */
	public function on_price_drop( $item ): void {
		if ( ! is_array( $item ) ) {
			return;
		}

		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_PRICE_DROP,
			array(
				'product_id'   => (int) ( $item['product_id'] ?? 0 ),
				'variation_id' => (int) ( $item['variation_id'] ?? 0 ),
				'name'         => (string) ( $item['name'] ?? '' ),
				'email'        => (string) ( $item['email'] ?? '' ),
				'old_price'    => (string) ( $item['old_price'] ?? '' ),
				'new_price'    => (string) ( $item['new_price'] ?? '' ),
			)
		);
	}

	/**
	 * @param mixed $alert Stock alert payload.
	 * @return void
	 */
	public function on_stock_alert( $alert ): void {
		if ( ! is_array( $alert ) ) {
			return;
		}

		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_STOCK_ALERT,
			array(
				'product_id'   => (int) ( $alert['product_id'] ?? 0 ),
				'variation_id' => (int) ( $alert['variation_id'] ?? 0 ),
				'email'        => (string) ( $alert['email'] ?? '' ),
			)
		);
	}

	/**
	 * @param mixed $feedback Feedback payload.
	 * @return void
	 */
	public function on_feedback( $feedback ): void {
		if ( ! is_array( $feedback ) ) {
			return;
		}

		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_FEEDBACK,
			array(
				'conversation' => (string) ( $feedback['conversation'] ?? '' ),
				'message_id'   => (int) ( $feedback['message_id'] ?? 0 ),
				'rating'       => (string) ( $feedback['rating'] ?? '' ),
			)
		);
	}

	/**
	 * @param mixed $conversation Conversation.
	 * @param mixed $turn         Turn.
	 * @return void
	 */
	public function on_turn( $conversation, $turn ): void {
		if ( ! $conversation instanceof Conversation || ! $turn instanceof Agent_Turn ) {
			return;
		}

		$followup = isset( $turn->meta['search']['followup'] ) ? (string) $turn->meta['search']['followup'] : '';

		if ( 'search' !== $followup && '' !== $followup ) {
			return;
		}

		if ( array() !== $turn->products ) {
			return;
		}

		if ( '' === $followup && ! empty( $turn->meta['handoff'] ) ) {
			return;
		}

		$this->webhooks->emit(
			Webhook_Dispatcher::EVENT_UNANSWERED,
			array(
				'conversation' => $conversation->uuid,
				'question'     => $turn->text,
			)
		);
	}

	/**
	 * @param mixed $item Wishlist card.
	 * @return array<string,mixed>
	 */
	private function product_payload( $item ): array {
		if ( ! is_array( $item ) ) {
			return array();
		}

		return array(
			'product_id'   => (int) ( $item['product_id'] ?? 0 ),
			'variation_id' => (int) ( $item['variation_id'] ?? 0 ),
			'name'         => (string) ( $item['name'] ?? '' ),
			'price'        => (string) ( $item['price'] ?? '' ),
		);
	}
}
