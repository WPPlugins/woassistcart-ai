<?php
/**
 * Confirmation broker.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Security;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Idempotency_Store_Interface;
use WoassistcartAi\Contracts\Intent_Store_Interface;
use WoassistcartAi\Contracts\Tool_Interface;
use WoassistcartAi\Support\Uuid;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Stages mutating tool arguments on the server. Clients cannot swap product or quantity.
 *
 * @since 0.5.0
 */
final class Confirmation_Broker {

	/**
	 * Intent TTL in seconds.
	 *
	 * @since 0.5.0
	 * @var int
	 */
	public const TTL = 300;

	/**
	 * Intent store.
	 *
	 * @since 0.5.0
	 * @var Intent_Store_Interface
	 */
	private Intent_Store_Interface $intents;

	/**
	 * Idempotency store.
	 *
	 * @since 0.5.0
	 * @var Idempotency_Store_Interface
	 */
	private Idempotency_Store_Interface $idempotency;

	/**
	 * Audit logger.
	 *
	 * @since 0.5.0
	 * @var Audit_Logger|null
	 */
	private ?Audit_Logger $audit;

	/**
	 * Constructor.
	 *
	 * @since 0.5.0
	 *
	 * @param Intent_Store_Interface      $intents     Intents.
	 * @param Idempotency_Store_Interface $idempotency Idempotency.
	 * @param Audit_Logger|null           $audit       Audit.
	 */
	public function __construct(
		Intent_Store_Interface $intents,
		Idempotency_Store_Interface $idempotency,
		?Audit_Logger $audit = null
	) {
		$this->intents     = $intents;
		$this->idempotency = $idempotency;
		$this->audit       = $audit;
	}

	/**
	 * Stages a validated mutation for human confirmation.
	 *
	 * @since 0.5.0
	 *
	 * @param Tool_Interface           $tool     Tool.
	 * @param array<string,mixed>      $args     Canonical args.
	 * @param Agent_Context_Interface $context  Context.
	 * @param Tool_Result              $preview  Live preview.
	 * @return Tool_Result
	 */
	public function stage(
		Tool_Interface $tool,
		array $args,
		Agent_Context_Interface $context,
		Tool_Result $preview
	): Tool_Result {
		$actor_key = $context->get_actor()->bucket_key();
		$key       = $this->idempotency_key( $context->get_conversation_id(), $tool->get_name(), $args, $actor_key );

		$uuid = $this->intents->create_pending(
			array(
				'conversation_id' => $context->get_conversation_id(),
				'tool_name'       => $tool->get_name(),
				'idempotency_key' => $key,
				'ttl'             => self::TTL,
				'payload'         => array(
					'tool_args'          => $args,
					'actor_key'          => $actor_key,
					'conversation_uuid'  => $context->get_conversation_uuid(),
					'preview'            => $preview->data,
				),
			)
		);

		if ( $this->audit ) {
			$this->audit->record(
				'cart.intent_staged',
				$context->get_actor(),
				array(
					'object_type' => 'intent',
					'tool'        => $tool->get_name(),
					'intent'      => $uuid,
				)
			);
		}

		$data = $preview->data;
		$data['intent_uuid'] = $uuid;
		$data['expires_in']  = self::TTL;
		$data['tool']        = $tool->get_name();

		return Tool_Result::confirmation_required(
			$data,
			$preview->refs,
			$preview->message ?? 'Confirm this cart change. Prices come from WooCommerce, not the assistant.'
		);
	}

