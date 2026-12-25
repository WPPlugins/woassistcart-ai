<?php
/**
 * Product search tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Catalog;

use WoassistcartAi\Agent\Guardrail\Competitor_Blocklist;
use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Contracts\Search_Service_Interface;
use WoassistcartAi\DTO\Category_DTO;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\DTO\Search_Criteria;
use WoassistcartAi\DTO\Search_Result;
use WoassistcartAi\Search\Intent_Extractor;
use WoassistcartAi\Search\Search_Config;
use WoassistcartAi\Search\Taxonomy_Mapper;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Converts structured (and leftover natural-language) criteria into a WooCommerce search.
 *
 * @since 0.3.0
 */
final class Search_Products_Tool extends Abstract_Tool {

	/**
	 * Search service.
	 *
	 * @since 0.3.0
	 * @var Search_Service_Interface
	 */
	private Search_Service_Interface $search;

	/**
	 * Product service.
	 *
	 * @since 0.3.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Intent extractor.
	 *
	 * @since 0.3.0
	 * @var Intent_Extractor
	 */
	private Intent_Extractor $extractor;

	/**
	 * Optional taxonomy mapper.
	 *
	 * @since 0.13.0
	 * @var Taxonomy_Mapper|null
	 */
	private ?Taxonomy_Mapper $mapper;

	/**
	 * Optional search config.
	 *
	 * @since 0.13.0
	 * @var Search_Config|null
	 */
	private ?Search_Config $config;

	/**
	 * Competitor blocklist.
	 *
	 * @since 1.0.13
	 * @var Competitor_Blocklist|null
	 */
	private ?Competitor_Blocklist $blocklist;

