<?php
/**
 * Guest identity hashing.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Session;

use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Derives salted identifiers for visitors who are not logged in.
 *
 * Raw IP addresses are never stored anywhere in this plugin. Only HMAC digests
 * keyed with the site's own identity salt are, and only in rate-limit buckets
 * and the audit trail.
 *
 * @since 0.2.0
 */
final class Guest_Identity {

	/**
	 * Settings, for the identity salt.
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
	 * Hashes an arbitrary identifier.
	 *
	 * @since 0.2.0
	 *
	 * @param string $identifier Value to hash.
	 * @return string 64-character hex digest, or an empty string for empty input.
	 */
	public function hash( string $identifier ): string {
		if ( '' === $identifier ) {
			return '';
		}

		return hash_hmac( 'sha256', $identifier, $this->settings->identity_salt() );
	}

	/**
	 * Hashes the current client IP.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function hash_client_ip(): string {
		return $this->hash( $this->client_ip() );
	}

	/**
	 * Returns the client IP for hashing.
	 *
	 * Only `REMOTE_ADDR` is trusted by default. Forwarded headers are
	 * client-controlled, so a site behind a proxy must opt in through the
	 * filter below and is responsible for trusting only its own proxy.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the client IP used for identity hashing and rate limiting.
		 *
		 * @since 0.2.0
		 *
		 * @param string $ip Client IP from REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'woassistcart_ai_client_ip', $ip );

		$valid = filter_var( $ip, FILTER_VALIDATE_IP );

		return false === $valid ? '' : (string) $valid;
	}

	/**
	 * Builds the guest hash for a visitor.
	 *
	 * Prefers WooCommerce's own session identifier so a guest keeps the same
	 * conversation across page loads; falls back to a hashed IP and user agent,
	 * which is coarser but never blocks a first-time visitor.
	 *
	 * @since 0.2.0
	 *
	 * @param string $session_key WooCommerce session customer ID, when available.
	 * @return string
	 */
	public function guest_hash( string $session_key = '' ): string {
		if ( '' !== $session_key ) {
			return $this->hash( 'wc-session:' . $session_key );
		}

		$agent = isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';

		return $this->hash( 'fallback:' . $this->client_ip() . '|' . $agent );
	}
}
