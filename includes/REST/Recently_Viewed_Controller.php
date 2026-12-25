<?php
/**
 * Recently viewed product endpoints.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Catalog\Recently_Viewed_Store;

defined( 'ABSPATH' ) || exit;

/**
 * `GET/POST /woassistcart-ai/v1/recently-viewed`.
 *
 * @since 1.0.28
 */
final class Recently_Viewed_Controller extends Abstract_Controller {

	/**
	 * Store.
	 *
	 * @since 1.0.28
	 * @var Recently_Viewed_Store
	 */
	private Recently_Viewed_Store $store;

	/**
	 * Permissions.
	 *
	 * @since 1.0.28
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.28
	 *
	 * @param Error_Mapper          $errors      Errors.
	 * @param Recently_Viewed_Store $store       Store.
	 * @param Permissions           $permissions Permissions.
	 */
	public function __construct( Error_Mapper $errors, Recently_Viewed_Store $store, Permissions $permissions ) {
		parent::__construct( $errors );

		$this->store       = $store;
		$this->permissions = $permissions;
		$this->rest_base   = 'recently-viewed';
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
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this->permissions, 'check_recently_viewed' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => array( $this->permissions, 'check_recently_viewed' ),
					'args'                => array(
						'product_id' => array(
							'description' => __( 'Catalog product ID.', 'woassistcart-ai' ),
							'type'        => 'integer',
							'required'    => true,
							'minimum'     => 1,
						),
					),
				),
			)
		);
	}

	/**
	 * Lists live recently viewed cards.
	 *
	 * @since 1.0.28
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_items( $request ) {
		unset( $request );

		return $this->handle(
			function () {
				if ( ! $this->store->is_enabled() ) {
					return new \WP_Error(
						'woassistcart_ai_recently_viewed_off',
						__( 'Recently viewed products are not available right now.', 'woassistcart-ai' ),
						array( 'status' => 400 )
					);
				}

				return array(
					'products' => $this->store->cards(),
				);
			}
		);
	}

	/**
	 * Remembers one viewed product.
	 *
	 * @since 1.0.28
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				if ( ! $this->store->is_enabled() ) {
					return new \WP_Error(
						'woassistcart_ai_recently_viewed_off',
						__( 'Recently viewed products are not available right now.', 'woassistcart-ai' ),
						array( 'status' => 400 )
					);
				}

				$product_id = absint( $request->get_param( 'product_id' ) );

				if ( ! $this->store->remember( $product_id ) ) {
					return new \WP_Error(
						'woassistcart_ai_recently_viewed_invalid',
						__( 'That product cannot be remembered.', 'woassistcart-ai' ),
						array( 'status' => 400 )
					);
				}

				return array(
					'products' => $this->store->cards(),
				);
			}
		);
	}
}
