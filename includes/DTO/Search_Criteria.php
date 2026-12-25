<?php
/**
 * Structured catalog search criteria.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Filters WooCommerce will execute. The model never searches the catalog itself.
 *
 * @since 0.3.0
 */
final class Search_Criteria {

	public const MAX_LIMIT = 24;
	public const MAX_QUERY  = 200;
	public const MAX_PAGE   = 20;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param string               $query         Keyword search.
	 * @param string               $category_slug Category slug.
	 * @param int                  $category_id   Category term ID.
	 * @param float|null           $min_price     Minimum price in store currency units.
	 * @param float|null           $max_price     Maximum price in store currency units.
	 * @param string               $stock_status  instock|outofstock|onbackorder|''.
	 * @param array<string,string> $attributes     Attribute taxonomy slug => term slug.
	 * @param string               $orderby       popularity|price|date|rating|title.
	 * @param string               $order         ASC|DESC.
	 * @param int                  $limit         Page size.
	 * @param int                  $page          1-based page.
	 * @param bool                 $on_sale      Restrict to sale items.
	 * @param string               $sku           SKU, or empty.
	 * @param string[]             $tags          Product tag slugs.
	 * @param string               $product_type  simple|variable|grouped|external|''.
	 * @param array<string,string> $taxonomies    Extra taxonomy slug => term slug.
	 * @param string[]             $preferences   Soft intent tokens (comfortable, lightweight).
	 * @param float|null           $price_around  Soft price target in store currency.
	 * @param bool                 $include_out_of_stock Whether out-of-stock rows may be returned.
	 * @param string               $gender        men|women|kids|''.
	 * @param bool                 $similar       Whether this is a relaxed fallback query.
	 * @param bool                 $featured      Restrict to featured items.
	 */
	public function __construct(
		public readonly string $query = '',
		public readonly string $category_slug = '',
		public readonly int $category_id = 0,
		public readonly ?float $min_price = null,
		public readonly ?float $max_price = null,
		public readonly string $stock_status = '',
		public readonly array $attributes = array(),
		public readonly string $orderby = 'relevance',
		public readonly string $order = 'DESC',
		public readonly int $limit = 8,
		public readonly int $page = 1,
		public readonly bool $on_sale = false,
		public readonly string $sku = '',
		public readonly array $tags = array(),
		public readonly string $product_type = '',
		public readonly array $taxonomies = array(),
		public readonly array $preferences = array(),
		public readonly ?float $price_around = null,
		public readonly bool $include_out_of_stock = false,
		public readonly string $gender = '',
		public readonly bool $similar = false,
		public readonly bool $featured = false
	) {}

