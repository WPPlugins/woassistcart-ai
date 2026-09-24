<?php
/**
 * Grounding builder.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Agent;

use WoassistcartAi\Contracts\Agent_Context_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Compact evidence block the model must cite.
 *
 * @since 0.3.0
 */
final class Grounding_Builder {

	/**
	 * Builds the evidence section.
	 *
	 * @since 0.3.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @return string
	 */
	public function build( Agent_Context_Interface $context ): string {
		$refs = $context->get_refs();

		if ( array() === $refs && array() === $context->get_evidence() ) {
			return "Evidence: none yet. You must call a catalog tool before naming any product, price or specification.\nIf a tool returns empty or not_found, tell the shopper the information is unavailable. Never invent products.";
		}

		$encoded = wp_json_encode( $context->get_evidence() );
		$json    = is_string( $encoded ) ? $encoded : '[]';

		if ( strlen( $json ) > 6000 ) {
			$json = substr( $json, 0, 5999 ) . '…';
		}

		return "Evidence refs: " . implode( ', ', $refs ) . "\nYou may only discuss products in this evidence set. Prices and stock must be copied from the evidence, never calculated or guessed.\n" . $json;
	}

	/**
	 * Collects product summaries from evidence for the client.
	 *
	 * @since 0.3.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @return array<int,array<string,mixed>>
	 */
	public function products( Agent_Context_Interface $context ): array {
		$products = array();

		foreach ( $context->get_evidence() as $item ) {
			if ( ! isset( $item['data'] ) || ! is_array( $item['data'] ) ) {
				continue;
			}

			if ( isset( $item['data']['products'] ) && is_array( $item['data']['products'] ) ) {
				foreach ( $item['data']['products'] as $product ) {
					if ( is_array( $product ) ) {
						$products[] = $product;
					}
				}
			}

			if ( isset( $item['data']['product'] ) && is_array( $item['data']['product'] ) ) {
				$products[] = $item['data']['product'];
			}

			if ( isset( $item['data']['recommendations'] ) && is_array( $item['data']['recommendations'] ) ) {
				foreach ( $item['data']['recommendations'] as $row ) {
					if ( isset( $row['card'] ) && is_array( $row['card'] ) ) {
						$products[] = $row['card'];
					} elseif ( isset( $row['product'] ) && is_array( $row['product'] ) ) {
						$products[] = $row['product'];
					}
				}
			}

			if ( isset( $item['data']['cards'] ) && is_array( $item['data']['cards'] ) ) {
				foreach ( $item['data']['cards'] as $card ) {
					if ( is_array( $card ) ) {
						$products[] = $card;
					}
				}
			}

			if ( isset( $item['data']['items'] ) && is_array( $item['data']['items'] ) ) {
				foreach ( $item['data']['items'] as $line ) {
					if ( is_array( $line ) ) {
						$products[] = $line;
					}
				}
			}

			if ( isset( $item['data']['card'] ) && is_array( $item['data']['card'] ) ) {
				$products[] = $item['data']['card'];
			}
		}

		$seen = array();
		$out  = array();

		foreach ( $products as $product ) {
			$id = isset( $product['id'] ) ? (int) $product['id'] : 0;

			if ( 0 < $id && isset( $seen[ $id ] ) ) {
				continue;
			}

			if ( 0 < $id ) {
				$seen[ $id ] = true;
			}

			$out[] = $product;
		}

		return $out;
	}

	/**
	 * Last comparison table from tool evidence, if any.
	 *
	 * @since 0.9.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @return array<string,mixed>|null
	 */
	public function comparison( Agent_Context_Interface $context ): ?array {
		$found = null;

		foreach ( $context->get_evidence() as $item ) {
			if ( ! isset( $item['data'] ) || ! is_array( $item['data'] ) ) {
				continue;
			}

			$data = $item['data'];

			if ( isset( $data['rows'] ) && is_array( $data['rows'] ) && isset( $data['cards'] ) && is_array( $data['cards'] ) ) {
				$found = $data;
			}
		}

		return $found;
	}

	/**
	 * Last cart snapshot from tool evidence, if any.
	 *
	 * @since 0.9.0
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @return array<string,mixed>|null
	 */
	public function cart( Agent_Context_Interface $context ): ?array {
		$found = null;

		foreach ( $context->get_evidence() as $item ) {
			if ( ! isset( $item['data'] ) || ! is_array( $item['data'] ) ) {
				continue;
			}

			$data = $item['data'];

			if ( ( isset( $data['_schema'] ) && 'cart.v1' === $data['_schema'] )
				|| ( isset( $data['item_count'], $data['totals'] ) )
			) {
				$found = $data;
			}
		}

		return $found;
	}

	/**
	 * Order projections from tool evidence.
	 *
	 * @since 0.10.1
	 *
	 * @param Agent_Context_Interface $context Context.
	 * @return array<int,array<string,mixed>>
	 */
	public function orders( Agent_Context_Interface $context ): array {
		$by_id = array();

		foreach ( $context->get_evidence() as $item ) {
			if ( ! isset( $item['data'] ) || ! is_array( $item['data'] ) ) {
				continue;
			}

			$data = $item['data'];
			$rows = array();

			if ( isset( $data['order'] ) && is_array( $data['order'] ) ) {
				$rows[] = $data['order'];
			}

			if ( isset( $data['orders'] ) && is_array( $data['orders'] ) ) {
				foreach ( $data['orders'] as $row ) {
					if ( is_array( $row ) ) {
						$rows[] = $row;
					}
				}
			}

			foreach ( $rows as $order ) {
				$id = isset( $order['id'] ) ? (int) $order['id'] : 0;

				if ( 1 > $id ) {
					continue;
				}

				$by_id[ $id ] = $order;
			}
		}

		return array_values( $by_id );
	}
}
