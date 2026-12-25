<?php
/**
 * Outbound WhatsApp and Telegram API calls.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Channels;

use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Provider\Http_Client;
use WoassistcartAi\Security\Credential_Store;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Sends shopper replies and registers the Telegram webhook.
 *
 * Tokens stay in the credential store. Failures are logged and never shown
 * to the shopper as vendor errors.
 *
 * @since 1.0.20
 */
final class Channel_Gateway {

	public const TELEGRAM_TOKEN = 'telegram';
	public const WHATSAPP_TOKEN = 'whatsapp';
	public const WHATSAPP_SECRET = 'whatsapp_secret';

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
	 * HTTP client.
	 *
	 * @since 1.0.20
	 * @var Http_Client
	 */
	private Http_Client $http;

	/**
	 * Logger.
	 *
	 * @since 1.0.20
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Constructor.
	 *
	 * @since 1.0.20
	 *
	 * @param Settings         $settings    Settings.
	 * @param Credential_Store $credentials Credentials.
	 * @param Http_Client      $http        HTTP client.
	 * @param Logger_Interface $logger      Logger.
	 */
	public function __construct(
		Settings $settings,
		Credential_Store $credentials,
		Http_Client $http,
		Logger_Interface $logger
	) {
		$this->settings    = $settings;
		$this->credentials = $credentials;
		$this->http        = $http;
		$this->logger      = $logger;
	}

	/**
	 * Sends a Telegram text message.
	 *
	 * @since 1.0.20
	 *
	 * @param string $chat_id Telegram chat ID.
	 * @param string $text    Message text.
	 * @return bool
	 */
	public function send_telegram( string $chat_id, string $text ): bool {
		$token = $this->credentials->get( self::TELEGRAM_TOKEN );
		$text  = trim( $text );

		if ( '' === $token || '' === $chat_id || '' === $text ) {
			return false;
		}

		try {
			$this->http->post_json(
				'https://api.telegram.org/bot' . rawurlencode( $token ) . '/sendMessage',
				array(
					'chat_id' => $chat_id,
					'text'    => $this->clip( $text ),
				),
				array(),
				'telegram',
				15
			);

			return true;
		} catch ( \Throwable $exception ) {
			$this->logger->warning(
				'Telegram reply could not be sent.',
				array( 'error' => $exception->getMessage() )
			);

			return false;
		}
	}

	/**
	 * Sends a WhatsApp Cloud API text message.
	 *
	 * @since 1.0.20
	 *
	 * @param string $to   Shopper phone digits.
	 * @param string $text Message text.
	 * @return bool
	 */
	public function send_whatsapp( string $to, string $text ): bool {
		$token    = $this->credentials->get( self::WHATSAPP_TOKEN );
		$phone_id = preg_replace( '/\D+/', '', $this->settings->get_string( 'whatsapp_phone_id', '' ) );
		$text     = trim( $text );
		$to       = preg_replace( '/\D+/', '', $to );

		if ( '' === $token || '' === $phone_id || '' === $to || '' === $text ) {
			return false;
		}

		try {
			$this->http->post_json(
				'https://graph.facebook.com/v21.0/' . rawurlencode( $phone_id ) . '/messages',
				array(
					'messaging_product' => 'whatsapp',
					'to'                => $to,
					'type'              => 'text',
					'text'              => array( 'body' => $this->clip( $text ) ),
				),
				array( 'Authorization' => 'Bearer ' . $token ),
				'whatsapp',
				15
			);

			return true;
		} catch ( \Throwable $exception ) {
			$this->logger->warning(
				'WhatsApp reply could not be sent.',
				array( 'error' => $exception->getMessage() )
			);

			return false;
		}
	}

	/**
	 * Points the Telegram bot at this site's webhook.
	 *
	 * @since 1.0.20
	 *
	 * @return bool
	 */
	public function register_telegram_webhook(): bool {
		$token  = $this->credentials->get( self::TELEGRAM_TOKEN );
		$secret = $this->settings->get_string( 'telegram_webhook_secret', '' );
		$url    = rest_url( 'woassistcart-ai/v1/channels/telegram' );

		if ( '' === $token || '' === $secret ) {
			return false;
		}

		try {
			$this->http->post_json(
				'https://api.telegram.org/bot' . rawurlencode( $token ) . '/setWebhook',
				array(
					'url'          => $url,
					'secret_token' => $secret,
				),
				array(),
				'telegram',
				15
			);

			return true;
		} catch ( \Throwable $exception ) {
			$this->logger->warning(
				'Telegram webhook could not be registered.',
				array( 'error' => $exception->getMessage() )
			);

			return false;
		}
	}

	/**
	 * Caps outbound channel text.
	 *
	 * @since 1.0.20
	 *
	 * @param string $text Message text.
	 * @return string
	 */
	private function clip( string $text ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, 3500 );
		}

		return substr( $text, 0, 3500 );
	}
}
