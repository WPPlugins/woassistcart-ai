<?php
/**
 * Conversation session management.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Session;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Contracts\Session_Bridge_Interface;
use WoassistcartAi\Exceptions\Conversation_Expired_Exception;
use WoassistcartAi\Exceptions\Conversation_Not_Found_Exception;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Starts, resumes, ages out and erases conversations.
 *
 * Two clocks matter here and they are deliberately separate: the *activity TTL*
 * after which the widget starts a fresh conversation, and the *retention
 * window* after which rows are removed by the daily cron. Conflating them would
 * either destroy analytics data or keep transcripts alive far longer than a
 * store owner expects.
 *
 * @since 0.2.0
 */
final class Session_Manager implements \WoassistcartAi\Contracts\Turn_Recorder_Interface {

	/**
	 * Conversation repository.
	 *
	 * @since 0.2.0
	 * @var Conversation_Repository_Interface
	 */
	private Conversation_Repository_Interface $conversations;

	/**
	 * WooCommerce session bridge.
	 *
	 * @since 0.2.0
	 * @var Session_Bridge_Interface
	 */
	private Session_Bridge_Interface $bridge;

	/**
	 * Settings.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Logger.
	 *
	 * @since 0.2.0
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Conversation_Repository_Interface $conversations Conversation repository.
	 * @param Session_Bridge_Interface          $bridge        WooCommerce session bridge.
	 * @param Settings                          $settings      Settings.
	 * @param Logger_Interface                  $logger        Logger.
	 */
	public function __construct(
		Conversation_Repository_Interface $conversations,
		Session_Bridge_Interface $bridge,
		Settings $settings,
		Logger_Interface $logger
	) {
		$this->conversations = $conversations;
		$this->bridge        = $bridge;
		$this->settings      = $settings;
		$this->logger        = $logger;
	}

	/**
	 * Starts a conversation for an actor.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor               $actor        Server-resolved actor.
	 * @param string              $channel      Surface label, e.g. `widget`, `block`, `product`.
	 * @param array<string,mixed> $meta         Meta payload; no personal data.
	 * @param bool                $bind_session Whether to store the UUID on the WooCommerce session.
	 * @return Conversation
	 * @throws \WoassistcartAi\Exceptions\Data_Exception When the row cannot be written.
	 */
	public function start( Actor $actor, string $channel = 'widget', array $meta = array(), bool $bind_session = true ): Conversation {
		$draft = Conversation_Draft::for_actor(
			$actor,
			sanitize_key( $channel ),
			determine_locale(),
			$this->bridge->get_currency(),
			$this->settings->conversation_ttl(),
			$meta
		);

		$conversation = $this->conversations->create( $draft );

		if ( $bind_session ) {
			$this->bridge->set_conversation_pointer( $conversation->uuid );
		}

		/**
		 * Fires when a new AI conversation is created (not on resume).
		 *
		 * @since 0.15.0
		 *
		 * @param Conversation $conversation Conversation.
		 */
		do_action( 'woassistcart_ai_conversation_started', $conversation );

		$this->logger->info(
			'Conversation started.',
			array(
				'conversation' => $conversation->uuid,
				'channel'      => $conversation->channel,
				'actor_type'   => $actor->type,
			)
		);

		return $conversation;
	}

	/**
	 * Resumes the actor's active conversation, or starts a new one.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor               $actor   Server-resolved actor.
	 * @param string              $channel Surface label.
	 * @param array<string,mixed> $meta    Meta payload for a new conversation.
	 * @return Conversation
	 * @throws \WoassistcartAi\Exceptions\Data_Exception When a new row cannot be written.
	 */
	public function resume_or_start( Actor $actor, string $channel = 'widget', array $meta = array() ): Conversation {
		$pointer = $this->bridge->get_conversation_pointer();

		if ( '' !== $pointer ) {
			$existing = $this->conversations->find_for_actor( $pointer, $actor );

			if ( null !== $existing && ! $existing->is_expired() ) {
				return $existing;
			}

			if ( null !== $existing && $existing->is_expired() ) {
				$this->expire( $existing );
			}
		}

		return $this->start( $actor, $channel, $meta );
	}

