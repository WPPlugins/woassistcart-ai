<?php
/**
 * Outbound HTTP client.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Provider;

use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Exceptions\Configuration_Exception;
use WoassistcartAi\Exceptions\Provider_Auth_Exception;
use WoassistcartAi\Exceptions\Provider_Content_Filter_Exception;
use WoassistcartAi\Exceptions\Provider_Exception;
use WoassistcartAi\Exceptions\Provider_Rate_Limited_Exception;
use WoassistcartAi\Exceptions\Provider_Response_Exception;
use WoassistcartAi\Exceptions\Provider_Server_Exception;
use WoassistcartAi\Exceptions\Provider_Timeout_Exception;
use WoassistcartAi\Security\Url_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * The single outbound HTTP path to AI vendors.
 *
 * Three request arguments here are load-bearing security controls and are
 * re-applied after filtering so no third-party code can switch them off:
 * `reject_unsafe_urls`, which is what actually activates WordPress's SSRF
 * validation and per-hop redirect re-validation; `redirection => 0`, because
 * provider APIs do not redirect and refusing hops removes redirect-based SSRF
 * as a category; and `sslverify => true`, which the plugin never exposes as a
 * setting.
 *
 * Vendor responses are never reflected to a customer. A failure is logged
 * server-side and surfaced as a generic message, so the endpoint cannot be used
 * as a read oracle even if a request did escape.
 *
 * @since 0.2.0
 */
final class Http_Client {

	/**
	 * Maximum bytes accepted from a vendor response.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	private const MAX_RESPONSE_BYTES = 2097152;

	/**
	 * URL validator.
	 *
	 * @since 0.2.0
	 * @var Url_Validator
	 */
	private Url_Validator $urls;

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
	 * @param Url_Validator    $urls   URL validator.
	 * @param Logger_Interface $logger Logger.
	 */
	public function __construct( Url_Validator $urls, Logger_Interface $logger ) {
		$this->urls   = $urls;
		$this->logger = $logger;
	}

	/**
	 * Sends a JSON POST and decodes the response.
	 *
	 * @since 0.2.0
	 *
	 * @param string               $url         Absolute URL.
	 * @param array<string,mixed>  $body        Request payload.
	 * @param array<string,string> $headers     Request headers.
	 * @param string               $provider_id Provider ID, for logs and filters.
	 * @param int                  $timeout     Read timeout in seconds.
	 * @param bool                 $allow_local Whether the local-provider exception applies.
	 * @return array<string,mixed> Decoded response body.
	 * @throws Configuration_Exception When the URL or environment forbids the request.
	 * @throws Provider_Exception      When the vendor fails or answers unusably.
	 */
	public function post_json(
		string $url,
		array $body,
		array $headers = array(),
		string $provider_id = '',
		int $timeout = 30,
		bool $allow_local = false
	): array {
		$encoded = wp_json_encode( $body );

		if ( ! is_string( $encoded ) ) {
			throw new Provider_Response_Exception( 'Request payload could not be encoded as JSON.', esc_html( $provider_id ) );
		}

		return $this->request( 'POST', $url, $encoded, $headers, $provider_id, $timeout, $allow_local );
	}

	/**
	 * Sends a GET and decodes the response.
	 *
	 * @since 0.2.0
	 *
	 * @param string               $url         Absolute URL.
	 * @param array<string,string> $headers     Request headers.
	 * @param string               $provider_id Provider ID, for logs and filters.
	 * @param int                  $timeout     Read timeout in seconds.
	 * @param bool                 $allow_local Whether the local-provider exception applies.
	 * @return array<string,mixed> Decoded response body.
	 * @throws Configuration_Exception When the URL or environment forbids the request.
	 * @throws Provider_Exception      When the vendor fails or answers unusably.
	 */
	public function get_json(
		string $url,
		array $headers = array(),
		string $provider_id = '',
		int $timeout = 15,
		bool $allow_local = false
	): array {
		return $this->request( 'GET', $url, null, $headers, $provider_id, $timeout, $allow_local );
	}

