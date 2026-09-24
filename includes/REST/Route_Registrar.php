<?php
/**
 * Route registration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Logging\Trace;

defined( 'ABSPATH' ) || exit;

/**
 * Registers every controller on `rest_api_init`.
 *
 * A trace is started here rather than per-controller, so one REST request maps
 * to exactly one trace ID across permission callbacks, services and logs.
 *
 * @since 0.2.0
 */
final class Route_Registrar {

	/**
	 * Controllers to register.
	 *
	 * @since 0.2.0
	 * @var Abstract_Controller[]
	 */
	private array $controllers;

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
	 * @param Abstract_Controller[] $controllers Controllers to register.
	 * @param Logger_Interface      $logger      Logger.
	 */
	public function __construct( array $controllers, Logger_Interface $logger ) {
		$this->controllers = array_values(
			array_filter( $controllers, static fn( $controller ): bool => $controller instanceof Abstract_Controller )
		);

		$this->logger = $logger;
	}

	/**
	 * Registers the routes.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	public function register(): void {
		Trace::start();

		foreach ( $this->controllers as $controller ) {
			try {
				$controller->register_routes();
			} catch ( \Throwable $exception ) {
				// A broken controller must not take down the whole REST API.
				$this->logger->error(
					'REST controller failed to register.',
					array(
						'controller' => get_class( $controller ),
						'exception'  => $exception,
					)
				);
			}
		}

		/**
		 * Fires after the plugin's REST routes are registered.
		 *
		 * @since 0.2.0
		 *
		 * @param \WP_REST_Server $server REST server instance.
		 */
		do_action( 'woassistcart_ai_rest_routes_registered', rest_get_server() );
	}
}
