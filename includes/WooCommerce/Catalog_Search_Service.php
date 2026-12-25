<?php
/**
 * Catalog search service.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\Contracts\Cache_Interface;
use WoassistcartAi\Contracts\Catalog_Query_Interface;
use WoassistcartAi\Contracts\Search_Service_Interface;
use WoassistcartAi\DTO\Category_DTO;
use WoassistcartAi\DTO\Search_Criteria;
use WoassistcartAi\DTO\Search_Result;
use WoassistcartAi\Search\Catalog_Lexicon;
use WoassistcartAi\Search\Semantic_Catalog_Search;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Structured catalog search. Caches ID lists only.
 *
 * @since 0.3.0
 */
final class Catalog_Search_Service implements Search_Service_Interface {

	/**
	 * Cache group.
	 *
	 * @since 0.3.0
	 * @var string
	 */
	private const CACHE_GROUP = 'catalog';

	/**
	 * ID-list TTL in seconds.
	 *
	 * @since 0.3.0
	 * @var int
	 */
	private const CACHE_TTL = 120;

	/**
	 * Query adapter.
	 *
	 * @since 0.3.0
	 * @var Catalog_Query_Interface
	 */
	private Catalog_Query_Interface $query;

	/**
	 * Cache.
	 *
	 * @since 0.3.0
	 * @var Cache_Interface
	 */
	private Cache_Interface $cache;

	/**
	 * Sanitizer.
	 *
	 * @since 0.3.0
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Optional typo and synonym rewriter.
	 *
	 * @since 1.0.9
	 * @var Catalog_Lexicon|null
	 */
	private ?Catalog_Lexicon $lexicon;

	/**
	 * Optional settings.
	 *
	 * @since 1.0.9
	 * @var Settings|null
	 */
	private ?Settings $settings;

	/**
	 * Optional meaning search.
	 *
	 * @since 1.0.10
	 * @var Semantic_Catalog_Search|null
	 */
	private ?Semantic_Catalog_Search $semantic;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Catalog_Query_Interface $query     Query adapter.
	 * @param Cache_Interface         $cache    Cache.
	 * @param Content_Sanitizer       $sanitizer Sanitizer.
	 * @param Catalog_Lexicon|null         $lexicon   Typo and synonym rewriter.
	 * @param Settings|null                $settings  Settings.
	 * @param Semantic_Catalog_Search|null $semantic  Meaning search.
	 */
	public function __construct( Catalog_Query_Interface $query, Cache_Interface $cache, Content_Sanitizer $sanitizer, ?Catalog_Lexicon $lexicon = null, ?Settings $settings = null, ?Semantic_Catalog_Search $semantic = null ) {
		$this->query     = $query;
		$this->cache     = $cache;
		$this->sanitizer = $sanitizer;
		$this->lexicon   = $lexicon;
		$this->settings  = $settings;
		$this->semantic  = $semantic;
	}

