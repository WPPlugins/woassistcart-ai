<?php
/**
 * Natural-language search intent extraction.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\DTO\Search_Criteria;

defined( 'ABSPATH' ) || exit;

/**
 * Converts common shopping phrases into structured search criteria.
 *
 * This is a deterministic helper, not a catalog. It never invents products.
 * The AI tool still supplies structured arguments; leftover keywords become
 * the WooCommerce search string.
 *
 * @since 0.3.0
 */
final class Intent_Extractor {

	/**
	 * Common colour words mapped to attribute slugs.
	 *
	 * @since 0.3.0
	 * @var array<string,string>
	 */
	private const COLORS = array(
		'black'  => 'black',
		'white'  => 'white',
		'red'    => 'red',
		'blue'   => 'blue',
		'green'  => 'green',
		'yellow' => 'yellow',
		'brown'  => 'brown',
		'pink'   => 'pink',
		'grey'   => 'grey',
		'gray'   => 'grey',
		'navy'   => 'navy',
		'purple' => 'purple',
		'orange' => 'orange',
		'beige'  => 'beige',
		'silver' => 'silver',
		'gold'   => 'gold',
	);

	/**
	 * Size tokens mapped to slugs.
	 *
	 * @since 0.3.0
	 * @var array<string,string>
	 */
	private const SIZES = array(
		'xxxs'       => 'xxxs',
		'xxs'        => 'xxs',
		'xs'         => 'xs',
		'small'      => 's',
		's'          => 's',
		'medium'     => 'm',
		'm'          => 'm',
		'large'      => 'l',
		'l'          => 'l',
		'xl'         => 'xl',
		'xxl'        => 'xxl',
		'xxxl'       => 'xxxl',
		'2xl'        => 'xxl',
		'3xl'        => 'xxxl',
		'one size'   => 'one-size',
		'onesize'    => 'one-size',
	);

	/**
	 * Soft preference tokens kept for ranking, not hard filters.
	 *
	 * @since 0.13.0
	 * @var string[]
	 */
	private const PREFERENCES = array(
		'comfortable',
		'cushioned',
		'lightweight',
		'waterproof',
		'breathable',
		'durable',
		'cheap',
		'affordable',
		'budget',
		'premium',
		'luxury',
	);

	/**
	 * Tokens that are never catalog keywords.
	 *
	 * @since 0.10.0
	 * @var string[]
	 */
	private const STOP = array(
		'a',
		'an',
		'the',
		'for',
		'with',
		'and',
		'or',
		'of',
		'to',
		'from',
		'i',
		'im',
		'me',
		'my',
		'we',
		'you',
		'need',
		'want',
		'looking',
		'buy',
		'get',
		'show',
		'find',
		'please',
		'some',
		'this',
		'that',
		'like',
		'size',
		'sizes',
		'colour',
		'color',
		'ami',
		'amake',
		'ekti',
		'akta',
		'khujchi',
		'khujtesi',
		'chai',
		'dao',
		'dekhao',
		'আমি',
		'একটি',
		'একটা',
		'খুঁজছি',
		'চাই',
		'দাও',
		'দেখাও',
		'পণ্য',
		'मुझे',
		'एक',
		'चाहिए',
		'दिखाओ',
		'खोज',
		'busco',
		'necesito',
		'quiero',
		'cherche',
		'cerco',
		'voglio',
		'procuro',
		'preciso',
	);

	/**
	 * Product-name aliases kept as catalog keywords.
	 *
	 * @since 0.15.1
	 * @var array<string,string>
	 */
	private const ALIASES = array(
		'tshirt'    => 't-shirt',
		'tshirts'   => 't-shirt',
		'tee'       => 't-shirt',
		'tees'      => 't-shirt',
		'teeshirt'  => 't-shirt',
		'tee-shirt' => 't-shirt',
		'পোলো'      => 'polo',
		'पोलो'      => 'polo',
	);

