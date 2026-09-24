<?php
/**
 * Provider credential storage.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Security;

use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Exceptions\Encryption_Exception;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes provider API keys.
 *
 * Constants defined in `wp-config.php` win over anything in the database, which
 * is the configuration serious stores should use. Keys are never returned by any
 * REST route and never written to a log: admin screens only ever see the masked
 * form from {@see self::mask()}.
 *
 * @since 0.2.0
 */
final class Credential_Store {

	/**
	 * Encryption service.
	 *
	 * @since 0.2.0
	 * @var Encryption
	 */
	private Encryption $encryption;

	/**
	 * Logger.
	 *
	 * @since 0.2.0
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Encryption       $encryption Encryption service.
	 * @param Logger_Interface $logger     Logger.
	 */
	public function __construct( Encryption $encryption, Logger_Interface $logger ) {
		$this->encryption = $encryption;
		$this->logger     = $logger;
	}

	/**
	 * Returns the API key for a provider, or an empty string.
	 *
	 * @since 0.2.0
	 *
	 * @param string $provider_id Provider ID, e.g. `openai`.
	 * @return string
	 */
	public function get( string $provider_id ): string {
		$provider_id = sanitize_key( $provider_id );

		$constant = $this->constant_name( $provider_id );

		if ( defined( $constant ) ) {
			$value = constant( $constant );

			if ( is_string( $value ) && '' !== $value ) {
				return $value;
			}
		}

		$stored = $this->stored();

		if ( ! isset( $stored[ $provider_id ] ) || ! is_string( $stored[ $provider_id ] ) || '' === $stored[ $provider_id ] ) {
			return '';
		}

		$value = $stored[ $provider_id ];

		if ( ! Encryption::is_encrypted( $value ) ) {
			// A value written before encryption was available, or by hand. Do not trust it silently.
			$this->logger->warning(
				'Provider credential is not encrypted; re-save it in the settings screen.',
				array( 'provider_id' => $provider_id )
			);

			return $value;
		}

		try {
			return $this->encryption->decrypt( $value );
		} catch ( Encryption_Exception $exception ) {
			$this->logger->error(
				'Provider credential could not be decrypted.',
				array(
					'provider_id' => $provider_id,
					'exception'   => $exception,
				)
			);

			return '';
		}
	}

	/**
	 * Stores an API key for a provider.
	 *
	 * @since 0.2.0
	 *
	 * @param string $provider_id Provider ID.
	 * @param string $api_key     Raw API key; pass an empty string to delete.
	 * @return bool
	 * @throws Encryption_Exception When encryption is unavailable.
	 */
	public function set( string $provider_id, string $api_key ): bool {
		$provider_id = sanitize_key( $provider_id );
		$api_key     = trim( $api_key );

		if ( '' === $provider_id ) {
			return false;
		}

		$stored = $this->stored();

		if ( '' === $api_key ) {
			unset( $stored[ $provider_id ] );
		} else {
			$stored[ $provider_id ] = $this->encryption->encrypt( $api_key );
		}

		$saved = update_option( Settings::OPTION_CREDENTIALS, $stored, false );

		if ( $saved ) {
			/**
			 * Fires when provider credentials change.
			 *
			 * @since 0.2.0
			 *
			 * @param string              $event   Event name.
			 * @param array<string,mixed> $context Event context.
			 */
			do_action(
				'woassistcart_ai_security_event',
				'credentials.updated',
				array(
					'provider_id' => $provider_id,
					'action'      => '' === $api_key ? 'deleted' : 'stored',
				)
			);
		}

		return $saved;
	}

	/**
	 * Whether a usable key exists for a provider.
	 *
	 * @since 0.2.0
	 *
	 * @param string $provider_id Provider ID.
	 * @return bool
	 */
	public function has( string $provider_id ): bool {
		return '' !== $this->get( $provider_id );
	}

	/**
	 * Whether the key comes from a `wp-config.php` constant.
	 *
	 * @since 0.2.0
	 *
	 * @param string $provider_id Provider ID.
	 * @return bool
	 */
	public function is_from_constant( string $provider_id ): bool {
		return defined( $this->constant_name( sanitize_key( $provider_id ) ) );
	}

	/**
	 * Returns a display-safe fragment of the key.
	 *
	 * @since 0.2.0
	 *
	 * @param string $provider_id Provider ID.
	 * @return string Empty string when no key is stored.
	 */
	public function mask( string $provider_id ): string {
		$key = $this->get( $provider_id );

		if ( '' === $key ) {
			return '';
		}

		$length = strlen( $key );

		if ( 8 >= $length ) {
			return str_repeat( '*', $length );
		}

		return substr( $key, 0, 3 ) . str_repeat( '*', 6 ) . substr( $key, -4 );
	}

	/**
	 * Deletes every stored credential.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public function delete_all(): bool {
		return delete_option( Settings::OPTION_CREDENTIALS );
	}

	/**
	 * Returns the expected constant name for a provider.
	 *
	 * @since 0.2.0
	 *
	 * @param string $provider_id Provider ID.
	 * @return string
	 */
	public function constant_name( string $provider_id ): string {
		return 'WOASSISTCART_AI_' . strtoupper( str_replace( '-', '_', $provider_id ) ) . '_API_KEY';
	}

	/**
	 * Reads the raw credential option.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,string>
	 */
	private function stored(): array {
		$stored = get_option( Settings::OPTION_CREDENTIALS, array() );

		return is_array( $stored ) ? $stored : array();
	}
}
