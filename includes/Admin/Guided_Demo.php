<?php
/**
 * Guided demo questions from the live catalog.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Admin;

use WoassistcartAi\Search\Storefront_Search;
use WoassistcartAi\Session\Actor;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds shopper questions from this store's products and policy pages.
 *
 * Examples are generated on the server. No AI call is required.
 *
 * @since 1.0.16
 */
final class Guided_Demo {

	/**
	 * Settings.
	 *
	 * @since 1.0.16
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Catalog search used by the storefront panel.
	 *
	 * @since 1.0.16
	 * @var Storefront_Search
	 */
	private Storefront_Search $search;

	/**
	 * Constructor.
	 *
	 * @since 1.0.16
	 *
	 * @param Settings          $settings Settings.
	 * @param Storefront_Search $search   Catalog search.
	 */
	public function __construct( Settings $settings, Storefront_Search $search ) {
		$this->settings = $settings;
		$this->search   = $search;
	}

	/**
	 * Example questions for the current store.
	 *
	 * @since 1.0.16
	 *
	 * @return array<int,array{id:string,group:string,question:string,source:string,kind:string}>
	 */
	public function examples(): array {
		$products = $this->sample_products();
		$out      = array();

		if ( array() === $products ) {
			return $out;
		}

		$primary = $products[0];
		$name    = $primary->get_name();

		$out[] = $this->example(
			'find',
			__( 'Find products', 'woassistcart-ai' ),
			sprintf(
				/* translators: %s: product name */
				__( 'Do you have %s?', 'woassistcart-ai' ),
				$name
			),
			$name,
			'search'
		);
		$out[] = $this->example(
			'price',
			__( 'Find products', 'woassistcart-ai' ),
			sprintf(
				/* translators: %s: product name */
				__( 'What is the price of %s?', 'woassistcart-ai' ),
				$name
			),
			$name,
			'search'
		);
		$out[] = $this->example(
			'stock',
			__( 'Find products', 'woassistcart-ai' ),
			sprintf(
				/* translators: %s: product name */
				__( 'Is %s in stock?', 'woassistcart-ai' ),
				$name
			),
			$name,
			'search'
		);

		$typo = $this->typo_name( $name );

		if ( '' !== $typo && $typo !== $name ) {
			$out[] = $this->example(
				'typo',
				__( 'Find products', 'woassistcart-ai' ),
				sprintf(
					/* translators: %s: misspelled product name */
					__( 'Do you have %s?', 'woassistcart-ai' ),
					$typo
				),
				$name,
				'search'
			);
		}

		$category = $this->product_category( $primary );

		if ( '' !== $category ) {
			$out[] = $this->example(
				'category',
				__( 'Find products', 'woassistcart-ai' ),
				sprintf(
					/* translators: %s: category name */
					__( 'Show me %s products', 'woassistcart-ai' ),
					$category
				),
				$category,
				'search'
			);
		}

		if ( $this->has_sale_products() ) {
			$out[] = $this->example(
				'sale',
				__( 'Find products', 'woassistcart-ai' ),
				__( 'What is on sale?', 'woassistcart-ai' ),
				__( 'Sale products', 'woassistcart-ai' ),
				'search'
			);
		}

		$variable = $this->sample_variable( $products );

		if ( $variable instanceof \WC_Product ) {
			$out[] = $this->example(
				'variable',
				__( 'Product details', 'woassistcart-ai' ),
				sprintf(
					/* translators: %s: product name */
					__( 'What options does %s have?', 'woassistcart-ai' ),
					$variable->get_name()
				),
				$variable->get_name(),
				'search'
			);
		}

		if ( isset( $products[1] ) ) {
			$out[] = $this->example(
				'second',
				__( 'Find products', 'woassistcart-ai' ),
				sprintf(
					/* translators: %s: product name */
					__( 'Do you have %s?', 'woassistcart-ai' ),
					$products[1]->get_name()
				),
				$products[1]->get_name(),
				'search'
			);
		}

		$policy = $this->policy_page();

		if ( null !== $policy ) {
			$out[] = $this->example(
				'policy',
				__( 'Store policy', 'woassistcart-ai' ),
				__( 'What is your shipping and returns policy?', 'woassistcart-ai' ),
				$policy->post_title,
				'policy'
			);
		}

		return $out;
	}