	/**
	 * Extracts structured filters from a natural-language request.
	 *
	 * @since 0.3.0
	 *
	 * @param string $text Customer request.
	 * @return Search_Criteria
	 */
	public function extract( string $text ): Search_Criteria {
		$original = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $text ), 'UTF-8' ) : strtolower( trim( $text ) );
		$working  = $original;

		if ( '' === $working ) {
			return new Search_Criteria();
		}

		$min          = null;
		$max          = null;
		$around       = null;
		$stock        = '';
		$on_sale      = false;
		$featured     = false;
		$orderby      = 'relevance';
		$include_oos  = false;
		$attributes   = array();
		$category     = '';
		$preferences  = array();
		$gender       = '';

		if ( preg_match( '/(?:between|from)\s*\$?\s*([0-9]+(?:[.,][0-9]{1,2})?)\s*(?:and|to|-)\s*\$?\s*([0-9]+(?:[.,][0-9]{1,2})?)/i', $working, $match ) ) {
			$min     = $this->to_price( $match[1] );
			$max     = $this->to_price( $match[2] );
			$working = str_replace( $match[0], ' ', $working );
		}

		if ( preg_match( '/\b(?:under|below|less than|upto|up to|max(?:imum)?)\s*\$?\s*([0-9]+(?:[.,][0-9]{1,2})?)/i', $working, $match ) ) {
			$max     = $this->to_price( $match[1] );
			$working = str_replace( $match[0], ' ', $working );
		}

		if ( null === $max && preg_match( '/\b(?:budget(?:\s+of)?|within)\s*\$?\s*([0-9]+(?:[.,][0-9]{1,2})?)/i', $working, $match ) ) {
			$max     = $this->to_price( $match[1] );
			$working = str_replace( $match[0], ' ', $working );
		}

		if ( null === $max && preg_match( '/(?:বাজেট|মধ্যে)\s*\$?\s*([0-9]+(?:[.,][0-9]{1,2})?)|([0-9]+(?:[.,][0-9]{1,2})?)\s*(?:ডলারের মধ্যে|টাকার মধ্যে)/u', $working, $match ) ) {
			$raw     = '' !== (string) ( $match[1] ?? '' ) ? $match[1] : ( $match[2] ?? '' );
			$max     = $this->to_price( (string) $raw );
			$working = str_replace( $match[0], ' ', $working );
		}

		if ( preg_match( '/\$\s*([0-9]+(?:[.,][0-9]{1,2})?)\s*(?:or less|and under)/i', $working, $match ) ) {
			$max     = $this->to_price( $match[1] );
			$working = str_replace( $match[0], ' ', $working );
		}

		if ( preg_match( '/\b(?:over|above|more than|at least|min(?:imum)?)\s*\$?\s*([0-9]+(?:[.,][0-9]{1,2})?)/i', $working, $match ) ) {
			$min     = $this->to_price( $match[1] );
			$working = str_replace( $match[0], ' ', $working );
		}

		if ( preg_match( '/\b(?:around|about|approx(?:imately)?)\s*\$?\s*([0-9]+(?:[.,][0-9]{1,2})?)/i', $working, $match ) ) {
			$around  = $this->to_price( $match[1] );
			$working = str_replace( $match[0], ' ', $working );
		}

		if ( preg_match( '/\bin stock\b/i', $working ) ) {
			$stock   = 'instock';
			$working = preg_replace( '/\bin stock\b/i', ' ', $working ) ?? $working;
		}

		if ( preg_match( '/\b(?:out of stock|unavailable)\b/i', $working ) ) {
			$stock       = 'outofstock';
			$include_oos = true;
			$working     = preg_replace( '/\b(?:out of stock|unavailable)\b/i', ' ', $working ) ?? $working;
		}

		$browse = $this->extract_browse( $working );
		$working  = $browse['text'];
		$on_sale  = $browse['on_sale'];
		$featured = $browse['featured'];
		$orderby  = $browse['orderby'];

		if ( preg_match( '/\b(?:for\s+)?(?:men|mens|man|male)\'?s?\b/i', $working, $match ) ) {
			$gender  = 'men';
			$working = str_replace( $match[0], ' ', $working );
		} elseif ( preg_match( '/\b(?:for\s+)?(?:women|womens|woman|female|ladies)\'?s?\b/i', $working, $match ) ) {
			$gender  = 'women';
			$working = str_replace( $match[0], ' ', $working );
		} elseif ( preg_match( '/\b(?:for\s+)?(?:kids|kid|children|child|boys|girls)\'?s?\b/i', $working, $match ) ) {
			$gender  = 'kids';
			$working = str_replace( $match[0], ' ', $working );
		}

		if ( preg_match( '/\bsize\s*[:#-]?\s*([a-z0-9]+)/i', $working, $match ) ) {
			$size = $this->normalize_size( $match[1] );

			if ( '' !== $size ) {
				$attributes['pa_size'] = $size;
			}

			$working = str_replace( $match[0], ' ', $working );
		}

		$tokens = preg_split( '/[\s,]+/', $working ) ?: array();
		$kept   = array();

		foreach ( $tokens as $token ) {
			$token = trim( $token, " \t\n\r\0\x0B.,!?" );

			if ( '' === $token || in_array( $token, self::STOP, true ) ) {
				continue;
			}

			if ( isset( self::COLORS[ $token ] ) ) {
				$attributes['pa_color'] = self::COLORS[ $token ];
				continue;
			}

			if ( isset( self::SIZES[ $token ] ) && ! isset( $attributes['pa_size'] ) && 1 < strlen( $token ) ) {
				$attributes['pa_size'] = self::SIZES[ $token ];
				continue;
			}

			if ( in_array( $token, self::PREFERENCES, true ) ) {
				$preferences[] = $token;
				continue;
			}

			$kept[] = isset( self::ALIASES[ $token ] ) && ! $this->is_category_token( $token )
				? self::ALIASES[ $token ]
				: $token;
		}

		$query = trim( implode( ' ', $kept ) );
		$query = substr( $query, 0, Search_Criteria::MAX_QUERY );
		$sku   = $this->maybe_sku( $query );

		return new Search_Criteria(
			$query,
			$category,
			0,
			$min,
			$max,
			$stock,
			$attributes,
			$orderby,
			'DESC',
			8,
			1,
			$on_sale,
			$sku,
			array(),
			'',
			array(),
			array_values( array_unique( $preferences ) ),
			$around,
			$include_oos,
			$gender,
			false,
			$featured
		);
	}

	/**
	 * Pulls sale, featured, best-seller and new-arrival browse intent.
	 *
	 * @since 1.0.8
	 *
	 * @param string $text Working request.
	 * @return array{text:string,on_sale:bool,featured:bool,orderby:string}
	 */
	private function extract_browse( string $text ): array {
		$on_sale  = false;
		$featured = false;
		$orderby  = 'relevance';
		$working  = $text;

		$sale_patterns = array(
			'/\b(?:what(?:\'s|s| is)?\s+)?on sale\b/iu',
			'/\b(?:sale|sales)\s+(?:items?|products?)\b/iu',
			'/\b(?:discounted|discounts?|clearance)\b/iu',
			'/(?:^|\s)(?:sale|sales)(?=\s|$)/iu',
			'/সেলে?র?|ছাড়ে?র?|ছাড়ে?র?/u',
			'/सेल|छूट/u',
			'/\b(?:ofertas?|rebajas?)\b/iu',
			'/\b(?:soldes?|promotions?)\b/iu',
			'/\b(?:angebote?|sale)\b/iu',
			'/セール|割引/u',
			'/打折|促销|特价/u',
		);

		foreach ( $sale_patterns as $pattern ) {
			if ( preg_match( $pattern, $working ) ) {
				$on_sale = true;
				$working = preg_replace( $pattern, ' ', $working ) ?? $working;
			}
		}

		$featured_patterns = array(
			'/\bfeatured(?:\s+(?:items?|products?))?\b/iu',
			'/ফিচার্ড/u',
			'/\b(?:destacados?|en vedette)\b/iu',
			'/おすすめ/u',
			'/精选/u',
		);

		foreach ( $featured_patterns as $pattern ) {
			if ( preg_match( $pattern, $working ) ) {
				$featured = true;
				$working  = preg_replace( $pattern, ' ', $working ) ?? $working;
			}
		}

		if ( preg_match( '/\b(?:best[\s-]?sellers?|best[\s-]?selling|popular(?:\s+products?)?)\b/iu', $working ) || preg_match( '/বেস্ট সেলার|জনপ্রিয়/u', $working ) ) {
			$orderby = 'popularity';
			$working = preg_replace( '/\b(?:best[\s-]?sellers?|best[\s-]?selling|popular(?:\s+products?)?)\b/iu', ' ', $working ) ?? $working;
			$working = preg_replace( '/বেস্ট সেলার|জনপ্রিয়/u', ' ', $working ) ?? $working;
		}

		if ( preg_match( '/\b(?:new arrivals?|new products?|what(?:\'s|s| is) new|newest(?:\s+products?)?)\b/iu', $working ) || preg_match( '/নতুন পণ্য|নতুন এসেছে/u', $working ) ) {
			$orderby = 'date';
			$working = preg_replace( '/\b(?:new arrivals?|new products?|what(?:\'s|s| is) new|newest(?:\s+products?)?)\b/iu', ' ', $working ) ?? $working;
			$working = preg_replace( '/নতুন পণ্য|নতুন এসেছে/u', ' ', $working ) ?? $working;
		}

		if ( $on_sale || $featured || 'relevance' !== $orderby ) {
			$working = preg_replace( '/\b(?:what(?:\'s|s)?|whats|is|are|any|all|items?|products?|show|please)\b/iu', ' ', $working ) ?? $working;
			$working = preg_replace( '/কি|আছে|পণ্য|দেখাও|দাও/u', ' ', $working ) ?? $working;
		}

		$working = trim( preg_replace( '/\s+/u', ' ', $working ) ?? $working );

		return array(
			'text'     => $working,
			'on_sale'  => $on_sale,
			'featured' => $featured,
			'orderby'  => $orderby,
		);
	}

	/**
	 * Whether a token is a live product category name or slug.
	 *
	 * Category browse must win over product-name aliases such as tshirts → t-shirt.
	 *
	 * @since 1.0.8
	 *
	 * @param string $token Query token.
	 * @return bool
	 */
	private function is_category_token( string $token ): bool {
		$token = strtolower( trim( $token ) );

		if ( '' === $token || ! function_exists( 'get_terms' ) ) {
			return false;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => 100,
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return false;
		}

		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			if ( strtolower( (string) $term->slug ) === $token || strtolower( (string) $term->name ) === $token ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Treats a single SKU-like token as a SKU filter.
	 *
	 * @since 0.10.0
	 *
	 * @param string $query Keyword remainder.
	 * @return string
	 */
	private function maybe_sku( string $query ): string {
		if ( 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9\-_]{1,62}$/', $query ) ) {
			return '';
		}

		if ( '' !== Catalog_Lexicon::gtin_from_query( $query ) ) {
			return '';
		}

		return preg_match( '/[0-9]/', $query ) ? $query : '';
	}

	/**
	 * Parses a numeric price token.
	 *
	 * @since 0.3.0
	 *
	 * @param string $raw Raw number.
	 * @return float|null
	 */
	private function to_price( string $raw ): ?float {
		$raw = str_replace( ',', '', $raw );

		if ( ! is_numeric( $raw ) ) {
			return null;
		}

		$price = (float) $raw;

		return ( is_finite( $price ) && 0 <= $price ) ? min( 100000000, $price ) : null;
	}

	/**
	 * Maps a size token onto a slug.
	 *
	 * @since 0.3.0
	 *
	 * @param string $raw Raw size.
	 * @return string
	 */
	private function normalize_size( string $raw ): string {
		$key = strtolower( $raw );

		if ( isset( self::SIZES[ $key ] ) ) {
			return self::SIZES[ $key ];
		}

		if ( preg_match( '/^[0-9]{1,3}$/', $key ) ) {
			return $key;
		}

		return sanitize_title( $raw );
	}
}
