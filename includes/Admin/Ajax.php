<?php
/**
 * Admin AJAX actions.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Provider\Abstract_Provider;
use WoassistcartAi\Provider\Provider_Factory;
use WoassistcartAi\Security\Audit_Logger;
use WoassistcartAi\Security\Credential_Store;

defined( 'ABSPATH' ) || exit;

/**
 * Server-side Test / Remove API key actions.
 *
 * Keys are accepted only in this POST body, used in memory, and never returned.
 *
 * @since 0.6.1
 */
final class Ajax {

	/**
	 * Nonce action.
	 *
	 * @since 0.6.1
	 * @var string
	 */
	public const NONCE = 'woassistcart_ai_admin';

	/**
	 * Credential store.
	 *
	 * @since 0.6.1
	 * @var Credential_Store
	 */
	private Credential_Store $credentials;

	/**
	 * Provider factory.
	 *
	 * @since 0.6.1
	 * @var Provider_Factory
	 */
	private Provider_Factory $factory;

	/**
	 * Audit logger.
	 *
	 * @since 0.6.1
	 * @var Audit_Logger
	 */
	private Audit_Logger $audit;

	/**
	 * Constructor.
	 *
	 * @since 0.6.1
	 *
	 * @param Credential_Store $credentials Credentials.
	 * @param Provider_Factory $factory     Provider factory.
	 * @param Audit_Logger     $audit       Audit logger.
	 */
	public function __construct( Credential_Store $credentials, Provider_Factory $factory, Audit_Logger $audit ) {
		$this->credentials = $credentials;
		$this->factory     = $factory;
		$this->audit       = $audit;
	}

	/**
	 * Registers AJAX hooks.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_woassistcart_ai_test_api_key', array( $this, 'test_api_key' ) );
		add_action( 'wp_ajax_woassistcart_ai_remove_api_key', array( $this, 'remove_api_key' ) );
	}

	/**
	 * Probes the selected provider with a stored or newly posted key.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	public function test_api_key(): void {
		if ( ! $this->authorize() ) {
			return;
		}

		$provider_id = $this->posted_provider();

		if ( '' === $provider_id ) {
			wp_send_json_error(
				array(
					'message' => __( 'Select an AI provider first.', 'woassistcart-ai' ),
				),
				400
			);
		}

		$posted = $this->posted_api_key();

		try {
			$provider = $this->factory->create( $provider_id );
		} catch ( Configuration_Exception $exception ) {
			wp_send_json_error(
				array(
					'message' => $exception->get_user_message(),
				),
				400
			);
		}

		if ( '' !== $posted && $provider instanceof Abstract_Provider ) {
			$provider = $provider->with_api_key( $posted );
		}

		$status = $provider->health_check();

		$this->audit->record(
			$status->ok ? 'provider.test_ok' : 'provider.test_failed',
			null,
			array(
				'provider_id' => $provider_id,
				'latency_ms'  => $status->latency_ms,
			)
		);

		$payload = array(
			'ok'         => $status->ok,
			'message'    => $status->message,
			'latency_ms' => $status->latency_ms,
		);

		if ( $status->ok ) {
			wp_send_json_success( $payload );
		}

		wp_send_json_error( $payload, 400 );
	}

	/**
	 * Deletes the stored key for a provider.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	public function remove_api_key(): void {
		if ( ! $this->authorize() ) {
			return;
		}

		$provider_id = $this->posted_provider();

		if ( '' === $provider_id ) {
			wp_send_json_error(
				array(
					'message' => __( 'Select an AI provider first.', 'woassistcart-ai' ),
				),
				400
			);
		}

		if ( $this->credentials->is_from_constant( $provider_id ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: PHP constant name. */
						__( 'This key is defined by %s in wp-config.php and cannot be removed here.', 'woassistcart-ai' ),
						$this->credentials->constant_name( $provider_id )
					),
				),
				400
			);
		}

		$this->credentials->set( $provider_id, '' );
		$this->audit->record( 'credentials.updated', null, array( 'provider_id' => $provider_id, 'action' => 'deleted' ) );

		wp_send_json_success(
			array(
				'ok'      => true,
				'message' => __( 'API key removed.', 'woassistcart-ai' ),
			)
		);
	}

	/**
	 * Verifies capability and nonce.
	 *
	 * @since 0.6.1
	 *
	 * @return bool
	 */
	private function authorize(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You are not allowed to manage provider credentials.', 'woassistcart-ai' ),
				),
				403
			);

			return false;
		}

		check_ajax_referer( self::NONCE, 'nonce' );

		return true;
	}

	/**
	 * Reads the posted provider ID.
	 *
	 * @since 0.6.1
	 *
	 * @return string
	 */
	private function posted_provider(): string {
		return isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( (string) $_POST['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
	}

	/**
	 * Reads a newly typed API key from the request.
	 *
	 * Masked placeholders are treated as empty so the stored key is used instead.
	 *
	 * @since 0.6.1
	 *
	 * @return string
	 */
	private function posted_api_key(): string {
		$raw = isset( $_POST['api_key'] ) ? trim( (string) wp_unslash( $_POST['api_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Secret used in memory only.

		if ( '' === $raw || false !== strpos( $raw, '*' ) ) {
			return '';
		}

		if ( 2048 < strlen( $raw ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'That API key is too long.', 'woassistcart-ai' ),
				),
				400
			);
		}

		return $raw;
	}
}
