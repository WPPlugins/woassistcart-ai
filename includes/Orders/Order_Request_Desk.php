<?php
/**
 * Shopper cancel and refund requests for the store team.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Orders;

use WoassistcartAi\Agent\Agent_Context;
use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\DTO\Order_DTO;
use WoassistcartAi\Exceptions\Conversation_Exception;
use WoassistcartAi\Exceptions\Order_Exception;
use WoassistcartAi\Handoff\Handoff_Service;
use WoassistcartAi\Order\Order_Service;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Verifies order ownership, then files a human review request.
 *
 * This desk never cancels, refunds, or changes a WooCommerce order.
 *
 * @since 1.0.25
 */
final class Order_Request_Desk {

	public const OPTION = 'woassistcart_ai_order_requests';

	public const MAX_ITEMS = 200;

	public const TYPE_CANCEL = 'cancel';

	public const TYPE_REFUND = 'refund';

	private const COOLDOWN = 120;

	/**
	 * Settings.
	 *
	 * @since 1.0.25
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Order ownership checks.
	 *
	 * @since 1.0.25
	 * @var Order_Service
	 */
	private Order_Service $orders;

	/**
	 * Conversations.
	 *
	 * @since 1.0.25
	 * @var Conversation_Repository_Interface
	 */
	private Conversation_Repository_Interface $conversations;

	/**
	 * Handoff recipient lookup.
	 *
	 * @since 1.0.25
	 * @var Handoff_Service
	 */
	private Handoff_Service $handoff;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.25
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.25
	 *
	 * @param Settings                          $settings      Settings.
	 * @param Order_Service                     $orders        Order service.
	 * @param Conversation_Repository_Interface $conversations Conversations.
	 * @param Handoff_Service                   $handoff       Handoff recipient.
	 * @param Content_Sanitizer                 $sanitizer     Sanitizer.
	 */
	public function __construct(
		Settings $settings,
		Order_Service $orders,
		Conversation_Repository_Interface $conversations,
		Handoff_Service $handoff,
		Content_Sanitizer $sanitizer
	) {
		$this->settings      = $settings;
		$this->orders        = $orders;
		$this->conversations = $conversations;
		$this->handoff       = $handoff;
		$this->sanitizer     = $sanitizer;
	}

	/**
	 * Whether shoppers may file a cancel or refund request.
	 *
	 * @since 1.0.25
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'order_requests_enabled', true );
	}

	/**
	 * Newest requests first.
	 *
	 * @since 1.0.25
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function recent(): array {
		$rows = get_option( self::OPTION, array() );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$out = array();

		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$out[] = $row;
			}
		}

		return $out;
	}

	/**
	 * Files one request after WooCommerce ownership is proven.
	 *
	 * @since 1.0.25
	 *
	 * @param Conversation $conversation Owned conversation.
	 * @param Actor        $actor        Shopper.
	 * @param string       $type         cancel or refund.
	 * @param string       $order_number Quoted order number.
	 * @param string       $email        Billing or reply email.
	 * @param string       $name         Shopper name.
	 * @param string       $reason       Shopper reason.
	 * @return array{sent:bool,saved:bool,message:string,order_number:string,status:string}
	 * @throws Conversation_Exception When the request is invalid.
	 */
	public function submit(
		Conversation $conversation,
		Actor $actor,
		string $type,
		string $order_number,
		string $email,
		string $name,
		string $reason
	): array {
		// Plain-text REST message; HTML escaping belongs at render boundaries.
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		if ( ! $this->is_enabled() ) {
			throw new Conversation_Exception(
				'Order requests are turned off.',
				__( 'Cancel and refund requests are not available in chat right now.', 'woassistcart-ai' )
			);
		}

		$last = isset( $conversation->meta['order_request_at'] ) ? (int) $conversation->meta['order_request_at'] : 0;

		if ( $last > 0 && ( time() - $last ) < self::COOLDOWN ) {
			throw new Conversation_Exception(
				'Order request cooldown is active.',
				__( 'Your request was already sent. Please wait a moment before sending another.', 'woassistcart-ai' )
			);
		}
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

		$type         = $this->sanitize_type( $type );
		$order_number = $this->sanitizer->sanitize( $order_number, 32 );
		$email        = sanitize_email( $email );
		$name         = $this->sanitizer->sanitize( $name, 80 );
		$reason       = $this->sanitizer->sanitize( $reason, 1000 );

		// Plain-text REST message; HTML escaping belongs at render boundaries.
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		if ( '' === $type ) {
			throw new Conversation_Exception(
				'Order request type is invalid.',
				__( 'Choose cancel or refund.', 'woassistcart-ai' )
			);
		}

		if ( '' === $order_number ) {
			throw new Conversation_Exception(
				'Order number is empty.',
				__( 'Enter an order number.', 'woassistcart-ai' )
			);
		}

		if ( '' === $name ) {
			throw new Conversation_Exception(
				'Order request name is empty.',
				__( 'Please enter your name.', 'woassistcart-ai' )
			);
		}

		if ( '' === $email || ! is_email( $email ) ) {
			throw new Conversation_Exception(
				'Order request email is invalid.',
				__( 'Enter the billing email used at checkout.', 'woassistcart-ai' )
			);
		}

		if ( mb_strlen( $reason ) < 3 ) {
			throw new Conversation_Exception(
				'Order request reason is empty.',
				__( 'Please describe why you want to cancel or refund this order.', 'woassistcart-ai' )
			);
		}
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

		$order = $this->prove_order( $conversation, $actor, $order_number, $email );
		$row   = array(
			'id'           => wp_generate_uuid4(),
			'type'         => $type,
			'order_id'     => $order->id,
			'order_number' => $order->number,
			'status'       => $order->status,
			'status_label' => $order->status_label,
			'name'         => $name,
			'email'        => $email,
			'reason'       => $reason,
			'conversation' => $conversation->uuid,
			'user_id'      => $actor->user_id,
			'created'      => time(),
		);

		$this->store( $row );

		$sent = $this->email_team( $row );

		$this->conversations->merge_meta(
			$conversation->uuid,
			array(
				'order_request_at'     => time(),
				'order_request_type'   => $type,
				'order_request_number' => $order->number,
				'order_request_email'  => $email,
				'needs_review'         => true,
				'review_reason'        => 'order_request',
			)
		);

		do_action( 'woassistcart_ai_order_request_received', $conversation, $row );

		$message = $sent
			? __( 'Thanks. The store team has your request and will review it. This order was not cancelled or refunded.', 'woassistcart-ai' )
			: __( 'Your request was saved for the store team. This order was not cancelled or refunded.', 'woassistcart-ai' );

		return array(
			'sent'         => $sent,
			'saved'        => true,
			'message'      => $message,
			'order_number' => $order->number,
			'status'       => $order->status,
		);
	}

