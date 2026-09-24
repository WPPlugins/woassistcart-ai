<?php
/**
 * Ownership-checked order service.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Order;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Guest_Order_Grant_Store_Interface;
use WoassistcartAi\Contracts\Order_Reader_Interface;
use WoassistcartAi\Contracts\Order_Service_Interface;
use WoassistcartAi\Contracts\Rate_Limiter_Interface;
use WoassistcartAi\Data\Repository\Audit_Repository;
use WoassistcartAi\DTO\Order_DTO;
use WoassistcartAi\DTO\Order_Record;
use WoassistcartAi\Exceptions\Order_Exception;
use WoassistcartAi\Security\Audit_Logger;
use WoassistcartAi\Session\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Every lookup re-checks ownership against the server-resolved actor.
 *
 * Shop managers chatting as customers are not exempt: customer_id must match
 * the authenticated user ID. Guests must prove order number plus billing email
 * before any order payload is returned, and that proof is bound to this
 * conversation only.
 *
 * @since 0.7.0
 */
final class Order_Service implements Order_Service_Interface {

	/**
	 * Reader.
	 *
	 * @since 0.7.0
	 * @var Order_Reader_Interface
	 */
	private Order_Reader_Interface $reader;

	/**
	 * Guest grants.
	 *
	 * @since 0.7.0
	 * @var Guest_Order_Grant_Store_Interface
	 */
	private Guest_Order_Grant_Store_Interface $grants;

	/**
	 * HMAC hasher for email and order-key comparisons.
	 *
	 * @since 0.7.0
	 * @var callable(string):string
	 */
	private $hash;

	/**
	 * Rate limiter.
	 *
	 * @since 0.7.0
	 * @var Rate_Limiter_Interface|null
	 */
	private ?Rate_Limiter_Interface $limiter;

	/**
	 * Audit logger.
	 *
	 * @since 0.7.0
	 * @var Audit_Logger|null
	 */
	private ?Audit_Logger $audit;

	/**
	 * Constructor.
	 *
	 * @since 0.7.0
	 *
	 * @param Order_Reader_Interface            $reader  Order reader.
	 * @param Guest_Order_Grant_Store_Interface $grants  Guest grants.
	 * @param callable                          $hash    HMAC hasher.
	 * @param Rate_Limiter_Interface|null       $limiter Rate limiter.
	 * @param Audit_Logger|null                 $audit   Audit logger.
	 */
	public function __construct(
		Order_Reader_Interface $reader,
		Guest_Order_Grant_Store_Interface $grants,
		callable $hash,
		?Rate_Limiter_Interface $limiter = null,
		?Audit_Logger $audit = null
	) {
		$this->reader  = $reader;
		$this->grants  = $grants;
		$this->hash    = $hash;
		$this->limiter = $limiter;
		$this->audit   = $audit;
	}

