<?php
/**
 * Upsell and cross-sell orchestration.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Recommendation;

use WoassistcartAi\Contracts\Cache_Interface;
use WoassistcartAi\Contracts\Logger_Interface;
use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Contracts\Recommender_Interface;
use WoassistcartAi\Contracts\Related_Product_Source_Interface;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\DTO\Recommendation_Context;
use WoassistcartAi\DTO\Requirement_Set;

defined( 'ABSPATH' ) || exit;

/**
 * Finds candidates through the existing recommender (search + WooCommerce
 * relationships), then classifies and filters them for display.
 *
 * @since 0.14.0
 */
final class Recommendation_Service {

	private const CACHE_GROUP = 'recommendations';

	/**
	 * Config.
	 *
	 * @since 0.14.0
	 * @var Recommendation_Config
	 */
	private Recommendation_Config $config;

	/**
	 * Existing catalog recommender.
	 *
	 * @since 0.14.0
	 * @var Recommender_Interface
	 */
	private Recommender_Interface $recommender;

	/**
	 * Products.
	 *
	 * @since 0.14.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * WooCommerce relationships.
	 *
	 * @since 0.14.0
	 * @var Related_Product_Source_Interface
	 */
	private Related_Product_Source_Interface $related;

	/**
	 * Classifier.
	 *
	 * @since 0.14.0
	 * @var Recommendation_Classifier
	 */
	private Recommendation_Classifier $classifier;

	/**
	 * Cache.
	 *
	 * @since 0.14.0
	 * @var Cache_Interface
	 */
	private Cache_Interface $cache;

	/**
	 * Logger.
	 *
	 * @since 0.14.0
	 * @var Logger_Interface
	 */
	private Logger_Interface $logger;

	/**
	 * Merchant pairings and complementary IDs.
	 *
	 * @since 1.0.15
	 * @var Recommendation_Pairings|null
	 */
	private ?Recommendation_Pairings $pairings;

	/**
	 * Constructor.
	 *
	 * @since 0.14.0
	 *
	 * @param Recommendation_Config            $config      Config.
	 * @param Recommender_Interface            $recommender Existing recommender.
	 * @param Product_Service_Interface        $products    Products.
	 * @param Related_Product_Source_Interface $related     Related IDs.
	 * @param Recommendation_Classifier        $classifier  Classifier.
	 * @param Cache_Interface                  $cache       Cache.
	 * @param Logger_Interface                 $logger      Logger.
	 * @param Recommendation_Pairings|null     $pairings    Pairings.
	 */
	public function __construct(
		Recommendation_Config $config,
		Recommender_Interface $recommender,
		Product_Service_Interface $products,
		Related_Product_Source_Interface $related,
		Recommendation_Classifier $classifier,
		Cache_Interface $cache,
		Logger_Interface $logger,
		?Recommendation_Pairings $pairings = null
	) {
		$this->config      = $config;
		$this->recommender = $recommender;
		$this->products    = $products;
		$this->related     = $related;
		$this->classifier  = $classifier;
		$this->cache       = $cache;
		$this->logger      = $logger;
		$this->pairings    = $pairings;
	}

