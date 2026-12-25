<?php
/**
 * Lazy recommendation blocks for the widget.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Frontend\Ui_Payload;
use WoassistcartAi\Language\Language_Resolver;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Recommendation\Recommendation_Config;
use WoassistcartAi\Recommendation\Recommendation_Context_Builder;
use WoassistcartAi\Recommendation\Recommendation_Service;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /woassistcart-ai/v1/recommendations` — product-page and cart suggestions.
 *
 * Fetched when the widget opens, never on raw page load.
 *
 * @since 0.14.0
 */
final class Recommendations_Controller extends Abstract_Controller {

	/**
	 * Service.
	 *
	 * @since 0.14.0
	 * @var Recommendation_Service
	 */
	private Recommendation_Service $recommendations;

	/**
	 * Context builder.
	 *
	 * @since 0.14.0
	 * @var Recommendation_Context_Builder
	 */
	private Recommendation_Context_Builder $builder;

	/**
	 * Config.
	 *
	 * @since 0.14.0
	 * @var Recommendation_Config
	 */
	private Recommendation_Config $config;

	/**
	 * UI payload.
	 *
	 * @since 0.14.0
	 * @var Ui_Payload
	 */
	private Ui_Payload $ui;

	/**
	 * Permissions.
	 *
	 * @since 0.14.0
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Constructor.
	 *
	 * @since 0.14.0
	 *
	 * @param Error_Mapper                     $errors          Errors.
	 * @param Recommendation_Service           $recommendations Service.
	 * @param Recommendation_Context_Builder   $builder         Builder.
	 * @param Recommendation_Config            $config          Config.
	 * @param Ui_Payload                       $ui              UI payload.
	 * @param Permissions                      $permissions     Permissions.
	 */
	public function __construct(
		Error_Mapper $errors,
		Recommendation_Service $recommendations,
		Recommendation_Context_Builder $builder,
		Recommendation_Config $config,
		Ui_Payload $ui,
		Permissions $permissions
	) {
		parent::__construct( $errors );

		$this->recommendations = $recommendations;
		$this->builder         = $builder;
		$this->config          = $config;
		$this->ui              = $ui;
		$this->permissions     = $permissions;
		$this->rest_base       = 'recommendations';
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
					'permission_callback' => array( $this->permissions, 'check_recommendations' ),
					'args'                => array(
						'context'    => array(
							'description'       => __( 'product or cart.', 'woassistcart-ai' ),
							'type'              => 'string',
							'enum'              => array( 'product', 'cart' ),
							'default'           => 'product',
							'sanitize_callback' => 'sanitize_key',
						),
						'product_id' => array(
							'description'       => __( 'Current product ID.', 'woassistcart-ai' ),
							'type'              => 'integer',
							'minimum'           => 0,
							'default'           => 0,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);
	}

	/**
	 * Returns recommendation blocks of live catalog cards.
	 *
	 * @since 0.14.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_items( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$source = sanitize_key( (string) $request->get_param( 'context' ) );
				$source = in_array( $source, array( 'product', 'cart' ), true ) ? $source : 'product';

				if ( 'cart' === $source ) {
					$payload = $this->recommendations->recommend( $this->builder->for_cart() );
				} else {
					$payload = $this->recommendations->recommend(
						$this->builder->for_product( (int) $request->get_param( 'product_id' ) )
					);
				}

				$blocks = array();
				$locale = function_exists( 'determine_locale' ) ? determine_locale() : '';
				$lang   = ( new Language_Resolver( new Settings() ) )->resolve( '', '', false, is_string( $locale ) ? $locale : '' );

				foreach ( $payload['blocks'] as $block ) {
					if ( ! is_array( $block ) ) {
						continue;
					}

					$cards = $this->ui->cards_from_products( $block['products'] ?? array() );

					if ( array() === $cards ) {
						continue;
					}

					$kind = sanitize_key( (string) ( $block['kind'] ?? 'smart' ) );

					$blocks[] = array(
						'kind'     => $kind,
						'headline' => Shopper_Copy::headline( $lang->code, $kind, $source ),
						'products' => $cards,
					);
				}

				$actor    = $this->permissions->actors()->from_request( $request );
				$response = $this->no_cache(
					$this->respond(
						array(
							'blocks'   => $blocks,
							'fallback' => ! empty( $payload['fallback'] ),
						)
					)
				);

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'recommend' );
			}
		);
	}
}
