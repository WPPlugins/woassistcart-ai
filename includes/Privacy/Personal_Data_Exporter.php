<?php
/**
 * WordPress personal data exporter.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Privacy;

use WoassistcartAi\Data\Repository\Conversation_Repository;
use WoassistcartAi\Data\Repository\Message_Repository;
use WoassistcartAi\Data\Repository\Tool_Call_Repository;
use WoassistcartAi\Leads\Lead_Book;

defined( 'ABSPATH' ) || exit;

/**
 * Exports assistant-related personal data for a requester email.
 *
 * @since 1.0.0
 */
final class Personal_Data_Exporter {

	/**
	 * Conversations.
	 *
	 * @since 1.0.0
	 * @var Conversation_Repository
	 */
	private Conversation_Repository $conversations;

	/**
	 * Messages.
	 *
	 * @since 1.0.0
	 * @var Message_Repository
	 */
	private Message_Repository $messages;

	/**
	 * Tool calls.
	 *
	 * @since 1.0.0
	 * @var Tool_Call_Repository
	 */
	private Tool_Call_Repository $tool_calls;

	/**
	 * Leads.
	 *
	 * @since 1.0.10
	 * @var Lead_Book|null
	 */
	private ?Lead_Book $leads;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Conversation_Repository $conversations Conversations.
	 * @param Message_Repository      $messages      Messages.
	 * @param Tool_Call_Repository    $tool_calls    Tool calls.
	 * @param Lead_Book|null          $leads         Lead book.
	 */
	public function __construct(
		Conversation_Repository $conversations,
		Message_Repository $messages,
		Tool_Call_Repository $tool_calls,
		?Lead_Book $leads = null
	) {
		$this->conversations = $conversations;
		$this->messages      = $messages;
		$this->tool_calls    = $tool_calls;
		$this->leads         = $leads;
	}

	/**
	 * Export callback for WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @param string $email_address Requester email.
	 * @param int    $page          1-based page.
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public function export( string $email_address, int $page = 1 ): array {
		$email = sanitize_email( $email_address );
		$page  = max( 1, $page );
		$data  = array();

		if ( '' === $email ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$user    = get_user_by( 'email', $email );
		$user_id = ( $user instanceof \WP_User ) ? (int) $user->ID : 0;

		if ( $user_id > 0 ) {
			$conversations = $this->conversations->list_for_user( $user_id, $page, 5 );

			foreach ( $conversations as $conversation ) {
				$id      = (int) ( $conversation['id'] ?? 0 );
				$uuid    = (string) ( $conversation['uuid'] ?? '' );
				$items   = array(
					array(
						'name'  => __( 'Conversation ID', 'woassistcart-ai' ),
						'value' => $uuid,
					),
					array(
						'name'  => __( 'Started', 'woassistcart-ai' ),
						'value' => (string) ( $conversation['started_at'] ?? '' ),
					),
				);

				foreach ( $this->messages->get_recent( $id, 50 ) as $message ) {
					$role = (string) ( $message['role'] ?? '' );

					if ( ! in_array( $role, array( 'user', 'assistant', 'agent' ), true ) ) {
						continue;
					}

					$items[] = array(
						'name'  => sprintf(
							/* translators: 1: message role, 2: timestamp */
							__( 'Message (%1$s @ %2$s)', 'woassistcart-ai' ),
							$role,
							(string) ( $message['created_at'] ?? '' )
						),
						'value' => (string) ( $message['content'] ?? '' ),
					);
				}

				foreach ( $this->tool_calls->get_for_conversation( $id, 50 ) as $call ) {
					$items[] = array(
						'name'  => sprintf(
							/* translators: %s: tool name */
							__( 'Tool used: %s', 'woassistcart-ai' ),
							(string) ( $call['tool_name'] ?? '' )
						),
						'value' => (string) ( $call['created_at'] ?? '' ),
					);
				}

				$data[] = array(
					'group_id'          => 'woassistcart-ai-conversations',
					'group_label'       => __( 'WoAssistCart AI — Conversations', 'woassistcart-ai' ),
					'group_description' => __( 'Chat history stored for your logged-in account.', 'woassistcart-ai' ),
					'item_id'           => 'woassistcart-ai-conversation-' . $id,
					'data'              => $items,
				);
			}

			$done = count( $conversations ) < 5;
		} else {
			$done = true;
		}

		if ( $this->leads && 1 === $page ) {
			foreach ( $this->leads->for_email( $email ) as $lead ) {
				$data[] = array(
					'group_id'          => 'woassistcart-ai-leads',
					'group_label'       => __( 'WoAssistCart AI — Leads', 'woassistcart-ai' ),
					'group_description' => __( 'Name and email saved from the shopping assistant.', 'woassistcart-ai' ),
					'item_id'           => 'woassistcart-ai-lead-' . $lead['id'],
					'data'              => array(
						array(
							'name'  => __( 'Name', 'woassistcart-ai' ),
							'value' => $lead['name'],
						),
						array(
							'name'  => __( 'Email', 'woassistcart-ai' ),
							'value' => $lead['email'],
						),
						array(
							'name'  => __( 'Marketing consent', 'woassistcart-ai' ),
							'value' => $lead['consent'] ? __( 'Yes', 'woassistcart-ai' ) : __( 'No', 'woassistcart-ai' ),
						),
					),
				);
			}
		}

		return array(
			'data' => $data,
			'done' => $done,
		);
	}
}
