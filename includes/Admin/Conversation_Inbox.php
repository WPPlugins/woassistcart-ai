<?php
/**
 * Admin conversation inbox.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Data\Repository\Conversation_Repository;
use WoassistcartAi\Data\Repository\Feedback_Repository;
use WoassistcartAi\Data\Repository\Message_Repository;
use WoassistcartAi\Knowledge\Saved_Answers;
use WoassistcartAi\Channels\Channel_Desk;
use WoassistcartAi\LiveChat\Live_Chat;
use WoassistcartAi\Security\Audit_Logger;
use WoassistcartAi\Session\Conversation;
use WoassistcartAi\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * Lists, opens and deletes stored assistant conversations.
 *
 * @since 1.0.8
 */
final class Conversation_Inbox {

	private const PER_PAGE = 20;

	/**
	 * Conversations.
	 *
	 * @since 1.0.8
	 * @var Conversation_Repository
	 */
	private Conversation_Repository $conversations;

	/**
	 * Messages.
	 *
	 * @since 1.0.8
	 * @var Message_Repository
	 */
	private Message_Repository $messages;

	/**
	 * Audit logger.
	 *
	 * @since 1.0.8
	 * @var Audit_Logger
	 */
	private Audit_Logger $audit;

	/**
	 * Merchant-saved answers.
	 *
	 * @since 1.0.18
	 * @var Saved_Answers
	 */
	private Saved_Answers $saved_answers;

	/**
	 * Answer ratings.
	 *
	 * @since 1.0.12
	 * @var Feedback_Repository|null
	 */
	private ?Feedback_Repository $feedback;

	/**
	 * Live chat.
	 *
	 * @since 1.0.17
	 * @var Live_Chat|null
	 */
	private ?Live_Chat $live_chat;

	/**
	 * Channel desk.
	 *
	 * @since 1.0.20
	 * @var Channel_Desk|null
	 */
	private ?Channel_Desk $channels;

	/**
	 * Last saved-answer result for this request.
	 *
	 * @since 1.0.18
	 * @var array{ok:bool,message:string}|null
	 */
	private ?array $saved_result = null;

	/**
	 * Constructor.
	 *
	 * @since 1.0.8
	 *
	 * @param Conversation_Repository $conversations Conversations.
	 * @param Message_Repository      $messages      Messages.
	 * @param Audit_Logger            $audit         Audit logger.
	 * @param Saved_Answers           $saved_answers Merchant-saved answers.
	 */
	public function __construct(
		Conversation_Repository $conversations,
		Message_Repository $messages,
		Audit_Logger $audit,
		Saved_Answers $saved_answers,
		?Feedback_Repository $feedback = null,
		?Live_Chat $live_chat = null,
		?Channel_Desk $channels = null
	) {
		$this->conversations = $conversations;
		$this->messages      = $messages;
		$this->audit         = $audit;
		$this->saved_answers = $saved_answers;
		$this->feedback      = $feedback;
		$this->live_chat     = $live_chat;
		$this->channels      = $channels;
	}

	/**
	 * Hooks CSV export before admin HTML is sent.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'maybe_export' ) );
	}

	/**
	 * Streams a CSV download when the inbox export form is submitted.
	 *
	 * @since 1.0.11
	 *
	 * @return void
	 */
	public function maybe_export(): void {
		if ( empty( $_POST['woassistcart_ai_inbox_export'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked below.
			return;
		}

		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to export conversations.', 'woassistcart-ai' ) );
		}

		check_admin_referer( 'woassistcart_ai_inbox_export' );

		$scope = sanitize_key( wp_unslash( (string) $_POST['woassistcart_ai_inbox_export'] ) );
		$uuid  = isset( $_POST['conversation'] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_POST['conversation'] ) ) ) : '';
		$review = ! empty( $_POST['review'] );

