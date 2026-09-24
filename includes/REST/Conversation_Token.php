<?php
/**
 * Conversation ownership token.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Session\Actor;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * HMAC-signed proof that a browser owns a conversation.
 *
 * The nonce and this token do different jobs and neither replaces the other:
 * the nonce guards against CSRF, while this token guards against horizontal
 * access — a guest reading another guest's transcript. It is deliberately
 * cookie-free so it can live in `sessionStorage` and survive full-page caching.
 *
 * @since 0.2.0
 */
final class Conversation_Token {

	/**
	 * Header the widget sends the token in.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const HEADER = 'X-Woassistcart-Ai-Conversation-Token';

	/**
	 * Envelope version, so the format can change without breaking verification.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	private const VERSION = 'v1';

	/**
	 * Settings, for the signing salt and the TTL.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Issues a token binding a conversation to an actor.
	 *
	 * @since 0.2.0
	 *
	 * @param string $conversation_uuid Conversation UUID.
	 * @param Actor  $actor             Server-resolved actor.
	 * @return string
	 */
	public function issue( string $conversation_uuid, Actor $actor ): string {
		$now = time();

		$payload = array(
			'v'   => self::VERSION,
			'cid' => $conversation_uuid,
			'sub' => $this->subject_for( $actor ),
			'iat' => $now,
			'exp' => $now + $this->settings->conversation_ttl(),
		);

		$encoded = $this->base64url_encode( (string) wp_json_encode( $payload ) );

		return $encoded . '.' . $this->sign( $encoded );
	}

	/**
	 * Verifies a token against a conversation and actor.
	 *
	 * @since 0.2.0
	 *
	 * @param string $token             Token from the request.
	 * @param string $conversation_uuid Conversation UUID from the route.
	 * @param Actor  $actor             Server-resolved actor.
	 * @return bool
	 */
	public function verify( string $token, string $conversation_uuid, Actor $actor ): bool {
		$payload = $this->decode( $token );

		if ( null === $payload ) {
			return false;
		}

		if ( ! isset( $payload['cid'], $payload['sub'], $payload['exp'] ) ) {
			return false;
		}

		if ( ! hash_equals( (string) $payload['cid'], $conversation_uuid ) ) {
			return false;
		}

		if ( (int) $payload['exp'] <= time() ) {
			return false;
		}

		return hash_equals( (string) $payload['sub'], $this->subject_for( $actor ) );
	}

	/**
	 * Decodes and signature-checks a token.
	 *
	 * @since 0.2.0
	 *
	 * @param string $token Token from the request.
	 * @return array<string,mixed>|null Null when the token is malformed or forged.
	 */
	public function decode( string $token ): ?array {
		$parts = explode( '.', $token );

		if ( 2 !== count( $parts ) ) {
			return null;
		}

		list( $encoded, $signature ) = $parts;

		if ( ! hash_equals( $this->sign( $encoded ), $signature ) ) {
			return null;
		}

		$json = $this->base64url_decode( $encoded );

		if ( '' === $json ) {
			return null;
		}

		$payload = json_decode( $json, true );

		return is_array( $payload ) ? $payload : null;
	}

	/**
	 * Returns the subject string identifying an actor.
	 *
	 * @since 0.2.0
	 *
	 * @param Actor $actor Server-resolved actor.
	 * @return string
	 */
	private function subject_for( Actor $actor ): string {
		if ( $actor->is_logged_in() ) {
			return 'u:' . $actor->user_id;
		}

		return 'g:' . substr( $actor->guest_hash, 0, 32 );
	}

	/**
	 * Signs an encoded payload.
	 *
	 * @since 0.2.0
	 *
	 * @param string $encoded Base64url payload.
	 * @return string
	 */
	private function sign( string $encoded ): string {
		return hash_hmac( 'sha256', self::VERSION . '.' . $encoded, $this->key() );
	}

	/**
	 * Returns the signing key.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	private function key(): string {
		return hash_hkdf( 'sha256', $this->settings->identity_salt() . wp_salt( 'nonce' ), 32, 'woassistcart-ai-conversation-token' );
	}

	/**
	 * URL-safe base64 encoding.
	 *
	 * @since 0.2.0
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function base64url_encode( string $value ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Token transport encoding, not obfuscation.
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	/**
	 * URL-safe base64 decoding.
	 *
	 * @since 0.2.0
	 *
	 * @param string $value Encoded value.
	 * @return string Empty string when the input is not valid base64url.
	 */
	private function base64url_decode( string $value ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reverses self::base64url_encode().
		$decoded = base64_decode( strtr( $value, '-_', '+/' ), true );

		return is_string( $decoded ) ? $decoded : '';
	}
}