	/**
	 * Executes a structured product query.
	 *
	 * @since 0.3.0
	 *
	 * @param Search_Criteria $criteria Structured filters.
	 * @return Search_Result
	 */
	public function search( Search_Criteria $criteria ): Search_Result {
		$salt = $this->lexicon ? $this->lexicon->cache_salt() : '0';
		$salt .= $this->semantic && $this->semantic->is_enabled() ? 's1' : 's0';
		$key  = 'w4' . $salt . $criteria->cache_key();

		$cached = $this->cache->get( self::CACHE_GROUP, $key );

		if ( is_array( $cached ) && isset( $cached['ids'], $cached['total'] ) && is_array( $cached['ids'] ) ) {
			$ids = array_values( array_filter( array_map( 'absint', $cached['ids'] ) ) );

			return new Search_Result(
				$ids,
				max( 0, (int) $cached['total'] ),
				$criteria,
				count( $ids ) < (int) $cached['total'],
				true
			);
		}

		$args = array(
			's'                    => $criteria->query,
			'category'             => $criteria->category_slug,
			'product_category_id'  => $criteria->category_id,
			'stock_status'         => $criteria->stock_status,
			'min_price'            => $criteria->min_price,
			'max_price'            => $criteria->max_price,
			'orderby'              => $criteria->orderby,
			'order'                => $criteria->order,
			'limit'                => $criteria->limit,
			'page'                 => $criteria->page,
			'on_sale'              => $criteria->on_sale,
			'featured'             => $criteria->featured,
			'tag'                  => $criteria->tags,
			'product_type'         => $criteria->product_type,
			'tax_query'            => $this->combined_tax_query( $criteria ),
		);

		$result = $this->query->query( $args );
		$ids    = array_values( array_unique( array_filter( array_map( 'absint', $result['ids'] ) ) ) );
		$total  = max( count( $ids ), (int) $result['total'] );

		$rewritten = $this->rewritten_query( $criteria->query );

		if ( '' !== $rewritten && $rewritten !== $criteria->query ) {
			$alt_args      = $args;
			$alt_args['s'] = $rewritten;
			$alt_result    = $this->query->query( $alt_args );
			$alt_ids       = array_values( array_unique( array_filter( array_map( 'absint', $alt_result['ids'] ) ) ) );
			$ids           = array_values( array_unique( array_merge( $ids, $alt_ids ) ) );
			$total         = max( $total, count( $ids ), (int) $alt_result['total'] );
		}

		$sku = $this->sku_lookup( $criteria );

		if ( '' !== $sku ) {
			$sku_args         = $args;
			$sku_args['s']    = '';
			$sku_args['sku']  = $sku;
			$sku_result       = $this->query->query( $sku_args );
			$sku_ids          = array_values( array_unique( array_filter( array_map( 'absint', $sku_result['ids'] ) ) ) );
			$ids              = array_values( array_unique( array_merge( $sku_ids, $ids ) ) );
			$total            = max( $total, count( $ids ), (int) $sku_result['total'] );
		}

		$gtin_id = $this->gtin_product_id( $criteria );

		if ( $gtin_id > 0 ) {
			$ids   = array_values( array_unique( array_merge( array( $gtin_id ), $ids ) ) );
			$total = max( $total, count( $ids ) );
		}

		if ( array() === $ids && $this->semantic && ! $criteria->similar ) {
			$semantic_ids = $this->semantic->ids_for( $criteria );

			if ( array() !== $semantic_ids ) {
				$ids   = $semantic_ids;
				$total = count( $ids );
			}
		}

		$ids = array_slice( $ids, 0, max( 1, $criteria->limit ) );

		$this->cache->set(
			self::CACHE_GROUP,
			$key,
			array(
				'ids'   => $ids,
				'total' => $total,
			),
			self::CACHE_TTL
		);

		return new Search_Result(
			$ids,
			$total,
			$criteria,
			count( $ids ) < $total,
			false
		);
	}

	/**
	 * Lists catalog-visible product categories.
	 *
	 * @since 0.3.0
	 *
	 * @param int $limit Maximum categories.
	 * @return Category_DTO[]
	 */
	public function list_categories( int $limit = 50 ): array {
		$limit = max( 1, min( 100, $limit ) );

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => $limit,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}

