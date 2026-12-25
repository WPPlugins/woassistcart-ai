<?php
/**
 * Visible search-filter chips from a shopper phrase.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Language\Shopper_Copy;

defined( 'ABSPATH' ) || exit;

/**
 * Turns parsed catalog filters into removable chips. Never invents products.
 *
 * @since 1.0.45
 */
final class Search_Filter_Chips {

	/**
	 * Parser.
	 *
	 * @since 1.0.45
	 * @var Intent_Extractor
	 */
	private Intent_Extractor $extractor;

	/**
	 * Constructor.
	 *
	 * @since 1.0.45
	 *
	 * @param Intent_Extractor|null $extractor Parser.
	 */
	public function __construct( ?Intent_Extractor $extractor = null ) {
		$this->extractor = $extractor ?? new Intent_Extractor();
	}

	/**
	 * Chips for one shopper search.
	 *
	 * @since 1.0.45
	 *
	 * @param string              $query    Original shopper phrase.
	 * @param array<string,mixed> $criteria Criteria used for the search.
	 * @param string              $language Language code.
	 * @return array<int,array{id:string,label:string,query:string}>
	 */
	public function chips( string $query, array $criteria, string $language = '' ): array {
		$query    = trim( $query );
		$language = Language_Catalog::sanitize_code( $language );
		$language = '' !== $language ? $language : Language_Catalog::DEFAULT_CODE;

		if ( '' === $query ) {
			return array();
		}

		$extracted = $this->extractor->extract( $query );
		$chips     = array();

		$color = $this->attribute_term( $extracted->attributes, array( 'pa_color', 'color', 'pa_colour', 'colour' ) );

		if ( '' !== $color ) {
			$chips[] = $this->chip( 'color', $this->pretty( $color ), $query, $language );
		}

		$size = $this->attribute_term( $extracted->attributes, array( 'pa_size', 'size' ) );

		if ( '' !== $size ) {
			$chips[] = $this->chip(
				'size',
				Shopper_Copy::get( $language, 'filter_size', strtoupper( $size ) ),
				$query,
				$language
			);
		}

		if ( null !== $extracted->max_price ) {
			$chips[] = $this->chip(
				'max_price',
				Shopper_Copy::get( $language, 'filter_under', $this->money( $extracted->max_price ) ),
				$query,
				$language
			);
		}

		if ( null !== $extracted->min_price ) {
			$chips[] = $this->chip(
				'min_price',
				Shopper_Copy::get( $language, 'filter_over', $this->money( $extracted->min_price ) ),
				$query,
				$language
			);
		}

		if ( null !== $extracted->price_around ) {
			$chips[] = $this->chip(
				'price_around',
				Shopper_Copy::get( $language, 'filter_around', $this->money( $extracted->price_around ) ),
				$query,
				$language
			);
		}

		if ( 'instock' === $extracted->stock_status ) {
			$chips[] = $this->chip( 'stock', Shopper_Copy::get( $language, 'filter_in_stock' ), $query, $language );
		} elseif ( 'outofstock' === $extracted->stock_status ) {
			$chips[] = $this->chip( 'stock', Shopper_Copy::get( $language, 'filter_out_of_stock' ), $query, $language );
		}

		if ( $extracted->on_sale ) {
			$chips[] = $this->chip( 'on_sale', Shopper_Copy::get( $language, 'filter_on_sale' ), $query, $language );
		}

		if ( $extracted->featured ) {
			$chips[] = $this->chip( 'featured', Shopper_Copy::get( $language, 'filter_featured' ), $query, $language );
		}

		if ( '' !== $extracted->gender ) {
			$gender_key = 'kids' === $extracted->gender ? 'filter_kids' : ( 'women' === $extracted->gender ? 'filter_women' : 'filter_men' );
			$chips[]    = $this->chip( 'gender', Shopper_Copy::get( $language, $gender_key ), $query, $language );
		}

		$category = isset( $criteria['category'] ) ? sanitize_title( (string) $criteria['category'] ) : '';

		if ( '' === $category ) {
			$category = $extracted->category_slug;
		}

		if ( '' !== $category ) {
			$chips[] = $this->chip( 'category', $this->category_label( $category ), $query, $language, $category );
		}

		foreach ( $extracted->attributes as $taxonomy => $term ) {
			$taxonomy = sanitize_key( (string) $taxonomy );
			$term     = sanitize_title( (string) $term );

			if ( '' === $taxonomy || '' === $term ) {
				continue;
			}

			if ( in_array( $taxonomy, array( 'pa_color', 'color', 'pa_colour', 'colour', 'pa_size', 'size' ), true ) ) {
				continue;
			}

			$chips[] = $this->chip( 'attr:' . $taxonomy, $this->pretty( $term ), $query, $language, $term );
		}

		return array_slice( $chips, 0, 8 );
	}

