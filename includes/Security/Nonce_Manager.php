<?php
/**
 * Nonce handling.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Issues and verifies the REST nonce.
 *
 * The widget shell deliberately renders with no nonce: `wp_rest` nonces are
 * tied to a session and are useless inside a page-cached HTML response, where
 * the classic symptom is every anonymous visitor getting a 401 from a stale
 * value. Guests fetch a nonce from the uncached `/config` endpoint. Logged-in
 * shoppers also receive one via `woassistcartAiBoot` so WordPress cookie authentication
 * does not demote them to guests on that first `/config` call. The nonce only
 * guards CSRF — ownership is proven separately by the conversation token.
 *
 * @since 0.2.0
 */
final class Nonce_Manager {

	/**
	 * Nonce action used for every REST call.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const ACTION = 'wp_rest';

	/**
	 * Header the widget sends the nonce in.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const HEADER = 'X-WP-Nonce';

	/**
	 * Creates a fresh REST nonce.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public function create(): string {
		return wp_create_nonce( self::ACTION );
	}

	/**
	 * Verifies the nonce carried by a REST request.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return bool
	 */
	public function verify( \WP_REST_Request $request ): bool {
		$nonce = $request->get_header( 'x_wp_nonce' );

		if ( ! is_string( $nonce ) || '' === $nonce ) {
			$param = $request->get_param( '_wpnonce' );
			$nonce = is_string( $param ) ? $param : '';
		}

		if ( '' === $nonce ) {
			return false;
		}

		return false !== wp_verify_nonce( sanitize_text_field( $nonce ), self::ACTION );
	}

	/**
	 * Verifies a nonce for an admin form submission.
	 *
	 * @since 0.2.0
	 *
	 * @param string $action Nonce action.
	 * @param string $field  Request field holding the nonce.
	 * @return bool
	 */
	public function verify_admin( string $action, string $field = '_wpnonce' ): bool {
		return false !== check_admin_referer( $action, $field );
	}
}
