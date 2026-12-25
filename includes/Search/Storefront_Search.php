<?php
/**
 * Storefront natural-language catalog search.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Agent\Agent_Context;
use WoassistcartAi\Sales\Sales_State;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Settings;
use WoassistcartAi\Stock\Stock_Alternatives;
use WoassistcartAi\Tools\Catalog\Search_Products_Tool;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the existing catalog search tool for the search panel.
 *
 * Parsing stays on Intent_Extractor. No extra model call is made here.
 *
 * @since 1.0.6
 */
final class Storefront_Search {

	/**
	 * Search tool.
	 *
	 * @since 1.0.6
	 * @var Search_Products_Tool
	 */
	private Search_Products_Tool $tool;

	/**
	 * Settings.
	 *
	 * @since 1.0.6
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.6
	 *
	 * @param Search_Products_Tool $tool     Search tool.
	 * @param Settings             $settings Settings.
	 */
	public function __construct( Search_Products_Tool $tool, Settings $settings ) {
		$this->tool     = $tool;
		$this->settings = $settings;
	}

	/**
	 * Searches the live catalog for one shopper phrase.
	 *
	 * @since 1.0.6
	 *
	 * @param string $query Shopper text.
	 * @param Actor  $actor Server-resolved actor.
	 * @return array<string,mixed>
	 */
	public function search( string $query, Actor $actor ): array {
		$query = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $query ) ) ?? '' );

		if ( function_exists( 'mb_substr' ) ) {
			$query = mb_substr( $query, 0, 200 );
		} else {
			$query = substr( $query, 0, 200 );
		}

		if ( '' === $query ) {
			return array(
				'query'       => '',
				'products'    => array(),
				'similar'     => false,
				'suggestions' => array(),
				'filters'     => array(),
			);
		}

		$limit = max( 1, min( 12, $this->settings->get_int( 'nl_search_per_page', 8 ) ) );
		$currency = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
		$locale   = function_exists( 'determine_locale' ) ? (string) determine_locale() : '';

		$context = new Agent_Context(
			$actor,
			0,
			'',
			'',
			'widget',
			$currency,
			$locale,
			true,
			new Sales_State(),
			''
		);

		$result   = $this->tool->execute(
			array(
				'query' => $query,
				'limit' => $limit,
			),
			$context
		);
		$products = isset( $result->data['products'] ) && is_array( $result->data['products'] ) ? $result->data['products'] : array();
		$criteria = isset( $result->data['criteria'] ) && is_array( $result->data['criteria'] ) ? $result->data['criteria'] : array();
		$similar  = ! empty( $result->meta['similar'] );

		if ( $this->settings->get_bool( 'nl_search_explain', true ) ) {
			$products = $this->with_reasons( $products, $criteria );
		}

		$language = ( new \WoassistcartAi\Language\Language_Detector() )->detect( $query );
		$offer    = ( new Stock_Alternatives() )->from_search( $query, $criteria, $products, $language );

		if ( is_array( $offer ) ) {
			$products = $offer['products'];
			$similar  = false;
		}

		return array(
			'query'       => $query,
			'products'    => $products,
			'similar'     => $similar,
			'suggestions' => array() === $products ? $this->suggestions( $query, $criteria ) : array(),
			'filters'     => ( new Search_Filter_Chips() )->chips( $query, $criteria, $language ),
		);
	}

	/**
	 * One short sentence for why a card was returned. No model call.
	 *
	 * @since 1.0.6
	 *
	 * @param array<int,mixed>    $products Product cards.
	 * @param array<string,mixed> $criteria Parsed criteria.
	 * @return array<int,mixed>
	 */
	private function with_reasons( array $products, array $criteria ): array {
		$subject = isset( $criteria['query'] ) ? trim( (string) $criteria['query'] ) : '';

		if ( '' === $subject && ! empty( $criteria['category'] ) ) {
			$subject = str_replace( '-', ' ', (string) $criteria['category'] );
		}

		foreach ( $products as $index => $product ) {
			if ( ! is_array( $product ) ) {
				continue;
			}

			$price  = isset( $product['price'] ) ? trim( wp_strip_all_tags( (string) $product['price'] ) ) : '';
			$reason = '';

			if ( '' !== $subject && '' !== $price ) {
				$reason = sprintf(
					/* translators: 1: search phrase, 2: formatted price. */
					__( 'Matches “%1$s” and is listed at %2$s.', 'woassistcart-ai' ),
					$subject,
					$price
				);
			} elseif ( '' !== $subject ) {
				$reason = sprintf(
					/* translators: %s: search phrase. */
					__( 'Matches “%s”.', 'woassistcart-ai' ),
					$subject
				);
			} elseif ( '' !== $price ) {
				$reason = sprintf(
					/* translators: %s: formatted price. */
					__( 'Listed at %s.', 'woassistcart-ai' ),
					$price
				);
			}

			if ( '' === $reason ) {
				continue;
			}

			$product['reason']  = $reason;
			$products[ $index ] = $product;
		}

		return $products;
	}

	/**
	 * Broader phrases when the exact query matches nothing.
	 *
	 * @since 1.0.6
	 *
	 * @param string              $query    Original phrase.
	 * @param array<string,mixed> $criteria Parsed criteria.
	 * @return string[]
	 */
	private function suggestions( string $query, array $criteria ): array {
		$out     = array();
		$keyword = isset( $criteria['query'] ) ? trim( (string) $criteria['query'] ) : '';

		if ( '' !== $keyword && 0 !== strcasecmp( $keyword, $query ) ) {
			$out[] = $keyword;
		}

		$words = preg_split( '/\s+/u', strtolower( $query ) );
		$words = is_array( $words ) ? $words : array();

		foreach ( $words as $word ) {
			$word = trim( (string) $word, " \t\n\r\0\x0B.,!?" );

			if ( strlen( $word ) < 4 || 1 === preg_match( '/^\$?\d+$/', $word ) ) {
				continue;
			}

			if ( in_array( $word, array( 'under', 'over', 'below', 'above', 'than', 'with', 'from', 'this', 'that', 'find', 'show', 'something' ), true ) ) {
				continue;
			}

			$out[] = $word;

			if ( count( $out ) >= 3 ) {
				break;
			}
		}

		$clean = array();

		foreach ( $out as $item ) {
			$item = sanitize_text_field( $item );

			if ( '' === $item || in_array( $item, $clean, true ) ) {
				continue;
			}

			$clean[] = $item;
		}

		return array_slice( $clean, 0, 3 );
	}
}