	/**
	 * Whether enough examples can be built for the setup step.
	 *
	 * @since 1.0.16
	 *
	 * @return bool
	 */
	public function is_ready(): bool {
		return count( $this->examples() ) >= 3;
	}

	/**
	 * Runs one catalog example through the storefront search path.
	 *
	 * @since 1.0.16
	 *
	 * @param string $question Shopper question.
	 * @return array{ok:bool,text:string,products:string[]}
	 */
	public function run_search( string $question ): array {
		$question = trim( wp_strip_all_tags( $question ) );

		if ( '' === $question ) {
			return array(
				'ok'       => false,
				'text'     => __( 'Choose a demo question first.', 'woassistcart-ai' ),
				'products' => array(),
			);
		}

		$result   = $this->search->search( $question, Actor::customer( get_current_user_id() ) );
		$products = isset( $result['products'] ) && is_array( $result['products'] ) ? $result['products'] : array();
		$names    = array();

		foreach ( $products as $product ) {
			if ( is_array( $product ) && ! empty( $product['name'] ) ) {
				$names[] = (string) $product['name'];
			}
		}

		if ( array() === $names ) {
			return array(
				'ok'       => false,
				/* translators: %s: demo question */
				'text'     => sprintf( __( 'Catalog search found no products for “%s”.', 'woassistcart-ai' ), $question ),
				'products' => array(),
			);
		}

		return array(
			'ok'       => true,
			/* translators: 1: demo question, 2: product names */
			'text'     => sprintf( __( 'Catalog search for “%1$s” found %2$s.', 'woassistcart-ai' ), $question, implode( ', ', $names ) ),
			'products' => $names,
		);
	}

	/**
	 * Storefront URL that opens the assistant with one demo question.
	 *
	 * @since 1.0.16
	 *
	 * @param string $question Shopper question.
	 * @return string
	 */
	public function storefront_url( string $question ): string {
		$base = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );

		if ( ! is_string( $base ) || '' === $base ) {
			$base = home_url( '/' );
		}

		$separator = str_contains( $base, '?' ) ? '&' : '?';

