<?php
/**
 * Structured product comparison for the widget.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Comparison\Product_Comparer;
use WoassistcartAi\Frontend\Ui_Payload;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /woassistcart-ai/v1/products/compare` — catalog comparison table.
 *
 * @since 0.9.0
 */
final class Product_Compare_Controller extends Abstract_Controller {

	/**
	 * Comparer.
	 *
	 * @since 0.9.0
	 * @var Product_Comparer
	 */
	private Product_Comparer $comparer;

	/**
	 * UI payload.
	 *
	 * @since 0.9.0
	 * @var Ui_Payload
	 */
	private Ui_Payload $ui;

	/**
	 * Permissions.
	 *
	 * @since 0.9.0
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 0.9.0
	 *
	 * @param Error_Mapper     $errors      Errors.
	 * @param Product_Comparer $comparer    Comparer.
	 * @param Ui_Payload       $ui          UI payload.
	 * @param Permissions      $permissions Permissions.
	 */
	public function __construct(
		Error_Mapper $errors,
		Product_Comparer $comparer,
		Ui_Payload $ui,
		Permissions $permissions
	) {
		parent::__construct( $errors );

		$this->comparer    = $comparer;
		$this->ui          = $ui;
		$this->permissions = $permissions;
		$this->rest_base   = 'products/compare';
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
					'permission_callback' => array( $this->permissions, 'check_product_refresh' ),
					'args'                => array(
						'ids' => array(
							'description'       => __( 'Product IDs to compare.', 'woassistcart-ai' ),
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Returns a comparison table from catalog-visible IDs.
	 *
	 * @since 0.9.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_items( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$raw = (string) $request->get_param( 'ids' );
				$ids = array_map( 'absint', preg_split( '/[,\s]+/', $raw ) ?: array() );
				$ids = array_values( array_unique( array_filter( $ids ) ) );
				$ids = array_slice( $ids, 0, Product_Comparer::MAX_PRODUCTS );

				$comparison = $this->comparer->compare( $ids );
				$actor      = $this->permissions->actors()->from_request( $request );
				$response   = $this->no_cache(
					$this->respond(
						array(
							'comparison' => $comparison,
							'ui'         => $this->ui->from_comparison( $comparison ),
						)
					)
				);

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'refresh' );
			}
		);
	}
}
