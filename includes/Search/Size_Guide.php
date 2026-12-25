<?php
/**
 * Size chart and fit notes from WooCommerce product attributes.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Agent\Agent_Context;
use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads size and fit attributes from the live catalog. Never invents a measurement.
 *
 * @since 1.0.33
 */
final class Size_Guide {

	/**
	 * Settings.
	 *
	 * @since 1.0.33
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Products.
	 *
	 * @since 1.0.33
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Constructor.
	 *
	 * @since 1.0.33
	 *
	 * @param Settings                  $settings Settings.
	 * @param Product_Service_Interface $products Products.
	 */
	public function __construct( Settings $settings, Product_Service_Interface $products ) {
		$this->settings = $settings;
		$this->products = $products;
	}

	/**
	 * Whether size guide is on.
	 *
	 * @since 1.0.33
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'size_guide_enabled', false );
	}

	/**
	 * Whether the message asks for sizes or fit.
	 *
	 * @since 1.0.33
	 *
	 * @param string $message Shopper message.
	 * @return bool
	 */
	public function looks_like_request( string $message ): bool {
		$text = mb_strtolower( trim( $message ) );

		if ( '' === $text ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(?:size guide|size chart|sizing chart|sizing guide|what sizes?|which sizes?|available sizes?|sizes available|fit guide|fit notes?|what size)\b/i',
			$text
		) || (bool) preg_match( '/(?:সাইজ গাইড|সাইজ চার্ট|কোন সাইজ|সাইজগুলো)/u', $text );
	}

	/**
	 * Size or fit answer for the resolved product.
	 *
	 * @since 1.0.33
	 *
	 * @param Agent_Context $context  Context.
	 * @param string        $message  Shopper message.
	 * @param string        $language Language code.
	 * @return array{text:string,product:?Product_DTO,found:bool}
	 */
	public function answer( Agent_Context $context, string $message, string $language ): array {
		if ( ! $this->is_enabled() ) {
			return array(
				'text'    => Shopper_Copy::get( $language, 'size_guide_off' ),
				'product' => null,
				'found'   => false,
			);
		}

		$product = $this->resolve_product( $context, $message );

		if ( ! $product instanceof Product_DTO ) {
			return array(
				'text'    => Shopper_Copy::get( $language, 'size_guide_need_product' ),
				'product' => null,
				'found'   => false,
			);
		}

		$lines = $this->attribute_lines( $product );

		if ( array() === $lines ) {
			return array(
				'text'    => Shopper_Copy::get( $language, 'size_guide_none', $product->name ),
				'product' => $product,
				'found'   => false,
			);
		}

		return array(
			'text'    => Shopper_Copy::get( $language, 'size_guide_from', $product->name, implode( '; ', $lines ) ),
			'product' => $product,
			'found'   => true,
		);
	}

	/**
	 * Product named in the message, currently viewed, or last shown.
	 *
	 * @since 1.0.33
	 *
	 * @param Agent_Context $context Context.
	 * @param string        $message Shopper message.
	 * @return Product_DTO|null
	 */
	private function resolve_product( Agent_Context $context, string $message ): ?Product_DTO {
		$query = $this->product_query( $message );

		if ( '' !== $query ) {
			$named = $this->find_named_product( $query );

			if ( $named instanceof Product_DTO ) {
				return $named;
			}
		}

		$viewing = $context->get_viewing_product_id();

		if ( $viewing > 0 ) {
			$product = $this->products->get_product( $viewing );

			if ( $product instanceof Product_DTO ) {
				return $product;
			}
		}

		$shown = $context->get_sales_state()->get_last_shown_ids();

		if ( isset( $shown[0] ) ) {
			$product = $this->products->get_product( (int) $shown[0] );

			if ( $product instanceof Product_DTO ) {
				return $product;
			}
		}

		return null;
	}

	/**
	 * Product name left after stripping size-guide phrases.
	 *
	 * @since 1.0.33
	 *
	 * @param string $message Shopper message.
	 * @return string
	 */
	private function product_query( string $message ): string {
		$text = mb_strtolower( trim( $message ) );
		$text = preg_replace(
			'/\b(?:what|which|is|the|a|an|for|of|does|do|have|has|please|show|me|size guide|size chart|sizing chart|sizing guide|what sizes?|which sizes?|available sizes?|sizes available|fit guide|fit notes?|what size|sizes?)\b/i',
			' ',
			$text
		) ?? $text;
		$text = preg_replace( '/(?:সাইজ গাইড|সাইজ চার্ট|কোন সাইজ|সাইজগুলো|সাইজ)/u', ' ', $text ) ?? $text;
		$text = trim( preg_replace( '/[^\p{L}\p{N}\s-]+/u', ' ', $text ) ?? $text );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) ?? $text );

		return $text;
	}

	/**
	 * Finds a published product by leftover name.
	 *
	 * @since 1.0.33
	 *
	 * @param string $query Product name query.
	 * @return Product_DTO|null
	 */
	private function find_named_product( string $query ): ?Product_DTO {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return null;
		}

		$ids = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => 8,
				's'      => $query,
				'return' => 'ids',
			)
		);

		if ( ! is_array( $ids ) || array() === $ids ) {
			return null;
		}

		$needle = mb_strtolower( $query );
		$best   = null;

		foreach ( $ids as $id ) {
			$product = $this->products->get_product( (int) $id );

			if ( ! $product instanceof Product_DTO ) {
				continue;
			}

			$name = mb_strtolower( $product->name );

			if ( $name === $needle || str_contains( $name, $needle ) || str_contains( $needle, $name ) ) {
				return $product;
			}

			if ( null === $best ) {
				$best = $product;
			}
		}

		return $best;
	}

	/**
	 * Size and fit lines from product attributes.
	 *
	 * @since 1.0.33
	 *
	 * @param Product_DTO $product Product.
	 * @return string[]
	 */
	private function attribute_lines( Product_DTO $product ): array {
		$lines = array();

		foreach ( $product->attributes as $attribute ) {
			if ( ! is_array( $attribute ) ) {
				continue;
			}

			$name = isset( $attribute['name'] ) ? (string) $attribute['name'] : '';
			$slug = isset( $attribute['slug'] ) ? (string) $attribute['slug'] : '';
			$hay  = mb_strtolower( $name . ' ' . $slug );

			if ( ! preg_match( '/(?:size|fit|sizing|সাইজ)/u', $hay ) ) {
				continue;
			}

			$options = array();

			foreach ( (array) ( $attribute['options'] ?? array() ) as $option ) {
				$option = trim( (string) $option );

				if ( '' !== $option ) {
					$options[] = $option;
				}
			}

			if ( array() === $options ) {
				continue;
			}

			$label   = '' !== $name ? $name : $slug;
			$lines[] = $label . ': ' . implode( ', ', $options );
		}

		return $lines;
	}
}