		if ( 'one' === $scope ) {
			if ( ! Uuid::is_valid( $uuid ) ) {
				wp_die( esc_html__( 'That conversation could not be exported.', 'woassistcart-ai' ) );
			}

			$conversation = $this->conversations->find( $uuid );

			if ( null === $conversation || Conversation::STATUS_ERASED === $conversation->status ) {
				wp_die( esc_html__( 'That conversation is no longer available.', 'woassistcart-ai' ) );
			}

			$this->stream_csv(
				array(
					array(
						'id'               => $conversation->id,
						'uuid'             => $conversation->uuid,
						'user_id'          => $conversation->user_id,
						'status'           => $conversation->status,
						'channel'          => $conversation->channel,
						'turn_count'       => $conversation->turn_count,
						'started_at'       => $conversation->started_at,
						'last_activity_at' => $conversation->last_activity_at,
						'meta_json'        => wp_json_encode( $conversation->meta ),
					),
				),
				'woassistcart-ai-conversation-' . $conversation->uuid . '.csv'
			);
		}

		if ( ! in_array( $scope, array( 'all', 'review' ), true ) ) {
			wp_die( esc_html__( 'That conversation could not be exported.', 'woassistcart-ai' ) );
		}

		$needs_review = 'review' === $scope || $review;

