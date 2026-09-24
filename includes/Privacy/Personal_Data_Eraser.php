<?php
/**
 * WordPress personal data eraser.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Privacy;

use WoassistcartAi\Data\Repository\Conversation_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Erases assistant-related personal data for a requester email.
 *
 * @since 1.0.0
 */
final class Personal_Data_Eraser {

	/**
	 * Conversations.
	 *
	 * @since 1.0.0
	 * @var Conversation_Repository
	 */
	private Conversation_Repository $conversations;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Conversation_Repository $conversations Conversations.
	 */
	public function __construct( Conversation_Repository $conversations ) {
		$this->conversations = $conversations;
	}

	/**
	 * Erase callback for WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @param string $email_address Requester email.
	 * @param int    $page          1-based page.
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public function erase( string $email_address, int $page = 1 ): array {
		$email           = sanitize_email( $email_address );
		$page            = max( 1, $page );
		$items_removed   = false;
		$items_retained  = false;
		$messages        = array();

		if ( '' === $email ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		$user    = get_user_by( 'email', $email );
		$user_id = ( $user instanceof \WP_User ) ? (int) $user->ID : 0;
		$done    = true;

		if ( $user_id > 0 ) {
			$removed = $this->conversations->delete_for_user( $user_id, 5 );

			if ( $removed > 0 ) {
				$items_removed = true;
				$messages[]    = sprintf(
					/* translators: %d: number of conversations */
					__( 'Removed %d assistant conversation(s).', 'woassistcart-ai' ),
					$removed
				);
			}

			$remaining = $this->conversations->list_for_user( $user_id, 1, 1 );
			$done      = array() === $remaining;

			if ( ! $done ) {
				$items_retained = true;
			}
		}

		return array(
			'items_removed'  => $items_removed,
			'items_retained' => $items_retained,
			'messages'       => $messages,
			'done'           => $done,
		);
	}
}
