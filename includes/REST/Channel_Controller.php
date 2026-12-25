<?php
/**
 * WhatsApp and Telegram webhook endpoints.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Channels\Channel_Desk;
use WoassistcartAi\Channels\Channel_Gateway;
use WoassistcartAi\Security\Credential_Store;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Receives inbound WhatsApp Cloud API and Telegram bot updates.
 *
 * @since 1.0.20
 */
final class Channel_Controller extends Abstract_Controller {

	/**
	 * Channel desk.
	 *
	 * @since 1.0.20
	 * @var Channel_Desk
	 */
	private Channel_Desk $desk;

	/**
	 * Settings.
	 *
	 * @since 1.0.20
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Credentials.
	 *
	 * @since 1.0.20
	 * @var Credential_Store
	 */
	private Credential_Store $credentials;

	/**
	 * Permissions.
	 *
	 * @since 1.0.20
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.20
	 *
	 * @param Error_Mapper     $errors      Errors.
	 * @param Channel_Desk     $desk        Channel desk.
	 * @param Settings         $settings    Settings.
	 * @param Credential_Store $credentials Credentials.
	 * @param Permissions      $permissions Permissions.
	 */
	public function __construct(
		Error_Mapper $errors,
		Channel_Desk $desk,
		Settings $settings,
		Credential_Store $credentials,
		Permissions $permissions
	) {
		parent::__construct( $errors );

		$this->desk        = $desk;
		$this->settings    = $settings;
		$this->credentials = $credentials;
		$this->permissions = $permissions;
		$this->rest_base   = 'channels';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/telegram',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'telegram' ),
					'permission_callback' => array( $this->permissions, 'check_channel' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/whatsapp',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'whatsapp_verify' ),
					'permission_callback' => array( $this->permissions, 'check_channel' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'whatsapp' ),
					'permission_callback' => array( $this->permissions, 'check_channel' ),
				),
			)
		);

		add_filter( 'rest_pre_serve_request', array( $this, 'serve_whatsapp_challenge' ), 10, 4 );
	}

	/**
	 * Serves the WhatsApp verification challenge as plain text.
	 *
	 * @since 1.0.20
	 *
	 * @param bool             $served  Whether the request was already served.
	 * @param mixed            $result  Response.
	 * @param \WP_REST_Request $request Request.
	 * @param mixed            $server  Server.
	 * @return bool
	 */
	public function serve_whatsapp_challenge( $served, $result, $request, $server ) {
		unset( $server );

		if ( $served || ! $request instanceof \WP_REST_Request || ! $result instanceof \WP_REST_Response ) {
			return (bool) $served;
		}

		if ( 'GET' !== $request->get_method() || ! str_ends_with( (string) $request->get_route(), '/channels/whatsapp' ) ) {
			return false;
		}

		$data = $result->get_data();

		if ( ! is_array( $data ) || ! isset( $data['challenge'] ) ) {
			return false;
		}

		header( 'Content-Type: text/plain; charset=utf-8' );
		echo (string) $data['challenge']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WhatsApp requires the raw challenge.

		return true;
	}

	/**
	 * Handles one Telegram update.
	 *
	 * @since 1.0.20
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function telegram( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$secret = $this->settings->get_string( 'telegram_webhook_secret', '' );
				$header = (string) $request->get_header( 'x_telegram_bot_api_secret_token' );

				if ( '' === $secret || ! hash_equals( $secret, $header ) ) {
					return new \WP_Error( 'woassistcart_ai_channel_forbidden', __( 'This channel request is not allowed.', 'woassistcart-ai' ), array( 'status' => 403 ) );
				}

				if ( ! $this->desk->bot_enabled( Channel_Desk::CHANNEL_TELEGRAM ) ) {
					return $this->respond( array( 'ok' => true ) );
				}

				$payload = $request->get_json_params();
				$message = is_array( $payload ) && isset( $payload['message'] ) && is_array( $payload['message'] ) ? $payload['message'] : array();
				$chat_id = isset( $message['chat']['id'] ) ? (string) $message['chat']['id'] : '';
				$text    = isset( $message['text'] ) ? (string) $message['text'] : '';

				if ( '' === $chat_id || '' === trim( $text ) ) {
					return $this->respond( array( 'ok' => true ) );
				}

				$result = $this->desk->handle_inbound( Channel_Desk::CHANNEL_TELEGRAM, $chat_id, $text );

				return $this->respond(
					array(
						'ok'   => true,
						'uuid' => $result['uuid'],
					)
				);
			}
		);
	}

	/**
	 * Answers the WhatsApp webhook verification challenge.
	 *
	 * @since 1.0.20
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function whatsapp_verify( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$mode      = (string) $request->get_param( 'hub_mode' );
				$token     = (string) $request->get_param( 'hub_verify_token' );
				$challenge = (string) $request->get_param( 'hub_challenge' );
				$saved     = $this->settings->get_string( 'whatsapp_verify_token', '' );

				if ( '' === $mode ) {
					$mode = (string) $request->get_param( 'hub.mode' );
				}
				if ( '' === $token ) {
					$token = (string) $request->get_param( 'hub.verify_token' );
				}
				if ( '' === $challenge ) {
					$challenge = (string) $request->get_param( 'hub.challenge' );
				}

				if ( 'subscribe' !== $mode || '' === $saved || ! hash_equals( $saved, $token ) ) {
					return new \WP_Error( 'woassistcart_ai_channel_forbidden', __( 'This channel request is not allowed.', 'woassistcart-ai' ), array( 'status' => 403 ) );
				}

				return $this->respond( array( 'challenge' => $challenge ) );
			}
		);
	}

	/**
	 * Handles one WhatsApp Cloud API message.
	 *
	 * @since 1.0.20
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function whatsapp( $request ) {
		return $this->handle(
			function () use ( $request ) {
				if ( ! $this->whatsapp_signature_ok( $request ) ) {
					return new \WP_Error( 'woassistcart_ai_channel_forbidden', __( 'This channel request is not allowed.', 'woassistcart-ai' ), array( 'status' => 403 ) );
				}

				if ( ! $this->desk->bot_enabled( Channel_Desk::CHANNEL_WHATSAPP ) ) {
					return $this->respond( array( 'ok' => true ) );
				}

				$payload = $request->get_json_params();
				$found   = $this->whatsapp_text( is_array( $payload ) ? $payload : array() );

				if ( '' === $found['from'] || '' === trim( $found['text'] ) ) {
					return $this->respond( array( 'ok' => true ) );
				}

				$result = $this->desk->handle_inbound( Channel_Desk::CHANNEL_WHATSAPP, $found['from'], $found['text'] );

				return $this->respond(
					array(
						'ok'   => true,
						'uuid' => $result['uuid'],
					)
				);
			}
		);
	}

	/**
	 * Verifies the WhatsApp signature when an app secret is stored.
	 *
	 * @since 1.0.20
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	private function whatsapp_signature_ok( \WP_REST_Request $request ): bool {
		$secret = $this->credentials->get( Channel_Gateway::WHATSAPP_SECRET );

		if ( '' === $secret ) {
			return true;
		}

		$header = (string) $request->get_header( 'x_hub_signature_256' );

		if ( ! str_starts_with( $header, 'sha256=' ) ) {
			return false;
		}

		$expected = 'sha256=' . hash_hmac( 'sha256', (string) $request->get_body(), $secret );

		return hash_equals( $expected, $header );
	}

	/**
	 * Extracts the first WhatsApp text message.
	 *
	 * @since 1.0.20
	 *
	 * @param array<string,mixed> $payload Webhook payload.
	 * @return array{from:string,text:string}
	 */
	private function whatsapp_text( array $payload ): array {
		$entries = isset( $payload['entry'] ) && is_array( $payload['entry'] ) ? $payload['entry'] : array();

		foreach ( $entries as $entry ) {
			$changes = isset( $entry['changes'] ) && is_array( $entry['changes'] ) ? $entry['changes'] : array();

			foreach ( $changes as $change ) {
				$messages = isset( $change['value']['messages'] ) && is_array( $change['value']['messages'] ) ? $change['value']['messages'] : array();

				foreach ( $messages as $message ) {
					if ( ! is_array( $message ) ) {
						continue;
					}

					return array(
						'from' => isset( $message['from'] ) ? (string) $message['from'] : '',
						'text' => isset( $message['text']['body'] ) ? (string) $message['text']['body'] : '',
					);
				}
			}
		}

		return array(
			'from' => '',
			'text' => '',
		);
	}
}
