<?php
/**
 * Outbound URL validation.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Security;

use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Guards the outbound boundary against SSRF.
 *
 * WordPress already rejects every private, link-local, CGNAT, multicast and
 * reserved IPv4 range, credentials in URLs, and ports outside 80/443/8080 — but
 * only when a request opts in with `reject_unsafe_urls`. This class therefore
 * does not reimplement range arithmetic. Its jobs are the host allow-list, the
 * scheme floor, and owning the narrow local-provider exception that a
 * legitimate self-hosted Ollama install needs.
 *
 * @since 0.2.0
 */
final class Url_Validator {

	/**
	 * Vendors the plugin ships support for.
	 *
	 * @since 0.2.0
	 * @var string[]
	 */
	private const DEFAULT_ALLOWED_HOSTS = array(
		'api.openai.com',
		'generativelanguage.googleapis.com',
		'api.anthropic.com',
		'openrouter.ai',
		'api.telegram.org',
		'graph.facebook.com',
	);

	/**
	 * Settings, used to allow the merchant's OpenAI-compatible host.
	 *
	 * @since 1.0.15
	 * @var Settings|null
	 */
	private ?Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.15
	 *
	 * @param Settings|null $settings Plugin settings.
	 */
	public function __construct( ?Settings $settings = null ) {
		$this->settings = $settings;
	}

	/**
	 * Returns the allowed provider hosts.
	 *
	 * The allow-list, not IP arithmetic, is the real control here: the threat
	 * model is a careless or compromised administrator, not an anonymous
	 * attacker, because base URLs are only settable under `manage_options`.
	 *
	 * @since 0.2.0
	 *
	 * @return string[]
	 */
	public function get_allowed_hosts(): array {
		/**
		 * Filters the provider hosts the plugin is willing to contact.
		 *
		 * @since 0.2.0
		 *
		 * @param string[] $hosts Lower-case host names.
		 */
		$hosts = apply_filters( 'woassistcart_ai_provider_allowed_hosts', self::DEFAULT_ALLOWED_HOSTS );

		if ( ! is_array( $hosts ) ) {
			return self::DEFAULT_ALLOWED_HOSTS;
		}

		return array_values(
			array_unique(
				array_map(
					static fn( $host ): string => strtolower( trim( (string) $host ) ),
					$hosts
				)
			)
		);
	}

	/**
	 * Validates a provider URL.
	 *
	 * @since 0.2.0
	 *
	 * @param string $url               Absolute URL.
	 * @param bool   $allow_local       Whether the configured provider is an opted-in local endpoint.
	 * @param bool   $allow_custom_host Whether a public HTTPS host may be used for an OpenAI-compatible endpoint.
	 * @return string The URL, unchanged, when it is acceptable.
	 * @throws Configuration_Exception When the URL must not be requested.
	 */
	public function validate( string $url, bool $allow_local = false, bool $allow_custom_host = false ): string {
		$url = trim( $url );

		if ( '' === $url ) {
			throw new Configuration_Exception( 'Provider URL is empty.' );
		}

		// Reject control characters and whitespace outright: they enable header injection.
		if ( 1 === preg_match( '/[\s\x00-\x1F\x7F]/', $url ) ) {
			throw new Configuration_Exception( 'Provider URL contains illegal characters.' );
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			throw new Configuration_Exception( 'Provider URL could not be parsed.' );
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			throw new Configuration_Exception( 'Provider URL must not contain credentials.' );
		}

		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = strtolower( trim( (string) $parts['host'], '.' ) );

		if ( false !== strpbrk( $host, ':#?[]' ) ) {
			throw new Configuration_Exception( 'Provider URL host is malformed.' );
		}

		$is_local = $this->is_local_host( $host );

		if ( 'https' !== $scheme ) {
			// Plain HTTP is tolerated only for an explicitly opted-in loopback provider.
			if ( 'http' !== $scheme || ! $allow_local || ! $is_local ) {
				throw new Configuration_Exception( 'Provider URL must use HTTPS.' );
			}
		}

		if ( $is_local ) {
			if ( ! $allow_local ) {
				throw new Configuration_Exception( 'Local provider endpoints require the local-provider setting to be enabled.' );
			}

			return $url;
		}

		if ( $allow_custom_host || $this->compatible_host_allowed( $host ) ) {
			return $url;
		}

		if ( ! in_array( $host, $this->get_allowed_hosts(), true ) ) {
			throw new Configuration_Exception(
				sprintf( 'Provider host "%s" is not in the allow-list.', esc_html( $host ) )
			);
		}

		return $url;
	}