		$this->stream_csv(
			$this->conversations->list_admin_export( $needs_review ),
			$needs_review ? 'woassistcart-ai-needs-review.csv' : 'woassistcart-ai-conversations.csv'
		);
	}

	/**
	 * Handles delete and review actions before the screen renders.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( Menu::CAPABILITY ) ) {
			return;
		}

		if ( empty( $_POST['woassistcart_ai_inbox_action'] ) ) {
			return;
		}

		check_admin_referer( 'woassistcart_ai_inbox' );

		$action = sanitize_key( wp_unslash( (string) $_POST['woassistcart_ai_inbox_action'] ) );
		$uuid   = isset( $_POST['conversation'] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_POST['conversation'] ) ) ) : '';

		if ( 'delete_answer' === $action ) {
			$id = isset( $_POST['answer_id'] ) ? sanitize_key( wp_unslash( (string) $_POST['answer_id'] ) ) : '';
			$this->saved_answers->delete( $id );
			$this->redirect( $this->list_url( false ), 'answer_deleted' );
		}

		if ( 'save_answer' === $action ) {
			$result = $this->saved_answers->save(
				isset( $_POST['saved_question'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['saved_question'] ) ) : '',
				isset( $_POST['saved_answer'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['saved_answer'] ) ) : ''
			);

			if ( ! empty( $result['ok'] ) && Uuid::is_valid( $uuid ) ) {
				$this->conversations->merge_meta(
					$uuid,
					array(
						'needs_review' => false,
						'reviewed_at'  => time(),
					)
				);
				$this->redirect( $this->detail_url( $uuid ), 'answer_saved' );
			}

			$this->saved_result = $result;

			if ( Uuid::is_valid( $uuid ) ) {
				return;
			}

			$this->redirect( $this->list_url( false ), ! empty( $result['ok'] ) ? 'answer_saved' : 'invalid' );
		}

		if ( ! Uuid::is_valid( $uuid ) ) {
			$this->redirect( $this->list_url( false ), 'invalid' );
		}

		$conversation = $this->conversations->find( $uuid );

		if ( null === $conversation || Conversation::STATUS_ERASED === $conversation->status ) {
			$this->redirect( $this->list_url( false ), 'missing' );
		}

		if ( 'delete' === $action ) {
			$this->conversations->erase( $uuid, 'admin_inbox' );
			$this->audit->record(
				'conversation.erased',
				null,
				array(
					'object_type' => 'conversation',
					'object_id'   => $conversation->id,
				)
			);
			$this->redirect( $this->list_url( false ), 'deleted' );
		}

		if ( 'live_reply' === $action && $this->live_chat ) {
			$reply = isset( $_POST['live_reply'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['live_reply'] ) ) : '';
			$ok    = $this->live_chat->reply( $uuid, $reply );
			if ( $ok && $this->channels ) {
				$this->channels->deliver_to_conversation( $uuid, $reply );
			}
			$this->redirect( $this->detail_url( $uuid ), $ok ? 'live_replied' : 'invalid' );
		}

		if ( 'live_close' === $action && $this->live_chat ) {
			$ok = $this->live_chat->close( $uuid );
			if ( $ok && $this->channels ) {
				$this->channels->deliver_to_conversation(
					$uuid,
					__( 'The store team ended this chat. You can keep shopping with the assistant.', 'woassistcart-ai' )
				);
			}
			$this->redirect( $this->detail_url( $uuid ), $ok ? 'live_closed' : 'invalid' );
		}

		if ( 'reviewed' === $action ) {
			$this->conversations->merge_meta(
				$uuid,
				array(
					'needs_review' => false,
					'reviewed_at'  => time(),
				)
			);
			$this->redirect( $this->detail_url( $uuid ), 'reviewed' );
		}

		$this->redirect( $this->list_url( false ), 'invalid' );
	}

	/**
	 * Renders the inbox or one transcript.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	public function render(): void {
		$this->render_notice();

		$uuid = isset( $_GET['conversation'] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_GET['conversation'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view.

		if ( '' !== $uuid && Uuid::is_valid( $uuid ) ) {
			$this->render_detail( $uuid );
			return;
		}

		$this->render_list();
	}

	/**
	 * Shows the result of the last inbox action.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	private function render_notice(): void {
		$code = isset( $_GET['inbox_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['inbox_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice.

		$messages = array(
			'deleted'        => __( 'Conversation deleted.', 'woassistcart-ai' ),
			'reviewed'       => __( 'Marked as reviewed.', 'woassistcart-ai' ),
			'answer_saved'   => __( 'Saved answer stored. The assistant will use it the next time a shopper asks this.', 'woassistcart-ai' ),
			'answer_deleted' => __( 'Saved answer deleted.', 'woassistcart-ai' ),
			'live_replied'   => __( 'Reply sent to the shopper.', 'woassistcart-ai' ),
			'live_closed'    => __( 'Live chat ended. The assistant can answer again.', 'woassistcart-ai' ),
			'missing'        => __( 'That conversation is no longer available.', 'woassistcart-ai' ),
			'invalid'        => __( 'That conversation could not be updated.', 'woassistcart-ai' ),
		);

		if ( is_array( $this->saved_result ) && empty( $this->saved_result['ok'] ) ) {
			printf(
				'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
				esc_html( (string) $this->saved_result['message'] )
			);
		}

		if ( ! isset( $messages[ $code ] ) ) {
			return;
		}

		$class = in_array( $code, array( 'deleted', 'reviewed', 'answer_saved', 'answer_deleted', 'live_replied', 'live_closed' ), true ) ? 'notice-success' : 'notice-error';

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $class ),
			esc_html( $messages[ $code ] )
		);
	}

	/**
	 * Conversation list.
	 *
	 * @since 1.0.8
	 *
	 * @return void
	 */
	private function render_list(): void {
		$filter = isset( $_GET['review'] ) ? sanitize_key( wp_unslash( (string) $_GET['review'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter.
		$review = 'needs' === $filter;
		$live   = 'live' === $filter;
		$page   = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$total  = $this->conversations->count_admin( $review, $live );
		$rows   = $this->conversations->list_admin( $page, self::PER_PAGE, $review, $live );
		$pages  = max( 1, (int) ceil( $total / self::PER_PAGE ) );

		Ui::card_open(
			__( 'Conversations', 'woassistcart-ai' ),
			__( 'Open a chat to read the transcript, or review questions the assistant could not answer.', 'woassistcart-ai' ),
			'chatbot'
		);

		echo '<div class="woassistcart-ai-inbox-filters">';
		printf(
			'<a class="%1$s" href="%2$s">%3$s</a>',
			esc_attr( ( $review || $live ) ? '' : 'is-active' ),
			esc_url( $this->list_url( false ) ),
			esc_html__( 'All conversations', 'woassistcart-ai' )
		);
		printf(
			'<a class="%1$s" href="%2$s">%3$s</a>',
			esc_attr( $review ? 'is-active' : '' ),
			esc_url( $this->list_url( true ) ),
			esc_html__( 'Needs review', 'woassistcart-ai' )
		);
		printf(
			'<a class="%1$s" href="%2$s">%3$s</a>',
			esc_attr( $live ? 'is-active' : '' ),
			esc_url( $this->list_url( false, 1, true ) ),
			esc_html__( 'Live chat', 'woassistcart-ai' )
		);
		$this->export_form( $review ? 'review' : 'all', '', $review );
		echo '</div>';

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'No conversations to show yet.', 'woassistcart-ai' ) . '</p>';
			Ui::card_close();
			$this->render_saved_answers();
			return;
		}

		echo '<div class="woassistcart-ai-table-wrap"><table class="widefat striped woassistcart-ai-inbox-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Last message', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Shopper', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Turns', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Updated', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'woassistcart-ai' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$id      = (int) ( $row['id'] ?? 0 );
			$uuid    = (string) ( $row['uuid'] ?? '' );
			$preview = $this->messages->last_content( $id, Message_Repository::ROLE_USER );
			$meta    = json_decode( (string) ( $row['meta_json'] ?? '' ), true );
			$meta    = is_array( $meta ) ? $meta : array();
			$flagged = $this->is_flagged( $meta );
			$live_st = isset( $meta['live_chat'] ) ? sanitize_key( (string) $meta['live_chat'] ) : '';
			$view    = $this->detail_url( $uuid );

			echo '<tr>';
			printf(
				'<td><a href="%1$s">%2$s</a></td>',
				esc_url( $view ),
				esc_html( $this->clip( $preview, 90 ) )
			);
			echo '<td>' . esc_html( $this->shopper_label( (int) ( $row['user_id'] ?? 0 ) ) ) . '</td>';
			echo '<td>' . esc_html( (string) (int) ( $row['turn_count'] ?? 0 ) ) . '</td>';
			echo '<td>' . esc_html( $this->when( (string) ( $row['last_activity_at'] ?? '' ) ) ) . '</td>';
			$status_label = __( 'Open', 'woassistcart-ai' );
			if ( 'waiting' === $live_st ) {
				$status_label = __( 'Waiting for a reply', 'woassistcart-ai' );
			} elseif ( 'active' === $live_st ) {
				$status_label = __( 'Live chat', 'woassistcart-ai' );
			} elseif ( $flagged ) {
				$status_label = __( 'Needs review', 'woassistcart-ai' );
			}
			echo '<td>' . esc_html( $status_label ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table></div>';

		if ( $pages > 1 ) {
			echo '<p class="woassistcart-ai-inbox-pager">';
			for ( $i = 1; $i <= $pages; $i++ ) {
				printf(
					'<a class="%1$s" href="%2$s">%3$d</a> ',
					esc_attr( $i === $page ? 'is-active' : '' ),
					esc_url( $this->list_url( $review, $i, $live ) ),
					absint( $i )
				);
			}
			echo '</p>';
		}

		Ui::card_close();

		$this->render_saved_answers();
	}

	/**
	 * One conversation transcript.
	 *
	 * @since 1.0.8
	 *
	 * @param string $uuid Conversation UUID.
	 * @return void
	 */
	private function render_detail( string $uuid ): void {
		$conversation = $this->conversations->find( $uuid );

		Ui::card_open(
			__( 'Conversation', 'woassistcart-ai' ),
			__( 'Messages stored by the assistant. Tool payloads stay on the server.', 'woassistcart-ai' ),
			'chatbot'
		);

		printf(
			'<p><a href="%1$s">%2$s</a></p>',
			esc_url( $this->list_url( false ) ),
			esc_html__( 'Back to conversations', 'woassistcart-ai' )
		);

		if ( null === $conversation || Conversation::STATUS_ERASED === $conversation->status ) {
			echo '<p>' . esc_html__( 'That conversation is no longer available.', 'woassistcart-ai' ) . '</p>';
			Ui::card_close();
			return;
		}

		echo '<p class="woassistcart-ai-inbox-meta">';
		echo esc_html( $this->shopper_label( $conversation->user_id ) );
		echo ' · ';
		echo esc_html( $this->when( $conversation->last_activity_at ) );
		if ( in_array( $conversation->channel, array( 'whatsapp', 'telegram' ), true ) ) {
			echo ' · ';
			echo esc_html( 'whatsapp' === $conversation->channel ? __( 'WhatsApp', 'woassistcart-ai' ) : __( 'Telegram', 'woassistcart-ai' ) );
		}
		if ( ! empty( $conversation->meta['handoff_email'] ) ) {
			echo ' · ';
			echo esc_html( (string) $conversation->meta['handoff_email'] );
		}
		if ( ! empty( $conversation->meta['order_request_number'] ) ) {
			echo ' · ';
			echo esc_html(
				sprintf(
					/* translators: 1: cancel or refund, 2: order number */
					__( '%1$s request for order #%2$s', 'woassistcart-ai' ),
					'refund' === ( $conversation->meta['order_request_type'] ?? '' ) ? __( 'Refund', 'woassistcart-ai' ) : __( 'Cancel', 'woassistcart-ai' ),
					(string) $conversation->meta['order_request_number']
				)
			);
		}
		echo '</p>';

		$messages = $this->messages->get_recent( $conversation->id, 100 );
		$ratings  = $this->feedback ? $this->feedback->map_for_conversation( $conversation->id ) : array();

		printf(
			'<div class="woassistcart-ai-inbox-thread" data-woassistcart-ai-live-messages data-uuid="%1$s">',
			esc_attr( $uuid )
		);

		foreach ( $messages as $message ) {
			$role = (string) ( $message['role'] ?? '' );

			if ( Message_Repository::ROLE_USER !== $role && Message_Repository::ROLE_ASSISTANT !== $role && Message_Repository::ROLE_AGENT !== $role ) {
				continue;
			}

			$class = Message_Repository::ROLE_USER === $role ? 'is-user' : ( Message_Repository::ROLE_AGENT === $role ? 'is-agent' : 'is-assistant' );
			$label = __( 'Assistant', 'woassistcart-ai' );
			if ( Message_Repository::ROLE_USER === $role ) {
				$label = __( 'Shopper', 'woassistcart-ai' );
			} elseif ( Message_Repository::ROLE_AGENT === $role ) {
				$label = __( 'Store team', 'woassistcart-ai' );
			}
			$rating = $ratings[ (int) ( $message['id'] ?? 0 ) ] ?? 0;

			printf( '<article class="woassistcart-ai-inbox-msg %1$s">', esc_attr( $class ) );
			printf( '<strong>%s</strong>', esc_html( $label ) );
			printf( '<p>%s</p>', esc_html( (string) ( $message['content'] ?? '' ) ) );

			if ( Message_Repository::ROLE_ASSISTANT === $role && 0 !== $rating ) {
				printf(
					'<p class="woassistcart-ai-inbox-rating">%s</p>',
					esc_html( $rating < 0 ? __( 'Shopper rating: Not helpful', 'woassistcart-ai' ) : __( 'Shopper rating: Helpful', 'woassistcart-ai' ) )
				);
			}

			echo '</article>';
		}

		echo '</div>';

		$live_status = $this->live_chat ? $this->live_chat->status( $conversation ) : '';
		$last_seq    = 0;
		foreach ( $messages as $message ) {
			$last_seq = max( $last_seq, (int) ( $message['seq'] ?? 0 ) );
		}

		if ( in_array( $live_status, array( Live_Chat::STATUS_WAITING, Live_Chat::STATUS_ACTIVE ), true ) ) {
			printf(
				'<div class="woassistcart-ai-live-reply" data-woassistcart-ai-live-thread data-uuid="%1$s" data-after="%2$d">',
				esc_attr( $uuid ),
				absint( $last_seq )
			);
			echo '<form method="post" class="woassistcart-ai-form">';
			wp_nonce_field( 'woassistcart_ai_inbox' );
			echo '<input type="hidden" name="woassistcart_ai_inbox_action" value="live_reply" />';
			printf( '<input type="hidden" name="conversation" value="%s" />', esc_attr( $uuid ) );
			echo '<p><label for="woassistcart-ai-live-reply"><strong>' . esc_html__( 'Reply in this chat', 'woassistcart-ai' ) . '</strong></label></p>';
			echo '<textarea id="woassistcart-ai-live-reply" name="live_reply" rows="3" class="large-text" required></textarea>';
			echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Send reply', 'woassistcart-ai' ) . '</button></p>';
			echo '</form>';
			echo '<form method="post" class="woassistcart-ai-inbox-action">';
			wp_nonce_field( 'woassistcart_ai_inbox' );
			echo '<input type="hidden" name="woassistcart_ai_inbox_action" value="live_close" />';
			printf( '<input type="hidden" name="conversation" value="%s" />', esc_attr( $uuid ) );
			echo '<button type="submit" class="button">' . esc_html__( 'End live chat', 'woassistcart-ai' ) . '</button>';
			echo '</form>';
			echo '</div>';
		}

		echo '<div class="woassistcart-ai-inbox-actions">';
		$this->action_form( $uuid, 'reviewed', __( 'Mark reviewed', 'woassistcart-ai' ), false );
		$this->export_form( 'one', $uuid, false );
		$this->action_form( $uuid, 'delete', __( 'Delete conversation', 'woassistcart-ai' ), true );
		echo '</div>';

		Ui::card_close();

		$this->render_save_answer_form( $uuid, $this->last_shopper_question( $messages ) );
		$this->render_saved_answers();
	}

	/**
	 * Form that stores an approved answer for a shopper question.
	 *
	 * @since 1.0.18
	 *
	 * @param string $uuid     Conversation UUID.
	 * @param string $question Last shopper question.
	 * @return void
	 */
	private function render_save_answer_form( string $uuid, string $question ): void {
		Ui::card_open(
			__( 'Save an answer', 'woassistcart-ai' ),
			__( 'If the assistant could not answer, write the reply shoppers should see next time they ask this.', 'woassistcart-ai' ),
			'qa'
		);

		echo '<form method="post" class="woassistcart-ai-form">';
		wp_nonce_field( 'woassistcart_ai_inbox' );
		echo '<input type="hidden" name="woassistcart_ai_inbox_action" value="save_answer" />';
		printf( '<input type="hidden" name="conversation" value="%s" />', esc_attr( $uuid ) );
		Ui::field_text( 'saved_question', __( 'Shopper question', 'woassistcart-ai' ), $question );
		Ui::field_textarea( 'saved_answer', __( 'Answer', 'woassistcart-ai' ), '', __( 'This text is shown as written. It does not change product prices or stock.', 'woassistcart-ai' ), 4 );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save answer', 'woassistcart-ai' ) . '</button></p>';
		echo '</form>';

		Ui::card_close();
	}

	/**
	 * Saved answers list.
	 *
	 * @since 1.0.18
	 *
	 * @return void
	 */
	private function render_saved_answers(): void {
		$rows = $this->saved_answers->all();

		Ui::card_open(
			__( 'Saved answers', 'woassistcart-ai' ),
			__( 'When a shopper asks the same question, the assistant uses the saved reply.', 'woassistcart-ai' ),
			'qa'
		);

		if ( array() === $rows ) {
			echo '<p>' . esc_html__( 'No saved answers yet.', 'woassistcart-ai' ) . '</p>';
			Ui::card_close();
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Question', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Answer', 'woassistcart-ai' ) . '</th>';
		echo '<th>' . esc_html__( 'Updated', 'woassistcart-ai' ) . '</th>';
		echo '<th></th>';
		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			$when = $row['updated'] > 0 ? wp_date( 'Y-m-d H:i', $row['updated'] ) : '';
			echo '<tr>';
			echo '<td>' . esc_html( $row['question'] ) . '</td>';
			echo '<td>' . esc_html( $row['answer'] ) . '</td>';
			echo '<td>' . esc_html( $when ) . '</td>';
			echo '<td>';
			echo '<form method="post" class="woassistcart-ai-inbox-action">';
			wp_nonce_field( 'woassistcart_ai_inbox' );
			echo '<input type="hidden" name="woassistcart_ai_inbox_action" value="delete_answer" />';
			printf( '<input type="hidden" name="answer_id" value="%s" />', esc_attr( $row['id'] ) );
			echo '<button type="submit" class="button-link-delete">' . esc_html__( 'Delete', 'woassistcart-ai' ) . '</button>';
			echo '</form>';
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		Ui::card_close();
	}

	/**
	 * Last shopper message in a transcript.
	 *
	 * @since 1.0.18
	 *
	 * @param array<int,array<string,mixed>> $messages Messages.
	 * @return string
	 */
	private function last_shopper_question( array $messages ): string {
		for ( $i = count( $messages ) - 1; $i >= 0; $i-- ) {
			if ( Message_Repository::ROLE_USER === (string) ( $messages[ $i ]['role'] ?? '' ) ) {
				return (string) ( $messages[ $i ]['content'] ?? '' );
			}
		}

		return '';
	}

	/**
	 * POST form that downloads conversations as CSV.
	 *
	 * @since 1.0.11
	 *
	 * @param string $scope  all, review, or one.
	 * @param string $uuid   Conversation UUID for a single export.
	 * @param bool   $review Whether the list filter is Needs review.
	 * @return void
	 */
	private function export_form( string $scope, string $uuid, bool $review ): void {
		$label = 'one' === $scope ? __( 'Export CSV', 'woassistcart-ai' ) : __( 'Export CSV', 'woassistcart-ai' );

		echo '<form method="post" class="woassistcart-ai-inbox-export">';
		wp_nonce_field( 'woassistcart_ai_inbox_export' );
		printf( '<input type="hidden" name="woassistcart_ai_inbox_export" value="%s" />', esc_attr( $scope ) );

		if ( '' !== $uuid ) {
			printf( '<input type="hidden" name="conversation" value="%s" />', esc_attr( $uuid ) );
		}

		if ( $review ) {
			echo '<input type="hidden" name="review" value="1" />';
		}

		printf( '<button type="submit" class="button">%s</button>', esc_html( $label ) );
		echo '</form>';
	}

	/**
	 * Writes conversation rows to a CSV download and stops.
	 *
	 * @since 1.0.11
	 *
	 * @param array<int,array<string,mixed>> $rows     Conversation rows.
	 * @param string                         $filename Download name.
	 * @return never
	 */
	private function stream_csv( array $rows, string $filename ): void {
		$this->audit->record(
			'conversation.exported',
			null,
			array(
				'object_type' => 'conversation',
				'count'       => count( $rows ),
			)
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );

		$output = fopen( 'php://output', 'w' );

		if ( false === $output ) {
			wp_die( esc_html__( 'The CSV file could not be created.', 'woassistcart-ai' ) );
		}

		fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streams a CSV download to php://output; WP_Filesystem cannot write to that stream.
		fputcsv(
			$output,
			array(
				'conversation_uuid',
				'shopper',
				'user_id',
				'channel',
				'status',
				'turns',
				'needs_review',
				'handoff_email',
				'started_at',
				'last_activity_at',
				'message_seq',
				'role',
				'message',
				'message_at',
			)
		);

		foreach ( $rows as $row ) {
			$this->write_csv_conversation( $output, $row );
		}

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the php://output CSV download stream.
		exit;
	}

	/**
	 * Writes one conversation and its shopper/assistant messages.
	 *
	 * @since 1.0.11
	 *
	 * @param resource             $output CSV stream.
	 * @param array<string,mixed>  $row    Conversation row.
	 * @return void
	 */
	private function write_csv_conversation( $output, array $row ): void {
		$id      = (int) ( $row['id'] ?? 0 );
		$meta    = json_decode( (string) ( $row['meta_json'] ?? '' ), true );
		$meta    = is_array( $meta ) ? $meta : array();
		$base    = array(
			$this->csv_cell( (string) ( $row['uuid'] ?? '' ) ),
			$this->csv_cell( $this->shopper_label( (int) ( $row['user_id'] ?? 0 ) ) ),
			(string) (int) ( $row['user_id'] ?? 0 ),
			$this->csv_cell( (string) ( $row['channel'] ?? '' ) ),
			$this->csv_cell( (string) ( $row['status'] ?? '' ) ),
			(string) (int) ( $row['turn_count'] ?? 0 ),
			$this->is_flagged( $meta ) ? 'yes' : 'no',
			$this->csv_cell( isset( $meta['handoff_email'] ) ? (string) $meta['handoff_email'] : '' ),
			$this->csv_cell( (string) ( $row['started_at'] ?? '' ) ),
			$this->csv_cell( (string) ( $row['last_activity_at'] ?? '' ) ),
		);
		$messages = $id > 0 ? $this->messages->get_transcript( $id ) : array();

		if ( array() === $messages ) {
			fputcsv( $output, array_merge( $base, array( '', '', '', '' ) ) );
			return;
		}

		foreach ( $messages as $message ) {
			fputcsv(
				$output,
				array_merge(
					$base,
					array(
						(string) (int) ( $message['seq'] ?? 0 ),
						$this->csv_cell( (string) ( $message['role'] ?? '' ) ),
						$this->csv_cell( (string) ( $message['content'] ?? '' ) ),
						$this->csv_cell( (string) ( $message['created_at'] ?? '' ) ),
					)
				)
			);
		}
	}

	/**
	 * Neutralizes spreadsheet formula injection in a CSV cell.
	 *
	 * @since 1.0.11
	 *
	 * @param string $value Cell value.
	 * @return string
	 */
	private function csv_cell( string $value ): string {
		if ( '' === $value ) {
			return '';
		}

		$first = $value[0];

		if ( in_array( $first, array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}

		return $value;
	}

	/**
	 * POST form for one inbox action.
	 *
	 * @since 1.0.8
	 *
	 * @param string $uuid    Conversation UUID.
	 * @param string $action  Action key.
	 * @param string $label   Button label.
	 * @param bool   $confirm Ask before delete.
	 * @return void
	 */
	private function action_form( string $uuid, string $action, string $label, bool $confirm ): void {
		echo '<form method="post" class="woassistcart-ai-inbox-action">';
		wp_nonce_field( 'woassistcart_ai_inbox' );
		printf( '<input type="hidden" name="woassistcart_ai_inbox_action" value="%s" />', esc_attr( $action ) );
		printf( '<input type="hidden" name="conversation" value="%s" />', esc_attr( $uuid ) );
		printf(
			'<button type="submit" class="button%1$s"%2$s>%3$s</button>',
			$confirm ? ' button-link-delete' : '',
			$confirm ? ' onclick="return confirm(\'' . esc_js( __( 'Delete this conversation?', 'woassistcart-ai' ) ) . '\');"' : '',
			esc_html( $label )
		);
		echo '</form>';
	}

	/**
	 * Whether a conversation still needs a store-owner look.
	 *
	 * @since 1.0.8
	 *
	 * @param array<string,mixed> $meta Conversation meta.
	 * @return bool
	 */
	private function is_flagged( array $meta ): bool {
		if ( ! empty( $meta['needs_review'] ) ) {
			return true;
		}

		if ( array_key_exists( 'needs_review', $meta ) && empty( $meta['needs_review'] ) ) {
			return false;
		}

		return ! empty( $meta['handoff_at'] );
	}

	/**
	 * Redirects after an inbox action.
	 *
	 * @since 1.0.8
	 *
	 * @param string $url  Destination.
	 * @param string $code Notice code.
	 * @return never
	 */
	private function redirect( string $url, string $code ): void {
		wp_safe_redirect( add_query_arg( 'inbox_notice', $code, $url ) );
		exit;
	}

	/**
	 * Inbox list URL.
	 *
	 * @since 1.0.8
	 *
	 * @param bool $review Needs-review filter.
	 * @param int  $page   Page number.
	 * @return string
	 */
	private function list_url( bool $review, int $page = 1, bool $live = false ): string {
		$args = array(
			'page' => Menu::PAGE_SLUG,
			'tab'  => 'conversations',
		);

		if ( $live ) {
			$args['review'] = 'live';
		} elseif ( $review ) {
			$args['review'] = 'needs';
		}

		if ( $page > 1 ) {
			$args['paged'] = $page;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Transcript URL.
	 *
	 * @since 1.0.8
	 *
	 * @param string $uuid Conversation UUID.
	 * @return string
	 */
	private function detail_url( string $uuid ): string {
		return add_query_arg(
			array(
				'page'         => Menu::PAGE_SLUG,
				'tab'          => 'conversations',
				'conversation' => $uuid,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Shopper label for the list.
	 *
	 * @since 1.0.8
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private function shopper_label( int $user_id ): string {
		if ( $user_id < 1 ) {
			return __( 'Guest', 'woassistcart-ai' );
		}

		$user = get_userdata( $user_id );

		return $user ? $user->display_name : __( 'Customer', 'woassistcart-ai' );
	}

	/**
	 * Local time for a UTC stamp.
	 *
	 * @since 1.0.8
	 *
	 * @param string $utc UTC datetime.
	 * @return string
	 */
	private function when( string $utc ): string {
		if ( '' === $utc || '0000-00-00 00:00:00' === $utc ) {
			return '';
		}

		$stamp = strtotime( $utc . ' UTC' );

		return $stamp ? wp_date( 'Y-m-d H:i', $stamp ) : $utc;
	}

	/**
	 * Short preview.
	 *
	 * @since 1.0.8
	 *
	 * @param string $text Text.
	 * @param int    $max  Max length.
	 * @return string
	 */
	private function clip( string $text, int $max ): string {
		$text = trim( wp_strip_all_tags( $text ) );

		if ( '' === $text ) {
			return __( '(No shopper message)', 'woassistcart-ai' );
		}

		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}

		return rtrim( mb_substr( $text, 0, $max - 1 ) ) . '…';
	}
}
