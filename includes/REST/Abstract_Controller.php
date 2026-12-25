<?php
/**
 * REST controller base class.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Logging\Trace;

defined( 'ABSPATH' ) || exit;

/**
 * Shared behaviour for the plugin's REST controllers.
 *
 * Two things every route gets from here: a trace header, so a customer's error
 * screen and the server log can be joined by support; and a `\Throwable` catch
 * that turns any unexpected failure into a clean JSON error instead of a
 * white-screened storefront.
 *
 * @since 0.2.0
 */
abstract class Abstract_Controller extends \WP_REST_Controller {

	/**
	 * Default route namespace.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	public const DEFAULT_NAMESPACE = 'woassistcart-ai/v1';

	/**
	 * Error mapper.
	 *
	 * @since 0.2.0
	 * @var Error_Mapper
	 */
	protected Error_Mapper $errors;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Error_Mapper $errors Error mapper.
	 */
	public function __construct( Error_Mapper $errors ) {
		$this->errors    = $errors;
		$this->namespace = self::namespace_name();
	}

	/**
	 * Registers this controller's routes.
	 *
	 * WordPress's parent method is concrete and must stay overridden with a
	 * concrete implementation. Subclasses implement {@see register_plugin_routes()}.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register_routes() {
		$this->register_plugin_routes();
	}

	/**
	 * Registers the plugin routes for this controller.
	 *
	 * @since 0.6.1
	 *
	 * @return void
	 */
	abstract protected function register_plugin_routes(): void;

	/**
	 * Returns the filtered route namespace.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	public static function namespace_name(): string {
		/**
		 * Filters the plugin's REST namespace.
		 *
		 * @since 0.2.0
		 *
		 * @param string $namespace Route namespace.
		 */
		$namespace = apply_filters( 'woassistcart_ai_rest_namespace', self::DEFAULT_NAMESPACE );

		return is_string( $namespace ) && '' !== $namespace ? $namespace : self::DEFAULT_NAMESPACE;
	}

	/**
	 * Runs a callback, converting any failure into a REST error.
	 *
	 * @since 0.2.0
	 *
	 * @param callable $callback Receives no arguments and returns response data.
	 * @return \WP_REST_Response|\WP_Error
	 */
	protected function handle( callable $callback ) {
		try {
			$data = $callback();

			if ( $data instanceof \WP_Error ) {
				return $data;
			}

			return $data instanceof \WP_REST_Response ? $this->decorate( $data ) : $this->respond( $data );
		} catch ( \Throwable $exception ) {
			return $this->errors->to_wp_error( $exception );
		}
	}

	/**
	 * Builds a response with the trace header attached.
	 *
	 * @since 0.2.0
	 *
	 * @param mixed $data   Response payload.
	 * @param int   $status HTTP status.
	 * @return \WP_REST_Response
	 */
	protected function respond( mixed $data, int $status = 200 ): \WP_REST_Response {
		return $this->decorate( new \WP_REST_Response( $data, $status ) );
	}

	/**
	 * Adds the trace header to a response.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Response $response Response to decorate.
	 * @return \WP_REST_Response
	 */
	protected function decorate( \WP_REST_Response $response ): \WP_REST_Response {
		$response->header( Trace::HEADER, Trace::id() );

		return $response;
	}

	/**
	 * Marks a response as uncacheable.
	 *
	 * Used by every endpoint that issues a nonce or reads live commerce state:
	 * a cached nonce is the single most common cause of a chat widget failing
	 * for anonymous visitors.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Response $response Response to mark.
	 * @return \WP_REST_Response
	 */
	protected function no_cache( \WP_REST_Response $response ): \WP_REST_Response {
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );

		return $response;
	}

	/**
	 * Adds rate-limit headers so a client can back off politely.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Response      $response  Response to decorate.
	 * @param \WoassistcartAi\Session\Actor   $actor     Server-resolved actor.
	 * @param \WoassistcartAi\Contracts\Rate_Limiter_Interface $limiter Rate limiter.
	 * @param string                 $bucket    Bucket name.
	 * @return \WP_REST_Response
	 */
	protected function with_rate_limit_headers(
		\WP_REST_Response $response,
		\WoassistcartAi\Session\Actor $actor,
		\WoassistcartAi\Contracts\Rate_Limiter_Interface $limiter,
		string $bucket
	): \WP_REST_Response {
		$remaining = $limiter->remaining( $actor, $bucket );

		$response->header( 'X-WoassistcartAi-RateLimit-Remaining', (string) ( PHP_INT_MAX === $remaining ? -1 : $remaining ) );

		return $response;
	}

	/**
	 * Returns the argument definition for a conversation UUID route parameter.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	protected function uuid_arg(): array {
		return array(
			'description'       => __( 'Conversation identifier.', 'woassistcart-ai' ),
			'type'              => 'string',
			'required'          => true,
			'validate_callback' => static fn( $value ): bool => is_string( $value ) && \WoassistcartAi\Support\Uuid::is_valid( $value ),
			'sanitize_callback' => static fn( $value ): string => strtolower( sanitize_text_field( (string) $value ) ),
		);
	}
}
