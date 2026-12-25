<?php
/**
 * WooCommerce product query adapter.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\WooCommerce;

use WoassistcartAi\Contracts\Catalog_Query_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Runs `wc_get_products()` and returns IDs. Price filters use the lookup table.
 *
 * @since 0.3.0
 */
final class Catalog_Query implements Catalog_Query_Interface {

	/**
	 * Executes a product query.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,mixed> $args Adapter arguments.
	 * @return array{ids: int[], total: int}
	 */
	public function query( array $args ): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array(
				'ids'   => array(),
				'total' => 0,
			);
		}

		$limit = isset( $args['limit'] ) ? max( 1, min( 24, (int) $args['limit'] ) ) : 8;
		$page  = isset( $args['page'] ) ? max( 1, min( 20, (int) $args['page'] ) ) : 1;

		$wc_args = array(
			'status'     => 'publish',
			'visibility' => 'visible',
			'limit'      => $limit,
			'page'       => $page,
			'paginate'   => true,
			'return'     => 'ids',
			'type'       => array( 'simple', 'variable', 'grouped', 'external' ),
		);

		if ( ! empty( $args['s'] ) && is_string( $args['s'] ) ) {
			$wc_args['s'] = substr( sanitize_text_field( $args['s'] ), 0, 200 );
		}

		if ( ! empty( $args['sku'] ) && is_string( $args['sku'] ) ) {
			$wc_args['sku'] = substr( sanitize_text_field( $args['sku'] ), 0, 64 );
		}

		if ( ! empty( $args['tag'] ) && is_array( $args['tag'] ) ) {
			$tags = array();

			foreach ( $args['tag'] as $tag ) {
				$slug = sanitize_title( (string) $tag );

				if ( '' !== $slug ) {
					$tags[] = $slug;
				}
			}

			if ( array() !== $tags ) {
				$wc_args['tag'] = array_slice( array_values( array_unique( $tags ) ), 0, 8 );
			}
		}

		$type = isset( $args['product_type'] ) ? sanitize_key( (string) $args['product_type'] ) : '';

		if ( in_array( $type, array( 'simple', 'variable', 'grouped', 'external' ), true ) ) {
			$wc_args['type'] = $type;
		}

		if ( ! empty( $args['category'] ) ) {
			$wc_args['category'] = array( sanitize_title( (string) $args['category'] ) );
		}

		if ( ! empty( $args['product_category_id'] ) ) {
			$wc_args['product_category_id'] = array( absint( $args['product_category_id'] ) );
		}

		if ( ! empty( $args['stock_status'] ) ) {
			$wc_args['stock_status'] = sanitize_key( (string) $args['stock_status'] );
		}

		$orderby = isset( $args['orderby'] ) ? sanitize_key( (string) $args['orderby'] ) : 'date';
		$order   = isset( $args['order'] ) && 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';

		if ( 'price' === $orderby ) {
			$wc_args['orderby'] = 'price';
			$wc_args['order']   = $order;
		} elseif ( 'title' === $orderby ) {
			$wc_args['orderby'] = 'title';
			$wc_args['order']   = $order;
		} elseif ( 'rating' === $orderby ) {
			$wc_args['orderby'] = 'rating';
			$wc_args['order']   = 'DESC';
		} elseif ( 'popularity' === $orderby ) {
			$wc_args['orderby'] = 'popularity';
			$wc_args['order']   = 'DESC';
		} elseif ( 'relevance' !== $orderby ) {
			$wc_args['orderby'] = 'date';
			$wc_args['order']   = 'DESC';
		}

		$tax_query = array();

		if ( isset( $args['tax_query'] ) && is_array( $args['tax_query'] ) ) {
			$tax_query = $args['tax_query'];
		}

		$include = array();

		if ( ! empty( $args['on_sale'] ) && function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$sale_ids = wc_get_product_ids_on_sale();
			$include  = array_values( array_filter( array_map( 'absint', is_array( $sale_ids ) ? $sale_ids : array() ) ) );

			if ( array() === $include ) {
				return array(
					'ids'   => array(),
					'total' => 0,
				);
			}
		}

		if ( ! empty( $args['featured'] ) && function_exists( 'wc_get_featured_product_ids' ) ) {
			$featured_ids = array_values( array_filter( array_map( 'absint', (array) wc_get_featured_product_ids() ) ) );

			if ( array() === $featured_ids ) {
				return array(
					'ids'   => array(),
					'total' => 0,
				);
			}

			$include = array() === $include ? $featured_ids : array_values( array_intersect( $include, $featured_ids ) );

			if ( array() === $include ) {
				return array(
					'ids'   => array(),
					'total' => 0,
				);
			}
		}

		if ( array() !== $include ) {
			$wc_args['include'] = array_slice( $include, 0, 500 );
		}

		$min_price = isset( $args['min_price'] ) && is_numeric( $args['min_price'] ) ? (float) $args['min_price'] : null;
		$max_price = isset( $args['max_price'] ) && is_numeric( $args['max_price'] ) ? (float) $args['max_price'] : null;

		$query_filter = function ( array $wp_query_args ) use ( $tax_query ): array {
			if ( ! isset( $wp_query_args['tax_query'] ) || ! is_array( $wp_query_args['tax_query'] ) ) {
				$wp_query_args['tax_query'] = array();
			}

			$wp_query_args['tax_query']  = self::allow_untyped_simple_products( $wp_query_args['tax_query'] );
			$wp_query_args               = self::allow_missing_instock_meta( $wp_query_args );

			foreach ( $tax_query as $clause ) {
				if ( is_array( $clause ) ) {
					$wp_query_args['tax_query'][] = $clause;
				}
			}

			return $wp_query_args;
		};

		$clauses_filter = function ( array $clauses ) use ( $min_price, $max_price ): array {
			return $this->apply_price_clauses( $clauses, $min_price, $max_price );
		};

		add_filter( 'woocommerce_product_data_store_cpt_get_products_query', $query_filter );
		add_filter( 'posts_clauses', $clauses_filter );

		try {
			$result = wc_get_products( $wc_args );
		} finally {
			remove_filter( 'woocommerce_product_data_store_cpt_get_products_query', $query_filter );
			remove_filter( 'posts_clauses', $clauses_filter );
		}

		$ids   = array();
		$total = 0;

		if ( is_object( $result ) && isset( $result->products, $result->total ) ) {
			$ids   = array_values( array_filter( array_map( 'absint', (array) $result->products ) ) );
			$total = max( 0, (int) $result->total );
		} elseif ( is_array( $result ) ) {
			$ids   = array_values( array_filter( array_map( 'absint', $result ) ) );
			$total = count( $ids );
		}

		if ( ! empty( $wc_args['s'] ) && is_string( $wc_args['s'] ) ) {
			$stock = isset( $args['stock_status'] ) ? sanitize_key( (string) $args['stock_status'] ) : '';
			$words = $this->word_match_ids( $wc_args['s'], $limit, $min_price, $max_price, $stock );

			// A word shorter than 4 characters is dropped by MySQL fulltext, so the
			// native result list is not a match for that word.
			if ( $this->has_short_word( $wc_args['s'] ) ) {
				if ( array() !== $words ) {
					$ids   = $words;
					$total = count( $words );
				}
			} else {
				$ids   = array_values( array_unique( array_merge( $words, $ids ) ) );
				$ids   = array_slice( $ids, 0, $limit );
				$total = max( $total, count( $ids ) );
			}
		}

		return array(
			'ids'   => $ids,
			'total' => $total,
		);
	}

	/**
	 * Whether any search word is shorter than MySQL's usual fulltext minimum.
	 *
	 * @since 1.0.7
	 *
	 * @param string $search Shopper keyword.
	 * @return bool
	 */
	private function has_short_word( string $search ): bool {
		$tokens = preg_split( '/\s+/u', strtolower( trim( $search ) ) );
		$tokens = is_array( $tokens ) ? $tokens : array();

		foreach ( $tokens as $token ) {
			$token = trim( (string) $token, " \t\n\r\0\x0B.,!?" );

			if ( strlen( $token ) >= 2 && strlen( $token ) < 4 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Finds products whose title, description, category, or tag contains each search word.
	 *
	 * WooCommerce keyword search uses MySQL fulltext, which skips words shorter
	 * than ft_min_word_len (often 4). "Bag" would otherwise miss "Quilted Crossbody Bag".
	 *
	 * @since 1.0.7
	 *
	 * @param string     $search       Shopper keyword.
	 * @param int        $limit        Maximum IDs.
	 * @param float|null $min_price    Minimum price.
	 * @param float|null $max_price    Maximum price.
	 * @param string     $stock_status instock|outofstock|onbackorder|''.
	 * @return int[]
	 */
	private function word_match_ids( string $search, int $limit, ?float $min_price, ?float $max_price, string $stock_status ): array {
		global $wpdb;

		$tokens = preg_split( '/\s+/u', strtolower( trim( $search ) ) );
		$tokens = is_array( $tokens ) ? $tokens : array();
		$clean  = array();

		foreach ( $tokens as $token ) {
			$token = trim( (string) $token, " \t\n\r\0\x0B.,!?" );

			if ( strlen( $token ) < 2 || isset( $clean[ $token ] ) ) {
				continue;
			}

			$clean[ $token ] = true;

			if ( count( $clean ) >= 6 ) {
				break;
			}
		}

		if ( array() === $clean ) {
			return array();
		}

		$args = array();
		$sql  = "SELECT DISTINCT p.ID FROM {$wpdb->posts} p";

		if ( isset( $wpdb->wc_product_meta_lookup ) && ( null !== $min_price || null !== $max_price || in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) ) {
			$sql .= " LEFT JOIN {$wpdb->wc_product_meta_lookup} woassistcart_ai_word ON woassistcart_ai_word.product_id = p.ID";
		}

		$sql .= " WHERE p.post_type = 'product' AND p.post_status = 'publish'";

		foreach ( array_keys( $clean ) as $token ) {
			$like  = '%' . $wpdb->esc_like( $token ) . '%';
			$sql  .= " AND (p.post_title LIKE %s OR p.post_excerpt LIKE %s OR p.post_content LIKE %s OR EXISTS (
				SELECT 1 FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				WHERE tr.object_id = p.ID
				AND tt.taxonomy IN ('product_cat','product_tag')
				AND (t.name LIKE %s OR t.slug LIKE %s)
			))";
			array_push( $args, $like, $like, $like, $like, $like );
		}

		if ( isset( $wpdb->wc_product_meta_lookup ) && ( null !== $min_price || null !== $max_price || in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) ) {
			if ( null !== $min_price ) {
				$sql   .= ' AND woassistcart_ai_word.max_price >= %f';
				$args[] = $min_price;
			}

			if ( null !== $max_price ) {
				$sql   .= ' AND woassistcart_ai_word.min_price <= %f';
				$args[] = $max_price;
			}

			if ( 'instock' === $stock_status ) {
				$sql .= " AND (woassistcart_ai_word.stock_status = 'instock' OR woassistcart_ai_word.stock_status IS NULL OR woassistcart_ai_word.stock_status = '')";
			} elseif ( in_array( $stock_status, array( 'outofstock', 'onbackorder' ), true ) ) {
				$sql   .= ' AND woassistcart_ai_word.stock_status = %s';
				$args[] = $stock_status;
			}
		}

		$first      = (string) array_key_first( $clean );
		$title_like = '%' . $wpdb->esc_like( $first ) . '%';
		$args[]     = $title_like;
		$args[]     = max( 1, $limit );

		$sql .= " AND p.ID NOT IN (
				SELECT tr.object_id FROM {$wpdb->term_relationships} tr
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
				WHERE tt.taxonomy = 'product_visibility' AND t.slug IN ('exclude-from-search','exclude-from-catalog')
			)
			ORDER BY CASE WHEN p.post_title LIKE %s THEN 0 ELSE 1 END, p.post_title ASC
			LIMIT %d";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled only from $wpdb table names, literal SQL, and placeholders; values go in $args.
		$prepared = $wpdb->prepare( $sql, $args );

		if ( ! is_string( $prepared ) || '' === $prepared ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $prepared is $wpdb->prepare() output. The sniff cannot follow dynamic LIKE SQL assembled from placeholders. Live search of core product tables; fulltext skips short words, and stock, price, and visibility must stay current.
		$ids = $wpdb->get_col( $prepared );

		return array_values( array_filter( array_map( 'absint', is_array( $ids ) ? $ids : array() ) ) );
	}

	/**
	 * Includes published products that WooCommerce treats as simple but that
	 * have no `product_type` term (common after CSV/import). `wc_get_products()`
	 * otherwise ANDs `product_type IN (...)` and drops those rows.
	 *
	 * @since 0.16.2
	 *
	 * @param array<int|string,mixed> $tax_query Tax query clauses.
	 * @return array<int|string,mixed>
	 */
	public static function allow_untyped_simple_products( array $tax_query ): array {
		foreach ( $tax_query as $index => $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}

			if ( ( $clause['taxonomy'] ?? '' ) !== 'product_type' ) {
				continue;
			}

			if ( isset( $clause['operator'] ) && 'NOT EXISTS' === $clause['operator'] ) {
				continue;
			}

			if ( isset( $clause['relation'] ) ) {
				continue;
			}

			$terms = $clause['terms'] ?? array();
			$terms = is_array( $terms ) ? $terms : array( $terms );

			if ( ! in_array( 'simple', $terms, true ) ) {
				continue;
			}

			$tax_query[ $index ] = array(
				'relation' => 'OR',
				$clause,
				array(
					'taxonomy' => 'product_type',
					'field'    => 'id',
					'operator' => 'NOT EXISTS',
				),
			);
		}

		return $tax_query;
	}

	/**
	 * WooCommerce treats a missing `_stock_status` as in stock, but
	 * `wc_get_products( stock_status=instock )` requires the meta row.
	 *
	 * @since 0.16.2
	 *
	 * @param array<string,mixed> $wp_query_args WP_Query args.
	 * @return array<string,mixed>
	 */
	public static function allow_missing_instock_meta( array $wp_query_args ): array {
		if ( ! isset( $wp_query_args['meta_query'] ) || ! is_array( $wp_query_args['meta_query'] ) ) {
			return $wp_query_args;
		}

		foreach ( $wp_query_args['meta_query'] as $index => $clause ) {
			if ( ! is_array( $clause ) ) {
				continue;
			}

			if ( ( $clause['key'] ?? '' ) !== '_stock_status' ) {
				continue;
			}

			if ( ( $clause['value'] ?? '' ) !== 'instock' ) {
				continue;
			}

			$wp_query_args['meta_query'][ $index ] = array(
				'relation' => 'OR',
				$clause,
				array(
					'key'     => '_stock_status',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_stock_status',
					'value'   => '',
					'compare' => '=',
				),
			);
		}

		return $wp_query_args;
	}

	/**
	 * Restricts the query via `wc_product_meta_lookup` when that table exists.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,string> $clauses   WP_Query clauses.
	 * @param float|null            $min_price Minimum price.
	 * @param float|null            $max_price Maximum price.
	 * @return array<string,string>
	 */
	private function apply_price_clauses( array $clauses, ?float $min_price, ?float $max_price ): array {
		if ( null === $min_price && null === $max_price ) {
			return $clauses;
		}

		global $wpdb;

		if ( ! isset( $wpdb->wc_product_meta_lookup ) ) {
			return $this->apply_price_meta( $clauses, $min_price, $max_price );
		}

		$alias = 'woassistcart_ai_price_lookup';

		if ( false === strpos( $clauses['join'], $alias ) ) {
			$clauses['join'] .= " LEFT JOIN {$wpdb->wc_product_meta_lookup} {$alias} ON {$alias}.product_id = {$wpdb->posts}.ID ";
		}

		if ( null !== $min_price ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Alias is a fixed identifier.
			$clauses['where'] .= $wpdb->prepare( " AND {$alias}.max_price >= %f ", $min_price );
		}

		if ( null !== $max_price ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Alias is a fixed identifier.
			$clauses['where'] .= $wpdb->prepare( " AND {$alias}.min_price <= %f ", $max_price );
		}

		return $clauses;
	}

	/**
	 * Fallback price filter using post meta.
	 *
	 * @since 0.3.0
	 *
	 * @param array<string,string> $clauses   WP_Query clauses.
	 * @param float|null            $min_price Minimum price.
	 * @param float|null            $max_price Maximum price.
	 * @return array<string,string>
	 */
	private function apply_price_meta( array $clauses, ?float $min_price, ?float $max_price ): array {
		global $wpdb;

		$clauses['join'] .= " INNER JOIN {$wpdb->postmeta} woassistcart_ai_price ON ({$wpdb->posts}.ID = woassistcart_ai_price.post_id AND woassistcart_ai_price.meta_key = '_price') ";

		if ( null !== $min_price ) {
			$clauses['where'] .= $wpdb->prepare( ' AND woassistcart_ai_price.meta_value+0 >= %f ', $min_price );
		}

		if ( null !== $max_price ) {
			$clauses['where'] .= $wpdb->prepare( ' AND woassistcart_ai_price.meta_value+0 <= %f ', $max_price );
		}

		return $clauses;
	}
}
