<?php
/**
 * Back-in-stock subscription endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Stock\Stock_Alert_Service;

defined( 'ABSPATH' ) || exit;

/**
 * `POST /woassistcart-ai/v1/stock-alerts`
 *
 * @since 1.0.12
 */
final class Stock_Alert_Controller extends Abstract_Controller {

	/**
	 * Alert service.
	 *
	 * @since 1.0.12
	 * @var Stock_Alert_Service
	 */
	private Stock_Alert_Service $alerts;

	/**
	 * Permissions.
	 *
	 * @since 1.0.12
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.12
	 *
	 * @param Error_Mapper        $errors      Errors.
	 * @param Stock_Alert_Service $alerts      Alerts.
	 * @param Permissions         $permissions Permissions.
	 */
	public function __construct( Error_Mapper $errors, Stock_Alert_Service $alerts, Permissions $permissions ) {
		parent::__construct( $errors );

		$this->alerts      = $alerts;
		$this->permissions = $permissions;
		$this->rest_base   = 'stock-alerts';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_stock_alert' ),
					'args'                => array(
						'product_id'   => array(
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'variation_id' => array(
							'type'              => 'integer',
							'required'          => false,
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
						'email'        => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_email',
						),
					),
				),
			)
		);
	}

	/**
	 * Saves a stock alert subscription.
	 *
	 * @since 1.0.12
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$actor  = $this->permissions->actors()->from_request( $request );
				$result = $this->alerts->subscribe(
					(int) $request->get_param( 'product_id' ),
					(int) $request->get_param( 'variation_id' ),
					(string) $request->get_param( 'email' )
				);

				return $this->with_rate_limit_headers(
					$this->no_cache( $this->respond( $result ) ),
					$actor,
					$this->permissions->limiter(),
					'stock_alert'
				);
			}
		);
	}
}
