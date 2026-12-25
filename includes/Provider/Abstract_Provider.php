<?php
/**
 * Shared provider adapter behaviour.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

use WoassistcartAi\Contracts\AI_Provider_Interface;
use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Exceptions\Provider_Exception;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * HTTP, model resolution and schema cleanup shared by vendor adapters.
 *
 * Mapping stays on the concrete class so OpenAI and Gemini never leak into
 * the agent loop.
 *
 * @since 0.6.0
 */
abstract class Abstract_Provider implements AI_Provider_Interface {

	/**
	 * HTTP client.
	 *
	 * @since 0.6.0
	 * @var Http_Client
	 */
	protected Http_Client $http;

	/**
	 * API key, possibly empty for a local endpoint.
	 *
	 * @since 0.6.0
	 * @var string
	 */
	protected string $api_key;

	/**
	 * Settings.
	 *
	 * @since 0.6.0
	 * @var Settings
	 */
	protected Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 0.6.0
	 *
	 * @param Http_Client $http     Outbound HTTP.
	 * @param string      $api_key  Provider credential.
	 * @param Settings    $settings Plugin settings.
	 */
	public function __construct( Http_Client $http, string $api_key, Settings $settings ) {
		$this->http     = $http;
		$this->api_key  = trim( $api_key );
		$this->settings = $settings;
	}

	/**
	 * Returns a copy that authenticates with a different API key.
	 *
	 * Used by the admin "Test API Key" action so a newly typed key can be
	 * probed without writing it to storage first.
	 *
	 * @since 0.6.1
	 *
	 * @param string $api_key Candidate key; never logged or returned.
	 * @return static
	 */
	public function with_api_key( string $api_key ): static {
		$clone          = clone $this;
		$clone->api_key = trim( $api_key );

		return $clone;
	}

	/**
	 * {@inheritDoc}
	 */
	public function supports_streaming(): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function supports_tool_calling(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function supports_parallel_tool_calls(): bool {
		return true;
	}

	/**
	 * Default model when the store owner left the field blank.
	 *
	 * @since 0.6.0
	 *
	 * @return string
	 */
	abstract public function default_model(): string;

	/**
	 * Translates a normalized request into the vendor payload.
	 *
	 * @since 0.6.0
	 *
	 * @param Chat_Request $request Normalized request.
	 * @return array<string,mixed>
	 */
	abstract public function map_request( Chat_Request $request ): array;

	/**
	 * Translates a vendor body into a normalized response.
	 *
	 * @since 0.6.0
	 *
	 * @param array<string,mixed> $raw   Decoded vendor body.
	 * @param string              $model Model ID used for the call.
	 * @return Chat_Response
	 */
	abstract public function map_response( array $raw, string $model ): Chat_Response;

	/**
	 * Absolute URL for one completion.
	 *
	 * @since 0.6.0
	 *
	 * @param string $model Resolved model ID.
	 * @return string
	 */
	abstract protected function chat_url( string $model ): string;

	/**
	 * Vendor authentication headers.
	 *
	 * @since 0.6.0
	 *
	 * @return array<string,string>
	 */
	abstract protected function auth_headers(): array;

	/**
	 * {@inheritDoc}
	 */
	public function chat( Chat_Request $request ): Chat_Response {
		$this->assert_ready();

		$model   = $this->resolve_model( $request->model );
		$payload = $this->map_request( $request );

		$raw = $this->http->post_json(
			$this->chat_url( $model ),
			$payload,
			$this->auth_headers(),
			$this->get_id(),
			$request->timeout,
			$this->allow_local()
		);

		return $this->map_response( $raw, $model );
	}

	/**
	 * {@inheritDoc}
	 */
	public function stream( Chat_Request $request, callable $on_chunk ): Chat_Response {
		$response = $this->chat( $request );

		if ( '' !== $response->text ) {
			$on_chunk( Stream_Chunk::text( $response->text ) );
		}

		foreach ( $response->tool_calls as $call ) {
			$on_chunk( Stream_Chunk::tool_call( $call ) );
		}

		$on_chunk( Stream_Chunk::done() );

		return $response;
	}

	/**
	 * {@inheritDoc}
	 */
	public function health_check(): Health_Status {
		try {
			$this->assert_ready();
			$started = microtime( true );
			$this->probe();
			$latency = (int) round( ( microtime( true ) - $started ) * 1000 );

			return Health_Status::ok( $latency, array( 'provider' => $this->get_id() ) );
		} catch ( \Throwable $exception ) {
			return Health_Status::failed(
				$exception instanceof Configuration_Exception || $exception instanceof Provider_Exception
					? $exception->getMessage()
					: __( 'Connection failed.', 'woassistcart-ai' )
			);
		}
	}

	/**
	 * Cheap authenticated probe. Override when the vendor has a models list.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 * @throws Configuration_Exception When the URL is rejected.
	 * @throws Provider_Exception      When the vendor fails.
	 */
	protected function probe(): void {
		$request = new Chat_Request(
			$this->resolve_model( '' ),
			array( Message::user( 'ping' ) ),
			'Reply with the single word pong.',
			array(),
			0.0,
			16,
			false,
			'none',
			15
		);

		$this->chat( $request );
	}

	/**
	 * Resolves the model ID for this call.
	 *
	 * @since 0.6.0
	 *
	 * @param string $requested Requested model.
	 * @return string
	 */
	public function resolve_model( string $requested ): string {
		$requested = trim( $requested );

		if ( '' !== $requested && 'default' !== strtolower( $requested ) ) {
			return $requested;
		}

		$configured = trim( (string) ( $this->settings->providers()['model'] ?? '' ) );

		return '' !== $configured ? $configured : $this->default_model();
	}

	/**
	 * Configured custom base URL, without a trailing slash.
	 *
	 * @since 0.6.0
	 *
	 * @return string
	 */
	protected function configured_base_url(): string {
		return rtrim( trim( (string) ( $this->settings->providers()['base_url'] ?? '' ) ), '/' );
	}

	/**
	 * Uses a custom base URL only when it belongs to this vendor or is a local host.
	 *
	 * A leftover OpenAI-compatible URL must not redirect OpenAI, Gemini, Claude
	 * or OpenRouter traffic to another host.
	 *
	 * @since 1.0.15
	 *
	 * @param string   $default       Vendor default origin.
	 * @param string[] $allowed_hosts Hosts this adapter may call.
	 * @return string
	 */
	protected function resolved_base_url( string $default, array $allowed_hosts ): string {
		$custom = $this->configured_base_url();

		if ( '' === $custom ) {
			return rtrim( $default, '/' );
		}

		$host = strtolower( trim( (string) wp_parse_url( $custom, PHP_URL_HOST ), '.' ) );

		if ( in_array( $host, $allowed_hosts, true ) ) {
			return $custom;
		}

		if ( $this->allow_local() ) {
			$urls = new \WoassistcartAi\Security\Url_Validator();

			if ( $urls->is_local_host( $host ) ) {
				return $custom;
			}
		}

		return rtrim( $default, '/' );
	}

	/**
	 * Whether the local-provider exception is enabled.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	protected function allow_local(): bool {
		return ! empty( $this->settings->providers()['allow_local_host'] );
	}

	/**
	 * Whether raw vendor bodies may be retained.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	protected function keep_raw(): bool {
		return $this->settings->get_bool( 'verbose_provider_logging' );
	}

	/**
	 * Strips JSON Schema keywords Gemini (and similar) reject.
	 *
	 * @since 0.6.0
	 *
	 * @param array<string,mixed> $schema JSON Schema.
	 * @return array<string,mixed>
	 */
	protected function sanitize_json_schema( array $schema ): array {
		unset( $schema['additionalProperties'], $schema['default'], $schema['$schema'], $schema['examples'] );

		if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ) {
			foreach ( $schema['properties'] as $key => $property ) {
				if ( is_array( $property ) ) {
					$schema['properties'][ $key ] = $this->sanitize_json_schema( $property );
				}
			}
		}

		if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
			$schema['items'] = $this->sanitize_json_schema( $schema['items'] );
		}

