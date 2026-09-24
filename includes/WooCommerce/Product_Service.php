<?php
/**
 * Product service.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\DTO\Availability_DTO;
use WoassistcartAi\DTO\Product_Content_DTO;
use WoassistcartAi\DTO\Product_DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Catalog product reads through WooCommerce APIs only.
 *
 * @since 0.3.0
 */
final class Product_Service implements Product_Service_Interface {

	/**
	 * Maximum IDs accepted in one batch.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const MAX_BATCH = 24;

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
	 * Returns a catalog-visible published product, or null.
	 *
	 * @since 0.3.0
	 *
	 * @param int $product_id Product ID.
	 * @return Product_DTO|null
	 */
	public function get_product( int $product_id ): ?Product_DTO {
		$product = $this->load( $product_id );

		return $product ? $this->projector->to_product_dto( $product ) : null;
	}

	/**
	 * Batch read. Missing IDs are omitted.
	 *
	 * @since 0.3.0
	 *
	 * @param int[] $ids Product IDs.
	 * @return array<int,Product_DTO>
	 */
	public function get_products( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$ids = array_slice( $ids, 0, self::MAX_BATCH );
		$out = array();

		foreach ( $ids as $id ) {
			$dto = $this->get_product( $id );

			if ( $dto ) {
				$out[ $dto->id ] = $dto;
			}
		}

		return $out;
	}

	/**
	 * Uncached live price and stock.
	 *
	 * @since 0.3.0
	 *
	 * @param int $product_id Product ID.
	 * @return Availability_DTO|null
	 */
	public function get_live_availability( int $product_id ): ?Availability_DTO {
		$product = $this->load( $product_id );

		return $product ? $this->projector->to_availability( $product ) : null;
	}

	/**
	 * Sanitized product content for Q&A.
	 *
	 * @since 0.3.0
	 *
	 * @param int $product_id Product ID.
	 * @return Product_Content_DTO|null
	 */
	public function get_content( int $product_id ): ?Product_Content_DTO {
		$product = $this->load( $product_id );

		return $product ? $this->projector->to_content( $product ) : null;
	}

	/**
	 * Loads a product that the storefront is allowed to expose.
	 *
	 * @since 0.3.0
	 *
	 * @param int $product_id Product ID.
	 * @return \WC_Product|null
	 */
	private function load( int $product_id ): ?\WC_Product {
		if ( 1 > $product_id || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof \WC_Product ) {
			return null;
		}

		if ( $product->is_type( 'variation' ) ) {
			return null;
		}

		return $this->projector->is_catalog_visible( $product ) ? $product : null;
	}
}