	/**
	 * Proves the shopper may see this order. Does not change the order.
	 *
	 * @since 1.0.25
	 *
	 * @param Conversation $conversation Conversation.
	 * @param Actor        $actor        Shopper.
	 * @param string       $order_number Order number.
	 * @param string       $email        Billing email.
	 * @return Order_DTO
	 * @throws Conversation_Exception When ownership cannot be proven.
	 */
	private function prove_order( Conversation $conversation, Actor $actor, string $order_number, string $email ): Order_DTO {
		$context = new Agent_Context(
			$actor,
			$conversation->id,
			$conversation->uuid,
			'',
			$conversation->channel,
			$conversation->currency,
			$conversation->locale,
			true
		);

		try {
			if ( $actor->is_logged_in() ) {
				return $this->orders->get_for_actor( $context, 0, $order_number );
			}

			return $this->orders->verify_guest_order( $context, $order_number, $email );
		} catch ( Order_Exception $exception ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Conversation_Exception(
				'Order request ownership check failed.',
				$exception->get_user_message()
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * @param string $type Raw type.
	 * @return string
	 */
	private function sanitize_type( string $type ): string {
		$type = sanitize_key( $type );

		if ( self::TYPE_CANCEL === $type || self::TYPE_REFUND === $type ) {
			return $type;
		}

		return '';
	}

	/**
	 * @param array<string,mixed> $row Request row.
	 * @return void
	 */
	private function store( array $row ): void {
		$rows = $this->recent();
		array_unshift( $rows, $row );
		$rows = array_slice( $rows, 0, self::MAX_ITEMS );

		update_option( self::OPTION, $rows, false );
	}

	/**
	 * Emails the store team. A mail failure still leaves the saved request.
	 *
	 * @since 1.0.25
	 *
	 * @param array<string,mixed> $row Request row.
	 * @return bool
	 */
	private function email_team( array $row ): bool {
		$to = $this->handoff->recipient();

		if ( '' === $to ) {
			return false;
		}

		$type_label = self::TYPE_REFUND === ( $row['type'] ?? '' )
			? __( 'refund', 'woassistcart-ai' )
			: __( 'cancel', 'woassistcart-ai' );

		$subject = sprintf(
			/* translators: 1: site name, 2: cancel or refund, 3: order number */
			__( '[%1$s] Shopper asked to %2$s order #%3$s', 'woassistcart-ai' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$type_label,
			(string) ( $row['order_number'] ?? '' )
		);

		$lines   = array();
		$lines[] = __( 'A shopper asked the store team to review an order. The assistant did not cancel or refund it.', 'woassistcart-ai' );
		$lines[] = '';
		$lines[] = __( 'Request:', 'woassistcart-ai' ) . ' ' . $type_label;
		$lines[] = __( 'Order:', 'woassistcart-ai' ) . ' #' . (string) ( $row['order_number'] ?? '' );
		$lines[] = __( 'Status:', 'woassistcart-ai' ) . ' ' . (string) ( $row['status_label'] ?? $row['status'] ?? '' );
		$lines[] = __( 'Name:', 'woassistcart-ai' ) . ' ' . (string) ( $row['name'] ?? '' );
		$lines[] = __( 'Email:', 'woassistcart-ai' ) . ' ' . (string) ( $row['email'] ?? '' );
		$lines[] = __( 'Reason:', 'woassistcart-ai' ) . ' ' . (string) ( $row['reason'] ?? '' );
		$lines[] = '';
		$lines[] = __( 'Review the order in WooCommerce. Reply to this email to answer the shopper.', 'woassistcart-ai' );

		$headers = array(
			'Content-Type: text/plain; charset=UTF-8',
			'Reply-To: ' . $this->reply_to( (string) ( $row['name'] ?? '' ), (string) ( $row['email'] ?? '' ) ),
		);

		return (bool) wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
	}

	/**
	 * @param string $name  Name.
	 * @param string $email Email.
	 * @return string
	 */
	private function reply_to( string $name, string $email ): string {
		$name = trim( str_replace( array( '<', '>', '"', "\r", "\n" ), '', $name ) );

		if ( '' === $name ) {
			return $email;
		}

		return sprintf( '%s <%s>', $name, $email );
	}
}
