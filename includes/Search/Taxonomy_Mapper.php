<?php
/**
 * Maps parsed intent onto live WooCommerce taxonomies.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\DTO\Search_Criteria;

defined( 'ABSPATH' ) || exit;

/**
 * Binds colour, size, category and gender tokens to terms that exist on this store.
 *
 * Unknown taxonomies and terms are dropped so they cannot widen a query.
 * When WooCommerce is unavailable (unit tests), injected catalogs are used;
 * with no catalog the extracted attributes pass through unchanged.
 *
 * @since 0.13.0
 */
final class Taxonomy_Mapper {

	/**
	 * Optional taxonomy => slug => name map for tests.
	 *
	 * @since 0.13.0
	 * @var array<string,array<string,string>>|null
	 */
	private ?array $catalog;

	/**
	 * Constructor.
	 *
	 * @since 0.13.0
	 *
	 * @param array<string,array<string,string>>|null $catalog Optional slug catalog.
	 */
	public function __construct( ?array $catalog = null ) {
		$this->catalog = $catalog;
	}

	/**
	 * Maps criteria onto live terms.
	 *
	 * @since 0.13.0
	 *
	 * @param Search_Criteria $criteria Criteria.
	 * @return Search_Criteria
	 */
	public function map( Search_Criteria $criteria ): Search_Criteria {
		$mapped = apply_filters( 'woassistcart_ai_search_parsed_intent', $criteria->to_array(), $criteria );
		$mapped = is_array( $mapped ) ? $mapped : $criteria->to_array();

		$attributes  = $this->map_attributes( $criteria->attributes );
		$preferences = $criteria->preferences;
		$query       = $criteria->query;
		$category    = $criteria->category_slug;
		$category_id = $criteria->category_id;
		$tags        = $criteria->tags;

		foreach ( $criteria->attributes as $taxonomy => $term ) {
			if ( isset( $attributes[ $taxonomy ] ) ) {
				continue;
			}

			$token = str_replace( '-', ' ', sanitize_title( (string) $term ) );

			if ( 2 < strlen( $token ) && ! in_array( $token, $preferences, true ) ) {
				$query .= ' ' . $token;
			}
		}

		if ( '' === $category && 0 === $category_id ) {
			$matched = $this->match_category( $query );

			if ( is_array( $matched ) ) {
				$category    = $matched['slug'];
				$category_id = $matched['id'];
				$query       = $this->strip_matched_tokens( $query, $matched['tokens'] );
			}
		}

		if ( '' !== $criteria->gender && '' === $category ) {
			$matched = $this->match_category( $criteria->gender );

			if ( is_array( $matched ) ) {
				$category    = $matched['slug'];
				$category_id = $matched['id'];
			}
		}

		$query = trim( preg_replace( '/\s+/', ' ', $query ) ?? $query );
		$query = substr( $query, 0, Search_Criteria::MAX_QUERY );

		$result = $criteria->with(
			array(
				'query'        => $query,
				'category_slug'=> $category,
				'category_id'  => $category_id,
				'attributes'   => $attributes,
				'tags'         => $tags,
				'preferences'  => array_values( array_unique( $preferences ) ),
			)
		);

		/**
		 * Filters mapped search criteria before WooCommerce runs.
		 *
		 * @since 0.13.0
		 *
		 * @param Search_Criteria $result   Mapped criteria.
		 * @param Search_Criteria $criteria Original criteria.
		 */
		$filtered = apply_filters( 'woassistcart_ai_search_criteria', $result, $criteria );

		return $filtered instanceof Search_Criteria ? $filtered : $result;
	}

	/**
	 * Keeps attribute filters that exist on this store.
	 *
	 * @since 0.13.0
	 *
	 * @param array<string,string> $attributes Attribute map.
	 * @return array<string,string>
	 */
	private function map_attributes( array $attributes ): array {
		if ( array() === $attributes ) {
			return array();
		}

		$out = array();

		foreach ( $attributes as $taxonomy => $term ) {
			$taxonomy = $this->normalize_attribute_taxonomy( (string) $taxonomy );
			$slug     = sanitize_title( (string) $term );

			if ( '' === $taxonomy || '' === $slug ) {
				continue;
			}

			if ( ! $this->taxonomy_known( $taxonomy ) ) {
				continue;
			}

			if ( ! $this->term_exists( $taxonomy, $slug ) ) {
				continue;
			}

			$out[ $taxonomy ] = $slug;
		}

		return $out;
	}

