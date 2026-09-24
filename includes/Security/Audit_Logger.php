<?php
/**
 * Audit logging.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Security;

use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Data\Repository\Audit_Repository;
use WoassistcartAi\Exceptions\Data_Exception;
use WoassistcartAi\Session\Actor;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the security audit trail.
 *
 * Records every settings change, every credential change, and — from the phases
 * that add them — every mutating tool call, confirmation redemption and order
 * lookup. Payloads pass through {@see Redactor} first, so the compliance
 * artifact never itself becomes a data leak.
 *
 * @since 0.2.0
 */
final class Audit_Logger {

	/**
	 * Audit repository.
	 *
	 * @since 0.2.0
	 * @var Audit_Repository
	 */
	private Audit_Repository $repository;

	/**
	 * Logger.
	 *
	 * @since 0.2.0
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Redactor.
	 *
	 * @since 0.2.0
	 * @var Redactor
	 */
	private Redactor $redactor;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Audit_Repository $repository Audit repository.
	 * @param Logger_Interface $logger     Logger.
	 * @param Redactor         $redactor   Redactor.
	 */
	public function __construct( Audit_Repository $repository, Logger_Interface $logger, Redactor $redactor ) {
		$this->repository = $repository;
		$this->logger     = $logger;
		$this->redactor   = $redactor;
	}

	/**
	 * Registers the hook that turns plugin security events into audit rows.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woassistcart_ai_security_event', array( $this, 'on_security_event' ), 10, 2 );
	}

	/**
	 * Handles the `woassistcart_ai_security_event` action.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $event   Event name.
	 * @param array<string,mixed> $context Event context.
	 * @return void
	 */
	public function on_security_event( string $event, array $context = array() ): void {
		$this->record( $event, null, $context );
	}

	/**
	 * Records an audit entry.
	 *
	 * Audit failures must never break the request that triggered them, so the
	 * write is wrapped: a missing table logs a warning instead of throwing into
	 * a storefront response.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $event   Event name, e.g. `settings.updated`.
	 * @param Actor|null          $actor   Actor, or null to resolve from the current user.
	 * @param array<string,mixed> $context Event context.
	 * @param string              $outcome One of the Audit_Repository::OUTCOME_* constants.
	 * @return void
	 */
	public function record( string $event, ?Actor $actor = null, array $context = array(), string $outcome = Audit_Repository::OUTCOME_ALLOWED ): void {
		$object_type = isset( $context['object_type'] ) ? (string) $context['object_type'] : '';
		$object_id   = isset( $context['object_id'] ) ? (int) $context['object_id'] : 0;

		unset( $context['object_type'], $context['object_id'] );

		try {
			$this->repository->record(
				array(
					'actor_type'  => null !== $actor ? $actor->type : $this->current_actor_type(),
					'actor_id'    => null !== $actor ? $actor->user_id : get_current_user_id(),
					'ip_hash'     => null !== $actor ? $actor->ip_hash : '',
					'event'       => $event,
					'object_type' => $object_type,
					'object_id'   => $object_id,
					'payload'     => $this->redactor->redact_context( $context ),
					'outcome'     => $outcome,
				)
			);
		} catch ( Data_Exception $exception ) {
			$this->logger->warning(
				'Audit entry could not be written.',
				array(
					'event'     => $event,
					'exception' => $exception,
				)
			);
		}
	}

	/**
	 * Resolves the actor type for the current request.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	private function current_actor_type(): string {
		if ( ! is_user_logged_in() ) {
			return Actor::TYPE_GUEST;
		}

		return current_user_can( 'manage_woocommerce' ) ? Actor::TYPE_ADMIN : Actor::TYPE_CUSTOMER;
	}
}
