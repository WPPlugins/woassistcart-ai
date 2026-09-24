<?php
/**
 * Shopper requirements for recommendation.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\DTO;

defined( 'ABSPATH' ) || exit;

/**
 * Structured requirements extracted from the shopper. Not a product list.
 *
 * @since 0.4.0
 */
final class Requirement_Set {

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 *
	 * @param string               $query         Keyword remainder.
	 * @param string               $category_slug Category slug.
	 * @param float|null           $min_price      Minimum price.
	 * @param float|null           $max_price      Maximum price.
	 * @param string               $stock_status   instock|''.
	 * @param array<string,string> $attributes     Attribute slug => term.
	 * @param string[]            $needs         Extra need tokens from the request.
	 * @param int                  $seed_product_id Related-product seed.
	 * @param int                  $limit         Result size.
	 * @param bool                 $on_sale       Prefer sale items as a hard filter.
	 * @param int[]                $exclude_ids   Product IDs that must never be recommended.
	 * @param int[]                $extra_candidate_ids Extra WooCommerce IDs to merge into search.
	 * @param string               $intent        upsell|cross_sell|smart|''.
	 */
	public function __construct(
		public readonly string $query = '',
		public readonly string $category_slug = '',
		public readonly ?float $min_price = null,
		public readonly ?float $max_price = null,
		public readonly string $stock_status = '',
		public readonly array $attributes = array(),
		public readonly array $needs = array(),
		public readonly int $seed_product_id = 0,
		public readonly int $limit = 5,
		public readonly bool $on_sale = false,
		public readonly array $exclude_ids = array(),
		public readonly array $extra_candidate_ids = array(),
		public readonly string $intent = ''
	) {}

	/**
	 * Builds from validated tool arguments plus extracted intent.
	 *
	 * @since 0.4.0
	 *
	 * @param array<string,mixed> $args Tool arguments.
	 * @return self
	 */
	public static function from_args( array $args ): self {
		$criteria = Search_Criteria::from_args( $args );
		$needs    = array();

		if ( isset( $args['needs'] ) && is_array( $args['needs'] ) ) {
			foreach ( $args['needs'] as $need ) {
				$token = sanitize_text_field( (string) $need );
				$token = strtolower( $token );

				if ( '' !== $token ) {
					$needs[] = substr( $token, 0, 40 );
				}

				if ( 8 <= count( $needs ) ) {
					break;
				}
			}
		}

		$limit = isset( $args['limit'] ) ? (int) $args['limit'] : 5;
		$limit = max( 1, min( 8, $limit ) );

		return new self(
			$criteria->query,
			$criteria->category_slug,
			$criteria->min_price,
			$criteria->max_price,
			$criteria->stock_status,
			$criteria->attributes,
			array_values( array_unique( $needs ) ),
			isset( $args['seed_product_id'] ) ? max( 0, (int) $args['seed_product_id'] ) : 0,
			$limit,
			$criteria->on_sale,
			self::id_list( $args['exclude_ids'] ?? array() ),
			self::id_list( $args['extra_candidate_ids'] ?? array() ),
			self::normalize_intent( $args['intent'] ?? '' )
		);
	}

	/**
	 * Merges extracted search intent under structured tool arguments.
	 *
	 * @since 0.4.0
	 *
	 * @param Search_Criteria $extracted Extracted criteria.
	 * @return self
	 */
	public function merge_extracted( Search_Criteria $extracted ): self {
		$merged = ( new Search_Criteria(
			$this->query,
			$this->category_slug,
			0,
			$this->min_price,
			$this->max_price,
			$this->stock_status,
			$this->attributes,
			'relevance',
			'DESC',
			24,
			1,
			$this->on_sale
		) )->merge_extracted( $extracted );

		$needs = $this->needs;

		foreach ( preg_split( '/\s+/', $merged->query ) ?: array() as $token ) {
			if ( 3 <= strlen( $token ) ) {
				$needs[] = $token;
			}
		}

		return new self(
			$merged->query,
			$merged->category_slug,
			$merged->min_price,
			$merged->max_price,
			$merged->stock_status,
			$merged->attributes,
			array_values( array_unique( $needs ) ),
			$this->seed_product_id,
			$this->limit,
			$merged->on_sale,
			$this->exclude_ids,
			$this->extra_candidate_ids,
			$this->intent
		);
	}

	/**
	 * Catalog search criteria for candidate retrieval.
	 *
	 * @since 0.4.0
	 *
	 * @return Search_Criteria
	 */
	public function to_search_criteria(): Search_Criteria {
		return new Search_Criteria(
			$this->query,
			$this->category_slug,
			0,
			$this->min_price,
			$this->max_price,
			$this->stock_status,
			$this->attributes,
			'relevance',
			'DESC',
			24,
			1,
			$this->on_sale
		);
	}

	/**
	 * Array form for the model.
	 *
	 * @since 0.4.0
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'query'           => $this->query,
			'category'        => $this->category_slug,
			'min_price'       => $this->min_price,
			'max_price'       => $this->max_price,
			'stock_status'    => $this->stock_status,
			'attributes'     => $this->attributes,
			'needs'          => $this->needs,
			'seed_product_id' => $this->seed_product_id,
			'limit'          => $this->limit,
			'on_sale'        => $this->on_sale,
			'exclude_ids'    => $this->exclude_ids,
			'intent'         => $this->intent,
		);
	}

	/**
	 * Positive unique IDs, capped.
	 *
	 * @since 0.14.0
	 *
	 * @param mixed $value Raw list.
	 * @return int[]
	 */
	public static function id_list( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );

		return array_slice( $ids, 0, 24 );
	}

	/**
	 * Allowed recommendation intent.
	 *
	 * @since 0.14.0
	 *
	 * @param mixed $value Raw intent.
	 * @return string
	 */
	public static function normalize_intent( mixed $value ): string {
		$intent = sanitize_key( (string) $value );

		return in_array( $intent, array( 'upsell', 'cross_sell', 'smart' ), true ) ? $intent : '';
	}
}
