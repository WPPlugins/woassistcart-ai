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
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Catalog_Query_Interface $query     Query adapter.
	 * @param Cache_Interface         $cache    Cache.
	 * @param Content_Sanitizer       $sanitizer Sanitizer.
	 */
	public function __construct( Catalog_Query_Interface $query, Cache_Interface $cache, Content_Sanitizer $sanitizer ) {
		$this->query     = $query;
		$this->cache     = $cache;
		$this->sanitizer = $sanitizer;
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
		$key = 'w2' . $criteria->cache_key();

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
			'tag'                  => $criteria->tags,
			'product_type'         => $criteria->product_type,
			'tax_query'            => $this->combined_tax_query( $criteria ),
		);

		$result = $this->query->query( $args );
		$ids    = array_values( array_unique( array_filter( array_map( 'absint', $result['ids'] ) ) ) );
		$total  = max( count( $ids ), (int) $result['total'] );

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

		return preg_match( '/[0-9]/', $query ) ? $query : '';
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