	/**
	 * Builds one chip with the phrase that remains after removing it.
	 *
	 * @since 1.0.45
	 *
	 * @param string $id       Chip id.
	 * @param string $label    Visible label.
	 * @param string $query    Original phrase.
	 * @param string $language Language code.
	 * @param string $token    Extra token to strip.
	 * @return array{id:string,label:string,query:string}
	 */
	private function chip( string $id, string $label, string $query, string $language, string $token = '' ): array {
		unset( $language );

		return array(
			'id'    => $id,
			'label' => $label,
			'query' => $this->without( $query, $id, $token ),
		);
	}

	/**
	 * Shopper phrase with one filter removed.
	 *
	 * @since 1.0.45
	 *
	 * @param string $query Original phrase.
	 * @param string $id    Chip id.
	 * @param string $token Extra token.
	 * @return string
	 */
	public function without( string $query, string $id, string $token = '' ): string {
		$working = $query;

		if ( 'max_price' === $id ) {
			$working = $this->strip_patterns(
				$working,
				array(
					'/\b(?:under|below|less than|upto|up to|max(?:imum)?)\s*\$?\s*[0-9]+(?:[.,][0-9]{1,2})?/i',
					'/\b(?:budget(?:\s+of)?|within)\s*\$?\s*[0-9]+(?:[.,][0-9]{1,2})?/i',
					'/\$\s*[0-9]+(?:[.,][0-9]{1,2})?\s*(?:or less|and under)/i',
					'/(?:বাজেট|মধ্যে)\s*\$?\s*[0-9]+(?:[.,][0-9]{1,2})?|[0-9]+(?:[.,][0-9]{1,2})?\s*(?:ডলারের মধ্যে|টাকার মধ্যে)/u',
					'/(?:between|from)\s*\$?\s*[0-9]+(?:[.,][0-9]{1,2})?\s*(?:and|to|-)\s*\$?\s*[0-9]+(?:[.,][0-9]{1,2})?/i',
				)
			);
			$min = $this->extractor->extract( $query )->min_price;
			if ( null !== $min && ! preg_match( '/\b(?:over|above|more than|at least|min(?:imum)?)\b/i', $working ) ) {
				$working .= ' over ' . $this->plain_amount( $min );
			}
		} elseif ( 'min_price' === $id ) {
			$working = $this->strip_patterns(
				$working,
				array(
					'/\b(?:over|above|more than|at least|min(?:imum)?)\s*\$?\s*[0-9]+(?:[.,][0-9]{1,2})?/i',
					'/(?:between|from)\s*\$?\s*[0-9]+(?:[.,][0-9]{1,2})?\s*(?:and|to|-)\s*\$?\s*[0-9]+(?:[.,][0-9]{1,2})?/i',
				)
			);
			$max = $this->extractor->extract( $query )->max_price;
			if ( null !== $max && ! preg_match( '/\b(?:under|below|less than|upto|up to|max(?:imum)?)\b/i', $working ) ) {
				$working .= ' under ' . $this->plain_amount( $max );
			}
		} elseif ( 'price_around' === $id ) {
			$working = $this->strip_patterns(
				$working,
				array( '/\b(?:around|about|approx(?:imately)?)\s*\$?\s*[0-9]+(?:[.,][0-9]{1,2})?/i' )
			);
		} elseif ( 'stock' === $id ) {
			$working = $this->strip_patterns(
				$working,
				array(
					'/\bin stock\b/i',
					'/\b(?:out of stock|unavailable)\b/i',
				)
			);
		} elseif ( 'on_sale' === $id ) {
			$working = $this->strip_patterns(
				$working,
				array(
					'/\b(?:what(?:\'s|s| is)?\s+)?on sale\b/iu',
					'/\b(?:sale|sales)\s+(?:items?|products?)\b/iu',
					'/\b(?:discounted|discounts?|clearance)\b/iu',
					'/(?:^|\s)(?:sale|sales)(?=\s|$)/iu',
					'/সেলে?র?|ছাড়ে?র?|ছাড়ে?র?/u',
				)
			);
		} elseif ( 'featured' === $id ) {
			$working = $this->strip_patterns(
				$working,
				array(
					'/\bfeatured(?:\s+(?:items?|products?))?\b/iu',
					'/ফিচার্ড/u',
				)
			);
		} elseif ( 'color' === $id ) {
			$working = $this->strip_patterns(
				$working,
				array(
					'/\b(?:black|white|red|blue|green|yellow|brown|pink|grey|gray|navy|purple|orange|beige|silver|gold)\b/i',
					'/\b(?:colou?r)\b/i',
				)
			);
		} elseif ( 'size' === $id ) {
			$working = $this->strip_patterns(
				$working,
				array(
					'/\bsize\s*[:#-]?\s*[a-z0-9]+\b/i',
					'/\b(?:xxxs|xxs|xs|small|medium|large|xxxl|xxl|xl|2xl|3xl|one size|onesize)\b/i',
				)
			);
		} elseif ( 'gender' === $id ) {
			$working = $this->strip_patterns(
				$working,
				array( '/\b(?:for\s+)?(?:men|mens|man|male|women|womens|woman|female|ladies|kids|kid|children|child|boys|girls)\'?s?\b/i' )
			);
		} elseif ( 'category' === $id ) {
			$label   = $this->category_label( $token );
			$working = $this->strip_token( $working, $token );
			$working = $this->strip_token( $working, $label );
			$working = $this->strip_token( $working, str_replace( '-', ' ', $token ) );
		} elseif ( str_starts_with( $id, 'attr:' ) ) {
			$working = $this->strip_token( $working, $token );
			$working = $this->strip_token( $working, str_replace( '-', ' ', $token ) );
		}

		$working = trim( preg_replace( '/\s+/u', ' ', $working ) ?? $working );
		$working = trim( $working, " \t\n\r\0\x0B,.-" );

		return '' !== $working ? $working : 'products';
	}