		return $this->vendor_parameters_schema( $schema );
	}

	/**
	 * Makes a tool JSON Schema encode as an object for OpenAI and Gemini.
	 *
	 * PHP's empty `array()` becomes JSON `[]`. Vendors require
	 * `parameters` / `properties` to be objects, so `get_cart` (no arguments)
	 * was rejected with HTTP 400: "[] is not of type 'object'".
	 *
	 * @since 0.9.1
	 *
	 * @param array<string,mixed> $schema JSON Schema.
	 * @return array<string,mixed>
	 */
	protected function vendor_parameters_schema( array $schema ): array {
		if ( array() === $schema || ! isset( $schema['type'] ) ) {
			$schema['type'] = isset( $schema['type'] ) && is_string( $schema['type'] ) && '' !== $schema['type']
				? $schema['type']
				: 'object';
		}

		if ( 'object' === $schema['type'] ) {
			if ( ! isset( $schema['properties'] ) || array() === $schema['properties'] ) {
				$schema['properties'] = new \stdClass();
			} elseif ( is_array( $schema['properties'] ) ) {
				foreach ( $schema['properties'] as $key => $property ) {
					if ( is_array( $property ) ) {
						$schema['properties'][ $key ] = $this->vendor_parameters_schema( $property );
					}
				}
			}
		}

		if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
			$schema['items'] = $this->vendor_parameters_schema( $schema['items'] );
		}

		return $schema;
	}

	/**
	 * Ensures a credential exists unless a local endpoint is explicitly allowed.
	 *
	 * @since 0.6.0
	 *
	 * @return void
	 * @throws Configuration_Exception When the adapter cannot call out.
	 */
	protected function assert_ready(): void {
		if ( '' !== $this->api_key || $this->allow_local() ) {
			return;
		}

		throw new Configuration_Exception(
			sprintf( 'No API key configured for provider "%s".', esc_html( $this->get_id() ) ),
			esc_html( __( 'The assistant is not configured yet.', 'woassistcart-ai' ) )
		);
	}
}
