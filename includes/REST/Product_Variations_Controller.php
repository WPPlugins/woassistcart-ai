<?php
/**
 * Variation list for the widget picker.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Contracts\Variation_Service_Interface;
use WoassistcartAi\DTO\Variation_DTO;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /woassistcart-ai/v1/products/{id}/variations` — structured variation options.
 *
 * @since 0.9.0
 */
final class Product_Variations_Controller extends Abstract_Controller {

	/**
	 * Variations.
	 *
	 * @since 0.9.0
	 * @var Variation_Service_Interface
	 */
	private Variation_Service_Interface $variations;

	/**
	 * Sanitizer.
	 *
	 * @since 0.9.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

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
	 * @param Error_Mapper                $errors      Errors.
	 * @param Variation_Service_Interface $variations  Variations.
	 * @param Content_Sanitizer           $sanitizer   Sanitizer.
	 * @param Permissions                 $permissions Permissions.
	 */
	public function __construct(
		Error_Mapper $errors,
		Variation_Service_Interface $variations,
		Content_Sanitizer $sanitizer,
		Permissions $permissions
	) {
		parent::__construct( $errors );

		$this->variations   = $variations;
		$this->sanitizer    = $sanitizer;
		$this->permissions  = $permissions;
		$this->rest_base    = 'products';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/variations',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					'permission_callback' => array( $this->permissions, 'check_product_refresh' ),
					'args'                => array(
						'id'    => array(
							'description' => __( 'Parent product ID.', 'woassistcart-ai' ),
							'type'        => 'integer',
							'required'    => true,
							'minimum'     => 1,
						),
						'limit' => array(
							'description' => __( 'Maximum variations.', 'woassistcart-ai' ),
							'type'        => 'integer',
							'default'     => 20,
							'minimum'     => 1,
							'maximum'     => 30,
						),
					),
				),
			)
		);
	}

	/**
	 * Lists purchasable variations as structured data.
	 *
	 * @since 0.9.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_items( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$parent_id = absint( $request->get_param( 'id' ) );
				$limit     = (int) $request->get_param( 'limit' );
				$listed    = $this->variations->list_for_product( $parent_id, $limit );

				if ( null === $listed ) {
					$response = $this->no_cache(
						$this->respond(
							array(
								'product_id' => $parent_id,
								'variations' => array(),
								'attributes' => array(),
								'unresolved' => array(),
								'total'      => 0,
								'truncated'  => false,
							),
							404
						)
					);

					$actor = $this->permissions->actors()->from_request( $request );

					return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'refresh' );
				}

				$variations = array_map(
					function ( Variation_DTO $variation ): array {
						$row = $variation->to_array();
						$row['sku'] = $this->sanitizer->sanitize( (string) $row['sku'], 80 );

						if ( isset( $row['attributes'] ) && is_array( $row['attributes'] ) ) {
							$clean = array();

							foreach ( $row['attributes'] as $slug => $value ) {
								$clean[ sanitize_key( (string) $slug ) ] = $this->sanitizer->sanitize( (string) $value, 80 );
							}

							$row['attributes'] = $clean;
						}

						return $row;
					},
					$listed['variations']
				);

				$actor    = $this->permissions->actors()->from_request( $request );
				$response = $this->no_cache(
					$this->respond(
						array(
							'product_id' => $parent_id,
							'variations' => $variations,
							'attributes' => $this->attribute_options( $listed['variations'], $parent_id ),
							'unresolved' => array_map(
								fn( string $label ): string => $this->sanitizer->sanitize( $label, 80 ),
								$listed['unresolved']
							),
							'total'      => $listed['total'],
							'truncated'  => $listed['truncated'],
						)
					)
				);

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'refresh' );
			}
		);
	}

	/**
	 * Attribute slugs and options derived from listed variations.
	 *
	 * @since 0.9.0
	 *
	 * @param Variation_DTO[] $variations Variations.
	 * @param int             $parent_id  Parent product ID.
	 * @return array<int,array{slug:string,label:string,options:string[]}>
	 */
	private function attribute_options( array $variations, int $parent_id ): array {
		$grouped = array();

		foreach ( $variations as $variation ) {
			foreach ( $variation->attributes as $slug => $value ) {
				$slug = sanitize_key( (string) $slug );

				if ( '' === $slug ) {
					continue;
				}

				if ( ! isset( $grouped[ $slug ] ) ) {
					$grouped[ $slug ] = array();
				}

				$value = $this->sanitizer->sanitize( (string) $value, 80 );

				if ( '' !== $value && ! in_array( $value, $grouped[ $slug ], true ) ) {
					$grouped[ $slug ][] = $value;
				}
			}
		}

		$parent = function_exists( 'wc_get_product' ) ? wc_get_product( $parent_id ) : null;

		if ( $parent instanceof \WC_Product_Variable ) {
			foreach ( $parent->get_variation_attributes() as $attribute_name => $options ) {
				$slug = sanitize_key( (string) $attribute_name );

				if ( '' === $slug || ! is_array( $options ) ) {
					continue;
				}

				if ( ! isset( $grouped[ $slug ] ) ) {
					$grouped[ $slug ] = array();
				}

				if ( array() !== $grouped[ $slug ] ) {
					continue;
				}

				foreach ( $options as $option ) {
					$option = $this->sanitizer->sanitize( (string) $option, 80 );

					if ( '' !== $option && ! in_array( $option, $grouped[ $slug ], true ) ) {
						$grouped[ $slug ][] = $option;
					}
				}
			}
		}

		$out = array();

		foreach ( $grouped as $slug => $options ) {
			$out[] = array(
				'slug'    => $slug,
				'label'   => $this->sanitizer->sanitize( $this->label_from_slug( $slug ), 80 ),
				'options' => $options,
			);
		}

		return $out;
	}

	/**
	 * Human label from an attribute slug.
	 *
	 * @since 0.9.0
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	private function label_from_slug( string $slug ): string {
		$slug = preg_replace( '/^pa_/', '', $slug ) ?? $slug;
		$slug = str_replace( array( '-', '_' ), ' ', $slug );

		return ucwords( $slug );
	}
}
