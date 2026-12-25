<?php
/**
 * In-widget live chat with the store team.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\LiveChat;

use WoassistcartAi\Agent\Agent_Turn;
use WoassistcartAi\Data\Repository\Conversation_Repository;
use WoassistcartAi\Data\Repository\Message_Repository;
use WoassistcartAi\Exceptions\Conversation_Exception;
use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Lets a shopper wait in the widget while a store manager replies from Conversations.
 *
 * Email handoff stays separate. Live chat stores messages on the same conversation.
 *
 * @since 1.0.17
 */
final class Live_Chat {

	public const STATUS_WAITING = 'waiting';
	public const STATUS_ACTIVE  = 'active';
	public const STATUS_CLOSED  = 'closed';

	/**
	 * Settings.
	 *
	 * @since 1.0.17
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Messages.
	 *
	 * @since 1.0.17
	 * @var Message_Repository
	 */
	private Message_Repository $messages;

	/**
	 * Conversations.
	 *
	 * @since 1.0.17
	 * @var Conversation_Repository
	 */
	private Conversation_Repository $conversations;

	/**
	 * Sanitizer.
	 *
	 * @since 1.0.17
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 1.0.17
	 *
	 * @param Settings                $settings      Settings.
	 * @param Message_Repository      $messages      Messages.
	 * @param Conversation_Repository $conversations Conversations.
	 * @param Content_Sanitizer       $sanitizer     Sanitizer.
	 */
	public function __construct(
		Settings $settings,
		Message_Repository $messages,
		Conversation_Repository $conversations,
		Content_Sanitizer $sanitizer
	) {
		$this->settings      = $settings;
		$this->messages      = $messages;
		$this->conversations = $conversations;
		$this->sanitizer     = $sanitizer;
	}

	/**
	 * Whether shoppers may start a live chat.
	 *
	 * @since 1.0.17
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->settings->get_bool( 'live_chat_enabled', true );
	}

	/**
	 * Current live-chat status for a conversation.
	 *
	 * @since 1.0.17
	 *
	 * @param Conversation $conversation Conversation.
	 * @return string
	 */
	public function status( Conversation $conversation ): string {
		$status = isset( $conversation->meta['live_chat'] ) ? sanitize_key( (string) $conversation->meta['live_chat'] ) : '';

		return in_array( $status, array( self::STATUS_WAITING, self::STATUS_ACTIVE, self::STATUS_CLOSED ), true ) ? $status : '';
	}

	/**
	 * Whether the shopper is waiting for or talking with a person.
	 *
	 * @since 1.0.17
	 *
	 * @param Conversation $conversation Conversation.
	 * @return bool
	 */
	public function is_open( Conversation $conversation ): bool {
		return in_array( $this->status( $conversation ), array( self::STATUS_WAITING, self::STATUS_ACTIVE ), true );
	}

