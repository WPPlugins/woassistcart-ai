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
		$original = strtolower( trim( $text ) );
		$working  = $original;

		if ( '' === $working ) {
			return new Search_Criteria();
		}

		$min          = null;
		$max          = null;
		$around       = null;
		$stock        = '';
		$on_sale      = false;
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

		if ( preg_match( '/\bon sale\b/i', $working ) ) {
			$on_sale = true;
			$working = preg_replace( '/\bon sale\b/i', ' ', $working ) ?? $working;
		}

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

			$kept[] = self::ALIASES[ $token ] ?? $token;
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
			'relevance',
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
			$gender
		);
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
