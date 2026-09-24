<?php
/**
 * REST cookie-auth bootstrap.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps a logged-in shopper logged in on GET /config.
 *
 * WordPress cookie authentication requires a `wp_rest` nonce. The widget
 * cannot put that nonce in page-cached HTML, so it fetches one from GET
 * `/config`. Core's `rest_cookie_check_errors()` treats a missing nonce as
 * "act as a guest": it calls `wp_set_current_user( 0 )` and lets the request
 * continue. The nonce we then mint belongs to user 0. The next POST still
 * sends the shopper's login cookies, WordPress verifies that guest nonce
 * against the logged-in user, and the API returns "Cookie check failed".
 *
 * This filter runs before that demotion and short-circuits only the
 * read-only bootstrap route, so the nonce is issued for the real actor.
 *
 * @since 0.9.1
 */
final class Cookie_Auth_Bootstrap {

	/**
	 * Priority before WordPress's `rest_cookie_check_errors` (100).
	 *
	 * @since 0.9.1
	 * @var int
	 */
	public const PRIORITY = 90;

	/**
	 * Registers the authentication filter.
	 *
	 * @since 0.9.1
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'rest_authentication_errors', array( $this, 'preserve_user_for_config' ), self::PRIORITY );
	}

	/**
	 * Allows GET /config to run as the cookie-authenticated user.
	 *
	 * Returning true while `$result` is still empty makes
	 * `rest_cookie_check_errors()` no-op (`! empty( true )`), so it never
	 * demotes the current user. Other routes are untouched.
	 *
	 * @since 0.9.1
	 *
	 * @param mixed $result Error from another handler, or empty to continue.
	 * @return mixed
	 */
	public function preserve_user_for_config( $result ) {
		if ( ! $this->should_short_circuit( $result, $this->request_method(), $this->current_rest_route() ) ) {
			return $result;
		}

		return true;
	}

	/**
	 * Whether bootstrap GET/HEAD should skip core's cookie-nonce demotion.
	 *
	 * @since 0.9.1
	 *
	 * @param mixed  $result Existing authentication result.
	 * @param string $method HTTP method.
	 * @param string $route  REST route, e.g. `/woassistcart-ai/v1/config`.
	 * @return bool
	 */
	public function should_short_circuit( $result, string $method, string $route ): bool {
		if ( ! empty( $result ) ) {
			return false;
		}

		return $this->is_bootstrap_route( $method, $route );
	}

	/**
	 * Whether this is the widget bootstrap route.
	 *
	 * @since 0.9.1
	 *
	 * @param string $method HTTP method.
	 * @param string $route  REST route.
	 * @return bool
	 */
	public function is_bootstrap_route( string $method, string $route ): bool {
		$method = strtoupper( $method );

		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return false;
		}

		$normalized = '/' . trim( $route, '/' );
		$expected   = '/' . trim( $this->route_namespace(), '/' ) . '/config';

		return $normalized === $expected || 0 === strpos( $normalized, $expected . '/' );
	}

	/**
	 * REST namespace, matching {@see Abstract_Controller::namespace_name()}.
	 *
	 * Resolved here so this class can load in unit tests without WordPress's
	 * REST controller base class.
	 *
	 * @since 0.9.1
	 *
	 * @return string
	 */
	private function route_namespace(): string {
		$namespace = 'woassistcart-ai/v1';

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'woassistcart_ai_rest_namespace', $namespace );
			$namespace = is_string( $filtered ) && '' !== $filtered ? $filtered : $namespace;
		}

		return $namespace;
	}

	/**
	 * Current HTTP method.
	 *
	 * @since 0.9.1
	 *
	 * @return string
	 */
	private function request_method(): string {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || ! is_string( $_SERVER['REQUEST_METHOD'] ) ) {
			return '';
		}

		return strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	/**
	 * Current REST route from query vars, `rest_route`, or the request URI.
	 *
	 * Returns an empty string when the route cannot be identified so we never
	 * skip cookie checks on an unknown endpoint.
	 *
	 * @since 0.9.1
	 *
	 * @return string
	 */
	private function current_rest_route(): string {
		if ( isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->query_vars['rest_route'] ) && is_string( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
			return $GLOBALS['wp']->query_vars['rest_route'];
		}

		if ( isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return $this->route_from_request_uri();
	}

	/**
	 * Extracts `/woassistcart-ai/v1/config` from `/wp-json/woassistcart-ai/v1/config`.
	 *
	 * @since 0.9.1
	 *
	 * @return string
	 */
	private function route_from_request_uri(): string {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}

		$request_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		$path        = wp_parse_url( $request_uri, PHP_URL_PATH );

		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}

		$prefix = rest_get_url_prefix();
		$needle = '/' . trim( (string) $prefix, '/' ) . '/';
		$pos    = strpos( $path, $needle );

		if ( false === $pos ) {
			return '';
		}

		return '/' . ltrim( substr( $path, $pos + strlen( $needle ) ), '/' );
	}
}
