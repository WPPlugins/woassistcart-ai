<?php
/**
 * Recommend products tool.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Tools\Catalog;

use WoassistcartAi\Contracts\Agent_Context_Interface;
use WoassistcartAi\Contracts\Recommender_Interface;
use WoassistcartAi\DTO\Requirement_Set;
use WoassistcartAi\Recommendation\Recommendation_Context_Builder;
use WoassistcartAi\Recommendation\Recommendation_Intent;
use WoassistcartAi\Recommendation\Recommendation_Service;
use WoassistcartAi\Search\Intent_Extractor;
use WoassistcartAi\Tools\Abstract_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Extracts requirements, searches WooCommerce, then returns scored catalog matches.
 *
 * @since 0.4.0
 */
final class Recommend_Products_Tool extends Abstract_Tool {

	/**
	 * Recommender.
	 *
	 * @since 0.4.0
	 * @var Recommender_Interface
	 */
	private Recommender_Interface $recommender;

	/**
	 * Intent extractor.
	 *
	 * @since 0.4.0
	 * @var Intent_Extractor
	 */
	private Intent_Extractor $extractor;

	/**
	 * Optional upsell/cross-sell service.
	 *
	 * @since 0.14.0
	 * @var Recommendation_Service|null
	 */
	private ?Recommendation_Service $service;

	/**
	 * Optional context builder.
	 *
	 * @since 0.14.0
	 * @var Recommendation_Context_Builder|null
	 */
	private ?Recommendation_Context_Builder $builder;

	/**
	 * Constructor.
	 *
	 * @since 0.4.0
	 *
	 * @param Recommender_Interface               $recommender Recommender.
	 * @param Intent_Extractor                    $extractor   Extractor.
	 * @param Recommendation_Service|null         $service     Optional recommendation service.
	 * @param Recommendation_Context_Builder|null $builder     Optional builder.
	 */
	public function __construct(
		Recommender_Interface $recommender,
		Intent_Extractor $extractor,
		?Recommendation_Service $service = null,
		?Recommendation_Context_Builder $builder = null
	) {
		$this->recommender = $recommender;
		$this->extractor    = $extractor;
		$this->service      = $service;
		$this->builder      = $builder;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'recommend_products';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description(): string {
		return 'Recommend catalog products. Use intent=upsell for a better version of the current product, intent=cross_sell for complementary accessories, or omit intent to rank matches for a shopper brief. Convert the request into structured filters. WooCommerce retrieves every product. Never invent products. Use seed_product_id only for a real product the shopper is viewing or just saw.';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_parameters_schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'         => array(
				'query'           => array(
					'type'      => 'string',
					'maxLength' => 200,
				),
				'category'        => array(
					'type'      => 'string',
					'maxLength' => 120,
				),
				'min_price'       => array(
					'type'    => 'number',
					'minimum' => 0,
					'maximum' => 100000000,
				),
				'max_price'       => array(
					'type'    => 'number',
					'minimum' => 0,
					'maximum' => 100000000,
				),
				'stock_status'    => array(
					'type' => 'string',
					'enum' => array( 'instock', 'outofstock', 'onbackorder' ),
				),
				'attributes'     => array(
					'type'                 => 'object',
					'additionalProperties' => array(
						'type'      => 'string',
						'maxLength' => 80,
					),
				),
				'needs'          => array(
					'type'     => 'array',
					'maxItems' => 8,
					'items'    => array(
						'type'      => 'string',
						'maxLength' => 40,
					),
				),
				'seed_product_id' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 2147483647,
				),
				'intent'          => array(
					'type' => 'string',
					'enum' => array( 'upsell', 'cross_sell', 'smart' ),
				),
				'on_sale'        => array(
					'type' => 'boolean',
				),
				'limit'          => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 8,
					'default' => 5,
				),
			),
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function execute( array $args, Agent_Context_Interface $context ): Tool_Result {
		$intent = Requirement_Set::normalize_intent( $args['intent'] ?? '' );

		if ( '' === $intent ) {
			$intent = Recommendation_Intent::from_message( (string) ( $args['query'] ?? '' ) );
		}

		$seed = isset( $args['seed_product_id'] ) ? max( 0, (int) $args['seed_product_id'] ) : 0;

		if ( 0 === $seed && '' !== $intent ) {
			$shown = $context->get_sales_state()->get_last_shown_ids();
			$seed  = isset( $shown[0] ) ? (int) $shown[0] : 0;
		}

		if ( 0 === $seed && '' !== $intent ) {
			$seed = $context->get_viewing_product_id();
		}

		if ( $this->service && $this->builder && '' !== $intent ) {
			$kind     = '' !== $intent ? $intent : 'smart';
			$query    = (string) ( $args['query'] ?? '' );
			$leftover = Recommendation_Intent::leftover_query( $query );
			$payload  = $this->service->recommend(
				$this->builder->for_chat( $seed, $kind, '' !== $leftover ? $leftover : $query )
			);
			$cards   = $payload['products'];

			if ( array() === $cards ) {
				return Tool_Result::empty(
					array(
						'recommendations' => array(),
						'cards'           => array(),
					),
					array(
						'candidate_count' => $payload['candidate_count'],
						'fallback'        => $payload['fallback'],
					),
					'No catalog products matched those requirements. Do not invent recommendations.'
				);
			}

			$refs = array();

			foreach ( $cards as $card ) {
				if ( isset( $card['ref'] ) && is_string( $card['ref'] ) ) {
					$refs[] = $card['ref'];
				}
			}

			$headline = '';

			if ( isset( $payload['blocks'][0]['headline'] ) ) {
				$headline = (string) $payload['blocks'][0]['headline'];
			}

			return Tool_Result::ok(
				array(
					'recommendations' => $cards,
					'cards'           => $cards,
					'blocks'          => $payload['blocks'],
					'headline'        => $headline,
				),
				$refs,
				array(
					'returned'        => count( $cards ),
					'candidate_count' => $payload['candidate_count'],
					'fallback'        => $payload['fallback'],
					'intent'          => $payload['intent'],
				),
				'Cite only these refs. Copy prices and stock from the payload. Frontend cards must refresh live price and stock.'
			);
		}

		$requirements = Requirement_Set::from_args( $args );

		if ( '' !== $requirements->query ) {
			$requirements = $requirements->merge_extracted( $this->extractor->extract( $requirements->query ) );
		}

		$payload = $this->recommender->recommend( $requirements );
		$rows    = $payload['recommendations'];

		if ( array() === $rows ) {
			return Tool_Result::empty(
				array(
					'recommendations' => array(),
					'cards'           => array(),
					'requirements'    => $requirements->to_array(),
				),
				array( 'candidate_count' => $payload['candidate_count'] ),
				'No catalog products matched those requirements. Do not invent recommendations.'
			);
		}

		$refs  = array();
		$cards = array();

		foreach ( $rows as $row ) {
			if ( isset( $row['ref'] ) && is_string( $row['ref'] ) ) {
				$refs[] = $row['ref'];
			}

			if ( isset( $row['card'] ) && is_array( $row['card'] ) ) {
				$cards[] = $row['card'];
			}
		}

		$payload['cards'] = $cards;

		return Tool_Result::ok(
			$payload,
			$refs,
			array(
				'returned'        => count( $rows ),
				'candidate_count' => $payload['candidate_count'],
			),
			'Cite only these refs. Copy prices and stock from the payload. Frontend cards must refresh live price and stock.'
		);
	}
}