	/**
	 * Whether the saved OpenAI-compatible base URL may call this host.
	 *
	 * @since 1.0.15
	 *
	 * @param string $host Request host.
	 * @return bool
	 */
	private function compatible_host_allowed( string $host ): bool {
		if ( ! $this->settings instanceof Settings ) {
			return false;
		}

		$providers = $this->settings->providers();
		$primary   = isset( $providers['primary'] ) ? sanitize_key( (string) $providers['primary'] ) : '';
		$fallback  = isset( $providers['fallback'] ) ? sanitize_key( (string) $providers['fallback'] ) : '';

		if ( 'openai_compatible' !== $primary && 'openai_compatible' !== $fallback ) {
			return false;
		}

		$base = isset( $providers['base_url'] ) ? (string) $providers['base_url'] : '';
		$saved = strtolower( trim( (string) wp_parse_url( $base, PHP_URL_HOST ), '.' ) );

		return '' !== $saved && $saved === $host;
	}

	/**
	 * Whether a host refers to this machine or a private network.
	 *
	 * @since 0.2.0
	 *
	 * @param string $host Host name or IPv4 literal.
	 * @return bool
	 */
	public function is_local_host( string $host ): bool {
		$host = strtolower( trim( $host, '.' ) );

		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1', '0.0.0.0' ), true ) ) {
			return true;
		}

		if (
			'.local' === substr( $host, -6 )
			|| '.localhost' === substr( $host, -10 )
			|| '.test' === substr( $host, -5 )
		) {
			return true;
		}

		if ( 1 !== preg_match( '/^\d{1,3}(?:\.\d{1,3}){3}$/', $host ) ) {
			return false;
		}

		$parts = array_map( 'intval', explode( '.', $host ) );

		return 127 === $parts[0]
			|| 10 === $parts[0]
			|| ( 172 === $parts[0] && 16 <= $parts[1] && 31 >= $parts[1] )
			|| ( 192 === $parts[0] && 168 === $parts[1] )
			|| ( 169 === $parts[0] && 254 === $parts[1] );
	}

	/**
	 * Runs a callback with the local-provider exception temporarily in force.
	 *
	 * A self-hosted Ollama endpoint at `http://127.0.0.1:11434` is rejected
	 * twice by WordPress: once because the host resolves into 127.0.0.0/8, and
	 * once because 11434 is not a safe port. Both filters are therefore added,
	 * scoped to exactly the configured host and port, and removed again
	 * immediately — filtering them globally would weaken every other plugin on
	 * the site for the duration of the request.
	 *
	 * @since 0.2.0
	 *
	 * @param string   $url      URL about to be requested.
	 * @param callable $callback Receives no arguments; its return value is passed through.
	 * @return mixed
	 */
	public function with_local_access( string $url, callable $callback ): mixed {
		$parts = wp_parse_url( $url );
		$host  = is_array( $parts ) && ! empty( $parts['host'] ) ? strtolower( trim( (string) $parts['host'], '.' ) ) : '';
		$port  = is_array( $parts ) && ! empty( $parts['port'] ) ? (int) $parts['port'] : 0;

		if ( '' === $host ) {
			return $callback();
		}

		$allow_host = static function ( $external, $request_host ) use ( $host ) {
			return strtolower( (string) $request_host ) === $host ? true : $external;
		};

		$allow_port = static function ( $ports, $request_host ) use ( $host, $port ) {
			if ( 0 !== $port && strtolower( (string) $request_host ) === $host && is_array( $ports ) ) {
				$ports[] = $port;
			}

			return $ports;
		};

		add_filter( 'http_request_host_is_external', $allow_host, 10, 2 );
		add_filter( 'http_allowed_safe_ports', $allow_port, 10, 2 );

		try {
			return $callback();
		} finally {
			remove_filter( 'http_request_host_is_external', $allow_host, 10 );
			remove_filter( 'http_allowed_safe_ports', $allow_port, 10 );
		}
	}

	/**
	 * Whether this site blocks the given host at the HTTP API level.
	 *
	 * Surfaced so the admin "Test connection" action can say exactly this
	 * instead of reporting a generic timeout.
	 *
	 * @since 0.2.0
	 *
	 * @param string $host Host name.
	 * @return bool
	 */
	public function is_blocked_by_constant( string $host ): bool {
		if ( ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ) {
			return false;
		}

		if ( ! defined( 'WP_ACCESSIBLE_HOSTS' ) || ! is_string( WP_ACCESSIBLE_HOSTS ) ) {
			return true;
		}

		$accessible = array_filter( array_map( 'trim', explode( ',', strtolower( WP_ACCESSIBLE_HOSTS ) ) ) );
		$host       = strtolower( $host );

		foreach ( $accessible as $pattern ) {
			if ( $pattern === $host ) {
				return false;
			}

			$suffix = substr( $pattern, 1 ); // Leading '.' from "*.example.com".

			if ( 0 === strpos( $pattern, '*.' ) && $suffix === substr( $host, -strlen( $suffix ) ) ) {
				return false;
			}
		}

		return true;
	}
}