	/**
	 * Finds a category whose name or slug equals the query or a whole token.
	 *
	 * Substring hits such as "men" inside "women" or "top" inside "laptop"
	 * are ignored so a guessed category cannot empty the catalog.
	 *
	 * @since 0.13.0
	 *
	 * @param string $query Keyword.
	 * @return array{slug:string,id:int,tokens:string[]}|null
	 */
	private function match_category( string $query ): ?array {
		$needle = strtolower( trim( $query ) );

		if ( '' === $needle ) {
			return null;
		}

		$terms = $this->terms( 'product_cat' );

		if ( array() === $terms ) {
			return null;
		}

		foreach ( $terms as $slug => $name ) {
			$slug_l = strtolower( (string) $slug );
			$name_l = strtolower( (string) $name );

			if ( $slug_l === $needle || $name_l === $needle ) {
				return array(
					'slug'   => $slug_l,
					'id'     => $this->term_id( 'product_cat', $slug_l ),
					'tokens' => preg_split( '/\s+/', $needle ) ?: array( $needle ),
				);
			}
		}

		$tokens = preg_split( '/\s+/', $needle ) ?: array();
		$tokens = array_values(
			array_filter(
				$tokens,
				static fn( string $token ): bool => 2 < strlen( $token )
			)
		);

		$best = null;
		$hits = 0;

		foreach ( $terms as $slug => $name ) {
			$slug_l = strtolower( (string) $slug );
			$name_l = strtolower( (string) $name );
			$used   = array();

			foreach ( $tokens as $token ) {
				if ( $this->token_matches_term( $token, $slug_l, $name_l ) ) {
					$used[] = $token;
				}
			}

			$count = count( $used );

			if ( $count > $hits ) {
				$hits = $count;
				$best = array(
					'slug'   => sanitize_title( (string) $slug ),
					'id'     => $this->term_id( 'product_cat', (string) $slug ),
					'tokens' => $used,
				);
			}
		}

		if ( 0 === $hits || ! is_array( $best ) ) {
			return null;
		}

		// A long product title that happens to contain a category word is still
		// a name search, not a category browse.
		if ( ( count( $tokens ) - count( $best['tokens'] ) ) > 2 ) {
			return null;
		}

		return $best;
	}

	/**
	 * Whether a query token is the term slug/name or a delimited whole word.
	 *
	 * @since 0.13.1
	 *
	 * @param string $token Token.
	 * @param string $slug  Term slug.
	 * @param string $name  Term name.
	 * @return bool
	 */
	private function token_matches_term( string $token, string $slug, string $name ): bool {
		if ( $slug === $token || $name === $token ) {
			return true;
		}

		// Short adjectives such as "new" must not bind "new-arrivals".
		if ( 3 >= strlen( $token ) ) {
			return false;
		}

		$pattern = '/(?:^|[\s\-_])' . preg_quote( $token, '/' ) . '(?:$|[\s\-_])/i';

		return (bool) preg_match( $pattern, $slug ) || (bool) preg_match( $pattern, $name );
	}

	/**
	 * Removes category tokens from the keyword so WooCommerce does not AND
	 * the same word as both `s` and a category filter.
	 *
	 * @since 0.13.1
	 *
	 * @param string   $query  Keyword.
	 * @param string[] $tokens Matched tokens.
	 * @return string
	 */
	private function strip_matched_tokens( string $query, array $tokens ): string {
		$drop = array();

		foreach ( $tokens as $token ) {
			$token = strtolower( trim( (string) $token ) );

			if ( '' !== $token ) {
				$drop[ $token ] = true;
			}
		}

		if ( array() === $drop ) {
			return $query;
		}

		$parts = preg_split( '/\s+/', strtolower( trim( $query ) ) ) ?: array();
		$kept  = array();

		foreach ( $parts as $part ) {
			if ( ! isset( $drop[ $part ] ) ) {
				$kept[] = $part;
			}
		}

		return trim( implode( ' ', $kept ) );
	}

	/**
	 * Whether a taxonomy is known.
	 *
	 * @since 0.13.0
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return bool
	 */
	private function taxonomy_known( string $taxonomy ): bool {
		if ( is_array( $this->catalog ) ) {
			return isset( $this->catalog[ $taxonomy ] );
		}

		if ( ! function_exists( 'taxonomy_exists' ) ) {
			return true;
		}

		return taxonomy_exists( $taxonomy );
	}

	/**
	 * Whether a term slug exists on a taxonomy.
	 *
	 * @since 0.13.0
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Term slug.
	 * @return bool
	 */
	private function term_exists( string $taxonomy, string $slug ): bool {
		$terms = $this->terms( $taxonomy );

		if ( array() === $terms ) {
			return ! is_array( $this->catalog ) && ! function_exists( 'get_terms' );
		}

		foreach ( $terms as $term_slug => $name ) {
			if ( strtolower( (string) $term_slug ) === strtolower( $slug ) ) {
				return true;
			}

			if ( sanitize_title( (string) $name ) === $slug ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Term ID for a slug, or 0.
	 *
	 * @since 0.13.0
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Slug.
	 * @return int
	 */
	private function term_id( string $taxonomy, string $slug ): int {
		if ( function_exists( 'get_term_by' ) ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );

			if ( $term instanceof \WP_Term ) {
				return (int) $term->term_id;
			}
		}

		return 0;
	}

	/**
	 * Slug => name map for a taxonomy.
	 *
	 * @since 0.13.0
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<string,string>
	 */
	private function terms( string $taxonomy ): array {
		if ( is_array( $this->catalog ) ) {
			return isset( $this->catalog[ $taxonomy ] ) && is_array( $this->catalog[ $taxonomy ] )
				? $this->catalog[ $taxonomy ]
				: array();
		}

		if ( ! function_exists( 'get_terms' ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'number'     => 100,
			)
		);

		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}

		$out = array();

		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term ) {
				$out[ (string) $term->slug ] = (string) $term->name;
			}
		}

		return $out;
	}

	/**
	 * Normalizes an attribute key onto pa_*.
	 *
	 * @since 0.13.0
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

		if ( in_array( $key, array( 'product_cat', 'product_tag' ), true ) ) {
			return '';
		}

		return 'pa_' . $key;
	}
}
