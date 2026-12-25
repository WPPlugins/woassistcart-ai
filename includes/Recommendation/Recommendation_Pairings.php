<?php
/**
 * Merchant pairings and complementary catalog IDs.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recommendation;

use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves store pairing rules and complementary products. Never invents IDs.
 *
 * @since 1.0.15
 */
final class Recommendation_Pairings {

	/**
	 * Settings.
	 *
	 * @since 1.0.15
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @since 1.0.15
	 *
	 * @param Settings $settings Settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Default complementary category map.
	 *
	 * @since 1.0.15
	 *
	 * @return array<string,string[]>
	 */
	public static function default_complements(): array {
		return array(
			'tshirts'     => array( 'accessories' ),
			'hoodies'     => array( 'accessories' ),
			'clothing'    => array( 'accessories' ),
			'accessories' => array( 'tshirts', 'hoodies', 'clothing' ),
			'snacks'      => array( 'snacks' ),
			'veggies'     => array( 'snacks', 'staples' ),
			'staples'     => array( 'snacks' ),
		);
	}

	/**
	 * Stored pairing rows.
	 *
	 * @since 1.0.15
	 *
	 * @return array<int,array{seed:string,targets:string[]}>
	 */
	public function rows(): array {
		$stored = $this->settings->get( 'rec_pairings', array() );

		return $this->sanitize( $stored );
	}

	/**
	 * Textarea value for admin.
	 *
	 * @since 1.0.15
	 *
	 * @return string
	 */
	public function textarea(): string {
		$lines = array();

		foreach ( $this->rows() as $row ) {
			$lines[] = $row['seed'] . ': ' . implode( ', ', $row['targets'] );
		}

		return implode( "\n", $lines );
	}

	/**
	 * Sanitizes pairings from an array or admin textarea.
	 *
	 * @since 1.0.15
	 *
	 * @param mixed $raw Raw value.
	 * @return array<int,array{seed:string,targets:string[]}>
	 */
	public function sanitize( mixed $raw ): array {
		$lines = array();

		if ( is_string( $raw ) ) {
			$lines = preg_split( '/\r\n|\r|\n/', $raw ) ?: array();
		} elseif ( is_array( $raw ) ) {
			foreach ( $raw as $row ) {
				if ( is_string( $row ) ) {
					$lines[] = $row;
					continue;
				}

				if ( ! is_array( $row ) ) {
					continue;
				}

				$seed    = isset( $row['seed'] ) ? (string) $row['seed'] : '';
				$targets = isset( $row['targets'] ) && is_array( $row['targets'] ) ? $row['targets'] : array();
				$lines[] = $seed . ': ' . implode( ', ', array_map( 'strval', $targets ) );
			}
		}

		$out = array();

		foreach ( $lines as $line ) {
			$line = trim( (string) $line );

			if ( '' === $line || str_starts_with( $line, '#' ) ) {
				continue;
			}

			$parts = array_map( 'trim', explode( ':', $line, 2 ) );

			if ( 2 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] ) {
				continue;
			}

			$targets = array();

			foreach ( explode( ',', $parts[1] ) as $target ) {
				$target = sanitize_text_field( $target );

				if ( '' !== $target ) {
					$targets[] = $target;
				}
			}

			$targets = array_values( array_unique( $targets ) );

			if ( array() === $targets ) {
				continue;
			}

			$out[] = array(
				'seed'    => sanitize_text_field( $parts[0] ),
				'targets' => array_slice( $targets, 0, 8 ),
			);

			if ( 40 <= count( $out ) ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Live pairing IDs for a seed product.
	 *
	 * @since 1.0.15
	 *
	 * @param Product_DTO $seed Seed.
	 * @return int[]
	 */
	public function ids_for_product( Product_DTO $seed ): array {
		$ids = array();

		foreach ( $this->rows() as $row ) {
			if ( ! $this->matches_seed( $seed, $row['seed'] ) ) {
				continue;
			}

			foreach ( $row['targets'] as $target ) {
				$id = $this->product_id_for_query( $target );

				if ( 0 < $id && $id !== $seed->id ) {
					$ids[] = $id;
				}
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Complementary catalog IDs from the default category map.
	 *
	 * @since 1.0.15
	 *
	 * @param Product_DTO $seed Seed.
	 * @return int[]
	 */
	public function complementary_ids( Product_DTO $seed ): array {
		$slugs = array();

		foreach ( $seed->categories as $category ) {
			if ( isset( $category['slug'] ) && is_string( $category['slug'] ) && '' !== $category['slug'] ) {
				$slugs[] = sanitize_title( $category['slug'] );
			}
		}

		$wanted = array();
		$map    = self::default_complements();

		foreach ( $slugs as $slug ) {
			if ( isset( $map[ $slug ] ) ) {
				$wanted = array_merge( $wanted, $map[ $slug ] );
			}
		}

		$wanted = array_values( array_unique( array_filter( array_map( 'sanitize_title', $wanted ) ) ) );

		if ( array() === $wanted || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}

		$ids = wc_get_products(
			array(
				'status'   => 'publish',
				'limit'    => 12,
				'category' => $wanted,
				'return'   => 'ids',
				'orderby'  => 'menu_order',
				'order'    => 'ASC',
			)
		);

		if ( ! is_array( $ids ) ) {
			return array();
		}

		$clean = array();

		foreach ( $ids as $id ) {
			$id = absint( $id );

			if ( 0 < $id && $id !== $seed->id ) {
				$clean[] = $id;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Finds a published product ID by name or SKU.
	 *
	 * @since 1.0.15
	 *
	 * @param string $query Product name or SKU.
	 * @return int
	 */
	public function product_id_for_query( string $query ): int {
		$query = trim( $query );

		if ( '' === $query || ! function_exists( 'wc_get_products' ) ) {
			return 0;
		}

		if ( function_exists( 'wc_get_product_id_by_sku' ) ) {
			$sku_id = absint( wc_get_product_id_by_sku( $query ) );

			if ( 0 < $sku_id ) {
				return $sku_id;
			}
		}

		$products = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => 8,
				's'      => $query,
				'return' => 'objects',
			)
		);

		if ( ! is_array( $products ) ) {
			return 0;
		}

		$needle = mb_strtolower( $query, 'UTF-8' );
		$fuzzy  = 0;

		foreach ( $products as $product ) {
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$name = mb_strtolower( $product->get_name(), 'UTF-8' );

			if ( $name === $needle ) {
				return (int) $product->get_id();
			}

			if ( 0 === $fuzzy && false !== mb_strpos( $name, $needle ) ) {
				$fuzzy = (int) $product->get_id();
			}
		}

		return $fuzzy;
	}

	/**
	 * Whether a pairing seed matches this product.
	 *
	 * @since 1.0.15
	 *
	 * @param Product_DTO $seed  Product.
	 * @param string      $label Pairing seed label.
	 * @return bool
	 */
	private function matches_seed( Product_DTO $seed, string $label ): bool {
		$label = mb_strtolower( trim( $label ), 'UTF-8' );

		if ( '' === $label ) {
			return false;
		}

		if ( (string) $seed->id === $label ) {
			return true;
		}

		if ( '' !== $seed->sku && mb_strtolower( $seed->sku, 'UTF-8' ) === $label ) {
			return true;
		}

		return mb_strtolower( $seed->name, 'UTF-8' ) === $label;
	}
}
