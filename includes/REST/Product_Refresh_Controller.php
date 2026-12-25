<?php
/**
 * Live product card refresh.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Contracts\Stock_Service_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /woassistcart-ai/v1/products/refresh` — live price and stock for product cards.
 *
 * The assistant narrative may mention a price; every badge the widget renders
 * must come from this endpoint so WooCommerce remains authoritative.
 *
 * @since 0.4.0
 */
final class Product_Refresh_Controller extends Abstract_Controller {

	/**
	 * Product service.
	 *
	 * @since 0.4.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Stock service.
	 *
	 * @since 0.4.0
	 * @var Stock_Service_Interface
	 */
	private Stock_Service_Interface $stock;

	/**
	 * Permissions.
	 *
	 * @since 0.4.0
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 *
	 * @param Error_Mapper              $errors      Errors.
	 * @param Product_Service_Interface $products     Products.
	 * @param Stock_Service_Interface    $stock        Stock.
	 * @param Permissions               $permissions Permissions.
	 */
	public function __construct(
		Error_Mapper $errors,
		Product_Service_Interface $products,
		Stock_Service_Interface $stock,
		Permissions $permissions
	) {
		parent::__construct( $errors );

		$this->products     = $products;
		$this->stock        = $stock;
		$this->permissions   = $permissions;
		$this->rest_base   = 'products/refresh';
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
							'description'       => __( 'Product IDs to refresh.', 'woassistcart-ai' ),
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
	 * Returns live cards for catalog-visible IDs only.
	 *
	 * @since 0.4.0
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
				$ids = array_slice( $ids, 0, 24 );

				$products = $this->products->get_products( $ids );
				$cards    = array();

				foreach ( $ids as $id ) {
					if ( ! isset( $products[ $id ] ) ) {
						continue;
					}

					$card = $products[ $id ]->to_card();
					$live = $this->stock->get_availability( $id );

					if ( $live ) {
						if ( $live->price ) {
							$card['price'] = html_entity_decode(
								wp_strip_all_tags( $live->price->formatted ),
								ENT_QUOTES | ENT_HTML5,
								'UTF-8'
							);
						}
						$card['stock_status'] = $live->stock_status;
						$card['in_stock']     = $live->in_stock;
						$card['backorder']    = $live->backorder || 'onbackorder' === $live->stock_status;
						if ( null !== $live->stock_quantity ) {
							$card['stock_quantity'] = max( 0, (int) $live->stock_quantity );
						} else {
							unset( $card['stock_quantity'] );
						}
					}

					$cards[] = $card;
				}

				$actor    = $this->permissions->actors()->from_request( $request );
				$response = $this->no_cache(
					$this->respond(
						array(
							'cards'   => $cards,
							'omitted' => count( $ids ) - count( $cards ),
						)
					)
				);

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'refresh' );
			}
		);
	}
}
