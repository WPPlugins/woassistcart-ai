<?php
/**
 * Turn recording contract.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Contracts;

use WoassistcartAi\Session\Conversation;

defined( 'ABSPATH' ) || exit;

/**
 * Records that a conversation turn completed.
 *
 * @since 0.6.0
 */
interface Turn_Recorder_Interface {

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
	public function record_turn( Conversation $conversation, int $tokens = 0, int $cost_micros = 0 ): void;
}