	/**
	 * Returns staged tool name and args after ownership checks. Null on failure.
	 *
	 * @since 0.5.0
	 *
	 * @param string                   $uuid    Intent UUID.
	 * @param Agent_Context_Interface $context Context.
	 * @return array{tool:string,args:array<string,mixed>,uuid:string}|Tool_Result
	 */
	public function redeem( string $uuid, Agent_Context_Interface $context ) {
		if ( ! Uuid::is_valid( $uuid ) ) {
			return Tool_Result::not_found( 'That confirmation is no longer available.' );
		}

		$row = $this->intents->find_by_uuid( $uuid );

		if ( ! $row ) {
			return Tool_Result::not_found( 'That confirmation is no longer available.' );
		}

		$payload = isset( $row['payload'] ) && is_array( $row['payload'] ) ? $row['payload'] : array();

		if ( (int) ( $row['conversation_id'] ?? 0 ) !== $context->get_conversation_id() ) {
			return Tool_Result::not_found( 'That confirmation is no longer available.' );
		}

		$actor_key = isset( $payload['actor_key'] ) ? (string) $payload['actor_key'] : '';

		if ( ! hash_equals( $actor_key, $context->get_actor()->bucket_key() ) ) {
			return Tool_Result::not_found( 'That confirmation is no longer available.' );
		}

		$conversation_uuid = isset( $payload['conversation_uuid'] ) ? (string) $payload['conversation_uuid'] : '';

		if ( '' !== $context->get_conversation_uuid() && ! hash_equals( $conversation_uuid, $context->get_conversation_uuid() ) ) {
			return Tool_Result::not_found( 'That confirmation is no longer available.' );
		}

		$replay = $this->replay( $uuid );

		if ( $replay ) {
			return $replay;
		}

		$status = isset( $row['status'] ) ? (string) $row['status'] : '';

		if ( 'pending' !== $status ) {
			return Tool_Result::not_found( 'That confirmation is no longer available.' );
		}

		if ( ! $this->intents->mark_redeemed( $uuid ) ) {
			$again = $this->replay( $uuid );

			return $again ? $again : Tool_Result::not_found( 'That confirmation is no longer available.' );
		}

		$args = isset( $payload['tool_args'] ) && is_array( $payload['tool_args'] ) ? $payload['tool_args'] : array();

		if ( $this->audit ) {
			$this->audit->record(
				'cart.intent_redeemed',
				$context->get_actor(),
				array(
					'object_type' => 'intent',
					'tool'        => (string) ( $row['tool_name'] ?? '' ),
					'intent'      => $uuid,
				)
			);
		}

		return array(
			'tool' => (string) ( $row['tool_name'] ?? '' ),
			'args' => $args,
			'uuid' => $uuid,
		);
	}

	/**
	 * Stores the executed result for replays.
	 *
	 * @since 0.5.0
	 *
	 * @param string      $uuid   Intent UUID.
	 * @param string      $tool   Tool name.
	 * @param Tool_Result $result Result.
	 * @return void
	 */
	public function remember( string $uuid, string $tool, Tool_Result $result ): void {
		$this->idempotency->put( 'intent:' . $uuid, $tool, $result->to_array() );
	}

	/**
	 * Returns a stored result for a redeemed intent.
	 *
	 * @since 0.5.0
	 *
	 * @param string $uuid Intent UUID.
	 * @return Tool_Result|null
	 */
	public function replay( string $uuid ): ?Tool_Result {
		$stored = $this->idempotency->get( 'intent:' . $uuid );

		if ( ! is_array( $stored ) ) {
			return null;
		}

		return new Tool_Result(
			! empty( $stored['ok'] ),
			isset( $stored['status'] ) ? (string) $stored['status'] : Tool_Result::STATUS_OK,
			isset( $stored['data'] ) && is_array( $stored['data'] ) ? $stored['data'] : array(),
			isset( $stored['refs'] ) && is_array( $stored['refs'] ) ? $stored['refs'] : array(),
			isset( $stored['meta'] ) && is_array( $stored['meta'] ) ? $stored['meta'] : array(),
			isset( $stored['message'] ) ? (string) $stored['message'] : null
		);
	}

	/**
	 * Cancels a pending intent.
	 *
	 * @since 0.5.0
	 *
	 * @param string                   $uuid    UUID.
	 * @param Agent_Context_Interface $context Context.
	 * @return bool
	 */
	public function cancel( string $uuid, Agent_Context_Interface $context ): bool {
		$row = $this->intents->find_by_uuid( $uuid );

		if ( ! $row || (int) ( $row['conversation_id'] ?? 0 ) !== $context->get_conversation_id() ) {
			return false;
		}

		$payload = isset( $row['payload'] ) && is_array( $row['payload'] ) ? $row['payload'] : array();
		$actor   = isset( $payload['actor_key'] ) ? (string) $payload['actor_key'] : '';

		if ( ! hash_equals( $actor, $context->get_actor()->bucket_key() ) ) {
			return false;
		}

		return $this->intents->mark_cancelled( $uuid );
	}

	/**
	 * Builds an idempotency key.
	 *
	 * @since 0.5.0
	 *
	 * @param int                  $conversation_id Conversation ID.
	 * @param string               $tool            Tool.
	 * @param array<string,mixed>  $args            Args.
	 * @param string               $actor_key       Actor key.
	 * @return string
	 */
	private function idempotency_key( int $conversation_id, string $tool, array $args, string $actor_key ): string {
		$encoded = wp_json_encode( $args );
		$salt    = defined( 'AUTH_SALT' ) ? AUTH_SALT : 'woassistcart-ai';

		return hash_hmac(
			'sha256',
			$conversation_id . '|' . $tool . '|' . ( is_string( $encoded ) ? $encoded : '' ) . '|' . $actor_key,
			$salt
		);
	}
}