	/**
	 * Ranked recommendation blocks grounded in WooCommerce.
	 *
	 * @since 0.14.0
	 *
	 * @param Recommendation_Context $context Context.
	 * @return array<string,mixed>
	 */
	public function recommend( Recommendation_Context $context ): array {
		if ( ! $this->config->enabled() ) {
			return $this->empty_payload( $context, 0, false );
		}

		if ( 'product' === $context->source && ! $this->config->product_page_enabled() ) {
			return $this->empty_payload( $context, 0, false );
		}

		if ( 'cart' === $context->source && ! $this->config->cart_enabled() ) {
			return $this->empty_payload( $context, 0, false );
		}

		if ( 'chat' === $context->source && ! $this->config->chat_enabled() ) {
			return $this->empty_payload( $context, 0, false );
		}

		$context = $this->resolve_seed( $context );
		$key     = $this->cache_key( $context );
		$cached  = $this->cache->get( self::CACHE_GROUP, $key );

		if ( is_array( $cached ) && isset( $cached['blocks'] ) ) {
			$payload = $this->hydrate_cached( $cached, $context );
			$this->track( $payload, $context );

			return $payload;
		}

		$seed = 0 < $context->seed_id ? $this->products->get_product( $context->seed_id ) : null;
		$ai      = null;

		$upsell_ids         = array();
		$cross_ids          = array();
		$related_ids        = array();
		$pairing_ids        = array();
		$complementary_ids  = array();

		foreach ( $context->seed_ids() as $id ) {
			$upsell_ids  = array_merge( $upsell_ids, $this->related->upsell_ids( $id ) );
			$cross_ids   = array_merge( $cross_ids, $this->related->cross_sell_ids( $id ) );
			$related_ids = array_merge( $related_ids, $this->related->related_ids( $id, 8 ) );
			$seed_dto    = $this->products->get_product( $id );

			if ( $seed_dto instanceof Product_DTO && $this->pairings instanceof Recommendation_Pairings ) {
				$pairing_ids       = array_merge( $pairing_ids, $this->pairings->ids_for_product( $seed_dto ) );
				$complementary_ids = array_merge( $complementary_ids, $this->pairings->complementary_ids( $seed_dto ) );
			}
		}

		$upsell_ids        = $this->unique_ids( $upsell_ids );
		$cross_ids         = $this->unique_ids( $cross_ids );
		$related_ids       = $this->unique_ids( $related_ids );
		$pairing_ids       = $this->unique_ids( $pairing_ids );
		$complementary_ids = $this->unique_ids( $complementary_ids );

		$intent = $context->intent;

		if ( 'smart' === $intent && is_array( $ai ) && isset( $ai['intent'] ) && in_array( $ai['intent'], array( 'upsell', 'cross_sell' ), true ) ) {
			$intent = $ai['intent'];
		}

		$kinds = array();

		if ( in_array( $intent, array( 'upsell', 'smart' ), true ) ) {
			$kinds[] = 'upsell';
		}

		if ( in_array( $intent, array( 'cross_sell', 'smart' ), true ) ) {
			$kinds[] = 'cross_sell';
		}

		$blocks           = array();
		$candidate_count  = 0;
		$used             = $context->exclude_ids();

		foreach ( $kinds as $kind ) {
			$pass = $this->pass(
				$kind,
				$context,
				$seed instanceof Product_DTO ? $seed : null,
				$ai,
				$upsell_ids,
				$cross_ids,
				$related_ids,
				$pairing_ids,
				$complementary_ids,
				$used
			);
			$candidate_count += $pass['candidate_count'];

			if ( array() === $pass['products'] ) {
				continue;
			}

			foreach ( $pass['products'] as $card ) {
				$used[] = (int) $card['id'];
			}

			$blocks[] = array(
				'kind'     => $kind,
				'headline' => $this->classifier->headline( $kind, $context->source ),
				'products' => $pass['products'],
			);
		}

		$payload = array(
			'blocks'          => $blocks,
			'products'        => $this->flatten( $blocks ),
			'candidate_count' => $candidate_count,
			'fallback'        => ! is_array( $ai ),
			'intent'          => $intent,
			'source'          => $context->source,
		);

		$this->cache->set( self::CACHE_GROUP, $key, $payload, 120 );
		$this->logger->debug(
			'Recommendations built.',
			array(
				'type'            => $intent,
				'source'          => $context->source,
				'candidate_count' => $candidate_count,
				'final_count'     => count( $payload['products'] ),
				'fallback'        => $payload['fallback'],
			)
		);

		$this->track( $payload, $context );

		return $payload;
	}

