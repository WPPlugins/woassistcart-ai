<?php
/**
 * Competitor brand and domain blocklist.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent\Guardrail;

use WoassistcartAi\Agent\Agent_Turn;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps named rival brands and domains out of assistant replies.
 *
 * @since 1.0.13
 */
final class Competitor_Blocklist {

	public const MAX_COMPETITORS = 100;
	public const MAX_ALIASES     = 20;
	public const MAX_LENGTH      = 128;

	/**
	 * Settings.
	 *
	 * @since 1.0.13
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.13
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Saved competitor rows.
	 *
	 * @since 1.0.13
	 *
	 * @return array<int,array{name:string,aliases:string[],domain:string}>
	 */
	public function entries(): array {
		return self::sanitize( $this->settings->get( 'competitor_blocklist', array() ) );
	}

	/**
	 * Whether any competitor is listed.
	 *
	 * @since 1.0.13
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		return array() === $this->entries();
	}

	/**
	 * Textarea form for the settings screen.
	 *
	 * @since 1.0.13
	 *
	 * @return string
	 */
	public function to_text(): string {
		$lines = array();

		foreach ( $this->entries() as $entry ) {
			$lines[] = $entry['name'] . ' | ' . implode( ', ', $entry['aliases'] ) . ' | ' . $entry['domain'];
		}

		return implode( "\n", $lines );
	}

	/**
	 * Sanitizes a textarea or stored rows.
	 *
	 * @since 1.0.13
	 *
	 * @param mixed $raw Raw value.
	 * @return array<int,array{name:string,aliases:string[],domain:string}>
	 */
	public static function sanitize( mixed $raw ): array {
		$rows = array();

		if ( is_string( $raw ) ) {
			$raw = preg_split( '/\r\n|\r|\n/', $raw ) ?: array();
		}

		if ( ! is_array( $raw ) ) {
			return array();
		}

		foreach ( $raw as $row ) {
			$entry = self::sanitize_row( $row );

			if ( null === $entry ) {
				continue;
			}

			$rows[] = $entry;

			if ( count( $rows ) >= self::MAX_COMPETITORS ) {
				break;
			}
		}

		return $rows;
	}

	/**
	 * Whether text names a blocked competitor or domain.
	 *
	 * @since 1.0.13
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public function mentions( string $text ): bool {
		if ( '' === trim( $text ) || $this->is_empty() ) {
			return false;
		}

		foreach ( $this->needles() as $needle ) {
			if ( $this->contains( $text, $needle['value'], $needle['domain'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a catalog product should stay out of chat.
	 *
	 * @since 1.0.13
	 *
	 * @param array<string,mixed>|Product_DTO $product Product card or DTO.
	 * @return bool
	 */
	public function product_blocked( array|Product_DTO $product ): bool {
		if ( $this->is_empty() ) {
			return false;
		}

		return $this->mentions( $this->product_text( $product ) );
	}

	/**
	 * Drops blocked catalog cards.
	 *
	 * @since 1.0.13
	 *
	 * @param array<int,mixed> $products Product cards.
	 * @return array<int,mixed>
	 */
	public function filter_products( array $products ): array {
		if ( $this->is_empty() ) {
			return $products;
		}

		$kept = array();

		foreach ( $products as $product ) {
			if ( $product instanceof Product_DTO ) {
				if ( $this->product_blocked( $product ) ) {
					continue;
				}

				$kept[] = $product;
				continue;
			}

			if ( ! is_array( $product ) || $this->product_blocked( $product ) ) {
				continue;
			}

			$kept[] = $product;
		}

		return array_values( $kept );
	}

	/**
	 * Store-focused reply when a shopper asks about a blocked competitor.
	 *
	 * @since 1.0.13
	 *
	 * @param string $language Language code.
	 * @return Agent_Turn
	 */
	public function blocked_turn( string $language ): Agent_Turn {
		return new Agent_Turn(
			Agent_Turn::STATUS_FINAL,
			Shopper_Copy::get( $language, 'blocklist' ),
			array(),
			array(),
			array( 'blocklist' => true )
		);
	}

