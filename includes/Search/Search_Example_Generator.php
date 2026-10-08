<?php
/**
 * Store-specific product search example phrases for AI-unavailable fallbacks.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Contracts\Cache_Interface;
use WoassistcartAi\Settings;
use WoassistcartAi\Support\Content_Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a short list of conversational catalog search examples.
 *
 * Never invents products. Caches phrase lists only (not prices as commerce authority).
 *
 * @since 0.16.2
 */
final class Search_Example_Generator {

	public const CACHE_GROUP = 'catalog';
	public const CACHE_KEY   = 'search_examples_v2';
	public const PANEL_CACHE_KEY = 'search_panel_examples_v1';
	public const MAX         = 4;
	public const PANEL_MAX   = 6;

	/**
	 * Settings.
	 *
	 * @since 0.16.2
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Cache.
	 *
	 * @since 0.16.2
	 * @var Cache_Interface
	 */
	private Cache_Interface $cache;

	/**
	 * Sanitizer.
	 *
	 * @since 0.16.2
	 * @var Content_Sanitizer
	 */
	private Content_Sanitizer $sanitizer;

	/**
	 * Constructor.
	 *
	 * @since 0.16.2
	 *
	 * @param Settings          $settings  Settings.
	 * @param Cache_Interface   $cache     Cache.
	 * @param Content_Sanitizer $sanitizer Sanitizer.
	 */
	public function __construct( Settings $settings, Cache_Interface $cache, Content_Sanitizer $sanitizer ) {
		$this->settings  = $settings;
		$this->cache     = $cache;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * Whether dynamic examples are enabled.
	 *
	 * @since 0.16.2
	 *
	 * @return bool
	 */
	public function enabled(): bool {
		return $this->settings->get_bool( 'dynamic_search_examples', true );
	}

	/**
	 * Whether a Quick Action should receive catalog search examples when AI is down.
	 *
	 * Covers product discovery shortcuts (search, recommend, compare, Q&A, sales).
	 * Order shortcuts stay on the plain unavailable message.
	 *
	 * @since 0.16.2
	 *
	 * @param array<string,mixed> $action Stored AI Action.
	 * @return bool
	 */
	public function is_product_search_action( array $action ): bool {
		$kind = isset( $action['action_type'] ) ? sanitize_key( (string) $action['action_type'] ) : '';

		if ( in_array( $kind, array( 'search', 'recommendation', 'comparison', 'qa', 'sales', 'custom' ), true ) ) {
			return true;
		}

		$label = strtolower( isset( $action['label'] ) ? (string) $action['label'] : '' );

		if ( '' === $label ) {
			return false;
		}

		return (bool) preg_match(
			'/\b(find|search|shop|browse|discover|recommend|compare|choose|help|question)\b/i',
			$label
		);
	}

	/**
	 * Cached conversational examples for the live catalog.
	 *
	 * @since 0.16.2
	 *
	 * @return string[]
	 */
	public function examples(): array {
		if ( ! $this->enabled() ) {
			return array();
		}

		$cached = $this->cache->get( self::CACHE_GROUP, self::CACHE_KEY, null );

		if ( is_array( $cached ) ) {
			return $this->sanitize_list( $cached );
		}

		$built = $this->build_from_store();
		$this->cache->set( self::CACHE_GROUP, self::CACHE_KEY, $built, $this->ttl(), true );

		return $built;
	}

	/**
	 * Drops the cached phrase list.
	 *
	 * @since 0.16.2
	 *
	 * @return void
	 */
	public function invalidate(): void {
		$this->cache->delete( self::CACHE_GROUP, self::CACHE_KEY );
		$this->cache->delete( self::CACHE_GROUP, self::PANEL_CACHE_KEY );
	}

	/**
	 * Short chips for the search panel, taken from this store’s categories and products.
	 *
	 * @since 1.0.6
	 *
	 * @return string[]
	 */
	public function panel_examples(): array {
		$cached = $this->cache->get( self::CACHE_GROUP, self::PANEL_CACHE_KEY, null );

		if ( is_array( $cached ) ) {
			return $this->sanitize_list( $cached, self::PANEL_MAX );
		}

		$built = $this->build_panel_examples();
		$this->cache->set( self::CACHE_GROUP, self::PANEL_CACHE_KEY, $built, $this->ttl(), true );

		return $built;
	}

	/**
	 * Builds examples from already-loaded catalog snapshots (tests / offline).
	 *
	 * @since 0.16.2
	 *
	 * @param array<int,array{name?:string,count?:int}>                                           $categories Category rows.
	 * @param array<int,array{name?:string,price?:float|int|string,attributes?:array<string,string>}> $products Product rows.
	 * @param string                                                                              $currency   Currency symbol or code prefix.
	 * @return string[]
	 */
	public static function from_catalog( array $categories, array $products, string $currency = '$' ): array {
		$phrases = array();
		$seen    = array();

		$arrival = self::find_new_arrival_label( $categories );

		if ( '' !== $arrival ) {
			self::push_unique( $phrases, $seen, self::show_me( $arrival ) );
		}

		foreach ( $categories as $category ) {
			$name = self::normalize_label( isset( $category['name'] ) ? (string) $category['name'] : '' );

			if ( '' === $name || self::is_new_arrival_label( $name ) || self::looks_like_duplicate( $name, $seen ) ) {
				continue;
			}

			self::push_unique( $phrases, $seen, self::show_me( $name ) );
			break;
		}

		foreach ( $products as $product ) {
			$name = self::normalize_label( isset( $product['name'] ) ? (string) $product['name'] : '' );

			if ( '' === $name || self::looks_like_duplicate( $name, $seen ) ) {
				continue;
			}

			$attrs = isset( $product['attributes'] ) && is_array( $product['attributes'] ) ? $product['attributes'] : array();
			$attr  = self::pick_attribute_phrase( $attrs, $name );
			self::push_unique( $phrases, $seen, self::find_me( '' !== $attr ? $attr : $name ) );
			break;
		}

		$price = self::price_example( $categories, $products, $currency );

		if ( '' !== $price ) {
			self::push_unique( $phrases, $seen, $price );
		}

		if ( count( $phrases ) < self::MAX ) {
			$skip = 0;

			foreach ( $categories as $category ) {
				$name = self::normalize_label( isset( $category['name'] ) ? (string) $category['name'] : '' );

				if ( '' === $name || self::is_new_arrival_label( $name ) ) {
					continue;
				}

				if ( $skip++ < 1 ) {
					continue;
				}

				if ( self::looks_like_duplicate( $name, $seen ) ) {
					continue;
				}

				self::push_unique( $phrases, $seen, self::find_me( $name ) );

				if ( count( $phrases ) >= self::MAX ) {
					break;
				}
			}
		}

		if ( count( $phrases ) < self::MAX ) {
			$skip = 0;

			foreach ( $products as $product ) {
				if ( $skip++ < 1 ) {
					continue;
				}

				$name = self::normalize_label( isset( $product['name'] ) ? (string) $product['name'] : '' );

				if ( '' === $name || self::looks_like_duplicate( $name, $seen ) ) {
					continue;
				}

				self::push_unique( $phrases, $seen, self::show_me( $name ) );

				if ( count( $phrases ) >= self::MAX ) {
					break;
				}
			}
		}

		return array_slice( $phrases, 0, self::MAX );
	}

	/**
	 * Picks a new-arrival style label from category/tag names when present.
	 *
	 * @since 0.16.2
	 *
	 * @param array<int,array{name?:string,count?:int}> $categories Category rows.
	 * @return string
	 */
	private static function find_new_arrival_label( array $categories ): string {
		foreach ( $categories as $category ) {
			$name = self::normalize_label( isset( $category['name'] ) ? (string) $category['name'] : '' );

			if ( '' !== $name && self::is_new_arrival_label( $name ) ) {
				return $name;
			}
		}

		return '';
	}

	/**
	 * @param string $name Normalized label.
	 * @return bool
	 */
	private static function is_new_arrival_label( string $name ): bool {
		return (bool) preg_match( '/\bnew\s*arrivals?\b|\barrivals?\b|\bjust\s*in\b|\bnewly\s*added\b/i', $name );
	}

	/**
	 * Registers catalog change hooks that clear the example cache.
	 *
	 * @since 0.16.2
	 *
	 * @return void
	 */
	public function register_invalidation_hooks(): void {
		$cb = array( $this, 'invalidate' );

		add_action( 'save_post_product', $cb );
		add_action( 'woocommerce_update_product', $cb );
		add_action( 'woocommerce_new_product', $cb );
		add_action( 'before_delete_post', array( $this, 'maybe_invalidate_deleted_product' ) );
		add_action( 'created_product_cat', $cb );
		add_action( 'edited_product_cat', $cb );
		add_action( 'delete_product_cat', $cb );
		add_action( 'created_product_tag', $cb );
		add_action( 'edited_product_tag', $cb );
		add_action( 'delete_product_tag', $cb );
	}

	/**
	 * Invalidates examples when a product post is removed.
	 *
	 * @since 0.16.2
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function maybe_invalidate_deleted_product( int $post_id ): void {
		if ( 'product' === get_post_type( $post_id ) ) {
			$this->invalidate();
		}
	}

	/**
	 * Samples the live WooCommerce catalog.
	 *
	 * @since 0.16.2
	 *
	 * @return string[]
	 */
	private function build_from_store(): array {
		$rows = $this->catalog_rows();

		if ( array() === $rows ) {
			return array();
		}

		return self::from_catalog( $rows['categories'], $rows['products'], $this->currency_symbol() );
	}

	/**
	 * Search-panel chips from the same catalog sample. No invented phrases.
	 *
	 * @since 1.0.6
	 *
	 * @return string[]
	 */
	private function build_panel_examples(): array {
		$rows = $this->catalog_rows();

		if ( array() === $rows ) {
			return array();
		}

		return self::panel_from_catalog( $rows['categories'], $rows['products'], $this->currency_symbol() );
	}

	/**
	 * Samples published categories, tags, and products.
	 *
	 * @since 1.0.6
	 *
	 * @return array{categories:array<int,array{name:string,count:int}>,products:array<int,array{name:string,price:float,attributes:array<string,string>}>}|array{}
	 */
	private function catalog_rows(): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$categories = array();

		foreach ( array( 'product_cat', 'product_tag' ) as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => true,
					'number'     => 12,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);

			if ( ! is_array( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				if ( ! $term instanceof \WP_Term || 'uncategorized' === $term->slug ) {
					continue;
				}

				$categories[] = array(
					'name'  => $this->sanitizer->sanitize( $term->name, 80 ),
					'count' => (int) $term->count,
				);
			}
		}

		uasort(
			$categories,
			static function ( array $left, array $right ): int {
				$left_arrival  = self::is_new_arrival_label( self::normalize_label( (string) ( $left['name'] ?? '' ) ) );
				$right_arrival = self::is_new_arrival_label( self::normalize_label( (string) ( $right['name'] ?? '' ) ) );

				if ( $left_arrival !== $right_arrival ) {
					return $left_arrival ? -1 : 1;
				}

				return ( (int) ( $right['count'] ?? 0 ) ) <=> ( (int) ( $left['count'] ?? 0 ) );
			}
		);

		$categories = array_values( $categories );

		$products = array();
		$ids      = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 24,
				'orderby' => 'popularity',
				'order'   => 'DESC',
				'return'  => 'ids',
			)
		);

		if ( ! is_array( $ids ) || array() === $ids ) {
			$ids = wc_get_products(
				array(
					'status'  => 'publish',
					'limit'   => 24,
					'orderby' => 'date',
					'order'   => 'DESC',
					'return'  => 'ids',
				)
			);
		}

		if ( is_array( $ids ) ) {
			foreach ( $ids as $id ) {
				$product = wc_get_product( (int) $id );

				if ( ! $product || ! $product->is_visible() ) {
					continue;
				}

				$attrs = array();

				foreach ( $product->get_attributes() as $attribute ) {
					if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'get_options' ) ) {
						continue;
					}

					$options = $attribute->get_options();

					if ( ! is_array( $options ) || array() === $options ) {
						continue;
					}

					$raw = $options[0];
					$val = '';

					if ( is_numeric( $raw ) && taxonomy_exists( $attribute->get_name() ) ) {
						$term = get_term( (int) $raw, $attribute->get_name() );
						$val  = ( $term instanceof \WP_Term ) ? (string) $term->name : '';
					} else {
						$val = (string) $raw;
					}

					$val = $this->sanitizer->sanitize( $val, 40 );

					if ( '' === $val ) {
						continue;
					}

					$attrs[ $attribute->get_name() ] = $val;

					if ( count( $attrs ) >= 2 ) {
						break;
					}
				}

				$price = (float) $product->get_price();

				$products[] = array(
					'name'       => $this->sanitizer->sanitize( $product->get_name(), 80 ),
					'price'      => $price > 0 ? $price : 0.0,
					'attributes' => $attrs,
				);
			}
		}

		return array(
			'categories' => $categories,
			'products'   => $products,
		);
	}

	/**
	 * Category names first, then short product names, then one real price phrase.
	 *
	 * @since 1.0.6
	 *
	 * @param array<int,array{name?:string,count?:int}>                                               $categories Categories and tags.
	 * @param array<int,array{name?:string,price?:float|int|string,attributes?:array<string,string>}> $products   Products.
	 * @param string                                                                                  $currency   Currency symbol.
	 * @return string[]
	 */
	private static function panel_from_catalog( array $categories, array $products, string $currency ): array {
		$phrases = array();
		$seen    = array();

		foreach ( $categories as $category ) {
			$label = self::chip_label( isset( $category['name'] ) ? (string) $category['name'] : '' );

			if ( '' === $label || self::looks_like_duplicate( self::normalize_label( $label ), $seen ) ) {
				continue;
			}

			self::push_unique( $phrases, $seen, $label );

			if ( count( $phrases ) >= 4 ) {
				break;
			}
		}

		foreach ( $products as $product ) {
			$label = self::chip_label( isset( $product['name'] ) ? (string) $product['name'] : '' );

			if ( '' === $label || self::looks_like_duplicate( self::normalize_label( $label ), $seen ) ) {
				continue;
			}

			self::push_unique( $phrases, $seen, $label );

			if ( count( $phrases ) >= 5 ) {
				break;
			}
		}

		$price = self::price_example( $categories, $products, $currency );

		if ( '' !== $price ) {
			self::push_unique( $phrases, $seen, $price );
		}

		return array_slice( $phrases, 0, self::PANEL_MAX );
	}

	/**
	 * Keeps a chip short enough to tap. Drops the tail after a comma or long dash.
	 *
	 * @since 1.0.6
	 *
	 * @param string $value Raw catalog name.
	 * @return string
	 */
	private static function chip_label( string $value ): string {
		$value = trim( wp_strip_all_tags( $value ) );
		$value = preg_replace( '/\s+/u', ' ', $value ) ?? $value;
		$parts = preg_split( '/\s+[–—-]\s+|,/', $value );
		$value = is_array( $parts ) && isset( $parts[0] ) ? trim( (string) $parts[0] ) : $value;
		$words = preg_split( '/\s+/u', $value );
		$words = is_array( $words ) ? $words : array();

		if ( count( $words ) > 5 ) {
			$value = implode( ' ', array_slice( $words, 0, 5 ) );
		}

		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) && mb_strlen( $value ) > 42 ) {
			$value = rtrim( mb_substr( $value, 0, 42 ) );
		} elseif ( strlen( $value ) > 42 ) {
			$value = rtrim( substr( $value, 0, 42 ) );
		}

		return trim( $value, " \t\n\r\0\x0B\"'" );
	}

	/**
	 * Store currency symbol for price examples.
	 *
	 * @since 0.16.2
	 *
	 * @return string
	 */
	private function currency_symbol(): string {
		if ( function_exists( 'get_woocommerce_currency_symbol' ) ) {
			$symbol = html_entity_decode( (string) get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
			$symbol = trim( wp_strip_all_tags( $symbol ) );

			if ( '' !== $symbol ) {
				return $symbol;
			}
		}

		return '$';
	}

	/**
	 * Example cache lifetime.
	 *
	 * @since 0.16.2
	 *
	 * @return int
	 */
	private function ttl(): int {
		$hours = max( 1, min( 168, $this->settings->get_int( 'search_intent_cache_hours', 6 ) ) );

		return $hours * HOUR_IN_SECONDS;
	}

	/**
	 * @param mixed $list  Raw list.
	 * @param int   $limit Maximum phrases.
	 * @return string[]
	 */
	private function sanitize_list( mixed $list, int $limit = self::MAX ): array {
		if ( ! is_array( $list ) ) {
			return array();
		}

		$limit = max( 1, $limit );
		$out   = array();

		foreach ( $list as $row ) {
			$text = $this->sanitizer->sanitize( is_string( $row ) ? $row : '', 120 );

			if ( '' === $text ) {
				continue;
			}

			$out[] = $text;

			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * @param string $name Catalog label.
	 * @return string
	 */
	private static function show_me( string $name ): string {
		/* translators: %s: category or product label from the store catalog */
		return sprintf( __( 'Show me %s', 'woassistcart-ai' ), $name );
	}

	/**
	 * @param string $name Catalog label.
	 * @return string
	 */
	private static function find_me( string $name ): string {
		/* translators: %s: category or product label from the store catalog */
		return sprintf( __( 'Find %s', 'woassistcart-ai' ), $name );
	}

	/**
	 * @param string $value Raw name.
	 * @return string
	 */
	private static function normalize_label( string $value ): string {
		$value = trim( wp_strip_all_tags( $value ) );
		$value = preg_replace( '/\s+/u', ' ', $value ) ?? $value;
		$value = trim( $value, " \t\n\r\0\x0B\"'" );

		if ( '' === $value ) {
			return '';
		}

		if ( function_exists( 'mb_strtolower' ) ) {
			$lower = mb_strtolower( $value );
		} else {
			$lower = strtolower( $value );
		}

		return $lower;
	}

	/**
	 * @param array<string,string> $attrs Attribute map.
	 * @param string               $name  Product name.
	 * @return string
	 */
	private static function pick_attribute_phrase( array $attrs, string $name ): string {
		$preferred = array( 'color', 'colour', 'brand' );

		foreach ( $attrs as $attr_key => $value ) {
			$attr_key = strtolower( (string) $attr_key );
			$value    = self::normalize_label( (string) $value );

			if ( '' === $value ) {
				continue;
			}

			$matched = false;

			foreach ( $preferred as $needle ) {
				if ( $attr_key === $needle || false !== strpos( $attr_key, $needle ) ) {
					$matched = true;
					break;
				}
			}

			if ( ! $matched ) {
				continue;
			}

			if ( false !== strpos( $name, $value ) ) {
				return $name;
			}

			return trim( $value . ' ' . $name );
		}

		return '';
	}

	/**
	 * @param array<int,array{name?:string,count?:int}>                                               $categories Categories.
	 * @param array<int,array{name?:string,price?:float|int|string,attributes?:array<string,string>}> $products   Products.
	 * @param string                                                                                  $currency   Symbol.
	 * @return string
	 */
	private static function price_example( array $categories, array $products, string $currency ): string {
		$prices = array();

		foreach ( $products as $product ) {
			$price = isset( $product['price'] ) ? (float) $product['price'] : 0.0;

			if ( $price > 0 ) {
				$prices[] = $price;
			}
		}

		if ( count( $prices ) < 2 ) {
			return '';
		}

		sort( $prices );
		$median = $prices[ (int) floor( ( count( $prices ) - 1 ) / 2 ) ];
		$bucket = self::round_price_bucket( $median );

		if ( $bucket <= 0 ) {
			return '';
		}

		$under = 0;

		foreach ( $prices as $price ) {
			if ( $price <= $bucket ) {
				++$under;
			}
		}

		if ( $under < 1 ) {
			return '';
		}

		$formatted = self::format_money( $bucket, $currency );
		$category  = '';

		if ( isset( $categories[0]['name'] ) ) {
			$category = self::normalize_label( (string) $categories[0]['name'] );
		}

		if ( '' !== $category ) {
			/* translators: 1: category label, 2: formatted price */
			return sprintf( __( 'Find %1$s under %2$s', 'woassistcart-ai' ), $category, $formatted );
		}

		/* translators: %s: formatted price */
		return sprintf( __( 'Show me products under %s', 'woassistcart-ai' ), $formatted );
	}

	/**
	 * @param float $median Median price.
	 * @return float
	 */
	private static function round_price_bucket( float $median ): float {
		$thresholds = array( 25, 50, 75, 100, 150, 200, 250, 300, 500, 750, 1000, 1500, 2000, 5000 );

		foreach ( $thresholds as $threshold ) {
			if ( $median <= $threshold ) {
				return (float) $threshold;
			}
		}

		return (float) ( (int) ceil( $median / 100 ) * 100 );
	}

	/**
	 * @param float  $amount Amount.
	 * @param string $symbol Symbol.
	 * @return string
	 */
	private static function format_money( float $amount, string $symbol ): string {
		$symbol = trim( wp_strip_all_tags( $symbol ) );

		if ( '' === $symbol ) {
			$symbol = '$';
		}

		if ( abs( $amount - round( $amount ) ) < 0.001 ) {
			return $symbol . (string) (int) round( $amount );
		}

		return $symbol . number_format( $amount, 2, '.', '' );
	}

	/**
	 * @param string[] $phrases Phrases.
	 * @param array<string,bool> $seen Seen map.
	 * @param string $phrase Phrase.
	 * @return void
	 */
	private static function push_unique( array &$phrases, array &$seen, string $phrase ): void {
		$phrase = trim( $phrase );

		if ( '' === $phrase ) {
			return;
		}

		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $phrase ) : strtolower( $phrase );

		if ( isset( $seen[ $key ] ) ) {
			return;
		}

		$seen[ $key ] = true;
		$phrases[]    = $phrase;
	}

	/**
	 * @param string             $name Candidate.
	 * @param array<string,bool> $seen Existing phrases.
	 * @return bool
	 */
	private static function looks_like_duplicate( string $name, array $seen ): bool {
		foreach ( array_keys( $seen ) as $phrase ) {
			$phrase = (string) $phrase;
			$hay    = $phrase;

			if ( preg_match( '/^(?:show me|find)\s+(.+?)(?:\s+under\s+.+)?$/iu', $phrase, $matches ) ) {
				$hay = (string) $matches[1];
			}

			if ( $hay === $name || false !== strpos( $hay, $name ) || false !== strpos( $name, $hay ) ) {
				return true;
			}
		}

		return false;
	}
}