	/**
	 * {@inheritDoc}
	 */
	public function list_for_actor( Agent_Context_Interface $context, int $limit = 5 ): array {
		$actor = $context->get_actor();
		$limit = max( 1, min( 10, $limit ) );

		if ( ! $actor->is_logged_in() ) {
			throw Order_Exception::not_permitted();
		}

		$records = $this->reader->list_for_customer( $actor->user_id, $limit );
		$orders  = array();

		foreach ( $records as $record ) {
			if ( ! $this->owns_as_customer( $actor, $record ) ) {
				continue;
			}

			$orders[] = $record->dto;
		}

		$this->audit(
			'order.list',
			$actor,
			array(
				'object_type' => 'order_list',
				'count'       => count( $orders ),
			),
			Audit_Repository::OUTCOME_ALLOWED
		);

		return $orders;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_for_actor( Agent_Context_Interface $context, int $order_id = 0, string $order_number = '' ): Order_DTO {
		$order_number = $this->normalize_order_number( $order_number );

		if ( '' !== $order_number ) {
			$record   = $this->reader->get_by_number( $order_number );
			$audit_id = absint( $order_number );

			if ( 0 === $audit_id && null !== $record ) {
				$audit_id = $record->dto->id;
			}

			return $this->reveal( $context, $record, $audit_id );
		}

		$order_id = absint( $order_id );

		if ( 0 === $order_id ) {
			return $this->latest_for_actor( $context );
		}

		$record = $this->reader->get_by_id( $order_id );

		if ( null === $record ) {
			$record = $this->reader->get_by_number( (string) $order_id );
		}

		return $this->reveal( $context, $record, $order_id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function verify_guest_order( Agent_Context_Interface $context, string $order_number, string $email, string $order_key = '' ): Order_DTO {
		$actor = $context->get_actor();

		if ( $actor->is_logged_in() ) {
			throw Order_Exception::not_permitted();
		}

		$uuid = $context->get_conversation_uuid();

		if ( '' === $uuid ) {
			throw Order_Exception::verification_required();
		}

		if ( null !== $this->limiter && ! $this->limiter->allow( $actor, 'order' ) ) {
			$this->audit(
				'order.verify',
				$actor,
				array(
					'object_type' => 'order',
					'reason'      => 'rate_limited',
				),
				Audit_Repository::OUTCOME_DENIED
			);

			throw Order_Exception::rate_limited();
		}

		$email = $this->normalize_email( $email );

		if ( '' === $email || ! is_email( $email ) ) {
			throw Order_Exception::invalid(
				esc_html( __( 'Enter the billing email used at checkout.', 'woassistcart-ai' ) )
			);
		}

		$order_number = $this->normalize_order_number( $order_number );

		if ( '' === $order_number ) {
			throw Order_Exception::invalid(
				esc_html( __( 'Enter an order number.', 'woassistcart-ai' ) )
			);
		}

		$record = $this->reader->get_by_number( $order_number );

		if ( null === $record || ! $this->proof_matches( $record, $email, $order_key ) ) {
			$this->audit(
				'order.verify',
				$actor,
				array(
					'object_type' => 'order',
					'reason'      => 'mismatch',
				),
				Audit_Repository::OUTCOME_DENIED
			);

			throw Order_Exception::not_found();
		}

		$this->grants->grant( $uuid, $record->dto->id );

		$this->audit(
			'order.verify',
			$actor,
			array(
				'object_type' => 'order',
				'object_id'   => $record->dto->id,
			),
			Audit_Repository::OUTCOME_ALLOWED
		);

		return $record->dto;
	}

	/**
	 * Latest order the actor is allowed to see.
	 *
	 * @since 0.7.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @return Order_DTO
	 */
	private function latest_for_actor( Agent_Context_Interface $context ): Order_DTO {
		$actor = $context->get_actor();

		if ( $actor->is_logged_in() ) {
			$records = $this->reader->list_for_customer( $actor->user_id, 1 );
			$record  = $records[0] ?? null;

			return $this->reveal( $context, $record instanceof Order_Record ? $record : null, 0 );
		}

		$ids = $this->grants->list_ids( $context->get_conversation_uuid() );

		if ( array() === $ids ) {
			throw Order_Exception::verification_required();
		}

		foreach ( $ids as $id ) {
			$record = $this->reader->get_by_id( $id );

			if ( null !== $record && $this->grants->has( $context->get_conversation_uuid(), $id ) ) {
				return $this->reveal( $context, $record, $id );
			}
		}

		throw Order_Exception::verification_required();
	}

	/**
	 * Returns the DTO only after an ownership check. Missing and foreign orders
	 * are indistinguishable.
	 *
	 * @since 0.7.0
	 *
	 * @param Agent_Context_Interface $context  Context.
	 * @param Order_Record|null       $record   Loaded record.
	 * @param int                     $order_id Requested ID for audit.
	 * @return Order_DTO
	 */
	private function reveal( Agent_Context_Interface $context, ?Order_Record $record, int $order_id ): Order_DTO {
		$actor = $context->get_actor();

		if ( null === $record || ! $this->can_view( $context, $record ) ) {
			$this->audit(
				'order.lookup',
				$actor,
				array(
					'object_type' => 'order',
					'object_id'   => $order_id,
					'reason'      => null === $record ? 'missing' : 'forbidden',
				),
				Audit_Repository::OUTCOME_DENIED
			);

			if ( $actor->is_guest() && 0 === $order_id && array() === $this->grants->list_ids( $context->get_conversation_uuid() ) ) {
				throw Order_Exception::verification_required();
			}

			if ( $actor->is_guest() && ! $this->has_any_grant( $context ) && 0 < $order_id ) {
				throw Order_Exception::verification_required();
			}

			throw Order_Exception::not_found();
		}

		if ( $actor->is_guest() ) {
			$uuid = $context->get_conversation_uuid();

			if ( '' !== $uuid && ! $this->grants->has( $uuid, $record->dto->id ) ) {
				$this->grants->grant( $uuid, $record->dto->id );
			}
		}

		$this->audit(
			'order.lookup',
			$actor,
			array(
				'object_type' => 'order',
				'object_id'   => $record->dto->id,
			),
			Audit_Repository::OUTCOME_ALLOWED
		);

		return $record->dto;
	}

	/**
	 * Whether the current actor may see this record.
	 *
	 * @since 0.7.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @param Order_Record            $record  Record.
	 * @return bool
	 */
	private function can_view( Agent_Context_Interface $context, Order_Record $record ): bool {
		$actor = $context->get_actor();

		if ( $actor->is_logged_in() ) {
			return $this->owns_as_customer( $actor, $record );
		}

		$uuid = $context->get_conversation_uuid();

		if ( '' === $uuid ) {
			return false;
		}

		if ( $this->grants->has( $uuid, $record->dto->id ) ) {
			return true;
		}

		return $this->shares_verified_guest_email( $context, $record );
	}

	/**
	 * After a guest proves one order, other orders with that billing email
	 * may be read in the same conversation. Foreign emails stay hidden.
	 *
	 * @since 0.10.1
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @param Order_Record            $record  Candidate order.
	 * @return bool
	 */
	private function shares_verified_guest_email( Agent_Context_Interface $context, Order_Record $record ): bool {
		$email = $this->normalize_email( $record->billing_email );

		if ( '' === $email ) {
			return false;
		}

		foreach ( $this->grants->list_ids( $context->get_conversation_uuid() ) as $id ) {
			$granted = $this->reader->get_by_id( $id );

			if ( null === $granted ) {
				continue;
			}

			$granted_email = $this->normalize_email( $granted->billing_email );

			if ( '' !== $granted_email && $this->hashed_equals( $email, $granted_email ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Logged-in ownership: WooCommerce customer ID must match the auth cookie.
	 *
	 * Guest-checkout orders (customer_id 0) also match when the billing email
	 * is the signed-in account email. Shop-manager capability does not bypass
	 * this check.
	 *
	 * @since 0.7.0
	 *
	 * @param Actor        $actor  Actor.
	 * @param Order_Record $record Record.
	 * @return bool
	 */
	private function owns_as_customer( Actor $actor, Order_Record $record ): bool {
		if ( ! $actor->is_logged_in() || 0 >= $actor->user_id ) {
			return false;
		}

		if ( $record->customer_id === $actor->user_id ) {
			return true;
		}

		$account_email = $this->account_email( $actor );

		if ( '' === $account_email || '' === $record->billing_email ) {
			return false;
		}

		return $this->hashed_equals( $this->normalize_email( $record->billing_email ), $account_email );
	}

	/**
	 * Whether guest proof matches the loaded order.
	 *
	 * @since 0.7.0
	 *
	 * @param Order_Record $record    Record.
	 * @param string       $email     Normalized email.
	 * @param string       $order_key Optional order key.
	 * @return bool
	 */
	private function proof_matches( Order_Record $record, string $email, string $order_key ): bool {
		if ( ! $this->hashed_equals( $this->normalize_email( $record->billing_email ), $email ) ) {
			return false;
		}

		$order_key = trim( $order_key );

		if ( '' === $order_key ) {
			return true;
		}

		return $this->hashed_equals( $record->order_key, $order_key );
	}

	/**
	 * Timing-safe comparison of HMAC digests.
	 *
	 * @since 0.7.0
	 *
	 * @param string $left  Left value.
	 * @param string $right Right value.
	 * @return bool
	 */
	private function hashed_equals( string $left, string $right ): bool {
		$hash = $this->hash;

		return hash_equals( $hash( $left ), $hash( $right ) );
	}

	/**
	 * Normalizes an email for comparison.
	 *
	 * @since 0.7.0
	 *
	 * @param string $email Email.
	 * @return string
	 */
	private function normalize_email( string $email ): string {
		$email = strtolower( trim( $email ) );

		if ( function_exists( 'sanitize_email' ) ) {
			$email = sanitize_email( $email );
		}

		return is_string( $email ) ? $email : '';
	}

	/**
	 * Account email for the authenticated actor.
	 *
	 * @since 0.8.1
	 *
	 * @param Actor $actor Actor.
	 * @return string
	 */
	private function account_email( Actor $actor ): string {
		if ( ! function_exists( 'get_userdata' ) ) {
			return '';
		}

		$user = get_userdata( $actor->user_id );

		if ( ! $user || empty( $user->user_email ) ) {
			return '';
		}

		return $this->normalize_email( (string) $user->user_email );
	}

	/**
	 * Strips shopper punctuation from a quoted order number.
	 *
	 * @since 0.8.1
	 *
	 * @param string $number Raw number.
	 * @return string
	 */
	private function normalize_order_number( string $number ): string {
		$number = trim( $number );
		$number = ltrim( $number, '#' );

		return trim( $number );
	}

	/**
	 * Whether the conversation has any live guest grant.
	 *
	 * @since 0.7.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @return bool
	 */
	private function has_any_grant( Agent_Context_Interface $context ): bool {
		return array() !== $this->grants->list_ids( $context->get_conversation_uuid() );
	}

	/**
	 * Writes an audit row when a logger is wired.
	 *
	 * @since 0.7.0
	 *
	 * @param string              $event   Event name.
	 * @param Actor               $actor   Actor.
	 * @param array<string,mixed> $context Context.
	 * @param string              $outcome Outcome.
	 * @return void
	 */
	private function audit( string $event, Actor $actor, array $context, string $outcome ): void {
		if ( null === $this->audit ) {
			return;
		}

		$this->audit->record( $event, $actor, $context, $outcome );
	}
}
