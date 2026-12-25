<?php
/**
 * Live in-stock alternatives when a requested product or option is out of stock.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Stock;

use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Plugin;
use WoassistcartAi\Search\Intent_Extractor;

defined( 'ABSPATH' ) || exit;

/**
 * Reads WooCommerce stock and prices. Never invents a size, color, or product.
 *
 * @since 1.0.46
 */
final class Stock_Alternatives {

	/**
	 * Nearby same-category cards.
	 *
	 * @since 1.0.46
	 * @var int
	 */
	private const NEARBY_LIMIT = 4;

	/**
	 * Product reads.
	 *
	 * @since 1.0.46
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Parser.
	 *
	 * @since 1.0.46
	 * @var Intent_Extractor
	 */
	private Intent_Extractor $extractor;

	/**
	 * Constructor.
	 *
	 * @since 1.0.46
	 *
	 * @param Product_Service_Interface|null $products  Product reads.
	 * @param Intent_Extractor|null          $extractor Parser.
	 */
	public function __construct( ?Product_Service_Interface $products = null, ?Intent_Extractor $extractor = null ) {
		$this->products  = $products ?? Plugin::instance()->container()->get( 'wc.products' );
		$this->extractor = $extractor ?? new Intent_Extractor();
	}

	/**
	 * Alternatives for a catalog search, or null when the request is in stock.
	 *
	 * @since 1.0.46
	 *
	 * @param string                         $message  Shopper message.
	 * @param array<string,mixed>            $criteria Used search criteria.
	 * @param array<int,array<string,mixed>> $results  Current search cards.
	 * @param string                         $language Language code.
	 * @return array{text:string,products:array<int,array<string,mixed>>,refs:string[]}|null
	 */
	public function from_search( string $message, array $criteria, array $results, string $language ): ?array {
		$product = $this->named_product( $message, $criteria, $results );

		if ( ! $product instanceof Product_DTO ) {
			return null;
		}

		return $this->for_product( $product, $message, $criteria, $language );
	}

	/**
	 * Alternatives for one known product, or null when nothing is missing.
	 *
	 * @since 1.0.46
	 *
	 * @param Product_DTO         $product  Catalog product.
	 * @param string              $message  Shopper message.
	 * @param array<string,mixed> $criteria Parsed criteria.
	 * @param string              $language Language code.
	 * @return array{text:string,products:array<int,array<string,mixed>>,refs:string[]}|null
	 */
	public function for_product( Product_DTO $product, string $message, array $criteria, string $language ): ?array {
		$live = wc_get_product( $product->id );

		if ( ! $live instanceof \WC_Product ) {
			return null;
		}

		if ( array() === $criteria ) {
			$criteria = $this->extractor->extract( $message )->to_array();
		}

		$wanted   = $this->wanted_options( $criteria );
		$option   = $this->option_state( $live, $wanted );
		$whole    = $this->is_unavailable( $live );
		$missing  = $whole || ! empty( $option['missing'] );

		if ( ! $missing ) {
			return null;
		}

		$others  = $option['available'];
		$nearby  = $this->nearby_cards( $live );
		$cards   = array();
		$refs    = array();
		$seen    = array();

		$seed = $this->products->get_product( $product->id );

		if ( $seed instanceof Product_DTO ) {
			$cards[]           = $seed->to_card();
			$refs[]            = $seed->ref;
			$seen[ $seed->id ] = true;
		}

		if ( ! $whole && array() !== $others ) {
			// Parent still has other live options; keep the same product card.
		}

		foreach ( $nearby as $card ) {
			$id = isset( $card['id'] ) ? (int) $card['id'] : 0;

			if ( $id < 1 || isset( $seen[ $id ] ) ) {
				continue;
			}

			$cards[]     = $card;
			$refs[]      = isset( $card['ref'] ) ? (string) $card['ref'] : '';
			$seen[ $id ] = true;
		}

		if ( 1 === count( $cards ) && array() === $others ) {
			return array(
				'text'     => Shopper_Copy::get( $language, 'out_of_stock', $product->name ),
				'products' => $cards,
				'refs'     => $refs,
			);
		}

		$label = $this->option_label( $wanted );

		if ( ! $whole && '' !== $label && array() !== $others ) {
			$text = Shopper_Copy::get( $language, 'oos_option', $product->name, $label, implode( ', ', $others ) );
		} elseif ( ! $whole && '' !== $label ) {
			$text = Shopper_Copy::get( $language, 'oos_option_nearby', $product->name, $label );
		} elseif ( array() !== $others ) {
			$text = Shopper_Copy::get( $language, 'oos_others', $product->name, implode( ', ', $others ) );
		} else {
			$text = Shopper_Copy::get( $language, 'oos_alternatives', $product->name );
		}

		return array(
			'text'     => $text,
			'products' => $cards,
			'refs'     => array_values( array_filter( $refs ) ),
		);
	}

