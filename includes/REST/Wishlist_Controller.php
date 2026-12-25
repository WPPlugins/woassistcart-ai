<?php
/**
 * Wishlist endpoints.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Wishlist\Wishlist_Service;

defined( 'ABSPATH' ) || exit;

/**
 * `GET/POST /woassistcart-ai/v1/wishlist` and related mutations.
 *
 * @since 1.0.23
 */
final class Wishlist_Controller extends Abstract_Controller {

	/**
	 * Wishlist.
	 *
	 * @since 1.0.23
	 * @var Wishlist_Service
	 */
	private Wishlist_Service $wishlist;

	/**
	 * Permissions.
	 *
	 * @since 1.0.23
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.23
	 *
	 * @param Error_Mapper     $errors      Errors.
	 * @param Wishlist_Service $wishlist    Wishlist.
	 * @param Permissions      $permissions Permissions.
	 */
	public function __construct( Error_Mapper $errors, Wishlist_Service $wishlist, Permissions $permissions ) {
		parent::__construct( $errors );

		$this->wishlist    = $wishlist;
		$this->permissions = $permissions;
		$this->rest_base   = 'wishlist';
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
					'permission_callback' => array( $this->permissions, 'check_wishlist' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_wishlist' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/remove',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'remove_item' ),
				'permission_callback' => array( $this->permissions, 'check_wishlist' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/watch',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'watch_item' ),
				'permission_callback' => array( $this->permissions, 'check_wishlist' ),
			)
		);
	}

	/**
	 * Current wishlist.
	 *
	 * @since 1.0.23
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		unset( $request );

		return $this->handle(
			function () {
				if ( ! $this->wishlist->is_enabled() ) {
					return new \WP_Error( 'woassistcart_ai_wishlist_disabled', __( 'The wishlist is turned off.', 'woassistcart-ai' ), array( 'status' => 403 ) );
				}

				return $this->no_cache( $this->respond( $this->wishlist->snapshot() ) );
			}
		);
	}

	/**
	 * Saves a product.
	 *
	 * @since 1.0.23
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$result = $this->wishlist->add(
					(int) $request->get_param( 'product_id' ),
					(int) $request->get_param( 'variation_id' )
				);

				return $this->no_cache( $this->respond( $result, 201 ) );
			}
		);
	}

	/**
	 * Removes a saved product.
	 *
	 * @since 1.0.23
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$result = $this->wishlist->remove( (int) $request->get_param( 'id' ) );

				return $this->no_cache( $this->respond( $result ) );
			}
		);
	}

	/**
	 * Starts a price-drop watch.
	 *
	 * @since 1.0.23
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function watch_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$result = $this->wishlist->watch(
					(int) $request->get_param( 'id' ),
					(string) $request->get_param( 'email' )
				);

				return $this->no_cache( $this->respond( $result ) );
			}
		);
	}
}
