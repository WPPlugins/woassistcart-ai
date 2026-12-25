<?php
/**
 * Live catalog vocabulary for typo and synonym rewrites.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Contracts\Cache_Interface;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrites shopper keywords onto terms that exist in this store.
 *
 * Corrections never invent a catalog word. A synonym is used only when the
 * mapped term is present on a published product, category, or tag.
 *
 * @since 1.0.9
 */
final class Catalog_Lexicon {

	/**
	 * Cache group.
	 *
	 * @since 1.0.9
	 * @var string
	 */
	private const CACHE_GROUP = 'catalog';

	/**
	 * Vocabulary TTL in seconds.
	 *
	 * @since 1.0.9
	 * @var int
	 */
	private const CACHE_TTL = 300;

	/**
	 * Built-in shopping synonym groups.
	 *
	 * @since 1.0.9
	 * @var array<int,string[]>
	 */
	private const BUILTIN = array(
		array( 't-shirt', 'tshirt', 't shirt', 'tee', 'tees', 'shirt', 'shirts' ),
		array( 'hoodie', 'hoodies', 'sweatshirt', 'sweatshirts' ),
		array( 'beanie', 'beanies', 'knit cap' ),
		array( 'sunglasses', 'sunglass', 'shades' ),
		array( 'pants', 'trousers', 'trouser' ),
		array( 'sneakers', 'trainers', 'trainer' ),
		array( 'headphones', 'headphone', 'earphones', 'earbuds', 'earphone' ),
		array( 'couch', 'sofa', 'settee' ),
		array( 'television', 'tv' ),
		array( 'cellphone', 'mobile', 'smartphone' ),
	);

	/**
	 * Settings.
	 *
	 * @since 1.0.9
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Cache.
	 *
	 * @since 1.0.9
	 * @var Cache_Interface
	 */
	private Cache_Interface $cache;

	/**
	 * Constructor.
	 *
	 * @since 1.0.9
	 *
	 * @param Settings        $settings Settings.
	 * @param Cache_Interface $cache    Cache.
	 */
	public function __construct( Settings $settings, Cache_Interface $cache ) {
		$this->settings = $settings;
		$this->cache    = $cache;
	}

	/**
	 * Cache salt so synonym edits do not reuse stale search ID lists.
	 *
	 * @since 1.0.9
	 *
	 * @return string
	 */
	public function cache_salt(): string {
		$payload = wp_json_encode(
			array(
				'typo'     => $this->typo_enabled(),
				'synonyms' => $this->synonyms_enabled(),
				'custom'   => $this->custom_lines(),
			)
		);

		return substr( md5( is_string( $payload ) ? $payload : '' ), 0, 8 );
	}

	/**
	 * Rewrites a keyword query onto live catalog terms.
	 *
	 * @since 1.0.9
	 *
	 * @param string $query Shopper keywords.
	 * @return string
	 */
	public function rewrite( string $query ): string {
		$query = trim( $query );

		if ( '' === $query || ( ! $this->typo_enabled() && ! $this->synonyms_enabled() ) ) {
			return $query;
		}

		$vocab  = $this->vocabulary();
		$tokens = preg_split( '/\s+/u', $this->lower( $query ) );
		$tokens = is_array( $tokens ) ? $tokens : array();
		$out    = array();

		foreach ( $tokens as $token ) {
			$token = trim( (string) $token, " \t\n\r\0\x0B.,!?;:\"'()[]" );

			if ( '' === $token ) {
				continue;
			}

			$out[] = $this->rewrite_token( $token, $vocab );
		}

		$rewritten = trim( implode( ' ', $out ) );

		return '' !== $rewritten ? $rewritten : $query;
	}

	/**
	 * Extracts a GTIN-like identifier from shopper text.
	 *
	 * @since 1.0.9
	 *
	 * @param string $query Query.
	 * @return string
	 */
	public static function gtin_from_query( string $query ): string {
		$query = trim( $query );

		if ( '' === $query ) {
			return '';
		}

		$digits = preg_replace( '/\D+/', '', $query );
		$digits = is_string( $digits ) ? $digits : '';
		$length = strlen( $digits );

		if ( ! in_array( $length, array( 8, 12, 13, 14 ), true ) ) {
			return '';
		}

		$compact = strtolower( preg_replace( '/[\s\-]+/', '', $query ) ?? '' );

		if ( $compact === $digits ) {
			return $digits;
		}

		if ( 1 === preg_match( '/\b(?:gtin|upc|ean|isbn|barcode)\b/i', $query ) ) {
			return $digits;
		}

		return '';
	}

