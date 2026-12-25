<?php
/**
 * Maps WooCommerce products onto DTOs.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\DTO\Availability_DTO;
use WoassistcartAi\DTO\Money;
use WoassistcartAi\DTO\Product_Content_DTO;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\DTO\Variation_DTO;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * The only place WC_Product fields are copied into model-facing arrays.
 *
 * @since 0.3.0
 */
final class Product_Projector {

	/**
	 * Text sanitizer.
	 *
	 * @since 0.3.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Content_Sanitizer $sanitizer ) {
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Whether a product may be shown to the assistant.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product|null $product Product.
	 * @return bool
	 */
	public function is_catalog_visible( ?\WC_Product $product ): bool {
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}

		if ( 'publish' !== $product->get_status() ) {
			return false;
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );

			return $this->is_catalog_visible( $parent instanceof \WC_Product ? $parent : null );
		}

		$visibility = $product->get_catalog_visibility();

		if ( 'hidden' === $visibility ) {
			return false;
		}

		$password = get_post_field( 'post_password', $product->get_id() );

		return '' === $password;
	}

	/**
	 * Projects a product.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product $product Product.
	 * @return Product_DTO|null
	 */
	public function to_product_dto( \WC_Product $product ): ?Product_DTO {
		if ( ! $this->is_catalog_visible( $product ) ) {
			return null;
		}

		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		$id       = $product->get_id();

		return new Product_DTO(
			$id,
			'P:' . $id,
			$this->sanitizer->sanitize( $product->get_name(), 180 ),
			$product->get_type(),
			(string) $product->get_permalink(),
			$this->sanitizer->sanitize( $product->get_short_description(), 280 ),
			Money::from_decimal( (string) $product->get_price(), $currency ),
			Money::from_decimal( (string) $product->get_regular_price(), $currency ),
			$product->is_on_sale() ? Money::from_decimal( (string) $product->get_sale_price(), $currency ) : null,
			(string) $product->get_stock_status(),
			$product->managing_stock() ? $product->get_stock_quantity() : null,
			$this->categories( $product ),
			$this->attributes( $product ),
			(float) $product->get_average_rating() ?: null,
			(int) $product->get_review_count(),
			$this->image_url( $product ),
			(string) $product->get_sku(),
			$product->is_on_sale(),
			$product->is_purchasable(),
			$product->is_featured()
		);
	}

	/**
	 * Projects a variation. Parent must already have been visibility-checked.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param \WC_Product            $parent    Parent.
	 * @return Variation_DTO|null
	 */
	public function to_variation_dto( \WC_Product_Variation $variation, \WC_Product $parent ): ?Variation_DTO {
		if ( 'publish' !== $variation->get_status() ) {
			return null;
		}

		if ( (int) $variation->get_parent_id() !== (int) $parent->get_id() ) {
			return null;
		}

		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		$id       = $variation->get_id();

		$attributes = array();

		foreach ( $variation->get_attributes() as $key => $value ) {
			$slug = sanitize_title( (string) $key );
			$term = is_string( $value ) ? $this->sanitizer->sanitize( $value, 80 ) : '';

			if ( '' !== $slug && '' !== $term ) {
				$attributes[ $slug ] = $term;
			}
		}

		return new Variation_DTO(
			$id,
			(int) $parent->get_id(),
			'V:' . $id,
			(string) $variation->get_sku(),
			Money::from_decimal( (string) $variation->get_price(), $currency ),
			(string) $variation->get_stock_status(),
			$variation->managing_stock() ? $variation->get_stock_quantity() : null,
			$attributes,
			$variation->is_purchasable(),
			$variation->is_in_stock()
		);
	}

	/**
	 * Live availability.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return Availability_DTO
	 */
	public function to_availability( \WC_Product $product ): Availability_DTO {
		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		$prefix   = $product->is_type( 'variation' ) ? 'V:' : 'P:';

		return new Availability_DTO(
			$product->get_id(),
			$prefix . $product->get_id(),
			Money::from_decimal( (string) $product->get_price(), $currency ),
			(string) $product->get_stock_status(),
			$product->managing_stock() ? $product->get_stock_quantity() : null,
			$product->is_in_stock(),
			$product->is_on_backorder(),
			$product->is_purchasable()
		);
	}

	/**
	 * Q&A content projection.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product $product Product.
	 * @return Product_Content_DTO
	 */
	public function to_content( \WC_Product $product ): Product_Content_DTO {
		$description = $this->sanitizer->sanitize( $product->get_description(), 600 );
		$short      = $this->sanitizer->sanitize( $product->get_short_description(), 280 );
		$sku        = (string) $product->get_sku();
		$weight     = $this->weight( $product );
		$dimensions = $this->dimensions( $product );
		$attributes = $this->attributes( $product );
		$categories = array_column( $this->categories( $product ), 'name' );

		$unavailable = array();

		if ( '' === $description ) {
			$unavailable[] = 'description';
		}

		if ( '' === $short ) {
			$unavailable[] = 'short_description';
		}

		if ( '' === $sku ) {
			$unavailable[] = 'sku';
		}

		if ( '' === $weight ) {
			$unavailable[] = 'weight';
		}

		if ( '' === $dimensions ) {
			$unavailable[] = 'dimensions';
		}

		if ( array() === $attributes ) {
			$unavailable[] = 'attributes';
		}

		return new Product_Content_DTO(
			$product->get_id(),
			'P:' . $product->get_id(),
			$this->sanitizer->sanitize( $product->get_name(), 180 ),
			$description,
			$short,
			$sku,
			$weight,
			$dimensions,
			$attributes,
			$categories,
			$unavailable
		);
	}

	/**
	 * Category projection.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product $product Product.
	 * @return array<int,array<string,mixed>>
	 */
	private function categories( \WC_Product $product ): array {
		$out = array();

		foreach ( $product->get_category_ids() as $term_id ) {
			$term = get_term( (int) $term_id, 'product_cat' );

			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			$out[] = array(
				'id'   => (int) $term->term_id,
				'name' => $this->sanitizer->sanitize( $term->name, 80 ),
				'slug' => (string) $term->slug,
			);
		}

		return $out;
	}

	/**
	 * Attribute projection.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product $product Product.
	 * @return array<int,array<string,mixed>>
	 */
	private function attributes( \WC_Product $product ): array {
		$out = array();

		foreach ( $product->get_attributes() as $attribute ) {
			if ( ! $attribute instanceof \WC_Product_Attribute ) {
				continue;
			}

			$options = array();

			if ( $attribute->is_taxonomy() ) {
				$terms = wc_get_product_terms( $product->get_id(), $attribute->get_name(), array( 'fields' => 'names' ) );

				if ( is_array( $terms ) ) {
					foreach ( $terms as $name ) {
						$options[] = $this->sanitizer->sanitize( (string) $name, 80 );
					}
				}
			} else {
				foreach ( $attribute->get_options() as $option ) {
					$options[] = $this->sanitizer->sanitize( (string) $option, 80 );
				}
			}

			$out[] = array(
				'name'    => $this->sanitizer->sanitize( wc_attribute_label( $attribute->get_name() ), 80 ),
				'slug'    => sanitize_title( $attribute->get_name() ),
				'options' => $options,
			);
		}

		return $out;
	}

	/**
	 * Primary image URL.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function image_url( \WC_Product $product ): string {
		$id = $product->get_image_id();

		if ( ! $id ) {
			return '';
		}

		$url = wp_get_attachment_image_url( (int) $id, 'woocommerce_thumbnail' );

		return is_string( $url ) ? esc_url_raw( $url ) : '';
	}

	/**
	 * Formatted weight.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function weight( \WC_Product $product ): string {
		$weight = $product->get_weight();

		if ( '' === $weight || null === $weight ) {
			return '';
		}

		$unit = function_exists( 'get_option' ) ? (string) get_option( 'woocommerce_weight_unit', '' ) : '';

		return $this->sanitizer->sanitize( trim( $weight . ' ' . $unit ), 40 );
	}

	/**
	 * Formatted dimensions.
	 *
	 * @since 0.3.0
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function dimensions( \WC_Product $product ): string {
		$l = $product->get_length();
		$w = $product->get_width();
		$h = $product->get_height();

		if ( '' === $l && '' === $w && '' === $h ) {
			return '';
		}

		$unit = function_exists( 'get_option' ) ? (string) get_option( 'woocommerce_dimension_unit', '' ) : '';

		return $this->sanitizer->sanitize( trim( implode( ' × ', array_filter( array( $l, $w, $h ) ) ) . ' ' . $unit ), 60 );
	}
}