		$out = array();

		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			$out[] = new Category_DTO(
				(int) $term->term_id,
				$this->sanitizer->sanitize( $term->name, 80 ),
				(string) $term->slug,
				max( 0, (int) $term->count )
			);
		}

		return $out;
	}

	/**
	 * SKU to look up alongside keyword search.
	 *
	 * @since 0.10.0
	 *
	 * @param Search_Criteria $criteria Criteria.
	 * @return string
	 */
	private function sku_lookup( Search_Criteria $criteria ): string {
		if ( '' !== $criteria->sku ) {
			return $criteria->sku;
		}

		$query = trim( $criteria->query );

		if ( 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9\-_]{1,62}$/', $query ) ) {
			return '';
		}

		if ( '' !== Catalog_Lexicon::gtin_from_query( $query ) ) {
			return $query;
		}

		return preg_match( '/[0-9\-_]/', $query ) ? $query : '';
	}

	/**
	 * Catalog rewrite for a keyword query.
	 *
	 * @since 1.0.9
	 *
	 * @param string $query Keywords.
	 * @return string
	 */
	private function rewritten_query( string $query ): string {
		if ( ! $this->lexicon || '' === trim( $query ) ) {
			return $query;
		}

		return $this->lexicon->rewrite( $query );
	}

	/**
	 * Visible catalog product ID for a GTIN, UPC, EAN, or ISBN query.
	 *
	 * @since 1.0.9
	 *
	 * @param Search_Criteria $criteria Criteria.
	 * @return int
	 */
	private function gtin_product_id( Search_Criteria $criteria ): int {
		if ( $this->settings && ! $this->settings->get_bool( 'search_gtin_enabled', true ) ) {
			return 0;
		}

		$gtin = Catalog_Lexicon::gtin_from_query( $criteria->query );

		if ( '' === $gtin && '' !== $criteria->sku ) {
			$gtin = Catalog_Lexicon::gtin_from_query( $criteria->sku );
		}

		if ( '' === $gtin ) {
			return 0;
		}

		$id = 0;

		if ( function_exists( 'wc_get_product_id_by_global_unique_id' ) ) {
			$id = (int) wc_get_product_id_by_global_unique_id( $gtin );
		}

		if ( $id < 1 ) {
			$id = $this->gtin_meta_id( $gtin );
		}

		return $this->visible_catalog_id( $id );
	}

	/**
	 * Fallback GTIN lookup through product meta.
	 *
	 * @since 1.0.9
	 *
	 * @param string $gtin Digits.
	 * @return int
	 */
	private function gtin_meta_id( string $gtin ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live identifier lookup; GTIN must stay current.
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_global_unique_id' AND meta_value = %s LIMIT 1",
				$gtin
			)
		);

		return absint( $id );
	}

	/**
	 * Parent catalog ID when the match is published and visible.
	 *
	 * @since 1.0.9
	 *
	 * @param int $product_id Product or variation ID.
	 * @return int
	 */
	private function visible_catalog_id( int $product_id ): int {
		if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return 0;
		}

		$product = wc_get_product( $product_id );

		if ( ! $product instanceof \WC_Product ) {
			return 0;
		}

		if ( $product->is_type( 'variation' ) ) {
			$product_id = (int) $product->get_parent_id();
			$product    = wc_get_product( $product_id );
		}

		if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() ) {
			return 0;
		}

		if ( ! $product->is_visible() ) {
			return 0;
		}

		return (int) $product->get_id();
	}

	/**
	 * Attribute plus extra taxonomy clauses that exist on the store.
	 *
	 * @since 0.10.0
	 *
	 * @param Search_Criteria $criteria Criteria.
	 * @return array<int,array<string,mixed>>
	 */
	private function combined_tax_query( Search_Criteria $criteria ): array {
		$query = $this->attribute_tax_query( $criteria->attributes );

		foreach ( $criteria->taxonomies as $taxonomy => $term ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			$slug     = sanitize_title( (string) $term );

			if ( '' === $taxonomy || '' === $slug || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$query[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => array( $slug ),
			);
		}

		return $query;
	}

	/**
	 * Builds a tax query for product attributes that exist on the store.
	 *
	 * Unknown attribute taxonomies are dropped so a hallucinated `pa_foo`
	 * cannot widen the query.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,string> $attributes Attribute slug => term slug.
	 * @return array<int,array<string,mixed>>
	 */
	private function attribute_tax_query( array $attributes ): array {
		if ( array() === $attributes ) {
			return array();
		}

		$query = array();

		foreach ( $attributes as $taxonomy => $term ) {
			$taxonomy = $this->normalize_attribute_taxonomy( (string) $taxonomy );

			if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}

			$slug = sanitize_title( $term );

			if ( '' === $slug ) {
				continue;
			}

			$query[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'slug',
				'terms'    => array( $slug ),
			);
		}

		return $query;
	}

	/**
	 * Maps a tool-supplied attribute key onto a product attribute taxonomy.
	 *
	 * @since 0.3.0
	 *
	 * @param string $key Attribute key.
	 * @return string
	 */
	private function normalize_attribute_taxonomy( string $key ): string {
		$key = sanitize_key( $key );

		if ( '' === $key ) {
			return '';
		}

		if ( 0 === strpos( $key, 'pa_' ) ) {
			return $key;
		}

		return 'pa_' . $key;
	}
}