	/**
	 * Removes blocked products and competitor mentions from a finished turn.
	 *
	 * @since 1.0.13
	 *
	 * @param Agent_Turn $turn     Turn.
	 * @param string     $language Language code.
	 * @return Agent_Turn
	 */
	public function apply_turn( Agent_Turn $turn, string $language ): Agent_Turn {
		if ( $this->is_empty() ) {
			return $turn;
		}

		$products = $this->filter_products( $turn->products );
		$text     = $turn->text;
		$meta     = $turn->meta;
		$refs     = $turn->refs;

		if ( isset( $meta['comparison'] ) && is_array( $meta['comparison'] ) ) {
			$meta['comparison'] = $this->filter_comparison( $meta['comparison'] );
		}

		if ( $this->mentions( $text ) || $this->comparison_mentions( $meta ) ) {
			$blocked = $this->blocked_turn( $language );

			return new Agent_Turn( $blocked->status, $blocked->text, array(), array(), array_merge( $meta, $blocked->meta ) );
		}

		if ( $products !== $turn->products ) {
			$refs = $this->refs_for_products( $products, $refs );
		}

		return new Agent_Turn( $turn->status, $text, $refs, $products, $meta );
	}

	/**
	 * Prompt lines for the AI path.
	 *
	 * @since 1.0.13
	 *
	 * @return string
	 */
	public function prompt_text(): string {
		$entries = $this->entries();

		if ( array() === $entries ) {
			return '';
		}

		$lines = array(
			'Competitor blocklist. Never mention, recommend, compare, or link to these brands or domains. If the shopper asks about one, stay focused on this store and its catalog.',
		);

		foreach ( $entries as $entry ) {
			$parts = array( $entry['name'] );

			if ( array() !== $entry['aliases'] ) {
				$parts[] = 'also written ' . implode( ', ', $entry['aliases'] );
			}

			if ( '' !== $entry['domain'] ) {
				$parts[] = 'domain ' . $entry['domain'];
			}

			$lines[] = '- ' . implode( '; ', $parts );
		}

		return implode( "\n", $lines );
	}

	/**
	 * @param mixed $row Raw row.
	 * @return array{name:string,aliases:string[],domain:string}|null
	 */
	private static function sanitize_row( mixed $row ): ?array {
		$name    = '';
		$aliases = array();
		$domain  = '';

		if ( is_string( $row ) ) {
			$parts   = array_map( 'trim', explode( '|', $row ) );
			$name    = (string) ( $parts[0] ?? '' );
			$aliases = isset( $parts[1] ) ? preg_split( '/\s*,\s*/', (string) $parts[1] ) ?: array() : array();
			$domain  = (string) ( $parts[2] ?? '' );
		} elseif ( is_array( $row ) ) {
			$name    = isset( $row['name'] ) ? (string) $row['name'] : '';
			$aliases = isset( $row['aliases'] ) && is_array( $row['aliases'] ) ? $row['aliases'] : array();
			$domain  = isset( $row['domain'] ) ? (string) $row['domain'] : '';
		} else {
			return null;
		}

		$name = self::clamp( sanitize_text_field( $name ) );

		if ( '' === $name ) {
			return null;
		}

		$clean_aliases = array();

		foreach ( $aliases as $alias ) {
			$alias = self::clamp( sanitize_text_field( (string) $alias ) );

			if ( '' === $alias || strcasecmp( $alias, $name ) === 0 ) {
				continue;
			}

			$clean_aliases[] = $alias;

			if ( count( $clean_aliases ) >= self::MAX_ALIASES ) {
				break;
			}
		}

		return array(
			'name'    => $name,
			'aliases' => array_values( array_unique( $clean_aliases ) ),
			'domain'  => self::sanitize_domain( $domain ),
		);
	}

