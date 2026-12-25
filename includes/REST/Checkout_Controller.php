<?php
/**
 * In-chat checkout endpoints.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Checkout\Checkout_Desk;

defined( 'ABSPATH' ) || exit;

/**
 * `GET/POST /woassistcart-ai/v1/checkout`.
 *
 * @since 1.0.22
 */
final class Checkout_Controller extends Abstract_Controller {

	/**
	 * Checkout desk.
	 *
	 * @since 1.0.22
	 * @var Checkout_Desk
	 */
	private Checkout_Desk $desk;

	/**
	 * Permissions.
	 *
	 * @since 1.0.22
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.22
	 *
	 * @param Error_Mapper  $errors      Errors.
	 * @param Checkout_Desk $desk        Checkout desk.
	 * @param Permissions   $permissions Permissions.
	 */
	public function __construct( Error_Mapper $errors, Checkout_Desk $desk, Permissions $permissions ) {
		parent::__construct( $errors );

		$this->desk        = $desk;
		$this->permissions = $permissions;
		$this->rest_base   = 'checkout';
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
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this->permissions, 'check_checkout_read' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_checkout_place' ),
				),
			)
		);
	}

	/**
	 * Checkout snapshot.
	 *
	 * @since 1.0.22
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		return $this->handle(
			function () {
				if ( ! $this->desk->enabled() ) {
					return new \WP_Error( 'woassistcart_ai_checkout_disabled', __( 'In-chat checkout is turned off.', 'woassistcart-ai' ), array( 'status' => 403 ) );
				}

				$response = $this->no_cache( $this->respond( $this->desk->snapshot() ) );
				$this->permissions->cart_proof()->stamp( $response );

				return $response;
			}
		);
	}

	/**
	 * Places an order.
	 *
	 * @since 1.0.22
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$result = $this->desk->place( $request->get_json_params() ?: $request->get_params() );

				if ( is_wp_error( $result ) ) {
					return $result;
				}

				$response = $this->no_cache( $this->respond( $result, 201 ) );
				$this->permissions->cart_proof()->stamp( $response );

				return $response;
			}
		);
	}
}