	/**
	 * One classified pass through the existing recommender.
	 *
	 * @since 0.14.0
	 *
	 * @param string                         $kind        upsell|cross_sell.
	 * @param Recommendation_Context         $context     Context.
	 * @param Product_DTO|null               $seed        Seed.
	 * @param array<string,mixed>|null       $ai          Optional AI queries.
	 * @param int[]                          $upsell_ids         WC upsells.
	 * @param int[]                          $cross_ids          WC cross-sells.
	 * @param int[]                          $related_ids        WC related.
	 * @param int[]                          $pairing_ids        Merchant pairings.
	 * @param int[]                          $complementary_ids  Complementary catalog IDs.
	 * @param int[]                          $exclude            Already chosen IDs.
	 * @return array{products:array<int,array<string,mixed>>,candidate_count:int}
	 */
	private function pass(
		string $kind,
		Recommendation_Context $context,
		?Product_DTO $seed,
		?array $ai,
		array $upsell_ids,
		array $cross_ids,
		array $related_ids,
		array $pairing_ids,
		array $complementary_ids,
		array $exclude
	): array {
		$extra = 'upsell' === $kind
			? array_merge( $upsell_ids, $related_ids )
			: array_merge( $cross_ids, $pairing_ids, $complementary_ids );
		$extra = $this->unique_ids( $extra );

		$query    = $this->query_for( $kind, $context, $seed, $ai );
		$category = '';
		$min      = null;
		$max      = null;

		if ( 'upsell' === $kind && $seed instanceof Product_DTO ) {
			$category = $this->primary_category( $seed );

			if ( $seed->price ) {
				$min = round( $seed->price->as_major() * 1.05, 2 );
				$max = round( $seed->price->as_major() * 2.5, 2 );
			}
		}

		$requirements = new Requirement_Set(
			$query,
			$category,
			$min,
			$max,
			'instock',
			array(),
			array(),
			$context->seed_id,
			max( 8, $this->config->max_results() * 2 ),
			false,
			$exclude,
			$extra,
			$kind
		);

		$payload = $this->recommender->recommend( $requirements );
		$rows    = isset( $payload['recommendations'] ) && is_array( $payload['recommendations'] )
			? $payload['recommendations']
			: array();
		$rows    = $this->prefer_extra_rows( $extra, $rows );
		$out     = array();
		$limit   = $this->config->max_results();

		foreach ( $rows as $row ) {
			$product = $this->product_from_row( $row );

			if ( ! $product instanceof Product_DTO ) {
				continue;
			}

			if ( in_array( $product->id, $exclude, true ) ) {
				continue;
			}

			$forced_cross = 'cross_sell' === $kind && in_array( $product->id, $complementary_ids, true );
			$forced_pair  = in_array( $product->id, $pairing_ids, true );

			if ( $forced_cross && ! $forced_pair && $this->is_expensive_unrelated( $product, $seed ) ) {
				continue;
			}

			$classified = $this->classifier->classify(
				$product,
				$seed,
				'upsell' === $kind ? $this->unique_ids( array_merge( $upsell_ids, $pairing_ids ) ) : $upsell_ids,
				'cross_sell' === $kind ? $this->unique_ids( array_merge( $cross_ids, $pairing_ids ) ) : $cross_ids,
				$related_ids
			);

			if ( $forced_pair ) {
				$classified = $kind;
			} elseif ( $forced_cross ) {
				$classified = 'cross_sell';
			}

			if ( '' === $classified ) {
				continue;
			}

			$accept = $classified === $kind
				|| ( 'smart' === $classified && 'cross_sell' === $kind && array() === $extra );

			if ( ! $accept ) {
				continue;
			}

			$reason = $this->classifier->reason( $kind, $product, $seed, $upsell_ids, $cross_ids );
			$card   = $product->to_card( $reason );
			$card['recommendation_kind'] = $kind;
			$out[] = $card;

			if ( $limit <= count( $out ) ) {
				break;
			}
		}

		if ( array() === $out && 'cart' === $context->source && 'cross_sell' === $kind ) {
			$out = $this->cart_fallback_cards( $rows, $seed, $exclude, $upsell_ids, $cross_ids, $related_ids, $kind, $limit );
		}

		return array(
			'products'        => $out,
			'candidate_count' => (int) ( $payload['candidate_count'] ?? count( $rows ) ),
		);
	}