	/**
	 * Constructor.
	 *
	 * @since 0.3.0
	 *
	 * @param Search_Service_Interface  $search    Search service.
	 * @param Product_Service_Interface $products  Product service.
	 * @param Intent_Extractor          $extractor Intent extractor.
	 * @param Taxonomy_Mapper|null      $mapper    Taxonomy mapper.
	 * @param Search_Config|null        $config    Search config.
	 * @param Competitor_Blocklist|null $blocklist Competitor blocklist.
	 */
	public function __construct(
		Search_Service_Interface $search,
		Product_Service_Interface $products,
		Intent_Extractor $extractor,
		?Taxonomy_Mapper $mapper = null,
		?Search_Config $config = null,
		?Competitor_Blocklist $blocklist = null
	) {
		$this->search    = $search;
		$this->products  = $products;
		$this->extractor = $extractor;
		$this->mapper    = $mapper;
		$this->config    = $config;
		$this->blocklist = $blocklist;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'search_products';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Search the WooCommerce catalog using structured filters extracted from the shopper request. Always convert natural language such as colours, sizes, prices and categories into the typed fields. WooCommerce performs the search, including SKU and GTIN/UPC/EAN/ISBN when the shopper quotes one. Never invent products.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'         => array(
				'query'        => array(
					'type'      => 'string',
					'maxLength' => 200,
					'description' => 'Keyword remainder after structured filters are extracted, e.g. "shoes" or "laptop video editing".',
				),
				'category'     => array(
					'type'      => 'string',
					'maxLength' => 120,
					'description' => 'Product category slug when known.',
				),
				'category_id'  => array(
					'type'    => 'integer',
					'minimum' => 0,
					'maximum' => 2147483647,
				),
				'min_price'    => array(
					'type'    => 'number',
					'minimum' => 0,
					'maximum' => 100000000,
				),
				'max_price'    => array(
					'type'    => 'number',
					'minimum' => 0,
					'maximum' => 100000000,
				),
				'stock_status' => array(
					'type' => 'string',
					'enum' => array( 'instock', 'outofstock', 'onbackorder' ),
				),
				'attributes'   => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'      => 'string',
						'maxLength' => 80,
					),
					'description'          => 'Attribute taxonomy slug to term slug, e.g. {"pa_color":"black","pa_size":"l"}.',
				),
				'on_sale'      => array(
					'type' => 'boolean',
				),
				'featured'     => array(
					'type'        => 'boolean',
					'description' => 'Restrict to WooCommerce featured products.',
				),
				'orderby'      => array(
					'type' => 'string',
					'enum' => array( 'relevance', 'popularity', 'price', 'date', 'rating', 'title' ),
				),
				'order'        => array(
					'type' => 'string',
					'enum' => array( 'ASC', 'DESC' ),
				),
				'limit'        => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 24,
					'default' => 8,
				),
				'page'         => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 20,
					'default' => 1,
				),
				'sku'          => array(
					'type'      => 'string',
					'maxLength' => 64,
					'description' => 'Product SKU when the shopper quoted one. For a GTIN, UPC, EAN, or ISBN, put the digits in query.',
				),
				'tags'         => array(
					'type'  => 'array',
					'items' => array(
						'type'      => 'string',
						'maxLength' => 80,
					),
					'maxItems' => 8,
				),
				'product_type' => array(
					'type' => 'string',
					'enum' => array( 'simple', 'variable', 'grouped', 'external' ),
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		$from_args = Search_Criteria::from_args( $args );
		$extracted = '' !== $from_args->query ? $this->extractor->extract( $from_args->query ) : new Search_Criteria();

		$criteria = $from_args->merge_extracted( $extracted );

		if ( $this->mapper ) {
			$criteria = $this->mapper->map( $criteria );
		}

		if ( $this->config ) {
			$criteria = $this->config->apply_defaults( $criteria );
		} else {
			$criteria = $criteria->with_stock_default( false );
		}

		if ( $this->blocklist && $this->blocklist->mentions( (string) $criteria->query ) ) {
			return Tool_Result::empty(
				array(
					'products' => array(),
					'criteria' => $criteria->to_array(),
				),
				array(
					'total'     => 0,
					'returned'  => 0,
					'truncated' => false,
					'cache_hit' => false,
					'similar'   => false,
					'mode'      => 'native',
					'blocklist' => true,
				)
			);
		}

		$result = $this->search->search( $criteria );
		$packed = $this->hydrate( $result, $criteria );

		if ( array() === $packed['ordered'] ) {
			foreach ( $this->fallback_chain( $criteria ) as $fallback ) {
				$result   = $this->search->search( $fallback );
				$packed   = $this->hydrate( $result, $fallback );
				$criteria = $fallback;

				if ( array() !== $packed['ordered'] ) {
					break;
				}
			}
		}

		$meta = array(
			'total'     => $result->total,
			'returned'  => count( $packed['ordered'] ),
			'truncated' => $result->truncated || count( $packed['ordered'] ) < $result->total,
			'cache_hit' => $result->cache_hit,
			'similar'   => $criteria->similar,
			'mode'      => 'native',
		);

		$first = 0;

		if ( isset( $packed['ordered'][0] ) && is_array( $packed['ordered'][0] ) && isset( $packed['ordered'][0]['id'] ) ) {
			$first = (int) $packed['ordered'][0]['id'];
		}

		if ( array() === $packed['ordered'] ) {
			return Tool_Result::empty(
				array(
					'products' => array(),
					'criteria' => $criteria->to_array(),
				),
				$meta
			);
		}

		$notice = $criteria->similar
			? 'No exact matches. These similar catalog products were returned. Do not invent additional products or prices.'
			: 'Cite products only by ref. Do not invent additional products or prices.';

		return Tool_Result::ok(
			array(
				'products' => $packed['ordered'],
				'criteria' => $criteria->to_array(),
			),
			$packed['refs'],
			$meta,
			$notice
		);
	}

	/**
	 * Hydrates live product cards in result order.
	 *
	 * @since 0.3.0
	 *
	 * @param Search_Result   $result   Search result.
	 * @param Search_Criteria $criteria Criteria used for explanations.
	 * @return array{ordered:array<int,array<string,mixed>>,refs:string[]}
	 */
	private function hydrate( Search_Result $result, Search_Criteria $criteria ): array {
		$products = $this->products->get_products( $result->ids );
		$ordered  = array();
		$refs     = array();

		foreach ( $result->ids as $id ) {
			if ( ! isset( $products[ $id ] ) ) {
				continue;
			}

			$dto = $products[ $id ];

			if ( $criteria->similar && ! $this->is_relevant( $dto, $criteria ) ) {
				continue;
			}

			if ( $this->blocklist && $this->blocklist->product_blocked( $dto ) ) {
				continue;
			}

			$ordered[] = $dto->to_card( '' );
			$refs[]     = $dto->ref;
		}

		return array(
			'ordered' => $ordered,
			'refs'    => $refs,
		);
	}

	/**
	 * Relaxed criteria to try after an empty exact match.
	 *
	 * Category and attribute filters are dropped in later steps so a guessed
	 * taxonomy cannot hide live catalog rows.
	 *
	 * @since 0.9.1
	 *
	 * @param Search_Criteria $criteria Original criteria.
	 * @return Search_Criteria[]
	 */
	private function fallback_chain( Search_Criteria $criteria ): array {
		$steps = array();
		$seen  = array( $criteria->cache_key() => true );

		$add = static function ( Search_Criteria $candidate ) use ( &$steps, &$seen ): void {
			$key = $candidate->cache_key();

			if ( isset( $seen[ $key ] ) ) {
				return;
			}

			$seen[ $key ] = true;
			$steps[]      = $candidate;
		};

		if ( '' === $criteria->category_slug && 0 === $criteria->category_id ) {
			$matched = $this->match_category( $criteria->query );

			if ( $matched ) {
				$add( $criteria->in_category( $matched->slug, $matched->id ) );
			}
		}

		if ( $this->is_browse_query( $criteria->query ) && ! $criteria->on_sale && ! $criteria->featured ) {
			$add( $criteria->as_browse( 'popularity' ) );
		}

		if ( $this->config && ! $this->config->fallback_enabled() ) {
			return $steps;
		}

		if ( array() !== $criteria->attributes ) {
			$add( $criteria->without_attributes()->as_similar() );
		}

		if ( '' !== $criteria->category_slug || 0 !== $criteria->category_id ) {
			$add( $criteria->without_attributes()->without_category()->as_similar() );
		}

		if ( '' !== $criteria->query && ! $this->is_browse_query( $criteria->query ) ) {
			$relaxed = $criteria->without_attributes()->without_category()->as_similar();

			foreach ( $this->query_variants( $criteria->query ) as $variant ) {
				$add( $relaxed->with( array( 'query' => $variant ) ) );
			}
		}

		return $steps;
	}

	/**
	 * Maps a leftover keyword onto a live product category.
	 *
	 * @since 0.9.1
	 *
	 * @param string $query Keyword.
	 * @return Category_DTO|null
	 */
	private function match_category( string $query ): ?Category_DTO {
		$needle = strtolower( trim( $query ) );

		if ( '' === $needle ) {
			return null;
		}

		$stop = array( 'any', 'some', 'the', 'a', 'an', 'for', 'and', 'or', 'of', 'popular', 'best', 'item', 'items' );
		$tokens = preg_split( '/\s+/', $needle ) ?: array();
		$tokens = array_values(
			array_filter(
				$tokens,
				static fn( string $token ): bool => 2 < strlen( $token ) && ! in_array( $token, $stop, true )
			)
		);

		if ( array() === $tokens ) {
			$tokens = array( $needle );
		}

		foreach ( $this->search->list_categories( 40 ) as $category ) {
			$slug = strtolower( $category->slug );
			$name = strtolower( $category->name );

			if ( $slug === $needle || $name === $needle ) {
				return $category;
			}
		}

		if ( 2 < count( $tokens ) ) {
			return null;
		}

		foreach ( $this->search->list_categories( 40 ) as $category ) {
			$slug = strtolower( $category->slug );
			$name = strtolower( $category->name );

			foreach ( $tokens as $token ) {
				if ( $slug === $token || $name === $token ) {
					return $category;
				}
			}
		}

		return null;
	}

	/**
	 * Whether the leftover keyword is a browse request, not a product name.
	 *
	 * @since 0.9.1
	 *
	 * @param string $query Keyword.
	 * @return bool
	 */
	private function is_browse_query( string $query ): bool {
		$browse = array( 'any', 'anything', 'whatever', 'popular', 'bestsellers', 'bestseller', 'featured', 'sale', 'sales', 'menu', 'catalog', 'products', 'product', 'items', 'item', 'something', 'everything', 'all', 'food', 'foods', 'khabar', 'some', 'show' );
		$tokens = preg_split( '/\s+/', strtolower( trim( $query ) ) ) ?: array();
		$tokens = array_values( array_filter( $tokens, static fn( string $token ): bool => '' !== $token ) );

		if ( array() === $tokens ) {
			return true;
		}

		foreach ( $tokens as $token ) {
			if ( ! in_array( $token, $browse, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Keyword variants to retry after an empty exact match.
	 *
	 * Never returns an empty query. Popular-catalog browse is not a variant.
	 *
	 * @since 0.15.1
	 *
	 * @param string $query Keyword.
	 * @return string[]
	 */
	private function query_variants( string $query ): array {
		$query = strtolower( trim( $query ) );
		$out   = array();

		$add = static function ( string $value ) use ( &$out ): void {
			$value = strtolower( trim( preg_replace( '/\s+/', ' ', $value ) ?? $value ) );

			if ( '' !== $value && ! in_array( $value, $out, true ) ) {
				$out[] = $value;
			}
		};

		$add( $query );
		$add( str_replace( '-', ' ', $query ) );
		$add( str_replace( array( '-', ' ' ), '', $query ) );

		$aliases = array(
			't-shirt' => array( 't shirt', 'tshirt', 'tee', 'shirt' ),
			'tshirt'  => array( 't-shirt', 't shirt', 'tee', 'shirt' ),
			'tee'     => array( 't-shirt', 'shirt' ),
		);

		$tokens = preg_split( '/[\s,]+/', $query ) ?: array();

		foreach ( $aliases as $from => $tos ) {
			if ( $query !== $from && ! in_array( $from, $tokens, true ) ) {
				continue;
			}

			foreach ( $tos as $to ) {
				$add( $query === $from ? $to : str_replace( $from, $to, $query ) );
			}
		}

		return $out;
	}

	/**
	 * Drops catalog rows that do not share a product token with the shopper query.
	 *
	 * @since 0.15.1
	 *
	 * @param Product_DTO     $dto      Product.
	 * @param Search_Criteria $criteria Criteria.
	 * @return bool
	 */
	private function is_relevant( Product_DTO $dto, Search_Criteria $criteria ): bool {
		if ( '' === $criteria->query || $this->is_browse_query( $criteria->query ) ) {
			return true;
		}

		$hay = strtolower(
			$dto->name . ' ' . $dto->short_description . ' ' . $dto->sku . ' ' . $dto->permalink
		);

		foreach ( $dto->categories as $category ) {
			if ( is_array( $category ) ) {
				$hay .= ' ' . strtolower( (string) ( $category['name'] ?? '' ) . ' ' . (string) ( $category['slug'] ?? '' ) );
			}
		}

		foreach ( $this->relevance_needles( $criteria->query ) as $needle ) {
			if ( false !== strpos( $hay, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Tokens used to keep similar results on-query.
	 *
	 * @since 0.15.1
	 *
	 * @param string $query Keyword.
	 * @return string[]
	 */
	private function relevance_needles( string $query ): array {
		$needles = array();

		foreach ( $this->query_variants( $query ) as $variant ) {
			foreach ( preg_split( '/[\s,]+/', $variant ) ?: array() as $token ) {
				$token = trim( $token, " \t\n\r\0\x0B.-" );

				if ( 2 < strlen( $token ) && ! in_array( $token, $needles, true ) ) {
					$needles[] = $token;
				}
			}

			$compact = str_replace( array( '-', ' ' ), '', $variant );

			if ( 2 < strlen( $compact ) && ! in_array( $compact, $needles, true ) ) {
				$needles[] = $compact;
			}
		}

		return $needles;
	}
}
