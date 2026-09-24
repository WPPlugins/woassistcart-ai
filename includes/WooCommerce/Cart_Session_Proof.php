<?php
/**
 * Per-session cart mutation proof.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Binds a cart mutation to the WooCommerce session that will be changed.
 *
 * WordPress `wp_rest` nonces are identical for every logged-out visitor:
 * WooCommerce salts only `woocommerce*` nonce actions with the customer id.
 * A guest who can read that shared nonce can therefore forge a cart update
 * that rides the victim's session cookie. This proof is a random secret
 * stored in the victim's own session and handed only to the browser that
 * already holds that session. It is not a WooCommerce customer id, cart
 * token, or session cookie, and a client-supplied session identifier is
 * never used to choose which cart to load.
 *
 * @since 1.0.2
 */
final class Cart_Session_Proof {

	/**
	 * Header the widget sends the proof in.
	 *
	 * @since 1.0.2
	 * @var string
	 */
	public const HEADER = 'X-Woassistcart-Ai-Cart-Proof';

	/**
	 * WooCommerce session key. Not a customer id.
	 *
	 * @since 1.0.2
	 * @var string
	 */
	private const SESSION_KEY = 'woassistcart_ai_cart_proof';

	/**
	 * Cart/session bootstrapper.
	 *
	 * @since 1.0.2
	 * @var Cart_Session_Bootstrapper
	 */
	private Cart_Session_Bootstrapper $bootstrapper;

	/**
	 * Constructor.
	 *
	 * @since 1.0.2
	 *
	 * @param Cart_Session_Bootstrapper $bootstrapper Cart/session bootstrapper.
	 */
	public function __construct( Cart_Session_Bootstrapper $bootstrapper ) {
		$this->bootstrapper = $bootstrapper;
	}

	/**
	 * Returns the current session's proof, creating and persisting one if needed.
	 *
	 * Empty when WooCommerce has no session that belongs to the current actor.
	 * The value is stable for the life of the session so parallel cart
	 * requests do not invalidate each other.
	 *
	 * @since 1.0.2
	 *
	 * @return string 64-character hex secret, or an empty string.
	 */
	public function issue(): string {
		if ( ! $this->ready() ) {
			return '';
		}

		$existing = $this->read();

		if ( null !== $existing ) {
			$this->remember_session();

			return $existing;
		}

		try {
			$secret = bin2hex( random_bytes( 32 ) );
		} catch ( \Throwable $exception ) {
			unset( $exception );

			return '';
		}

		$this->remember_session();
		WC()->session->set( self::SESSION_KEY, $secret );
		$this->save_session();

		return $secret;
	}

	/**
	 * Checks a presented proof against the session WooCommerce already loaded.
	 *
	 * The presented value never selects a session. Loading happens from the
	 * shopper's own cookies (or a signature-checked Store API cart token the
	 * bootstrapper already accepted). The secret must then match the secret
	 * stored in that session, and the session customer must be the logged-in
	 * user or a guest customer id.
	 *
	 * @since 1.0.2
	 *
	 * @param string $presented Header value from the client.
	 * @return bool
	 */
	public function verify( string $presented ): bool {
		$presented = $this->normalize( $presented );

		if ( null === $presented || ! $this->ready() ) {
			return false;
		}

		$stored = $this->read();

		if ( null === $stored ) {
			return false;
		}

		return hash_equals( $stored, $presented );
	}

	/**
	 * Adds the current proof to a response when one can be issued.
	 *
	 * @since 1.0.2
	 *
	 * @param \WP_REST_Response $response Response to decorate.
	 * @return void
	 */
	public function stamp( \WP_REST_Response $response ): void {
		$proof = $this->issue();

		if ( '' !== $proof ) {
			$response->header( self::HEADER, $proof );
		}
	}

	/**
	 * Boots the cart session and confirms it belongs to the current actor.
	 *
	 * @since 1.0.2
	 *
	 * @return bool
	 */
	private function ready(): bool {
		if ( ! $this->bootstrapper->boot() || ! function_exists( 'WC' ) ) {
			return false;
		}

		$wc = WC();

		if ( ! isset( $wc->session ) || ! $wc->session instanceof \WC_Session ) {
			return false;
		}

		return $this->customer_matches_actor();
	}

	/**
	 * Whether the loaded WooCommerce customer is the current actor.
	 *
	 * Logged-in shoppers may only touch the session whose customer id is
	 * their user id. Guests may only touch a non-numeric guest customer id,
	 * which is what WooCommerce stores in the session cookie after it has
	 * verified the cookie hash.
	 *
	 * @since 1.0.2
	 *
	 * @return bool
	 */
	private function customer_matches_actor(): bool {
		$customer_id = (string) WC()->session->get_customer_id();

		if ( '' === $customer_id ) {
			return false;
		}

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		if ( 0 < $user_id ) {
			$expected = (string) $user_id;

			return strlen( $expected ) === strlen( $customer_id ) && hash_equals( $expected, $customer_id );
		}

		return ! ctype_digit( $customer_id );
	}

	/**
	 * Reads a well-formed proof from the loaded session.
	 *
	 * @since 1.0.2
	 *
	 * @return string|null
	 */
	private function read(): ?string {
		$value = WC()->session->get( self::SESSION_KEY, '' );

		if ( ! is_string( $value ) ) {
			return null;
		}

		return $this->normalize( $value );
	}

	/**
	 * Accepts only the 64-character hex secret this class issues.
	 *
	 * @since 1.0.2
	 *
	 * @param string $value Raw value.
	 * @return string|null
	 */
	private function normalize( string $value ): ?string {
		$value = strtolower( trim( $value ) );

		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $value ) ) {
			return null;
		}

		return $value;
	}

	/**
	 * Makes sure a guest session cookie exists so the secret survives this request.
	 *
	 * @since 1.0.2
	 *
	 * @return void
	 */
	private function remember_session(): void {
		if ( method_exists( WC()->session, 'set_customer_session_cookie' ) ) {
			WC()->session->set_customer_session_cookie( true );
		}
	}

	/**
	 * Persists session data before the response is sent.
	 *
	 * @since 1.0.2
	 *
	 * @return void
	 */
	private function save_session(): void {
		if ( method_exists( WC()->session, 'save_data' ) ) {
			WC()->session->save_data();
		}
	}
}
