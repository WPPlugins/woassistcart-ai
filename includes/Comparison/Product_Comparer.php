<?php
/**
 * Side-by-side product comparison from catalog DTOs.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Comparison;

use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Compares catalog-visible products. Missing IDs are omitted, never invented.
 *
 * @since 0.4.0
 */
final class Product_Comparer {

	public const MIN_PRODUCTS = 2;
	public const MAX_PRODUCTS = 2;

	/**
	 * Product service.
	 *
	 * @since 0.4.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Sanitizer.
	 *
	 * @since 0.4.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 *
	 * @param Product_Service_Interface $products  Products.
	 * @param Content_Sanitizer          $sanitizer Sanitizer.
	 */
	public function __construct( Product_Service_Interface $products, Content_Sanitizer $sanitizer ) {
		$this->products  = $products;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Builds a comparison table.
	 *
	 * @since 0.4.0
	 *
	 * @param int[] $ids Requested product IDs.
	 * @return array<string,mixed>
	 */
	public function compare( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$ids = array_slice( $ids, 0, self::MAX_PRODUCTS );

		$dtos     = $this->products->get_products( $ids );
		$products = array();

		foreach ( $ids as $id ) {
			if ( isset( $dtos[ $id ] ) ) {
				$products[] = $dtos[ $id ];
			}
		}

		if ( self::MIN_PRODUCTS > count( $products ) ) {
			return array(
				'products'   => array(),
				'cards'      => array(),
				'rows'       => array(),
				'unavailable' => array( 'comparison' ),
				'omitted'    => count( $ids ) - count( $products ),
			);
		}

		$rows = array(
			$this->row( 'name', 'Name', array_map( static fn( Product_DTO $p ): string => $p->name, $products ) ),
			$this->row( 'price', 'Price', array_map( static fn( Product_DTO $p ): string => $p->price ? $p->price->formatted : '', $products ) ),
			$this->row( 'stock_status', 'Stock', array_map( static fn( Product_DTO $p ): string => $p->stock_status, $products ) ),
			$this->row( 'type', 'Type', array_map( static fn( Product_DTO $p ): string => $p->type, $products ) ),
			$this->row( 'sku', 'SKU', array_map( static fn( Product_DTO $p ): string => $p->sku, $products ) ),
			$this->row(
				'categories',
				'Categories',
				array_map(
					static fn( Product_DTO $p ): string => implode( ', ', array_column( $p->categories, 'name' ) ),
					$products
				)
			),
			$this->row(
				'rating',
				'Rating',
				array_map(
					static fn( Product_DTO $p ): string => null !== $p->average_rating ? (string) $p->average_rating : '',
					$products
				)
			),
		);

		$attribute_names = array();

		foreach ( $products as $product ) {
			foreach ( $product->attributes as $attribute ) {
				if ( isset( $attribute['name'] ) && is_string( $attribute['name'] ) && '' !== $attribute['name'] ) {
					$attribute_names[ $attribute['name'] ] = true;
				}
			}
		}

		foreach ( array_keys( $attribute_names ) as $name ) {
			$values = array();

			foreach ( $products as $product ) {
				$values[] = $this->attribute_values( $product, $name );
			}

			$rows[] = $this->row( 'attr_' . sanitize_key( $name ), $name, $values );
		}

		$cards = array_map( static fn( Product_DTO $p ): array => $p->to_card(), $products );
		$refs  = array_map( static fn( Product_DTO $p ): string => $p->ref, $products );

		return array(
			'products'    => array_map( static fn( Product_DTO $p ): array => $p->to_summary(), $products ),
			'cards'       => $cards,
			'rows'        => $rows,
			'refs'        => $refs,
			'omitted'     => count( $ids ) - count( $products ),
			'unavailable' => $this->unavailable_fields( $rows ),
			'notice'      => 'Compare only these catalog fields. Empty cells mean the information is unavailable. Do not invent specifications.',
		);
	}

	/**
	 * One comparison row.
	 *
	 * @since 0.4.0
	 *
	 * @param string   $key    Key.
	 * @param string   $label  Label.
	 * @param string[] $values Per-product values.
	 * @return array<string,mixed>
	 */
	private function row( string $key, string $label, array $values ): array {
		$clean = array();

		foreach ( $values as $value ) {
			$clean[] = $this->sanitizer->sanitize( $value, 160 );
		}

		$unique = array_values( array_unique( $clean ) );

		return array(
			'key'        => $key,
			'label'      => $this->sanitizer->sanitize( $label, 80 ),
			'values'     => $clean,
			'differs'    => 1 < count( $unique ),
			'unavailable' => in_array( '', $clean, true ),
		);
	}

	/**
	 * Attribute options for a named attribute.
	 *
	 * @since 0.4.0
	 *
	 * @param Product_DTO $product Product.
	 * @param string      $name    Attribute name.
	 * @return string
	 */
	private function attribute_values( Product_DTO $product, string $name ): string {
		foreach ( $product->attributes as $attribute ) {
			if ( ! isset( $attribute['name'] ) || $attribute['name'] !== $name ) {
				continue;
			}

			$options = isset( $attribute['options'] ) && is_array( $attribute['options'] ) ? $attribute['options'] : array();

			return implode( ', ', array_map( 'strval', $options ) );
		}

		return '';
	}

	/**
	 * Row keys that have any empty cell.
	 *
	 * @since 0.4.0
	 *
	 * @param array<int,array<string,mixed>> $rows Rows.
	 * @return string[]
	 */
	private function unavailable_fields( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			if ( ! empty( $row['unavailable'] ) ) {
				$out[] = (string) $row['key'];
			}
		}

		return $out;
	}
}