	/**
	 * Whether typo correction is on.
	 *
	 * @since 1.0.9
	 *
	 * @return bool
	 */
	public function typo_enabled(): bool {
		return $this->settings->get_bool( 'search_typo_enabled', true );
	}

	/**
	 * Whether synonym expansion is on.
	 *
	 * @since 1.0.9
	 *
	 * @return bool
	 */
	public function synonyms_enabled(): bool {
		return $this->settings->get_bool( 'search_synonyms_enabled', true );
	}

	/**
	 * Corrects one token.
	 *
	 * @since 1.0.9
	 *
	 * @param string               $token Token.
	 * @param array<string,true>   $vocab Vocabulary set.
	 * @return string
	 */
	private function rewrite_token( string $token, array $vocab ): string {
		if ( isset( $vocab[ $token ] ) ) {
			return $token;
		}

		if ( $this->synonyms_enabled() ) {
			$mapped = $this->synonym_for( $token, $vocab );

			if ( '' !== $mapped ) {
				return $mapped;
			}
		}

		if ( $this->typo_enabled() ) {
			$fixed = $this->typo_for( $token, $vocab );

			if ( '' !== $fixed ) {
				return $fixed;
			}
		}

		return $token;
	}

	/**
	 * Maps a synonym onto a catalog term.
	 *
	 * @since 1.0.9
	 *
	 * @param string             $token Token.
	 * @param array<string,true> $vocab Vocabulary.
	 * @return string
	 */
	private function synonym_for( string $token, array $vocab ): string {
		foreach ( $this->groups() as $group ) {
			if ( ! in_array( $token, $group, true ) ) {
				continue;
			}

			foreach ( $group as $candidate ) {
				if ( $candidate !== $token && isset( $vocab[ $candidate ] ) ) {
					return $candidate;
				}
			}
		}

		return '';
	}

	/**
	 * Closest unique catalog word for a misspelling.
	 *
	 * @since 1.0.9
	 *
	 * @param string             $token Token.
	 * @param array<string,true> $vocab Vocabulary.
	 * @return string
	 */
	private function typo_for( string $token, array $vocab ): string {
		$length = strlen( $token );

		if ( $length < 4 || 1 !== preg_match( '/^[a-z0-9\-]+$/', $token ) ) {
			return '';
		}

		$max      = $length >= 6 ? 2 : 1;
		$best     = '';
		$best_d   = $max + 1;
		$ties     = 0;

		foreach ( array_keys( $vocab ) as $word ) {
			$word = (string) $word;

			if ( strlen( $word ) < 4 || 1 !== preg_match( '/^[a-z0-9\-]+$/', $word ) ) {
				continue;
			}

			if ( abs( strlen( $word ) - $length ) > $max ) {
				continue;
			}

			if ( 4 === $length && $word[0] !== $token[0] ) {
				continue;
			}

			$distance = $this->distance( $token, $word );

			if ( $distance < 1 || $distance > $max ) {
				continue;
			}

			if ( $distance < $best_d ) {
				$best   = $word;
				$best_d = $distance;
				$ties   = 1;
			} elseif ( $distance === $best_d ) {
				++$ties;
			}
		}

		return 1 === $ties ? $best : '';
	}

	/**
	 * Damerau-Levenshtein distance for short ASCII tokens.
	 *
	 * @since 1.0.9
	 *
	 * @param string $left  Left token.
	 * @param string $right Right token.
	 * @return int
	 */
	private function distance( string $left, string $right ): int {
		$a = strlen( $left );
		$b = strlen( $right );

		if ( 0 === $a ) {
			return $b;
		}

		if ( 0 === $b ) {
			return $a;
		}

		$rows = array();

		for ( $i = 0; $i <= $a; $i++ ) {
			$rows[ $i ]    = array();
			$rows[ $i ][0] = $i;
		}

		for ( $j = 0; $j <= $b; $j++ ) {
			$rows[0][ $j ] = $j;
		}

		for ( $i = 1; $i <= $a; $i++ ) {
			for ( $j = 1; $j <= $b; $j++ ) {
				$cost = $left[ $i - 1 ] === $right[ $j - 1 ] ? 0 : 1;
				$rows[ $i ][ $j ] = min(
					$rows[ $i - 1 ][ $j ] + 1,
					$rows[ $i ][ $j - 1 ] + 1,
					$rows[ $i - 1 ][ $j - 1 ] + $cost
				);

				if ( $i > 1 && $j > 1 && $left[ $i - 1 ] === $right[ $j - 2 ] && $left[ $i - 2 ] === $right[ $j - 1 ] ) {
					$rows[ $i ][ $j ] = min( $rows[ $i ][ $j ], $rows[ $i - 2 ][ $j - 2 ] + 1 );
				}
			}
		}

		return (int) $rows[ $a ][ $b ];
	}

