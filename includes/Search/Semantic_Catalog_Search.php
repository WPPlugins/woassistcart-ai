<?php
/**
 * Catalog meaning search grounded in live WooCommerce products.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Contracts\Cache_Interface;
use WoassistcartAi\DTO\Search_Criteria;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Matches need and use-case phrases to products that already exist in this store.
 *
 * Expansions are used only when the mapped word is present on a published
 * product, category, tag, or attribute. Prices and stock still come from WooCommerce.
 *
 * @since 1.0.10
 */
final class Semantic_Catalog_Search {

	/**
	 * Cache group.
	 *
	 * @since 1.0.10
	 * @var string
	 */
	private const CACHE_GROUP = 'catalog';

	/**
	 * Catalog snapshot TTL in seconds.
	 *
	 * @since 1.0.10
	 * @var int
	 */
	private const CACHE_TTL = 300;

	/**
	 * Shopper need words mapped to catalog vocabulary.
	 *
	 * @since 1.0.10
	 * @var array<string,string[]>
	 */
	private const CONCEPTS = array(
		'wear'        => array( 'clothing', 'clothes', 'tshirts', 'tshirt', 't-shirt', 'hoodie', 'hoodies', 'polo', 'shirt', 'beanie', 'cap', 'accessories' ),
		'clothing'    => array( 'clothing', 'clothes', 'tshirts', 'hoodie', 'hoodies', 'polo', 'shirt', 'beanie', 'cap' ),
		'clothes'     => array( 'clothing', 'clothes', 'tshirts', 'hoodie', 'hoodies', 'polo', 'shirt' ),
		'outfit'      => array( 'clothing', 'tshirts', 'hoodie', 'polo', 'shirt' ),
		'apparel'     => array( 'clothing', 'tshirts', 'hoodie', 'polo', 'shirt' ),
		'snack'       => array( 'snacks', 'snack', 'cake', 'candy', 'food', 'cookies' ),
		'snacks'      => array( 'snacks', 'snack', 'cake', 'candy', 'food', 'cookies' ),
		'eat'         => array( 'snacks', 'veggies', 'food', 'fruit', 'cake', 'vegetable' ),
		'food'        => array( 'snacks', 'veggies', 'staples', 'food', 'fruit', 'vegetable' ),
		'hungry'      => array( 'snacks', 'food', 'fruit', 'cake' ),
		'dessert'     => array( 'cake', 'candy', 'cookies', 'snacks', 'sweet' ),
		'fruit'       => array( 'fruit', 'veggies', 'apple', 'cherry', 'lychee' ),
		'drink'       => array( 'drinks', 'drink', 'soft drinks' ),
		'drinks'      => array( 'drinks', 'drink', 'soft drinks' ),
		'thirsty'     => array( 'drinks', 'drink' ),
		'music'       => array( 'music', 'album', 'single' ),
		'listen'      => array( 'music', 'album', 'single' ),
		'clean'       => array( 'cleaning', 'detergent', 'detergents', 'washing' ),
		'cleaning'    => array( 'cleaning', 'detergent', 'detergents', 'washing' ),
		'laundry'     => array( 'cleaning', 'washing', 'detergent' ),
	);

	/**
	 * Weak query words that should not match products by themselves.
	 *
	 * @since 1.0.10
	 * @var string[]
	 */
	private const WEAK = array(
		'something',
		'anything',
		'item',
		'items',
		'product',
		'products',
		'please',
		'need',
		'want',
		'looking',
		'gift',
		'present',
		'comfortable',
		'nice',
		'good',
	);

	/**
	 * Settings.
	 *
	 * @since 1.0.10
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Cache.
	 *
	 * @since 1.0.10
	 * @var Cache_Interface
	 */
	private Cache_Interface $cache;

	/**
	 * Constructor.
	 *
	 * @since 1.0.10
	 *
	 * @param Settings        $settings Settings.
	 * @param Cache_Interface $cache    Cache.
	 */
	public function __construct( Settings $settings, Cache_Interface $cache ) {
		$this->settings = $settings;
		$this->cache    = $cache;
	}

	/**
	 * Whether meaning search is switched on.
	 *
	 * @since 1.0.10
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->settings->get_bool( 'search_semantic_enabled', true );
	}

	/**
	 * Product IDs for a need or use-case query.
	 *
	 * @since 1.0.10
	 *
	 * @param Search_Criteria $criteria Structured filters.
	 * @return int[]
	 */
	public function ids_for( Search_Criteria $criteria ): array {
		if ( ! $this->is_enabled() || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$query = trim( $criteria->query . ' ' . implode( ' ', $criteria->preferences ) );

		if ( '' === $query ) {
			return array();
		}

		$docs = $this->catalog_docs();

		if ( array() === $docs ) {
			return array();
		}

		$tokens = $this->expand( $this->tokens( $query ), $docs );

		if ( array() === $tokens ) {
			return array();
		}

		$scored = array();

		foreach ( $docs as $doc ) {
			if ( ! $this->passes_filters( $doc, $criteria ) ) {
				continue;
			}

			$score = $this->score( $doc, $tokens );

			if ( $score < 2 ) {
				continue;
			}

			$scored[] = array(
				'id'    => (int) $doc['id'],
				'score' => $score,
			);
		}

		if ( array() === $scored ) {
			return array();
		}

		usort(
			$scored,
			static fn( array $left, array $right ): int => (int) $right['score'] <=> (int) $left['score']
		);

		$ids = array();

		foreach ( array_slice( $scored, 0, max( 1, $criteria->limit ) ) as $row ) {
			$ids[] = (int) $row['id'];
		}

		return $ids;
	}

	/**
	 * Live catalog documents used for scoring.
	 *
	 * @since 1.0.10
	 *
	 * @return array<int,array{id:int,haystack:string,price:float,stock:string}>
	 */
	private function catalog_docs(): array {
		$cached = $this->cache->get( self::CACHE_GROUP, 'semantic-docs' );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$products = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => 80,
				'return' => 'objects',
			)
		);