	/**
	 * Finds the catalog product the shopper named.
	 *
	 * @since 1.0.46
	 *
	 * @param string                         $message  Shopper message.
	 * @param array<string,mixed>            $criteria Criteria.
	 * @param array<int,array<string,mixed>> $results  Search cards.
	 * @return Product_DTO|null
	 */
	private function named_product( string $message, array $criteria, array $results ): ?Product_DTO {
		$query = isset( $criteria['query'] ) ? trim( (string) $criteria['query'] ) : '';

		if ( '' === $query ) {
			$query = $this->lookup_query( $message );
		}

		$candidates = array();

		foreach ( $results as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) ) {
				$candidates[] = (int) $row['id'];
			}
		}

		if ( '' !== $query && function_exists( 'wc_get_products' ) ) {
			$found = wc_get_products(
				array(
					'status' => 'publish',
					'limit'  => 12,
					's'      => $query,
					'return' => 'ids',
				)
			);

			if ( is_array( $found ) ) {
				$candidates = array_merge( $candidates, array_map( 'absint', $found ) );
			}

			$sku_id = wc_get_product_id_by_sku( $query );

			if ( $sku_id > 0 ) {
				$candidates[] = $sku_id;
			}
		}

		$candidates = array_values( array_unique( array_filter( $candidates ) ) );
		$best       = null;
		$best_len   = 0;
		$haystack   = mb_strtolower( $message . ' ' . $query );

		foreach ( $candidates as $id ) {
			$dto = $this->products->get_product( $id );

			if ( ! $dto instanceof Product_DTO ) {
				continue;
			}

			$name = mb_strtolower( $dto->name );
			$sku  = mb_strtolower( $dto->sku );

			if ( '' !== $query && ( 0 === strcasecmp( $dto->name, $query ) || ( '' !== $sku && 0 === strcasecmp( $dto->sku, $query ) ) ) ) {
				return $dto;
			}

			if ( '' !== $name && str_contains( $haystack, $name ) && mb_strlen( $name ) > $best_len ) {
				$best     = $dto;
				$best_len = mb_strlen( $name );
			}
		}

		return $best;
	}

	/**
	 * Requested size or color from parsed criteria.
	 *
	 * @since 1.0.46
	 *
	 * @param array<string,mixed> $criteria Criteria.
	 * @return array<string,string>
	 */
	private function wanted_options( array $criteria ): array {
		$attributes = isset( $criteria['attributes'] ) && is_array( $criteria['attributes'] ) ? $criteria['attributes'] : array();
		$wanted     = array();

		foreach ( array( 'pa_size', 'pa_color', 'size', 'color' ) as $key ) {
			if ( empty( $attributes[ $key ] ) ) {
				continue;
			}

			$slug           = str_starts_with( $key, 'pa_' ) ? $key : 'pa_' . $key;
			$wanted[ $slug ] = sanitize_title( (string) $attributes[ $key ] );
		}

		if ( ! empty( $criteria['size'] ) && empty( $wanted['pa_size'] ) ) {
			$wanted['pa_size'] = sanitize_title( (string) $criteria['size'] );
		}

		if ( ! empty( $criteria['color'] ) && empty( $wanted['pa_color'] ) ) {
			$wanted['pa_color'] = sanitize_title( (string) $criteria['color'] );
		}

		return $wanted;
	}

	/**
	 * Whether the requested variation is missing, plus other live option labels.
	 *
	 * @since 1.0.46
	 *
	 * @param \WC_Product           $product Product.
	 * @param array<string,string>  $wanted  Wanted attributes.
	 * @return array{missing:bool,available:string[]}
	 */
	private function option_state( \WC_Product $product, array $wanted ): array {
		$empty = array(
			'missing'   => false,
			'available' => array(),
		);

		if ( ! $product->is_type( 'variable' ) || array() === $wanted ) {
			return $empty;
		}

		$matched_in_stock = false;
		$matched_any      = false;
		$available        = array();

		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( (int) $variation_id );

			if ( ! $variation instanceof \WC_Product_Variation ) {
				continue;
			}

			$attrs     = $variation->get_attributes();
			$is_match  = $this->variation_matches( $attrs, $wanted );
			$in_stock  = $variation->is_purchasable() && $variation->is_in_stock();
			$labels    = $this->variation_labels( $variation, $wanted );

			if ( $is_match ) {
				$matched_any = true;

				if ( $in_stock ) {
					$matched_in_stock = true;
				}
			}

			if ( $in_stock && ! $is_match ) {
				foreach ( $labels as $label ) {
					if ( '' !== $label ) {
						$available[ $label ] = $label;
					}
				}
			}
		}

		return array(
			'missing'   => $matched_any && ! $matched_in_stock,
			'available' => array_values( $available ),
		);
	}

	/**
	 * Whether a variation satisfies the requested attributes.
	 *
	 * @since 1.0.46
	 *
	 * @param array<string,string> $attrs  Variation attributes.
	 * @param array<string,string> $wanted Wanted attributes.
	 * @return bool
	 */
	private function variation_matches( array $attrs, array $wanted ): bool {
		foreach ( $wanted as $key => $value ) {
			$current = '';

			if ( isset( $attrs[ $key ] ) ) {
				$current = sanitize_title( (string) $attrs[ $key ] );
			} elseif ( isset( $attrs[ str_replace( 'pa_', '', $key ) ] ) ) {
				$current = sanitize_title( (string) $attrs[ str_replace( 'pa_', '', $key ) ] );
			}

			if ( '' !== $current && $current !== $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Shopper-facing labels for the attributes that differ from the request.
	 *
	 * @since 1.0.46
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param array<string,string>  $wanted    Wanted attributes.
	 * @return string[]
	 */
	private function variation_labels( \WC_Product_Variation $variation, array $wanted ): array {
		$labels = array();
		$attrs  = $variation->get_attributes();

		foreach ( $wanted as $key => $value ) {
			unset( $value );
			$raw = '';

			if ( isset( $attrs[ $key ] ) ) {
				$raw = (string) $attrs[ $key ];
			} elseif ( isset( $attrs[ str_replace( 'pa_', '', $key ) ] ) ) {
				$raw = (string) $attrs[ str_replace( 'pa_', '', $key ) ];
			}

			if ( '' === $raw ) {
				continue;
			}

			$term = taxonomy_exists( $key ) ? get_term_by( 'slug', $raw, $key ) : false;
			$labels[] = $term instanceof \WP_Term ? $term->name : $raw;
		}

		return $labels;
	}

	/**
	 * Nearby in-stock products from the same category, closest price first.
	 *
	 * @since 1.0.46
	 *
	 * @param \WC_Product $product Seed product.
	 * @return array<int,array<string,mixed>>
	 */
	private function nearby_cards( \WC_Product $product ): array {
		$slugs = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'slugs' ) );

		if ( ! is_array( $slugs ) || array() === $slugs || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$found = wc_get_products(
			array(
				'status'       => 'publish',
				'limit'        => 16,
				'stock_status' => 'instock',
				'category'     => $slugs,
				'exclude'      => array( $product->get_id() ),
				'return'       => 'objects',
			)
		);

		if ( ! is_array( $found ) ) {
			return array();
		}

		$seed  = (float) $product->get_price();
		$ranked = array();

		foreach ( $found as $candidate ) {
			if ( ! $candidate instanceof \WC_Product || ! $candidate->is_in_stock() ) {
				continue;
			}

			$dto = $this->products->get_product( $candidate->get_id() );

			if ( ! $dto instanceof Product_DTO ) {
				continue;
			}

			$price    = (float) $candidate->get_price();
			$ranked[] = array(
				'distance' => abs( $price - $seed ),
				'card'     => $dto->to_card(),
			);
		}

		usort(
			$ranked,
			static function ( array $left, array $right ): int {
				return $left['distance'] <=> $right['distance'];
			}
		);

		$cards = array();

		foreach ( array_slice( $ranked, 0, self::NEARBY_LIMIT ) as $row ) {
			$cards[] = $row['card'];
		}

		return $cards;
	}

	/**
	 * Whole product cannot be bought from live stock.
	 *
	 * @since 1.0.46
	 *
	 * @param \WC_Product $product Product.
	 * @return bool
	 */
	private function is_unavailable( \WC_Product $product ): bool {
		if ( $product->is_in_stock() ) {
			return false;
		}

		return 'onbackorder' !== $product->get_stock_status();
	}

	/**
	 * Human label for the requested option.
	 *
	 * @since 1.0.46
	 *
	 * @param array<string,string> $wanted Wanted attributes.
	 * @return string
	 */
	private function option_label( array $wanted ): string {
		$parts = array();

		foreach ( $wanted as $taxonomy => $slug ) {
			$term = taxonomy_exists( $taxonomy ) ? get_term_by( 'slug', $slug, $taxonomy ) : false;
			$parts[] = $term instanceof \WP_Term ? $term->name : strtoupper( $slug );
		}

		return implode( ' ', $parts );
	}

	/**
	 * Strips stock-question filler so a named product can still be found.
	 *
	 * @since 1.0.46
	 *
	 * @param string $message Shopper message.
	 * @return string
	 */
	private function lookup_query( string $message ): string {
		$text = mb_strtolower( trim( wp_strip_all_tags( $message ) ) );
		$text = preg_replace( '/\b(?:is|are|the|this|that|in|stock|available|currently|do|you|have|please|of|for)\b/u', ' ', $text ) ?? $text;
		$text = preg_replace( '/(?:স্টক|আছে|কি|এখন)/u', ' ', $text ) ?? $text;
		$text = preg_replace( '/\s+/u', ' ', $text ) ?? $text;
		$text = preg_replace( '/^[?؟.\s]+|[?؟.\s]+$/u', '', $text ) ?? $text;

		return trim( $text );
	}
}