	/**
	 * Starts live chat and stores an optional first shopper message.
	 *
	 * @since 1.0.17
	 *
	 * @param Conversation $conversation Conversation.
	 * @param Actor        $actor        Actor.
	 * @param string       $message      Optional first shopper message.
	 * @return Agent_Turn
	 */
	public function start( Conversation $conversation, Actor $actor, string $message = '' ): Agent_Turn {
		unset( $actor );

		if ( ! $this->enabled() ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Conversation_Exception(
				'Live chat is disabled.',
				__( 'Live chat is not available right now.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$message = $this->clean( $message );

		if ( '' !== $message ) {
			$this->messages->append( $conversation->id, Message_Repository::ROLE_USER, $message );
		}

		$already = $this->is_open( $conversation );
		$wait    = Shopper_Copy::get( $this->language( $conversation ), 'live_chat_wait' );

		if ( ! $already ) {
			$this->conversations->merge_meta(
				$conversation->uuid,
				array(
					'live_chat'    => self::STATUS_WAITING,
					'live_chat_at' => time(),
					'needs_review' => true,
				)
			);
			$this->messages->append( $conversation->id, Message_Repository::ROLE_ASSISTANT, $wait );
			do_action( 'woassistcart_ai_live_chat_started', $conversation, $message );
		}

		$this->conversations->record_turn( $conversation->uuid );
		$this->conversations->touch( $conversation->uuid );

		$fresh = $this->conversations->find( $conversation->uuid ) ?? $conversation;

		return new Agent_Turn(
			Agent_Turn::STATUS_FINAL,
			$already ? '' : $wait,
			array(),
			array(),
			array(
				'live_chat' => $this->status( $fresh ),
			)
		);
	}

	/**
	 * Stores a shopper message while live chat is open. No AI call is made.
	 *
	 * @since 1.0.17
	 *
	 * @param Conversation $conversation Conversation.
	 * @param string       $message      Shopper message.
	 * @return Agent_Turn
	 */
	public function shopper_message( Conversation $conversation, string $message ): Agent_Turn {
		$message = $this->clean( $message );

		if ( '' === $message ) {
			// Plain-text REST message; HTML escaping belongs at render boundaries.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new Conversation_Exception(
				'Message is empty.',
				__( 'Please type a message.', 'woassistcart-ai' )
			);
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$this->messages->append( $conversation->id, Message_Repository::ROLE_USER, $message );
		$this->conversations->record_turn( $conversation->uuid );
		$this->conversations->touch( $conversation->uuid );
		$this->conversations->merge_meta( $conversation->uuid, array( 'needs_review' => true ) );

		$fresh    = $this->conversations->find( $conversation->uuid ) ?? $conversation;
		$messages = $this->public_messages( $fresh, 0 );
		$agent    = array();

		foreach ( $messages as $row ) {
			if ( Message_Repository::ROLE_AGENT === $row['role'] ) {
				$agent[] = $row;
			}
		}

		return new Agent_Turn(
			Agent_Turn::STATUS_FINAL,
			array() === $agent ? Shopper_Copy::get( $this->language( $fresh ), 'live_chat_sent' ) : '',
			array(),
			array(),
			array(
				'live_chat'     => $this->status( $fresh ),
				'live_messages' => $agent,
			)
		);
	}

	/**
	 * Stores a store-team reply.
	 *
	 * @since 1.0.17
	 *
	 * @param string $uuid    Conversation UUID.
	 * @param string $message Reply text.
	 * @return bool
	 */
	public function reply( string $uuid, string $message ): bool {
		$conversation = $this->conversations->find( $uuid );
		$message      = $this->clean( $message );

		if ( null === $conversation || '' === $message || ! $this->is_open( $conversation ) ) {
			return false;
		}

		$this->messages->append( $conversation->id, Message_Repository::ROLE_AGENT, $message );
		$this->conversations->merge_meta(
			$uuid,
			array(
				'live_chat'    => self::STATUS_ACTIVE,
				'needs_review' => false,
				'reviewed_at'  => time(),
			)
		);
		$this->conversations->touch( $uuid );

		return true;
	}

	/**
	 * Ends live chat so the assistant can answer again.
	 *
	 * @since 1.0.17
	 *
	 * @param string $uuid Conversation UUID.
	 * @return bool
	 */
	public function close( string $uuid ): bool {
		$conversation = $this->conversations->find( $uuid );

		if ( null === $conversation || ! $this->is_open( $conversation ) ) {
			return false;
		}

		$this->conversations->merge_meta(
			$uuid,
			array(
				'live_chat'    => self::STATUS_CLOSED,
				'needs_review' => false,
			)
		);
		$this->messages->append(
			$conversation->id,
			Message_Repository::ROLE_ASSISTANT,
			Shopper_Copy::get( $this->language( $conversation ), 'live_chat_closed' )
		);
		$this->conversations->touch( $uuid );

		return true;
	}

	/**
	 * Open live chats for the admin dock.
	 *
	 * @since 1.0.58
	 *
	 * @param int $viewer_id Admin user ID.
	 * @return array<int,array{uuid:string,label:string,status:string,unread:int,preview:string,updated:string,seen_at:int}>
	 */
	public function open_threads( int $viewer_id ): array {
		$seen = get_user_meta( $viewer_id, 'woassistcart_ai_live_seen', true );
		$seen = is_array( $seen ) ? $seen : array();
		$out  = array();

		foreach ( $this->conversations->list_admin( 1, 20, false, true ) as $row ) {
			$uuid         = isset( $row['uuid'] ) ? (string) $row['uuid'] : '';
			$conversation = '' !== $uuid ? $this->conversations->find( $uuid ) : null;

			if ( null === $conversation || ! $this->is_open( $conversation ) ) {
				continue;
			}

			$seen_seq = isset( $seen[ $uuid ] ) ? (int) $seen[ $uuid ] : 0;
			$unread   = 0;
			$preview  = '';
			$seen_at  = 0;

			foreach ( $this->messages->get_recent( $conversation->id, 100 ) as $message ) {
				$role = (string) ( $message['role'] ?? '' );
				$seq  = (int) ( $message['seq'] ?? 0 );

				if ( Message_Repository::ROLE_USER === $role && $seq > $seen_seq ) {
					++$unread;
				}

				if ( in_array( $role, array( Message_Repository::ROLE_USER, Message_Repository::ROLE_AGENT ), true ) ) {
					$preview = (string) ( $message['content'] ?? '' );
				}

				if ( Message_Repository::ROLE_USER === $role ) {
					$seen_at = $this->utc_timestamp( (string) ( $message['created_at'] ?? '' ) );
				}
			}

			if ( $seen_at < 1 && isset( $conversation->meta['live_chat_at'] ) ) {
				$seen_at = (int) $conversation->meta['live_chat_at'];
			}

			if ( $seen_at < 1 ) {
				$seen_at = $this->utc_timestamp( $conversation->last_activity_at );
			}

			$label   = __( 'Shopper', 'woassistcart-ai' );
			$user_id = isset( $row['user_id'] ) ? (int) $row['user_id'] : 0;

			if ( $user_id > 0 ) {
				$user = get_userdata( $user_id );
				if ( $user instanceof \WP_User && '' !== $user->display_name ) {
					$label = $user->display_name;
				}
			}

			$out[] = array(
				'uuid'    => $uuid,
				'label'   => $label,
				'status'  => $this->status( $conversation ),
				'unread'  => $unread,
				'preview' => function_exists( 'wp_html_excerpt' ) ? wp_html_excerpt( $preview, 90, '…' ) : $preview,
				'updated' => isset( $row['last_activity_at'] ) ? (string) $row['last_activity_at'] : '',
				'seen_at' => $seen_at,
			);
		}

		return $out;
	}

	/**
	 * Unread shopper messages waiting for this admin.
	 *
	 * @since 1.0.68
	 *
	 * @param int $viewer_id Admin user ID.
	 * @return int
	 */
	public function unread_count( int $viewer_id ): int {
		$unread = 0;

		foreach ( $this->open_threads( $viewer_id ) as $thread ) {
			$unread += (int) $thread['unread'];
		}

		return $unread;
	}

	/**
	 * Marks customer messages in one live chat as seen by this admin.
	 *
	 * @since 1.0.58
	 *
	 * @param int    $viewer_id Admin user ID.
	 * @param string $uuid      Conversation UUID.
	 * @return void
	 */
	public function mark_seen( int $viewer_id, string $uuid ): void {
		$conversation = $this->conversations->find( $uuid );

		if ( $viewer_id < 1 || null === $conversation ) {
			return;
		}

		$latest = 0;

		foreach ( $this->public_messages( $conversation, 0 ) as $message ) {
			if ( Message_Repository::ROLE_USER === $message['role'] && $message['seq'] > $latest ) {
				$latest = $message['seq'];
			}
		}

		$seen = get_user_meta( $viewer_id, 'woassistcart_ai_live_seen', true );
		$seen = is_array( $seen ) ? $seen : array();
		$seen[ $uuid ] = max( isset( $seen[ $uuid ] ) ? (int) $seen[ $uuid ] : 0, $latest );
		update_user_meta( $viewer_id, 'woassistcart_ai_live_seen', $seen );
	}

	/**
	 * Messages after a sequence number, for widget and admin polling.
	 *
	 * @since 1.0.17
	 *
	 * @param Conversation $conversation Conversation.
	 * @param int          $after        Last seen sequence.
	 * @return array{live_chat:string,messages:array<int,array{id:int,seq:int,role:string,content:string}>}
	 */
	public function poll( Conversation $conversation, int $after = 0 ): array {
		$fresh = $this->conversations->find( $conversation->uuid ) ?? $conversation;

		return array(
			'live_chat' => $this->status( $fresh ),
			'messages'  => $this->public_messages( $fresh, $after ),
		);
	}

	/**
	 * Shopper-visible messages after a sequence.
	 *
	 * @since 1.0.17
	 *
	 * @param Conversation $conversation Conversation.
	 * @param int          $after        Last seen sequence.
	 * @return array<int,array{id:int,seq:int,role:string,content:string}>
	 */
	private function public_messages( Conversation $conversation, int $after ): array {
		$out = array();

		foreach ( $this->messages->get_after( $conversation->id, $after, 50 ) as $row ) {
			$role = (string) ( $row['role'] ?? '' );

			if ( ! in_array( $role, array( Message_Repository::ROLE_USER, Message_Repository::ROLE_ASSISTANT, Message_Repository::ROLE_AGENT ), true ) ) {
				continue;
			}

			$out[] = array(
				'id'      => (int) ( $row['id'] ?? 0 ),
				'seq'     => (int) ( $row['seq'] ?? 0 ),
				'role'    => $role,
				'content' => (string) ( $row['content'] ?? '' ),
			);
		}

		return $out;
	}

	/**
	 * Conversation language code.
	 *
	 * @since 1.0.17
	 *
	 * @param Conversation $conversation Conversation.
	 * @return string
	 */
	private function language( Conversation $conversation ): string {
		$stored = isset( $conversation->meta[ Language_Catalog::META_KEY ] ) ? (string) $conversation->meta[ Language_Catalog::META_KEY ] : '';

		return '' !== $stored ? $stored : 'en';
	}

	/**
	 * Sanitizes one chat line.
	 *
	 * @since 1.0.17
	 *
	 * @param string $message Raw message.
	 * @return string
	 */
	private function clean( string $message ): string {
		return $this->sanitizer->sanitize( $message, 1000 );
	}

	/**
	 * Converts a UTC MySQL datetime to a Unix timestamp.
	 *
	 * @since 1.0.66
	 *
	 * @param string $mysql Datetime stored in UTC.
	 * @return int
	 */
	private function utc_timestamp( string $mysql ): int {
		if ( '' === $mysql || '0000-00-00 00:00:00' === $mysql ) {
			return 0;
		}

		$stamp = strtotime( $mysql . ' UTC' );

		return false === $stamp ? 0 : $stamp;
	}
}