		if ( ! is_array( $products ) ) {
			return array();
		}

		$docs = array();

		foreach ( $products as $product ) {
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$parts = array(
				(string) $product->get_name(),
				(string) $product->get_sku(),
				wp_strip_all_tags( (string) $product->get_short_description() ),
				wp_strip_all_tags( (string) $product->get_description() ),
			);

			foreach ( array( 'product_cat', 'product_tag' ) as $taxonomy ) {
				$terms = get_the_terms( $product->get_id(), $taxonomy );

				if ( ! is_array( $terms ) ) {
					continue;
				}

				foreach ( $terms as $term ) {
					if ( $term instanceof \WP_Term ) {
						$parts[] = $term->name;
						$parts[] = $term->slug;
					}
				}
			}

			foreach ( $product->get_attributes() as $attribute ) {
				if ( is_object( $attribute ) && method_exists( $attribute, 'get_options' ) ) {
					foreach ( (array) $attribute->get_options() as $option ) {
						$parts[] = (string) $option;
					}
				}
			}

			$docs[] = array(
				'id'       => (int) $product->get_id(),
				'haystack' => mb_strtolower( implode( ' ', $parts ), 'UTF-8' ),
				'price'    => (float) $product->get_price(),
				'stock'    => (string) $product->get_stock_status(),
			);
		}

		$this->cache->set( self::CACHE_GROUP, 'semantic-docs', $docs, self::CACHE_TTL );

		return $docs;
	}

	/**
	 * Query tokens worth scoring.
	 *
	 * @since 1.0.10
	 *
	 * @param string $query Query text.
	 * @return string[]
	 */
	private function tokens( string $query ): array {
		$query = mb_strtolower( $query, 'UTF-8' );
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', $query );
		$parts = is_array( $parts ) ? $parts : array();
		$out   = array();

		foreach ( $parts as $part ) {
			$part = trim( (string) $part );

			if ( mb_strlen( $part ) < 3 || in_array( $part, $out, true ) ) {
				continue;
			}

			$out[] = $part;
		}

		return $out;
	}

	/**
	 * Adds catalog words for a shopper need. Never invents a catalog term.
	 *
	 * @since 1.0.10
	 *
	 * @param string[]                                               $tokens Query tokens.
	 * @param array<int,array{id:int,haystack:string,price:float,stock:string}> $docs   Catalog docs.
	 * @return string[]
	 */
	private function expand( array $tokens, array $docs ): array {
		$vocab = '';

		foreach ( $docs as $doc ) {
			$vocab .= ' ' . $doc['haystack'];
		}

		$out = array();

		foreach ( $tokens as $token ) {
			if ( ! in_array( $token, self::WEAK, true ) ) {
				$out[] = $token;
			}

			if ( ! isset( self::CONCEPTS[ $token ] ) ) {
				continue;
			}

			foreach ( self::CONCEPTS[ $token ] as $mapped ) {
				if ( str_contains( $vocab, $mapped ) && ! in_array( $mapped, $out, true ) ) {
					$out[] = $mapped;
				}
			}
		}

		return $out;
	}

	/**
	 * Overlap score against one catalog document.
	 *
	 * @since 1.0.10
	 *
	 * @param array{id:int,haystack:string,price:float,stock:string} $doc    Product document.
	 * @param string[]                                               $tokens Expanded tokens.
	 * @return int
	 */
	private function score( array $doc, array $tokens ): int {
		$score = 0;

		foreach ( $tokens as $token ) {
			if ( str_contains( $doc['haystack'], $token ) ) {
				$score += 2;
			}
		}

		return $score;
	}

	/**
	 * Live price and stock filters.
	 *
	 * @since 1.0.10
	 *
	 * @param array{id:int,haystack:string,price:float,stock:string} $doc      Product document.
	 * @param Search_Criteria                                        $criteria Filters.
	 * @return bool
	 */
	private function passes_filters( array $doc, Search_Criteria $criteria ): bool {
		if ( '' !== $criteria->stock_status && $doc['stock'] !== $criteria->stock_status ) {
			return false;
		}

		if ( null !== $criteria->min_price && $doc['price'] < $criteria->min_price ) {
			return false;
		}

		if ( null !== $criteria->max_price && $doc['price'] > $criteria->max_price ) {
			return false;
		}

		return true;
	}
}
