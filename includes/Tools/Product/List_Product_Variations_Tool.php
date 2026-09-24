<?php
/**
 * Variation retrieval tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Product;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Variation_Service_Interface;
use WoassistcartAi\DTO\Variation_DTO;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Lists or resolves variations. Mismatched variation IDs are not found.
 *
 * @since 0.3.0
 */
final class List_Product_Variations_Tool extends Abstract_Tool {

	/**
	 * Variation service.
	 *
	 * @since 0.3.0
	 * @var Variation_Service_Interface
	 */
	private Variation_Service_Interface $variations;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Variation_Service_Interface $variations Variation service.
	 */
	public function __construct( Variation_Service_Interface $variations ) {
		$this->variations = $variations;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'list_product_variations';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'List WooCommerce variations for a variable product, or resolve one variation by ID or selected attributes. The variation must belong to the given parent. Never invent sizes, colours or prices.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'product_id' ),
			'properties'         => array(
				'product_id'    => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 2147483647,
				),
				'variation_id'  => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 2147483647,
				),
				'attributes'    => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'      => 'string',
						'maxLength' => 80,
					),
				),
				'limit'          => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 30,
					'default' => 20,
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		unset( $context );

		$parent_id    = $this->absint_arg( $args, 'product_id' );
		$variation_id = $this->absint_arg( $args, 'variation_id' );

		if ( 0 < $variation_id ) {
			$dto = $this->variations->get_variation( $parent_id, $variation_id );

			if ( ! $dto ) {
				return Tool_Result::not_found( 'That variation is not available for this product.' );
			}

			return Tool_Result::ok(
				array( 'variation' => $dto->to_array() ),
				array( $dto->ref )
			);
		}

		if ( isset( $args['attributes'] ) && is_array( $args['attributes'] ) && array() !== $args['attributes'] ) {
			$attributes = array();

			foreach ( $args['attributes'] as $key => $value ) {
				$attributes[ sanitize_key( (string) $key ) ] = sanitize_text_field( (string) $value );
			}

			$dto = $this->variations->resolve( $parent_id, $attributes );

			if ( ! $dto ) {
				return Tool_Result::not_found( 'No variation matches those attributes. Ask the shopper to pick from the listed options.' );
			}

			return Tool_Result::ok(
				array( 'variation' => $dto->to_array() ),
				array( $dto->ref )
			);
		}

		$listed = $this->variations->list_for_product(
			$parent_id,
			isset( $args['limit'] ) ? (int) $args['limit'] : 20
		);

		if ( null === $listed ) {
			return Tool_Result::not_found( 'That product is not a variable product, or it is not available.' );
		}

		if ( array() === $listed['variations'] ) {
			return Tool_Result::empty(
				array(
					'variations' => array(),
					'unresolved' => $listed['unresolved'],
				)
			);
		}

		$refs = array_map(
			static fn( Variation_DTO $variation ): string => $variation->ref,
			$listed['variations']
		);

		return Tool_Result::ok(
			array(
				'variations' => array_map(
					static fn( Variation_DTO $variation ): array => $variation->to_array(),
					$listed['variations']
				),
				'unresolved' => $listed['unresolved'],
			),
			$refs,
			array(
				'total'     => $listed['total'],
				'truncated' => $listed['truncated'],
			)
		);
	}
}
