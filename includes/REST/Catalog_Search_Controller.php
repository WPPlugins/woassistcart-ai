<?php
/**
 * Storefront natural-language product search.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Frontend\Ui_Payload;
use WoassistcartAi\Search\Storefront_Search;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /woassistcart-ai/v1/product-search` — catalog cards for the search panel.
 *
 * Uses the same search tool as chat. No provider credentials are returned.
 *
 * @since 1.0.6
 */
final class Catalog_Search_Controller extends Abstract_Controller {

	/**
	 * Permissions.
	 *
	 * @since 1.0.6
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Card sanitizer.
	 *
	 * @since 1.0.6
	 * @var Ui_Payload
	 */
	private Ui_Payload $ui;

	/**
	 * Search.
	 *
	 * @since 1.0.6
	 * @var Storefront_Search
	 */
	private Storefront_Search $search;

	/**
	 * Settings.
	 *
	 * @since 1.0.6
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.6
	 *
	 * @param Error_Mapper      $errors      Errors.
	 * @param Permissions       $permissions Permissions.
	 * @param Ui_Payload        $ui          UI payload.
	 * @param Storefront_Search $search      Search.
	 * @param Settings          $settings    Settings.
	 */
	public function __construct(
		Error_Mapper $errors,
		Permissions $permissions,
		Ui_Payload $ui,
		Storefront_Search $search,
		Settings $settings
	) {
		parent::__construct( $errors );

		$this->permissions = $permissions;
		$this->ui          = $ui;
		$this->search      = $search;
		$this->settings    = $settings;
		$this->rest_base   = 'product-search';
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
					'permission_callback' => array( $this->permissions, 'check_catalog_search' ),
					'args'                => array(
						'q' => array(
							'description'       => __( 'Natural-language product search.', 'woassistcart-ai' ),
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
	 * Returns matching catalog cards.
	 *
	 * @since 1.0.6
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				if ( ! $this->settings->get_bool( 'nl_search_enabled', true ) || ! $this->settings->is_tool_enabled( 'search_products' ) ) {
					return new \WP_Error(
						'woassistcart_ai_search_disabled',
						__( 'Product search is turned off.', 'woassistcart-ai' ),
						array( 'status' => 403 )
					);
				}

				$actor  = $this->permissions->actors()->from_request( $request );
				$result = $this->search->search( (string) $request->get_param( 'q' ), $actor );
				$cards  = $this->ui->cards_from_products( $result['products'] );

				if ( ! $this->settings->get_bool( 'nl_search_explain', true ) ) {
					foreach ( $cards as $index => $card ) {
						if ( is_array( $card ) ) {
							unset( $card['reason'] );
							$cards[ $index ] = $card;
						}
					}
				}

				$response = $this->no_cache(
					$this->respond(
						array(
							'query'       => (string) $result['query'],
							'products'    => $cards,
							'similar'     => ! empty( $result['similar'] ),
							'suggestions' => array_values( array_map( 'strval', $result['suggestions'] ) ),
							'filters'     => $this->ui->search_filters( isset( $result['filters'] ) && is_array( $result['filters'] ) ? $result['filters'] : array() ),
						)
					)
				);

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'catalog_search' );
			}
		);
	}
}