	/**
	 * Built-in plus merchant synonym groups.
	 *
	 * @since 1.0.9
	 *
	 * @return array<int,string[]>
	 */
	private function groups(): array {
		$groups = self::BUILTIN;

		foreach ( $this->custom_lines() as $line ) {
			$parts = preg_split( '/[,=]+/', $line );
			$parts = is_array( $parts ) ? $parts : array();
			$group = array();

			foreach ( $parts as $part ) {
				$part = $this->lower( trim( (string) $part ) );

				if ( '' !== $part && ! in_array( $part, $group, true ) ) {
					$group[] = $part;
				}
			}

			if ( count( $group ) >= 2 ) {
				$groups[] = $group;
			}
		}

		return $groups;
	}

	/**
	 * Merchant synonym lines.
	 *
	 * @since 1.0.9
	 *
	 * @return string[]
	 */
	private function custom_lines(): array {
		$stored = $this->settings->get( 'search_synonyms', array() );

		if ( is_string( $stored ) ) {
			$stored = preg_split( '/\r\n|\r|\n/', $stored );
		}

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();

		foreach ( $stored as $line ) {
			$line = trim( (string) $line );

			if ( '' !== $line ) {
				$out[] = $line;
			}
		}

		return $out;
	}

	/**
	 * Live catalog words.
	 *
	 * @since 1.0.9
	 *
	 * @return array<string,true>
	 */
	private function vocabulary(): array {
		$cached = $this->cache->get( self::CACHE_GROUP, 'lexicon-v1' );

		if ( is_array( $cached ) ) {
			$vocab = array();

			foreach ( $cached as $word ) {
				$word = $this->lower( (string) $word );

				if ( '' !== $word ) {
					$vocab[ $word ] = true;
				}
			}

			if ( array() !== $vocab ) {
				return $vocab;
			}
		}

		$vocab = array();

		if ( function_exists( 'wc_get_products' ) ) {
			$products = wc_get_products(
				array(
					'status' => 'publish',
					'limit'  => 300,
					'return' => 'objects',
				)
			);

			foreach ( is_array( $products ) ? $products : array() as $product ) {
				if ( $product instanceof \WC_Product ) {
					$this->add_text( $vocab, $product->get_name() );
				}
			}
		}

		foreach ( array( 'product_cat', 'product_tag' ) as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => true,
					'number'     => 200,
				)
			);

			if ( ! is_array( $terms ) ) {
				continue;
			}

			foreach ( $terms as $term ) {
				if ( $term instanceof \WP_Term ) {
					$this->add_text( $vocab, $term->name );
					$this->add_text( $vocab, str_replace( '-', ' ', $term->slug ) );
				}
			}
		}

		$this->cache->set( self::CACHE_GROUP, 'lexicon-v1', array_keys( $vocab ), self::CACHE_TTL );

		return $vocab;
	}

	/**
	 * Adds words from a catalog label.
	 *
	 * @since 1.0.9
	 *
	 * @param array<string,true> $vocab Vocabulary.
	 * @param string             $text  Label.
	 * @return void
	 */
	private function add_text( array &$vocab, string $text ): void {
		$text  = $this->lower( $text );
		$parts = preg_split( '/[^\p{L}\p{N}\-]+/u', $text );
		$parts = is_array( $parts ) ? $parts : array();

		foreach ( $parts as $part ) {
			$part = trim( (string) $part, '-' );

			if ( strlen( $part ) < 2 ) {
				continue;
			}

			$vocab[ $part ] = true;
			$compact        = str_replace( '-', '', $part );

			if ( $compact !== $part && strlen( $compact ) >= 2 ) {
				$vocab[ $compact ] = true;
			}
		}
	}

	/**
	 * Lowercases a catalog token.
	 *
	 * @since 1.0.9
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function lower( string $text ): string {
		$text = trim( $text );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}
}
