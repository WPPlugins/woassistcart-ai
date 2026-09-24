<?php
/**
 * Persists sales conversation state.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Sales;

use WoassistcartAi\Contracts\Conversation_Repository_Interface;
use WoassistcartAi\Search\Followup_Intent;
use WoassistcartAi\Search\Intent_Extractor;
use WoassistcartAi\Session\Conversation;

defined( 'ABSPATH' ) || exit;

/**
 * Loads and stores {@see Sales_State} on conversation meta.
 *
 * @since 0.8.0
 */
final class Sales_State_Store {

	/**
	 * Conversations.
	 *
	 * @since 0.8.0
	 * @var Conversation_Repository_Interface
	 */
	private Conversation_Repository_Interface $conversations;

	/**
	 * Intent extractor.
	 *
	 * @since 0.8.0
	 * @var Intent_Extractor
	 */
	private Intent_Extractor $extractor;

	/**
	 * Constructor.
	 *
	 * @since 0.8.0
	 *
	 * @param Conversation_Repository_Interface $conversations Conversations.
	 * @param Intent_Extractor                  $extractor     Intent extractor.
	 */
	public function __construct( Conversation_Repository_Interface $conversations, Intent_Extractor $extractor ) {
		$this->conversations = $conversations;
		$this->extractor     = $extractor;
	}

	/**
	 * Hydrates state from conversation meta and the current shopper message.
	 *
	 * @since 0.8.0
	 *
	 * @param Conversation $conversation Conversation.
	 * @param string       $message      Shopper message.
	 * @return Sales_State
	 */
	public function load( Conversation $conversation, string $message ): Sales_State {
		$state  = Sales_State::from_meta( $conversation->meta[ Sales_State::META_KEY ] ?? null );
		$intent = Followup_Intent::from_message( $message );

		if ( $intent->should_absorb() ) {
			$state->absorb_message( $intent->search_text( $message ), $this->extractor );
		}

		return $state;
	}

	/**
	 * Writes the latest sales state onto the conversation.
	 *
	 * @since 0.8.0
	 *
	 * @param string      $conversation_uuid Conversation UUID.
	 * @param Sales_State $state             State.
	 * @return void
	 */
	public function save( string $conversation_uuid, Sales_State $state ): void {
		$this->conversations->merge_meta(
			$conversation_uuid,
			array( Sales_State::META_KEY => $state->to_meta() )
		);
	}
}