	/**
	 * Loads a conversation the actor owns.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param Actor  $actor             Server-resolved actor.
	 * @return Conversation
	 * @throws Conversation_Not_Found_Exception When it is missing or not this actor's.
	 * @throws Conversation_Expired_Exception   When its activity TTL has elapsed.
	 */
	public function get_owned( string $conversation_uuid, Actor $actor ): Conversation {
		$conversation = $this->conversations->find_for_actor( $conversation_uuid, $actor );

		if ( null === $conversation ) {
			// Technical UUID + plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Conversation_Not_Found_Exception(
				sprintf( 'Conversation %s is missing or not owned by this actor.', $conversation_uuid ),
				__( 'That conversation is no longer available.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		if ( $conversation->is_expired() ) {
			$this->expire( $conversation );

			// Technical UUID + plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Conversation_Expired_Exception(
				sprintf( 'Conversation %s has expired.', $conversation_uuid ),
				__( 'This conversation has expired. Start a new one to continue.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		return $conversation;
	}

	/**
	 * Extends a conversation's activity window.
	 *
	 * @since 0.2.0
	 *
	 * @param Conversation $conversation Conversation to touch.
	 * @return void
	 */
	public function touch( Conversation $conversation ): void {
		$this->conversations->touch( $conversation->uuid, $this->settings->conversation_ttl() );
	}

	/**
	 * Records a completed turn against the conversation.
	 *
	 * @since 0.6.0
	 *
	 * @param Conversation $conversation Conversation.
	 * @param int          $tokens       Tokens consumed.
	 * @param int          $cost_micros  Estimated cost.
	 * @return void
	 */
	public function record_turn( Conversation $conversation, int $tokens = 0, int $cost_micros = 0 ): void {
		$this->conversations->record_turn( $conversation->uuid, $tokens, $cost_micros );
		$this->touch( $conversation );
	}

	/**
	 * Erases a conversation at the customer's request.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param Actor  $actor             Server-resolved actor.
	 * @param string $reason            Machine-readable reason.
	 * @return bool
	 * @throws Conversation_Not_Found_Exception When it is missing or not this actor's.
	 */
	public function erase( string $conversation_uuid, Actor $actor, string $reason = 'customer_request' ): bool {
		$conversation = $this->conversations->find_for_actor( $conversation_uuid, $actor );

		if ( null === $conversation ) {
			// Technical UUID + plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Conversation_Not_Found_Exception(
				sprintf( 'Conversation %s is missing or not owned by this actor.', $conversation_uuid ),
				__( 'That conversation is no longer available.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$erased = $this->conversations->erase( $conversation->uuid, $reason );

		if ( $erased && $this->bridge->get_conversation_pointer() === $conversation->uuid ) {
			$this->bridge->clear_conversation_pointer();
		}

		return $erased;
	}

	/**
	 * Attaches the conversation in the current session to a user who just logged in.
	 *
	 * @since 0.2.0
	 *
	 * @param int $user_id Newly logged-in user ID.
	 * @return void
	 */
	public function promote_guest( int $user_id ): void {
		$pointer = $this->bridge->get_conversation_pointer();

		if ( '' === $pointer || 0 >= $user_id ) {
			return;
		}

		$this->conversations->promote_guest( $pointer, $user_id );
	}

	/**
	 * Marks a conversation expired and clears the session pointer.
	 *
	 * @since 0.2.0
	 *
	 * @param Conversation $conversation Conversation to expire.
	 * @return void
	 */
	private function expire( Conversation $conversation ): void {
		$this->conversations->mark_expired( $conversation->uuid );

		if ( $this->bridge->get_conversation_pointer() === $conversation->uuid ) {
			$this->bridge->clear_conversation_pointer();
		}
	}
}