	/**
	 * First matching attribute term.
	 *
	 * @since 1.0.45
	 *
	 * @param array<string,string> $attributes Attributes.
	 * @param string[]             $keys       Candidate keys.
	 * @return string
	 */
	private function attribute_term( array $attributes, array $keys ): string {
		foreach ( $keys as $key ) {
			if ( isset( $attributes[ $key ] ) && '' !== (string) $attributes[ $key ] ) {
				return sanitize_title( (string) $attributes[ $key ] );
			}
		}

		return '';
	}

	/**
	 * Removes regex matches from a phrase.
	 *
	 * @since 1.0.45
	 *
	 * @param string   $text     Phrase.
	 * @param string[] $patterns Patterns.
	 * @return string
	 */
	private function strip_patterns( string $text, array $patterns ): string {
		foreach ( $patterns as $pattern ) {
			$text = preg_replace( $pattern, ' ', $text ) ?? $text;
		}

		return $text;
	}

	/**
	 * Removes one token or phrase.
	 *
	 * @since 1.0.45
	 *
	 * @param string $text  Phrase.
	 * @param string $token Token.
	 * @return string
	 */
	private function strip_token( string $text, string $token ): string {
		$token = trim( $token );

		if ( '' === $token ) {
			return $text;
		}

		$quoted = preg_quote( $token, '/' );

		return preg_replace( '/\b' . $quoted . '\b/iu', ' ', $text ) ?? $text;
	}

	/**
	 * Store-formatted money.
	 *
	 * @since 1.0.45
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private function money( float $amount ): string {
		if ( function_exists( 'wc_price' ) ) {
			return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
		}

		return $this->plain_amount( $amount );
	}

	/**
	 * Plain amount for a rewritten query.
	 *
	 * @since 1.0.45
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private function plain_amount( float $amount ): string {
		return rtrim( rtrim( number_format( $amount, 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * Human category name.
	 *
	 * @since 1.0.45
	 *
	 * @param string $slug Category slug.
	 * @return string
	 */
	private function category_label( string $slug ): string {
		if ( function_exists( 'get_term_by' ) ) {
			$term = get_term_by( 'slug', $slug, 'product_cat' );

			if ( $term instanceof \WP_Term && '' !== $term->name ) {
				return $term->name;
			}
		}

		return $this->pretty( $slug );
	}

	/**
	 * Title-cases a slug.
	 *
	 * @since 1.0.45
	 *
	 * @param string $value Slug or term.
	 * @return string
	 */
	private function pretty( string $value ): string {
		$value = str_replace( array( '-', '_' ), ' ', $value );

		return ucwords( $value );
	}
}