	/**
	 * Performs one validated request with bounded retries.
	 *
	 * Retries cover transport failures only. A mutating operation is never
	 * retried on the strength of this method alone — that is what the
	 * idempotency store exists for.
	 *
	 * @since 0.2.0
	 *
	 * @param string               $method      HTTP method.
	 * @param string               $url         Absolute URL.
	 * @param string|null          $body        Encoded request body.
	 * @param array<string,string> $headers     Request headers.
	 * @param string               $provider_id Provider ID.
	 * @param int                  $timeout     Read timeout in seconds.
	 * @param bool                 $allow_local Whether the local-provider exception applies.
	 * @param int                  $attempts    Total attempts, including the first.
	 * @return array<string,mixed>
	 * @throws Configuration_Exception When the URL or environment forbids the request.
	 * @throws Provider_Exception      When every attempt fails.
	 */
	private function request(
		string $method,
		string $url,
		?string $body,
		array $headers,
		string $provider_id,
		int $timeout,
		bool $allow_local,
		int $attempts = 2
	): array {
		$url  = $this->urls->validate( $url, $allow_local );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		if ( $this->urls->is_blocked_by_constant( $host ) ) {
			throw new Configuration_Exception(
				sprintf(
					'This site defines WP_HTTP_BLOCK_EXTERNAL and %s is not listed in WP_ACCESSIBLE_HOSTS.',
					esc_html( $host )
				),
				esc_html( __( 'The assistant cannot reach its AI provider from this server.', 'woassistcart-ai' ) )
			);
		}

		$args      = $this->build_args( $method, $body, $headers, $provider_id, $timeout );
		$last_error = null;

		for ( $attempt = 1; $attempt <= max( 1, $attempts ); $attempt++ ) {
			try {
				return $this->execute( $url, $args, $provider_id, $allow_local );
			} catch ( Provider_Exception $exception ) {
				$last_error = $exception;

				if ( ! $exception->is_retryable() || $attempt >= max( 1, $attempts ) ) {
					throw $exception;
				}

				$this->backoff( $attempt, $exception->get_retry_after() );
			}
		}

		throw $last_error ?? new Provider_Exception( 'Provider request failed.', $provider_id );
	}

	/**
	 * Builds the request arguments.
	 *
	 * @since 0.2.0
	 *
	 * @param string               $method      HTTP method.
	 * @param string|null          $body        Encoded request body.
	 * @param array<string,string> $headers     Request headers.
	 * @param string               $provider_id Provider ID.
	 * @param int                  $timeout     Read timeout in seconds.
	 * @return array<string,mixed>
	 */
	private function build_args( string $method, ?string $body, array $headers, string $provider_id, int $timeout ): array {
		/**
		 * Filters the read timeout for provider requests.
		 *
		 * @since 0.2.0
		 *
		 * @param int    $timeout     Timeout in seconds.
		 * @param string $provider_id Provider ID.
		 * @param bool   $streaming   Whether the request streams.
		 */
		$timeout = (int) apply_filters( 'woassistcart_ai_provider_timeout', $timeout, $provider_id, false );
		$timeout = max( 5, min( 120, $timeout ) );

		$args = array(
			'method'             => $method,
			'timeout'            => $timeout,
			'redirection'        => 0,
			'reject_unsafe_urls' => true,
			'sslverify'          => true,
			'httpversion'        => '1.1',
			'blocking'           => true,
			'user-agent'         => 'WoassistcartAi/' . ( defined( 'WOASSISTCART_AI_VERSION' ) ? WOASSISTCART_AI_VERSION : '0' ) . '; WordPress',
			'limit_response_size' => self::MAX_RESPONSE_BYTES,
			'headers'            => array_merge(
				array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				$headers
			),
		);

		if ( null !== $body ) {
			$args['body'] = $body;
		}

		/**
		 * Filters the HTTP arguments for a provider request.
		 *
		 * @since 0.2.0
		 *
		 * @param array<string,mixed> $args        Request arguments.
		 * @param string              $provider_id Provider ID.
		 * @param string              $method      HTTP method.
		 */
		$filtered = apply_filters( 'woassistcart_ai_provider_http_args', $args, $provider_id, $method );

		if ( is_array( $filtered ) ) {
			$args = $filtered;
		}

		// Re-assert the three controls that must never be filtered away.
		$args['reject_unsafe_urls'] = true;
		$args['redirection']        = 0;
		$args['sslverify']          = true;

		return $args;
	}

	/**
	 * Executes one attempt.
	 *
	 * @since 0.2.0
	 *
	 * @param string              $url         Absolute URL.
	 * @param array<string,mixed> $args        Request arguments.
	 * @param string              $provider_id Provider ID.
	 * @param bool                $allow_local Whether the local-provider exception applies.
	 * @return array<string,mixed>
	 * @throws Provider_Exception When the vendor fails or answers unusably.
	 */
	private function execute( string $url, array $args, string $provider_id, bool $allow_local ): array {
		$started = microtime( true );

		$response = $allow_local
			? $this->urls->with_local_access( $url, static fn() => wp_remote_request( $url, $args ) )
			: wp_remote_request( $url, $args );

		$latency_ms = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			// Args are transport metadata for the exception factory, not display output.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw $this->from_wp_error( $response, $provider_id, $latency_ms );
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw    = (string) wp_remote_retrieve_body( $response );

		if ( 200 > $status || 300 <= $status ) {
			// Args are transport metadata for the exception factory, not display output.
			// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw $this->from_status( $status, $raw, $response, $provider_id, $latency_ms );
			// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) ) {
			$this->logger->error(
				'Provider returned a body that is not JSON.',
				array(
					'provider_id' => $provider_id,
					'status'      => $status,
					'latency_ms'  => $latency_ms,
					'body_bytes'  => strlen( $raw ),
				)
			);

			throw new Provider_Response_Exception( 'Provider response was not valid JSON.', esc_html( $provider_id ) );
		}

		$this->logger->debug(
			'Provider request completed.',
			array(
				'provider_id' => $provider_id,
				'status'      => $status,
				'latency_ms'  => $latency_ms,
			)
		);

		return $decoded;
	}