		return $base . $separator . 'woassistcart_ai_demo=' . rawurlencode( $question );
	}

	/**
	 * Moves the sample window so Refresh shows different products.
	 *
	 * @since 1.0.16
	 *
	 * @return void
	 */
	public function refresh(): void {
		$offset = $this->offset() + 2;
		$count  = $this->published_visible_count();

		if ( $count > 0 && $offset >= $count ) {
			$offset = 0;
		}

		update_user_meta( get_current_user_id(), 'woassistcart_ai_demo_offset', $offset );
	}

	/**
	 * One example row.
	 *
	 * @since 1.0.16
	 *
	 * @param string $id       Example ID.
	 * @param string $group    Group label.
	 * @param string $question Shopper question.
	 * @param string $source   Product, category or page the question came from.
	 * @param string $kind     search or policy.
	 * @return array{id:string,group:string,question:string,source:string,kind:string}
	 */
	private function example( string $id, string $group, string $question, string $source, string $kind ): array {
		return array(
			'id'       => $id,
			'group'    => $group,
			'question' => $question,
			'source'   => $source,
			'kind'     => $kind,
		);
	}

	/**
	 * Visible published products for the current refresh window.
	 *
	 * @since 1.0.16
	 *
	 * @return \WC_Product[]
	 */
	private function sample_products(): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$products = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 8,
				'offset'  => $this->offset(),
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
			)
		);

		$out = array();

		foreach ( (array) $products as $product ) {
			if ( $product instanceof \WC_Product && $product->is_visible() ) {
				$out[] = $product;
			}
		}

		if ( array() !== $out ) {
			return $out;
		}

		$fallback = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 8,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
			)
		);

		foreach ( (array) $fallback as $product ) {
			if ( $product instanceof \WC_Product && $product->is_visible() ) {
				$out[] = $product;
			}
		}

		return $out;
	}

	/**
	 * First variable product in the sample, if any.
	 *
	 * @since 1.0.16
	 *
	 * @param \WC_Product[] $products Sample products.
	 * @return \WC_Product|null
	 */
	private function sample_variable( array $products ): ?\WC_Product {
		foreach ( $products as $product ) {
			if ( $product->is_type( 'variable' ) ) {
				return $product;
			}
		}

		if ( ! function_exists( 'wc_get_products' ) ) {
			return null;
		}

		$found = wc_get_products(
			array(
				'status'  => 'publish',
				'type'    => 'variable',
				'limit'   => 1,
				'return'  => 'objects',
			)
		);

		$product = is_array( $found ) && isset( $found[0] ) ? $found[0] : null;

		return $product instanceof \WC_Product && $product->is_visible() ? $product : null;
	}

	/**
	 * First category name for a product.
	 *
	 * @since 1.0.16
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	private function product_category( \WC_Product $product ): string {
		$terms = get_the_terms( $product->get_id(), 'product_cat' );

		if ( ! is_array( $terms ) ) {
			return '';
		}

		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term && '' !== $term->name && 'uncategorized' !== $term->slug ) {
				return $term->name;
			}
		}

		return '';
	}

	/**
	 * Whether the catalog has a sale product.
	 *
	 * @since 1.0.16
	 *
	 * @return bool
	 */
	private function has_sale_products(): bool {
		if ( ! function_exists( 'wc_get_product_ids_on_sale' ) ) {
			return false;
		}

		$ids = wc_get_product_ids_on_sale();

		return is_array( $ids ) && array() !== $ids;
	}

	/**
	 * First approved published policy page.
	 *
	 * @since 1.0.16
	 *
	 * @return \WP_Post|null
	 */
	private function policy_page(): ?\WP_Post {
		$ids = $this->settings->get( 'policy_page_ids', array() );
		$ids = is_array( $ids ) ? $ids : array();

		foreach ( $ids as $id ) {
			$post = get_post( absint( $id ) );

			if ( $post instanceof \WP_Post && 'publish' === $post->post_status ) {
				return $post;
			}
		}

		return null;
	}

	/**
	 * Misspells a product name by swapping or dropping a letter.
	 *
	 * @since 1.0.16
	 *
	 * @param string $name Product name.
	 * @return string
	 */
	private function typo_name( string $name ): string {
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $name ) : strlen( $name );

		if ( $length < 4 ) {
			return '';
		}

		$chars = preg_split( '//u', $name, -1, PREG_SPLIT_NO_EMPTY );

		if ( ! is_array( $chars ) || count( $chars ) < 4 ) {
			return '';
		}

		$swap          = $chars[1];
		$chars[1]      = $chars[2];
		$chars[2]      = $swap;
		$chars[ count( $chars ) - 1 ] = '';

		return implode( '', $chars );
	}

	/**
	 * Current sample offset for this user.
	 *
	 * @since 1.0.16
	 *
	 * @return int
	 */
	private function offset(): int {
		return max( 0, (int) get_user_meta( get_current_user_id(), 'woassistcart_ai_demo_offset', true ) );
	}

	/**
	 * Count of published products.
	 *
	 * @since 1.0.16
	 *
	 * @return int
	 */
	private function published_visible_count(): int {
		$counts = wp_count_posts( 'product' );

		return isset( $counts->publish ) ? (int) $counts->publish : 0;
	}
}