	/**
	 * @param string $domain Raw domain.
	 * @return string
	 */
	private static function sanitize_domain( string $domain ): string {
		$domain = strtolower( trim( $domain ) );
		$domain = (string) preg_replace( '#^https?://#', '', $domain );
		$domain = (string) preg_replace( '#^www\.#', '', $domain );
		$domain = explode( '/', $domain )[0];
		$domain = self::clamp( sanitize_text_field( $domain ) );

		if ( '' === $domain || ! str_contains( $domain, '.' ) ) {
			return '';
		}

		return $domain;
	}

	/**
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function clamp( string $value ): string {
		$value = trim( $value );

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, self::MAX_LENGTH );
		}

		return substr( $value, 0, self::MAX_LENGTH );
	}

	/**
	 * @return array<int,array{value:string,domain:bool}>
	 */
	private function needles(): array {
		$needles = array();

		foreach ( $this->entries() as $entry ) {
			$needles[] = array(
				'value'  => $entry['name'],
				'domain' => false,
			);

			foreach ( $entry['aliases'] as $alias ) {
				$needles[] = array(
					'value'  => $alias,
					'domain' => false,
				);
			}

			if ( '' !== $entry['domain'] ) {
				$needles[] = array(
					'value'  => $entry['domain'],
					'domain' => true,
				);
			}
		}

		return $needles;
	}

	/**
	 * @param string $text   Haystack.
	 * @param string $needle Needle.
	 * @param bool   $domain Whether the needle is a domain.
	 * @return bool
	 */
	private function contains( string $text, string $needle, bool $domain ): bool {
		$needle = mb_strtolower( trim( $needle ) );

		if ( mb_strlen( $needle ) < 2 ) {
			return false;
		}

		$haystack = mb_strtolower( $text );

		if ( $domain ) {
			return str_contains( $haystack, $needle );
		}

		$quoted = preg_quote( $needle, '/' );

		return 1 === preg_match( '/(?<![\p{L}\p{N}])' . $quoted . '(?![\p{L}\p{N}])/u', $haystack );
	}

	/**
	 * @param array<string,mixed>|Product_DTO $product Product.
	 * @return string
	 */
	private function product_text( array|Product_DTO $product ): string {
		if ( $product instanceof Product_DTO ) {
			$chunks = array( $product->name, $product->sku, $product->permalink, $product->short_description );

			foreach ( $product->categories as $category ) {
				$chunks[] = (string) ( $category['name'] ?? '' );
				$chunks[] = (string) ( $category['slug'] ?? '' );
			}

			foreach ( $product->attributes as $attribute ) {
				$chunks[] = (string) ( $attribute['name'] ?? '' );
			}

			return implode( ' ', $chunks );
		}

		$chunks = array(
			(string) ( $product['name'] ?? '' ),
			(string) ( $product['sku'] ?? '' ),
			(string) ( $product['permalink'] ?? '' ),
			(string) ( $product['short_description'] ?? '' ),
			(string) ( $product['url'] ?? '' ),
		);

		return implode( ' ', $chunks );
	}

	/**
	 * @param array<string,mixed> $comparison Comparison payload.
	 * @return array<string,mixed>
	 */
	private function filter_comparison( array $comparison ): array {
		if ( isset( $comparison['products'] ) && is_array( $comparison['products'] ) ) {
			$comparison['products'] = $this->filter_products( $comparison['products'] );
		}

		return $comparison;
	}

	/**
	 * @param array<string,mixed> $meta Turn meta.
	 * @return bool
	 */
	private function comparison_mentions( array $meta ): bool {
		if ( empty( $meta['comparison'] ) || ! is_array( $meta['comparison'] ) ) {
			return false;
		}

		return $this->mentions( wp_json_encode( $meta['comparison'] ) ?: '' );
	}

	/**
	 * @param array<int,mixed> $products Kept products.
	 * @param string[]         $refs     Original refs.
	 * @return string[]
	 */
	private function refs_for_products( array $products, array $refs ): array {
		$keep = array();

		foreach ( $products as $product ) {
			if ( is_array( $product ) && isset( $product['ref'] ) ) {
				$keep[] = (string) $product['ref'];
			}
		}

		if ( array() === $keep ) {
			return array();
		}

		return array_values( array_intersect( $refs, $keep ) );
	}
}
