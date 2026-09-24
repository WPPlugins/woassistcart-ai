<?php
/**
 * Credential encryption.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Security;

use WoassistcartAi\Exceptions\Encryption_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * AES-256-GCM encryption for values stored in the options table.
 *
 * This is obfuscation at rest, not secret management: anyone with filesystem
 * access can read the WordPress salts and therefore derive the key. It defeats
 * the realistic threat, which is a leaked database dump or a poorly scoped SQL
 * injection in some *other* plugin. Stores that want real key hygiene should
 * define provider keys as constants in `wp-config.php` instead, which
 * {@see Credential_Store} prefers when present.
 *
 * @since 0.2.0
 */
final class Encryption {

	/**
	 * Cipher used for all values.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const CIPHER = 'aes-256-gcm';

	/**
	 * Envelope prefix, so the format can be versioned later.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const PREFIX = 'woassistcart-ai1:';

	/**
	 * GCM initialisation vector length in bytes.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	private const IV_LENGTH = 12;

	/**
	 * GCM authentication tag length in bytes.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	private const TAG_LENGTH = 16;

	/**
	 * Whether this environment can encrypt and decrypt.
	 *
	 * @since 0.2.0
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_get_cipher_methods' ) ) {
			return false;
		}

		return in_array( self::CIPHER, openssl_get_cipher_methods(), true );
	}

	/**
	 * Encrypts a value.
	 *
	 * @since 0.2.0
	 *
	 * @param string $plaintext Value to protect.
	 * @return string Envelope string safe to store in an option.
	 * @throws Encryption_Exception When encryption is unavailable or fails.
	 */
	public function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		if ( ! self::is_available() ) {
			throw new Encryption_Exception( 'AES-256-GCM is unavailable; refusing to store the value in plain text.' );
		}

		$iv  = random_bytes( self::IV_LENGTH );
		$tag = '';

		$ciphertext = openssl_encrypt(
			$plaintext,
			self::CIPHER,
			$this->key(),
			OPENSSL_RAW_DATA,
			$iv,
			$tag,
			'',
			self::TAG_LENGTH
		);

		if ( false === $ciphertext ) {
			throw new Encryption_Exception( 'Encryption failed.' );
		}

		return self::PREFIX . base64_encode( $iv . $tag . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary-safe transport of ciphertext, not obfuscation.
	}

	/**
	 * Decrypts a value produced by {@see self::encrypt()}.
	 *
	 * @since 0.2.0
	 *
	 * @param string $envelope Stored envelope string.
	 * @return string
	 * @throws Encryption_Exception When the envelope is malformed or authentication fails.
	 */
	public function decrypt( string $envelope ): string {
		if ( '' === $envelope ) {
			return '';
		}

		if ( ! self::is_encrypted( $envelope ) ) {
			throw new Encryption_Exception( 'Value is not an WoassistcartAi encryption envelope.' );
		}

		if ( ! self::is_available() ) {
			throw new Encryption_Exception( 'AES-256-GCM is unavailable; stored value cannot be decrypted.' );
		}

		$raw = base64_decode( substr( $envelope, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reverses self::encrypt().

		if ( false === $raw || strlen( $raw ) <= self::IV_LENGTH + self::TAG_LENGTH ) {
			throw new Encryption_Exception( 'Encryption envelope is truncated.' );
		}

		$iv         = substr( $raw, 0, self::IV_LENGTH );
		$tag        = substr( $raw, self::IV_LENGTH, self::TAG_LENGTH );
		$ciphertext = substr( $raw, self::IV_LENGTH + self::TAG_LENGTH );

		$plaintext = openssl_decrypt(
			$ciphertext,
			self::CIPHER,
			$this->key(),
			OPENSSL_RAW_DATA,
			$iv,
			$tag
		);

		if ( false === $plaintext ) {
			throw new Encryption_Exception( 'Decryption failed; the value may have been written with different site salts.' );
		}

		return $plaintext;
	}

	/**
	 * Whether a stored value looks like one of our envelopes.
	 *
	 * @since 0.2.0
	 *
	 * @param string $value Stored value.
	 * @return bool
	 */
	public static function is_encrypted( string $value ): bool {
		return 0 === strpos( $value, self::PREFIX );
	}

	/**
	 * Derives the 32-byte encryption key.
	 *
	 * `WOASSISTCART_AI_ENCRYPTION_KEY` in `wp-config.php` takes precedence so a store can
	 * rotate WordPress salts without losing its stored credentials.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	private function key(): string {
		$material = defined( 'WOASSISTCART_AI_ENCRYPTION_KEY' ) && is_string( WOASSISTCART_AI_ENCRYPTION_KEY ) && '' !== WOASSISTCART_AI_ENCRYPTION_KEY
			? WOASSISTCART_AI_ENCRYPTION_KEY
			: wp_salt( 'secure_auth' );

		return hash_hkdf( 'sha256', $material, 32, 'woassistcart-ai-credential-encryption' );
	}
}