	/**
	 * Converts a transport error into an exception.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_Error $error       Transport error.
	 * @param string    $provider_id Provider ID.
	 * @param int       $latency_ms  Elapsed milliseconds.
	 * @return Provider_Exception
	 */
	private function from_wp_error( \WP_Error $error, string $provider_id, int $latency_ms ): Provider_Exception {
		$message = $error->get_error_message();

		$this->logger->error(
			'Provider request failed at the transport layer.',
			array(
				'provider_id' => $provider_id,
				'code'        => $error->get_error_code(),
				'message'     => $message,
				'latency_ms'  => $latency_ms,
			)
		);

		/**
		 * Fires when a provider request fails.
		 *
		 * @since 0.2.0
		 *
		 * @param \Throwable $exception   The failure.
		 * @param string     $provider_id Provider ID.
		 * @param string     $trace_id    Trace ID.
		 */
		do_action( 'woassistcart_ai_provider_request_failed', new Provider_Exception( $message, $provider_id ), $provider_id, \WoassistcartAi\Logging\Trace::id() );

		if ( false !== stripos( $message, 'timed out' ) || false !== stripos( $message, 'timeout' ) ) {
			return new Provider_Timeout_Exception( $message, $provider_id );
		}

		return new Provider_Exception( $message, $provider_id );
	}

	/**
	 * Converts a non-2xx response into an exception.
	 *
	 * @since 0.2.0
	 *
	 * @param int                 $status      HTTP status.
	 * @param string              $raw         Raw body.
	 * @param array<string,mixed> $response    Full response array.
	 * @param string              $provider_id Provider ID.
	 * @param int                 $latency_ms  Elapsed milliseconds.
	 * @return Provider_Exception
	 */
	private function from_status( int $status, string $raw, array $response, string $provider_id, int $latency_ms ): Provider_Exception {
		$retry_after = (int) wp_remote_retrieve_header( $response, 'retry-after' );

		$this->logger->error(
			'Provider returned an error status.',
			array(
				'provider_id' => $provider_id,
				'status'      => $status,
				'latency_ms'  => $latency_ms,
				'retry_after' => $retry_after,
				'body_bytes'  => strlen( $raw ),
			)
		);

		if ( 401 === $status || 403 === $status ) {
			return new Provider_Auth_Exception(
				sprintf( 'Provider rejected the credentials with status %d.', $status ),
				$provider_id
			);
		}

		if ( 429 === $status ) {
			return new Provider_Rate_Limited_Exception(
				'Provider rate-limited the request.',
				$provider_id,
				0 < $retry_after ? $retry_after : 5
			);
		}

		if ( 500 <= $status ) {
			return new Provider_Server_Exception(
				sprintf( 'Provider returned status %d.', $status ),
				$provider_id,
				$retry_after
			);
		}

		if ( 422 === $status && false !== stripos( $raw, 'content' ) ) {
			return new Provider_Content_Filter_Exception(
				'Provider blocked the exchange with a content filter.',
				$provider_id
			);
		}

		return new Provider_Exception(
			sprintf( 'Provider returned status %d.', $status ),
			$provider_id
		);
	}

	/**
	 * Sleeps between attempts using exponential backoff with jitter.
	 *
	 * @since 0.2.0
	 *
	 * @param int $attempt     Attempt number that just failed, 1-based.
	 * @param int $retry_after Vendor-requested delay in seconds, or 0.
	 * @return void
	 */
	private function backoff( int $attempt, int $retry_after ): void {
		if ( 0 < $retry_after ) {
			// Honour the vendor, but never hold a storefront request for long.
			usleep( min( 3, $retry_after ) * 1000000 );

			return;
		}

		$base_ms   = 500 * ( 2 ** ( $attempt - 1 ) );
		$jitter_ms = (int) round( $base_ms * 0.3 );
		$delay_ms  = max( 100, $base_ms + wp_rand( -$jitter_ms, $jitter_ms ) );

		usleep( $delay_ms * 1000 );
	}
}
