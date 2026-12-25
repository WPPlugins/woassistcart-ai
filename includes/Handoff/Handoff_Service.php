<?php
/**
 * Human handoff from the shopping assistant.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Handoff;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Contracts\Message_Store_Interface;
use WoassistcartAi\Data\Repository\Message_Repository;
use WoassistcartAi\Exceptions\Conversation_Exception;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Emails the store team when a shopper asks for a person.
 *
 * The shopper must own the conversation. Reply-To is the shopper email so the
 * merchant can answer without copying the address by hand.
 *
 * @since 1.0.8
 */
final class Handoff_Service {

	private const COOLDOWN = 120;

	/**
	 * Settings.
	 *
	 * @since 1.0.8
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Messages.
	 *
	 * @since 1.0.8
	 * @var Message_Store_Interface
	 */
	private Message_Store_Interface $messages;

	/**
	 * Conversations.
	 *
	 * @since 1.0.8
	 * @var Conversation_Repository_Interface
	 */
	private Conversation_Repository_Interface $conversations;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.8
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.8
	 *
	 * @param Settings                            $settings      Settings.
	 * @param Message_Store_Interface             $messages      Messages.
	 * @param Conversation_Repository_Interface   $conversations Conversations.
	 * @param Content_Sanitizer                   $sanitizer     Sanitizer.
	 */
	public function __construct(
		Settings $settings,
		Message_Store_Interface $messages,
		Conversation_Repository_Interface $conversations,
		Content_Sanitizer $sanitizer
	) {
		$this->settings      = $settings;
		$this->messages      = $messages;
		$this->conversations = $conversations;
		$this->sanitizer     = $sanitizer;
	}

	/**
	 * Whether shoppers may request a person.
	 *
	 * @since 1.0.8
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'handoff_enabled', true ) && '' !== $this->recipient();
	}

	/**
	 * Destination inbox.
	 *
	 * @since 1.0.8
	 *
	 * @return string
	 */
	public function recipient(): string {
		$custom = sanitize_email( $this->settings->get_string( 'handoff_email', '' ) );

		if ( '' !== $custom && is_email( $custom ) ) {
			return $custom;
		}

		$admin = sanitize_email( (string) get_option( 'admin_email' ) );

		return is_email( $admin ) ? $admin : '';
	}

	/**
	 * Sends one handoff email for an owned conversation.
	 *
	 * @since 1.0.8
	 *
	 * @param Conversation $conversation Owned conversation.
	 * @param Actor        $actor        Shopper.
	 * @param string       $name         Shopper name.
	 * @param string       $email        Shopper email.
	 * @param string       $question     Shopper question.
	 * @return array{sent:bool,message:string}
	 * @throws Conversation_Exception When the request is invalid or mail fails.
	 */
	public function submit( Conversation $conversation, Actor $actor, string $name, string $email, string $question ): array {
		unset( $actor );

		// Plain-text REST message; HTML escaping belongs at render boundaries.
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		if ( ! $this->is_enabled() ) {
			throw new Conversation_Exception(
				'Human handoff is turned off.',
				__( 'Talking to a person is not available right now.', 'woassistcart-ai' )
			);
		}

		$last = isset( $conversation->meta['handoff_at'] ) ? (int) $conversation->meta['handoff_at'] : 0;

		if ( $last > 0 && ( time() - $last ) < self::COOLDOWN ) {
			throw new Conversation_Exception(
				'Handoff cooldown is active.',
				__( 'Your message was already sent. Please wait a moment before sending another.', 'woassistcart-ai' )
			);
		}
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

		$name     = $this->sanitizer->sanitize( $name, 80 );
		$email    = sanitize_email( $email );
		$question = $this->sanitizer->sanitize( $question, 1000 );

		// Plain-text REST message; HTML escaping belongs at render boundaries.
		// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		if ( '' === $name ) {
			throw new Conversation_Exception(
				'Handoff name is empty.',
				__( 'Please enter your name.', 'woassistcart-ai' )
			);
		}

		if ( '' === $email || ! is_email( $email ) ) {
			throw new Conversation_Exception(
				'Handoff email is invalid.',
				__( 'Enter a valid email address.', 'woassistcart-ai' )
			);
		}

		if ( mb_strlen( $question ) < 3 ) {
			throw new Conversation_Exception(
				'Handoff question is empty.',
				__( 'Please describe what you need help with.', 'woassistcart-ai' )
			);
		}
		// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped

		$to      = $this->recipient();
		$subject = sprintf(
			/* translators: 1: site name, 2: shopper name */
			__( '[%1$s] Shopper asked for a person: %2$s', 'woassistcart-ai' ),
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			$name
		);
		$body    = $this->body( $conversation, $name, $email, $question );
		$headers = array(
			'Content-Type: text/plain; charset=UTF-8',
			'Reply-To: ' . $this->reply_to( $name, $email ),
		);

		$sent = wp_mail( $to, $subject, $body, $headers );

		if ( ! $sent ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Conversation_Exception(
				'Handoff email failed.',
				__( 'Could not send that message. Please try again.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$this->conversations->merge_meta(
			$conversation->uuid,
			array(
				'handoff_at'    => time(),
				'handoff_email' => $email,
				'handoff_name'  => $name,
				'needs_review'  => true,
				'review_reason' => 'handoff',
			)
		);

		do_action( 'woassistcart_ai_handoff_requested', $conversation, $name, $email, $question );

		return array(
			'sent'    => true,
			'message' => __( 'Thanks. The store team has your message and will reply by email.', 'woassistcart-ai' ),
		);
	}

	/**
	 * Plain-text email body with recent chat history.
	 *
	 * @since 1.0.8
	 *
	 * @param Conversation $conversation Conversation.
	 * @param string       $name         Name.
	 * @param string       $email        Email.
	 * @param string       $question     Question.
	 * @return string
	 */
	private function body( Conversation $conversation, string $name, string $email, string $question ): string {
		$lines   = array();
		$lines[] = __( 'A shopper asked to talk to a person.', 'woassistcart-ai' );
		$lines[] = '';
		$lines[] = __( 'Name:', 'woassistcart-ai' ) . ' ' . $name;
		$lines[] = __( 'Email:', 'woassistcart-ai' ) . ' ' . $email;
		$lines[] = __( 'Question:', 'woassistcart-ai' ) . ' ' . $question;
		$lines[] = '';
		$lines[] = __( 'Recent conversation:', 'woassistcart-ai' );

		$rows = $this->messages->get_recent( $conversation->id, 20 );

		foreach ( $rows as $row ) {
			$role = (string) ( $row['role'] ?? '' );

			if ( Message_Repository::ROLE_USER !== $role && Message_Repository::ROLE_ASSISTANT !== $role ) {
				continue;
			}

			$text = $this->sanitizer->sanitize( (string) ( $row['content'] ?? '' ), 500 );

			if ( '' === $text ) {
				continue;
			}

			$label   = Message_Repository::ROLE_USER === $role ? __( 'Shopper', 'woassistcart-ai' ) : __( 'Assistant', 'woassistcart-ai' );
			$lines[] = $label . ': ' . $text;
		}

		$lines[] = '';
		$lines[] = __( 'Reply to this email to answer the shopper.', 'woassistcart-ai' );

		return implode( "\n", $lines );
	}

	/**
	 * Safe Reply-To header value.
	 *
	 * @since 1.0.8
	 *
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
