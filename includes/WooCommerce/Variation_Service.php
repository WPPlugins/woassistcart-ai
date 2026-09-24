<?php
/**
 * Variation service.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\Contracts\Variation_Service_Interface;
use WoassistcartAi\DTO\Variation_DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Variable-product reads. Invalid IDs and mismatched parents return null.
 *
 * @since 0.3.0
 */
final class Variation_Service implements Variation_Service_Interface {

	/**
	 * Hard cap on variations returned to the model.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const MAX_VARIATIONS = 30;

	/**
	 * Projector.
	 *
	 * @since 0.3.0
	 * @var Product_Projector
	 */
	private Product_Projector $projector;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Product_Projector $projector Projector.
	 */
	public function __construct( Product_Projector $projector ) {
		$this->projector = $projector;
	}

	/**
	 * Lists purchasable variations of a catalog-visible parent.
	 *
	 * @since 0.3.0
	 *
	 * @param int $parent_id Parent product ID.
	 * @param int $limit     Maximum variations.
	 * @return array{variations: Variation_DTO[], unresolved: string[], total: int, truncated: bool}|null
	 */
	public function list_for_product( int $parent_id, int $limit = 20 ): ?array {
		$parent = $this->load_parent( $parent_id );

		if ( ! $parent ) {
			return null;
		}

		$limit    = max( 1, min( self::MAX_VARIATIONS, $limit ) );
		$children = array_map( 'absint', $parent->get_children() );
		$total    = count( $children );
		$out      = array();

		foreach ( array_slice( $children, 0, $limit ) as $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if ( ! $variation instanceof \WC_Product_Variation ) {
				continue;
			}

			$dto = $this->projector->to_variation_dto( $variation, $parent );

			if ( $dto ) {
				$out[] = $dto;
			}
		}

		$unresolved = array();

		foreach ( $parent->get_variation_attributes() as $attribute_name => $options ) {
			if ( is_array( $options ) && array() !== $options ) {
				$unresolved[] = wc_attribute_label( $attribute_name );
			}
		}

		return array(
			'variations' => $out,
			'unresolved' => $unresolved,
			'total'      => $total,
			'truncated'  => $total > $limit,
		);
	}

	/**
	 * Resolves a variation by ID, only if it belongs to the given parent.
	 *
	 * @since 0.3.0
	 *
	 * @param int $parent_id    Parent product ID.
	 * @param int $variation_id Variation ID.
	 * @return Variation_DTO|null
	 */
	public function get_variation( int $parent_id, int $variation_id ): ?Variation_DTO {
		if ( 1 > $parent_id || 1 > $variation_id ) {
			return null;
		}

		$parent = $this->load_parent( $parent_id );

		if ( ! $parent ) {
			return null;
		}

		$variation = wc_get_product( $variation_id );

		if ( ! $variation instanceof \WC_Product_Variation ) {
			return null;
		}

		return $this->projector->to_variation_dto( $variation, $parent );
	}

	/**
	 * Resolves a variation from selected attributes.
	 *
	 * @since 0.3.0
	 *
	 * @param int                  $parent_id  Parent product ID.
	 * @param array<string,string> $attributes Attribute slug => option.
	 * @return Variation_DTO|null
	 */
	public function resolve( int $parent_id, array $attributes ): ?Variation_DTO {
		$parent = $this->load_parent( $parent_id );

		if ( ! $parent ) {
			return null;
		}

		$data_store = \WC_Data_Store::load( 'product' );

		if ( ! is_callable( array( $data_store, 'find_matching_product_variation' ) ) ) {
			return null;
		}

		$normalized = array();

		foreach ( $attributes as $key => $value ) {
			$attr_key = 0 === strpos( (string) $key, 'attribute_' ) ? (string) $key : 'attribute_' . sanitize_key( (string) $key );
			$normalized[ $attr_key ] = sanitize_title( (string) $value );
		}

		$variation_id = (int) $data_store->find_matching_product_variation( $parent, $normalized );

		if ( 1 > $variation_id ) {
			return null;
		}

		return $this->get_variation( $parent_id, $variation_id );
	}

	/**
	 * Loads a catalog-visible variable parent.
	 *
	 * @since 0.3.0
	 *
	 * @param int $parent_id Parent ID.
	 * @return \WC_Product_Variable|null
	 */
	private function load_parent( int $parent_id ): ?\WC_Product_Variable {
		if ( 1 > $parent_id || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product = wc_get_product( $parent_id );

		if ( ! $product instanceof \WC_Product_Variable ) {
			return null;
		}

		return $this->projector->is_catalog_visible( $product ) ? $product : null;
	}
}