	/**
	 * Last-resort cart suggestions from live catalog rows already retrieved.
	 *
	 * Used when WooCommerce has no linked upsells/cross-sells. Never invents IDs.
	 *
	 * @since 0.15.0
	 *
	 * @param array<int,mixed>   $rows        Recommender rows.
	 * @param Product_DTO|null   $seed        Seed.
	 * @param int[]              $exclude     Cart and already-chosen IDs.
	 * @param int[]              $upsell_ids  WC upsells.
	 * @param int[]              $cross_ids   WC cross-sells.
	 * @param int[]              $related_ids WC related.
	 * @param string             $kind        Pass kind.
	 * @param int                $limit       Max cards.
	 * @return array<int,array<string,mixed>>
	 */
	private function cart_fallback_cards(
		array $rows,
		?Product_DTO $seed,
		array $exclude,
		array $upsell_ids,
		array $cross_ids,
		array $related_ids,
		string $kind,
		int $limit
	): array {
		$out = array();

		foreach ( $rows as $row ) {
			$product = $this->product_from_row( $row );

			if ( ! $product instanceof Product_DTO || in_array( $product->id, $exclude, true ) ) {
				continue;
			}

			$classified = $this->classifier->classify( $product, $seed, $upsell_ids, $cross_ids, $related_ids );

			if ( '' !== $classified ) {
				continue;
			}

			if ( $this->is_expensive_unrelated( $product, $seed ) ) {
				continue;
			}

			$reason = $this->classifier->reason( 'cross_sell' === $kind ? 'cross_sell' : 'smart', $product, $seed, $upsell_ids, $cross_ids );
			$card   = $product->to_card( $reason );
			$card['recommendation_kind'] = 'smart';
			$out[] = $card;

			if ( $limit <= count( $out ) ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Whether a candidate is an expensive product from another range.
	 *
	 * @since 0.15.0
	 *
	 * @param Product_DTO      $candidate Candidate.
	 * @param Product_DTO|null $seed      Seed.
	 * @return bool
	 */
	private function is_expensive_unrelated( Product_DTO $candidate, ?Product_DTO $seed ): bool {
		if ( ! $seed instanceof Product_DTO || ! $seed->price || ! $candidate->price ) {
			return false;
		}

		$seed_price = $seed->price->as_major();
		$cand_price = $candidate->price->as_major();
		$same       = $this->primary_category( $seed ) !== '' && $this->primary_category( $seed ) === $this->primary_category( $candidate );

		if ( $same ) {
			return false;
		}

		return $cand_price > ( $seed_price * 1.5 );
	}

	/**
	 * Keyword used for the existing search pass.
	 *
	 * @since 0.14.0
	 *
	 * @param string                   $kind    Kind.
	 * @param Recommendation_Context   $context Context.
	 * @param Product_DTO|null         $seed    Seed.
	 * @param array<string,mixed>|null $ai      AI payload.
	 * @return string
	 */
	private function query_for( string $kind, Recommendation_Context $context, ?Product_DTO $seed, ?array $ai ): string {
		$leftover = Recommendation_Intent::leftover_query( $context->query );

		if ( '' !== $leftover ) {
			return $leftover;
		}

		if ( '' !== $context->query && '' === Recommendation_Intent::from_message( $context->query ) ) {
			return $context->query;
		}

		if ( 'cross_sell' === $kind ) {
			return '';
		}

		if ( 'upsell' === $kind && is_array( $ai ) && '' !== (string) ( $ai['upsell_query'] ?? '' ) ) {
			return (string) $ai['upsell_query'];
		}

		if ( 'cross_sell' === $kind && is_array( $ai ) && isset( $ai['accessory_queries'][0] ) ) {
			return (string) $ai['accessory_queries'][0];
		}

		if ( $seed instanceof Product_DTO ) {
			return $this->name_tokens( $seed->name );
		}

		return '';
	}

	/**
	 * First category slug on a product.
	 *
	 * @since 0.14.0
	 *
	 * @param Product_DTO $product Product.
	 * @return string
	 */
	private function primary_category( Product_DTO $product ): string {
		foreach ( $product->categories as $category ) {
			if ( isset( $category['slug'] ) && is_string( $category['slug'] ) && '' !== $category['slug'] ) {
				return sanitize_title( $category['slug'] );
			}
		}

		return '';
	}

	/**
	 * Distinctive tokens from a product name.
	 *
	 * @since 0.14.0
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private function name_tokens( string $name ): string {
		$stop   = array( 'the', 'and', 'for', 'with', 'new' );
		$tokens = preg_split( '/[\s\-]+/', strtolower( $name ) ) ?: array();
		$kept   = array();

		foreach ( $tokens as $token ) {
			$token = preg_replace( '/[^a-z0-9]/', '', $token ) ?? '';

			if ( 2 >= strlen( $token ) || in_array( $token, $stop, true ) ) {
				continue;
			}

			$kept[] = $token;

			if ( 4 <= count( $kept ) ) {
				break;
			}
		}

		return implode( ' ', $kept );
	}

	/**
	 * Puts linked, paired and complementary IDs ahead of scored search rows.
	 *
	 * @since 1.0.15
	 *
	 * @param int[]              $extra Extra catalog IDs.
	 * @param array<int,mixed>   $rows  Scored recommender rows.
	 * @return array<int,mixed>
	 */
	private function prefer_extra_rows( array $extra, array $rows ): array {
		$ordered = array();
		$seen    = array();

		foreach ( $extra as $id ) {
			$id = absint( $id );

			if ( 1 > $id || isset( $seen[ $id ] ) ) {
				continue;
			}

			$ordered[]  = array(
				'product' => array( 'id' => $id ),
			);
			$seen[ $id ] = true;
		}

		foreach ( $rows as $row ) {
			$id = 0;

			if ( is_array( $row ) && isset( $row['product']['id'] ) ) {
				$id = (int) $row['product']['id'];
			} elseif ( is_array( $row ) && isset( $row['card']['id'] ) ) {
				$id = (int) $row['card']['id'];
			}

			if ( 0 < $id && isset( $seen[ $id ] ) ) {
				continue;
			}

			$ordered[] = $row;

			if ( 0 < $id ) {
				$seen[ $id ] = true;
			}
		}

		return $ordered;
	}

	/**
	 * Hydrates a product from a recommender row.
	 *
	 * @since 0.14.0
	 *
	 * @param mixed $row Row.
	 * @return Product_DTO|null
	 */
	private function product_from_row( mixed $row ): ?Product_DTO {
		if ( ! is_array( $row ) ) {
			return null;
		}

		$id = 0;

		if ( isset( $row['product']['id'] ) ) {
			$id = (int) $row['product']['id'];
		} elseif ( isset( $row['card']['id'] ) ) {
			$id = (int) $row['card']['id'];
		}

		return 0 < $id ? $this->products->get_product( $id ) : null;
	}

	/**
	 * Unique positive IDs.
	 *
	 * @since 0.14.0
	 *
	 * @param int[] $ids IDs.
	 * @return int[]
	 */
	private function unique_ids( array $ids ): array {
		return array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, 24 );
	}

	/**
	 * Flattens block cards.
	 *
	 * @since 0.14.0
	 *
	 * @param array<int,array<string,mixed>> $blocks Blocks.
	 * @return array<int,array<string,mixed>>
	 */
	private function flatten( array $blocks ): array {
		$out = array();

		foreach ( $blocks as $block ) {
			$products = isset( $block['products'] ) && is_array( $block['products'] ) ? $block['products'] : array();

			foreach ( $products as $product ) {
				if ( is_array( $product ) ) {
					$out[] = $product;
				}
			}
		}

		return $out;
	}

	/**
	 * Re-hydrates cached IDs through live catalog reads.
	 *
	 * @since 0.14.0
	 *
	 * @param array<string,mixed>    $cached  Cached payload.
	 * @param Recommendation_Context $context Context.
	 * @return array<string,mixed>
	 */
	private function hydrate_cached( array $cached, Recommendation_Context $context ): array {
		$blocks = array();

		if ( isset( $cached['blocks'] ) && is_array( $cached['blocks'] ) ) {
			foreach ( $cached['blocks'] as $block ) {
				if ( ! is_array( $block ) || empty( $block['products'] ) || ! is_array( $block['products'] ) ) {
					continue;
				}

				$ids = array();

				foreach ( $block['products'] as $card ) {
					if ( is_array( $card ) && isset( $card['id'] ) ) {
						$ids[] = (int) $card['id'];
					}
				}

				$live = $this->products->get_products( $ids );
				$out  = array();

				foreach ( $ids as $id ) {
					if ( ! isset( $live[ $id ] ) || in_array( $id, $context->exclude_ids(), true ) ) {
						continue;
					}

					$reason = '';

					foreach ( $block['products'] as $card ) {
						if ( is_array( $card ) && (int) ( $card['id'] ?? 0 ) === $id && isset( $card['reason'] ) ) {
							$reason = (string) $card['reason'];
							break;
						}
					}

					$fresh = $live[ $id ]->to_card( $reason );
					$fresh['recommendation_kind'] = sanitize_key( (string) ( $block['kind'] ?? 'smart' ) );
					$out[] = $fresh;
				}

				if ( array() === $out ) {
					continue;
				}

				$blocks[] = array(
					'kind'     => sanitize_key( (string) ( $block['kind'] ?? 'smart' ) ),
					'headline' => isset( $block['headline'] ) ? (string) $block['headline'] : '',
					'products' => $out,
				);
			}
		}

		$cached['blocks']   = $blocks;
		$cached['products'] = $this->flatten( $blocks );

		return $cached;
	}

	/**
	 * Cache key for a context.
	 *
	 * @since 0.14.0
	 *
	 * @param Recommendation_Context $context Context.
	 * @return string
	 */
	private function cache_key( Recommendation_Context $context ): string {
		$material = wp_json_encode(
			array(
				$context->seed_id,
				$context->cart_ids,
				$context->intent,
				$context->source,
				$context->query,
				$this->config->max_results(),
				4,
				$this->pairings instanceof Recommendation_Pairings ? $this->pairings->rows() : array(),
			)
		);

		return md5( is_string( $material ) ? $material : '' );
	}

	/**
	 * Uses a named leftover product as the seed when the shopper mentioned one.
	 *
	 * @since 1.0.15
	 *
	 * @param Recommendation_Context $context Context.
	 * @return Recommendation_Context
	 */
	private function resolve_seed( Recommendation_Context $context ): Recommendation_Context {
		if ( 0 < $context->seed_id || ! $this->pairings instanceof Recommendation_Pairings ) {
			return $context;
		}

		$leftover = Recommendation_Intent::leftover_query( $context->query );

		if ( '' === $leftover ) {
			$leftover = '' === Recommendation_Intent::from_message( $context->query ) ? $context->query : '';
		}

		$id = '' !== $leftover ? $this->pairings->product_id_for_query( $leftover ) : 0;

		if ( 1 > $id ) {
			return $context;
		}

		return new Recommendation_Context(
			$id,
			$context->cart_ids,
			$context->intent,
			$context->source,
			$context->query
		);
	}

	/**
	 * Empty payload.
	 *
	 * @since 0.14.0
	 *
	 * @param Recommendation_Context $context Context.
	 * @param int                    $count   Candidates.
	 * @param bool                   $fallback Fallback flag.
	 * @return array<string,mixed>
	 */
	private function empty_payload( Recommendation_Context $context, int $count, bool $fallback ): array {
		return array(
			'blocks'          => array(),
			'products'        => array(),
			'candidate_count' => $count,
			'fallback'        => $fallback,
			'intent'          => $context->intent,
			'source'          => $context->source,
		);
	}

	/**
	 * Records a recommendation event when products were shown.
	 *
	 * @since 0.15.0
	 *
	 * @param array<string,mixed>    $payload Payload.
	 * @param Recommendation_Context $context Context.
	 * @return void
	 */
	private function track( array $payload, Recommendation_Context $context ): void {
		unset( $payload, $context );
	}
}