	/**
	 * Builds from validated tool arguments.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,mixed> $args Tool arguments.
	 * @return self
	 */
	public static function from_args( array $args ): self {
		$attributes = array();

		if ( isset( $args['attributes'] ) && is_array( $args['attributes'] ) ) {
			foreach ( $args['attributes'] as $key => $value ) {
				$slug = sanitize_key( (string) $key );
				$term = sanitize_title( (string) $value );

				if ( '' !== $slug && '' !== $term ) {
					$attributes[ $slug ] = $term;
				}

				if ( 8 <= count( $attributes ) ) {
					break;
				}
			}
		}

		$min = self::optional_price( $args['min_price'] ?? null );
		$max = self::optional_price( $args['max_price'] ?? null );

		if ( null !== $min && null !== $max && $min > $max ) {
			$swap = $min;
			$min  = $max;
			$max  = $swap;
		}

		$stock = isset( $args['stock_status'] ) ? sanitize_key( (string) $args['stock_status'] ) : '';

		if ( ! in_array( $stock, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$stock = '';
		}

		$orderby = isset( $args['orderby'] ) ? sanitize_key( (string) $args['orderby'] ) : 'relevance';
		$allowed = array( 'relevance', 'popularity', 'price', 'date', 'rating', 'title' );

		if ( ! in_array( $orderby, $allowed, true ) ) {
			$orderby = 'relevance';
		}

		$order = isset( $args['order'] ) ? strtoupper( (string) $args['order'] ) : 'DESC';
		$order = 'ASC' === $order ? 'ASC' : 'DESC';

		$query = isset( $args['query'] ) ? sanitize_text_field( (string) $args['query'] ) : '';
		$query = substr( $query, 0, self::MAX_QUERY );

		$limit = isset( $args['limit'] ) ? (int) $args['limit'] : 8;
		$limit = max( 1, min( self::MAX_LIMIT, $limit ) );

		$page = isset( $args['page'] ) ? (int) $args['page'] : 1;
		$page = max( 1, min( self::MAX_PAGE, $page ) );

		$sku = isset( $args['sku'] ) ? sanitize_text_field( (string) $args['sku'] ) : '';
		$sku = substr( $sku, 0, 64 );

		$type = isset( $args['product_type'] ) ? sanitize_key( (string) $args['product_type'] ) : '';

		if ( ! in_array( $type, array( 'simple', 'variable', 'grouped', 'external' ), true ) ) {
			$type = '';
		}

		$gender = isset( $args['gender'] ) ? sanitize_key( (string) $args['gender'] ) : '';

		if ( ! in_array( $gender, array( 'men', 'women', 'kids' ), true ) ) {
			$gender = '';
		}

		return new self(
			$query,
			isset( $args['category'] ) ? sanitize_title( (string) $args['category'] ) : '',
			isset( $args['category_id'] ) ? max( 0, (int) $args['category_id'] ) : 0,
			$min,
			$max,
			$stock,
			$attributes,
			$orderby,
			$order,
			$limit,
			$page,
			! empty( $args['on_sale'] ),
			$sku,
			self::string_list( $args['tags'] ?? array() ),
			$type,
			self::taxonomy_map( $args['taxonomies'] ?? array() ),
			self::string_list( $args['preferences'] ?? array() ),
			self::optional_price( $args['price_around'] ?? null ),
			! empty( $args['include_out_of_stock'] ),
			$gender,
			! empty( $args['similar'] ),
			! empty( $args['featured'] )
		);
	}

	/**
	 * Merges extracted intent under structured values already set by the model.
	 *
	 * Structured tool arguments always win.
	 *
	 * @since 0.3.0
	 *
	 * @param self $extracted Extracted from natural language.
	 * @return self
	 */
	public function merge_extracted( self $extracted ): self {
		return $this->with(
			array(
				'query'                 => $extracted->query,
				'category_slug'         => '' !== $this->category_slug ? $this->category_slug : $extracted->category_slug,
				'category_id'           => 0 !== $this->category_id ? $this->category_id : $extracted->category_id,
				'min_price'             => null !== $this->min_price ? $this->min_price : $extracted->min_price,
				'max_price'             => null !== $this->max_price ? $this->max_price : $extracted->max_price,
				'stock_status'          => '' !== $this->stock_status ? $this->stock_status : $extracted->stock_status,
				'attributes'            => array() !== $this->attributes ? $this->attributes : $extracted->attributes,
				'on_sale'               => $this->on_sale || $extracted->on_sale,
				'sku'                   => '' !== $this->sku ? $this->sku : $extracted->sku,
				'tags'                  => array() !== $this->tags ? $this->tags : $extracted->tags,
				'product_type'          => '' !== $this->product_type ? $this->product_type : $extracted->product_type,
				'taxonomies'            => array() !== $this->taxonomies ? $this->taxonomies : $extracted->taxonomies,
				'preferences'           => array() !== $this->preferences ? $this->preferences : $extracted->preferences,
				'price_around'          => null !== $this->price_around ? $this->price_around : $extracted->price_around,
				'include_out_of_stock'  => $this->include_out_of_stock || $extracted->include_out_of_stock,
				'gender'                => '' !== $this->gender ? $this->gender : $extracted->gender,
				'similar'               => $this->similar || $extracted->similar,
				'featured'              => $this->featured || $extracted->featured,
				'orderby'               => 'relevance' !== $this->orderby ? $this->orderby : $extracted->orderby,
				'order'                 => 'relevance' !== $this->orderby ? $this->order : $extracted->order,
			)
		);
	}

	/**
	 * Copies this criteria with a category filter and no keyword.
	 *
	 * @since 0.9.1
	 *
	 * @param string $slug Category slug.
	 * @param int    $id   Category term ID.
	 * @return self
	 */
	public function in_category( string $slug, int $id ): self {
		return $this->with(
			array(
				'query'         => '',
				'category_slug' => sanitize_title( $slug ),
				'category_id'   => max( 0, $id ),
			)
		);
	}

	/**
	 * Copies this criteria without a category tax query.
	 *
	 * @since 0.13.1
	 *
	 * @return self
	 */
	public function without_category(): self {
		return $this->with(
			array(
				'category_slug' => '',
				'category_id'   => 0,
			)
		);
	}

	/**
	 * Copies this criteria as a catalog browse (no keyword).
	 *
	 * @since 0.9.1
	 *
	 * @param string $orderby Sort.
	 * @return self
	 */
	public function as_browse( string $orderby = 'popularity' ): self {
		$allowed = array( 'relevance', 'popularity', 'price', 'date', 'rating', 'title' );
		$orderby = in_array( $orderby, $allowed, true ) ? $orderby : 'popularity';

		return $this->with(
			array(
				'query'   => '',
				'orderby' => $orderby,
				'order'   => 'popularity' === $orderby ? 'DESC' : $this->order,
			)
		);
	}

	/**
	 * Copies this criteria with a larger candidate window for ranking.
	 *
	 * @since 0.13.0
	 *
	 * @param int $limit Page size.
	 * @return self
	 */
	public function with_limit( int $limit ): self {
		$limit = max( 1, min( self::MAX_LIMIT, $limit ) );

		return $this->with( array( 'limit' => $limit ) );
	}

	/**
	 * Copies this criteria without attribute tax queries.
	 *
	 * @since 0.13.0
	 *
	 * @return self
	 */
	public function without_attributes(): self {
		return $this->with( array( 'attributes' => array() ) );
	}

	/**
	 * Marks the query as a similar-product fallback.
	 *
	 * @since 0.13.0
	 *
	 * @return self
	 */
	public function as_similar(): self {
		return $this->with( array( 'similar' => true ) );
	}

	/**
	 * Applies the default in-stock filter unless out-of-stock rows are allowed.
	 *
	 * @since 0.13.0
	 *
	 * @param bool $include_out_of_stock Admin setting.
	 * @return self
	 */
	public function with_stock_default( bool $include_out_of_stock ): self {
		if ( $include_out_of_stock || $this->include_out_of_stock ) {
			return $this->with( array( 'include_out_of_stock' => true ) );
		}

		if ( '' !== $this->stock_status ) {
			return $this;
		}

		return $this->with( array( 'stock_status' => 'instock' ) );
	}

	/**
	 * Cache key material. IDs only; never prices of matching products.
	 *
	 * @since 0.3.0
	 *
	 * @return string
	 */
	public function cache_key(): string {
		$encoded = wp_json_encode( $this->to_array() );

		return md5( is_string( $encoded ) ? $encoded : '' );
	}

	/**
	 * Array form.
	 *
	 * @since 0.3.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'query'         => $this->query,
			'category'      => $this->category_slug,
			'category_id'   => $this->category_id,
			'min_price'     => $this->min_price,
			'max_price'     => $this->max_price,
			'stock_status'  => $this->stock_status,
			'attributes'    => $this->attributes,
			'orderby'       => $this->orderby,
			'order'         => $this->order,
			'limit'         => $this->limit,
			'page'          => $this->page,
			'on_sale'       => $this->on_sale,
			'sku'           => $this->sku,
			'tags'                 => $this->tags,
			'product_type'         => $this->product_type,
			'taxonomies'           => $this->taxonomies,
			'preferences'          => $this->preferences,
			'price_around'         => $this->price_around,
			'include_out_of_stock' => $this->include_out_of_stock,
			'gender'               => $this->gender,
			'similar'              => $this->similar,
			'featured'             => $this->featured,
		);
	}

	/**
	 * Immutable copy with selected field overrides.
	 *
	 * @since 0.13.0
	 *
	 * @param array<string,mixed> $overrides Field overrides.
	 * @return self
	 */
	public function with( array $overrides ): self {
		return new self(
			array_key_exists( 'query', $overrides ) ? (string) $overrides['query'] : $this->query,
			array_key_exists( 'category_slug', $overrides ) ? (string) $overrides['category_slug'] : $this->category_slug,
			array_key_exists( 'category_id', $overrides ) ? (int) $overrides['category_id'] : $this->category_id,
			array_key_exists( 'min_price', $overrides ) ? ( null === $overrides['min_price'] ? null : (float) $overrides['min_price'] ) : $this->min_price,
			array_key_exists( 'max_price', $overrides ) ? ( null === $overrides['max_price'] ? null : (float) $overrides['max_price'] ) : $this->max_price,
			array_key_exists( 'stock_status', $overrides ) ? (string) $overrides['stock_status'] : $this->stock_status,
			array_key_exists( 'attributes', $overrides ) && is_array( $overrides['attributes'] ) ? $overrides['attributes'] : $this->attributes,
			array_key_exists( 'orderby', $overrides ) ? (string) $overrides['orderby'] : $this->orderby,
			array_key_exists( 'order', $overrides ) ? (string) $overrides['order'] : $this->order,
			array_key_exists( 'limit', $overrides ) ? (int) $overrides['limit'] : $this->limit,
			array_key_exists( 'page', $overrides ) ? (int) $overrides['page'] : $this->page,
			array_key_exists( 'on_sale', $overrides ) ? (bool) $overrides['on_sale'] : $this->on_sale,
			array_key_exists( 'sku', $overrides ) ? (string) $overrides['sku'] : $this->sku,
			array_key_exists( 'tags', $overrides ) && is_array( $overrides['tags'] ) ? $overrides['tags'] : $this->tags,
			array_key_exists( 'product_type', $overrides ) ? (string) $overrides['product_type'] : $this->product_type,
			array_key_exists( 'taxonomies', $overrides ) && is_array( $overrides['taxonomies'] ) ? $overrides['taxonomies'] : $this->taxonomies,
			array_key_exists( 'preferences', $overrides ) && is_array( $overrides['preferences'] ) ? $overrides['preferences'] : $this->preferences,
			array_key_exists( 'price_around', $overrides ) ? ( null === $overrides['price_around'] ? null : (float) $overrides['price_around'] ) : $this->price_around,
			array_key_exists( 'include_out_of_stock', $overrides ) ? (bool) $overrides['include_out_of_stock'] : $this->include_out_of_stock,
			array_key_exists( 'gender', $overrides ) ? (string) $overrides['gender'] : $this->gender,
			array_key_exists( 'similar', $overrides ) ? (bool) $overrides['similar'] : $this->similar,
			array_key_exists( 'featured', $overrides ) ? (bool) $overrides['featured'] : $this->featured
		);
	}

	/**
	 * Sanitizes a list of taxonomy slugs.
	 *
	 * @since 0.10.0
	 *
	 * @param mixed $value Raw list.
	 * @return string[]
	 */
	private static function string_list( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $item ) {
			$slug = sanitize_title( (string) $item );

			if ( '' !== $slug ) {
				$out[] = $slug;
			}

			if ( 8 <= count( $out ) ) {
				break;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Sanitizes extra taxonomy filters.
	 *
	 * @since 0.10.0
	 *
	 * @param mixed $value Raw map.
	 * @return array<string,string>
	 */
	private static function taxonomy_map( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $taxonomy => $term ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			$term     = sanitize_title( (string) $term );

			if ( '' === $taxonomy || '' === $term || 'pa_' === substr( $taxonomy, 0, 3 ) ) {
				continue;
			}

			$out[ $taxonomy ] = $term;

			if ( 8 <= count( $out ) ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Parses a non-negative price.
	 *
	 * @since 0.3.0
	 *
	 * @param mixed $value Raw value.
	 * @return float|null
	 */
	private static function optional_price( mixed $value ): ?float {
		if ( null === $value || '' === $value ) {
			return null;
		}

		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$price = (float) $value;

		if ( ! is_finite( $price ) || 0 > $price ) {
			return null;
		}

		return min( 100000000, $price );
	}
}
