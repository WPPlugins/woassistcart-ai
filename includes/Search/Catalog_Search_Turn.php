<?php
/**
 * Catalog search turn when no AI provider is configured.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Agent\Agent_Context;
use WoassistcartAi\Agent\Agent_Turn;
use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Contracts\Tool_Orchestrator_Interface;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\Language\Fallback_Messages;
use WoassistcartAi\Provider\Tool_Call;
use WoassistcartAi\Recommendation\Recommendation_Context_Builder;
use WoassistcartAi\Recommendation\Recommendation_Intent;
use WoassistcartAi\Recommendation\Recommendation_Service;
use WoassistcartAi\Sales\Sales_State;
use WoassistcartAi\Tools\Catalog\Search_Products_Tool;
use WoassistcartAi\Tools\Tool_Result;

defined( 'ABSPATH' ) || exit;

/**
 * Runs WooCommerce search from the shopper message. Never calls an LLM.
 *
 * @since 0.10.0
 */
final class Catalog_Search_Turn {

	/**
	 * Search tool.
	 *
	 * @since 0.10.0
	 * @var Search_Products_Tool
	 */
	private Search_Products_Tool $tool;

	/**
	 * Rule-based parser.
	 *
	 * @since 0.10.0
	 * @var Intent_Extractor
	 */
	private Intent_Extractor $extractor;

	/**
	 * Live catalog reads.
	 *
	 * @since 0.10.0
	 * @var Product_Service_Interface
	 */
	private Product_Service_Interface $products;

	/**
	 * Optional mutating-tool path for add-to-cart confirmation.
	 *
	 * @since 0.10.0
	 * @var Tool_Orchestrator_Interface|null
	 */
	private ?Tool_Orchestrator_Interface $executor;

	/**
	 * Optional recommendation service.
	 *
	 * @since 0.14.0
	 * @var Recommendation_Service|null
	 */
	private ?Recommendation_Service $recommendations;

	/**
	 * Optional recommendation context builder.
	 *
	 * @since 0.14.0
	 * @var Recommendation_Context_Builder|null
	 */
	private ?Recommendation_Context_Builder $rec_builder;

	/**
	 * Fallback copy when catalog search returns no products.
	 *
	 * @since 0.16.1
	 * @var Fallback_Messages
	 */
	private Fallback_Messages $fallbacks;

	/**
	 * Constructor.
	 *
	 * @since 0.10.0
	 *
	 * @param Search_Products_Tool                $tool             Search tool.
	 * @param Intent_Extractor                    $extractor        Intent extractor.
	 * @param Product_Service_Interface           $products         Product service.
	 * @param Tool_Orchestrator_Interface|null    $executor         Tool executor.
	 * @param Recommendation_Service|null         $recommendations  Recommendations.
	 * @param Recommendation_Context_Builder|null $rec_builder      Context builder.
	 * @param Fallback_Messages|null              $fallbacks        Fallback messages.
	 */
	public function __construct(
		Search_Products_Tool $tool,
		Intent_Extractor $extractor,
		Product_Service_Interface $products,
		?Tool_Orchestrator_Interface $executor = null,
		?Recommendation_Service $recommendations = null,
		?Recommendation_Context_Builder $rec_builder = null,
		?Fallback_Messages $fallbacks = null
	) {
		$this->tool             = $tool;
		$this->extractor        = $extractor;
		$this->products         = $products;
		$this->executor         = $executor;
		$this->recommendations  = $recommendations;
		$this->rec_builder      = $rec_builder;
		$this->fallbacks        = $fallbacks ?? new Fallback_Messages();
	}

	/**
	 * Executes a catalog-only turn.
	 *
	 * @since 0.10.0
	 *
	 * @param Agent_Context $context Context.
	 * @param string        $message Shopper message.
	 * @return Agent_Turn
	 */
	public function run( Agent_Context $context, string $message ): Agent_Turn {
		$intent = Followup_Intent::from_message( $message );
		$state  = $context->get_sales_state();

		if ( $intent->is_order_status() || ( '' !== $intent->email && '' !== $state->get_pending_order_number() ) ) {
			return $this->order_followup( $context, $intent );
		}

		if ( $intent->is_buy() ) {
			return $this->buy_followup( $context );
		}

		$rec = $this->recommendation_followup( $context, $message );

		if ( $rec instanceof Agent_Turn ) {
			return $rec;
		}

		$criteria = $this->extractor->extract( $intent->search_text( $message ) );
		$result   = $this->tool->execute( $criteria->to_array(), $context );
		$state->record_result( 'search_products', $result );
		$products = $this->products_from_result( $result );
		$refs     = $result->refs;
		$similar  = ! empty( $result->meta['similar'] );

		if ( array() === $products ) {
			$text = $this->fallbacks->get( $context->get_response_language(), Fallback_Messages::KEY_NO_PRODUCTS );
		} elseif ( $similar ) {
			$text = __( 'No exact matches found. Here are some similar products you may like.', 'woassistcart-ai' );
		} else {
			$text = __( 'Here are the closest matches.', 'woassistcart-ai' );
		}

		return $this->turn(
			$text,
			$refs,
			$products,
			'search',
			array(
				'search' => array(
					'mode'     => 'native',
					'ai'       => false,
					'similar'  => $similar,
					'followup' => 'search',
				),
			)
		);
	}

	/**
	 * Looks up a quoted order via WooCommerce. Never searches the catalog for the order ID.
	 *
	 * @since 0.10.0
	 *
	 * @param Agent_Context   $context Context.
	 * @param Followup_Intent $intent  Intent.
	 * @return Agent_Turn
	 */
	private function order_followup( Agent_Context $context, Followup_Intent $intent ): Agent_Turn {
		$state  = $context->get_sales_state();
		$number = '' !== $intent->order_number ? $intent->order_number : $state->get_pending_order_number();

		if ( '' === $number ) {
			return $this->turn(
				__( 'Share your order number to look it up. You can also search for a product by name.', 'woassistcart-ai' ),
				array(),
				array(),
				'order_status'
			);
		}

		if ( ! $this->executor ) {
			$state->set_pending_order_number( $number );

			return $this->turn( $this->guest_email_prompt( $number ), array(), array(), 'order_status' );
		}

		if ( '' !== $intent->email && ! $context->is_logged_in() ) {
			$result = $this->executor->execute(
				new Tool_Call(
					'native-verify-' . md5( $number ),
					'verify_guest_order',
					array(
						'order_number' => $number,
						'email'        => $intent->email,
					)
				),
				$context
			);

			return $this->order_tool_turn( $state, $number, $result );
		}

		$result = $this->executor->execute(
			new Tool_Call(
				'native-order-' . md5( $number ),
				'get_order',
				array( 'order_number' => $number )
			),
			$context
		);

		return $this->order_tool_turn( $state, $number, $result );
	}

	/**
	 * Maps an order tool result to shopper-facing text.
	 *
	 * @since 0.10.0
	 *
	 * @param Sales_State $state  Sales state.
	 * @param string      $number Order number.
	 * @param Tool_Result $result Tool result.
	 * @return Agent_Turn
	 */
	private function order_tool_turn( Sales_State $state, string $number, Tool_Result $result ): Agent_Turn {
		if ( Tool_Result::STATUS_OK === $result->status && isset( $result->data['order'] ) && is_array( $result->data['order'] ) ) {
			$state->clear_pending_order_number();

			return $this->turn(
				$this->order_summary_text( $result->data['order'] ),
				$result->refs,
				array(),
				'order_status',
				array( 'order' => $result->data['order'] )
			);
		}

		if ( Tool_Result::STATUS_NOT_PERMITTED === $result->status ) {
			$state->set_pending_order_number( $number );

			return $this->turn( $this->guest_email_prompt( $number ), array(), array(), 'order_status' );
		}

		if ( Tool_Result::STATUS_NOT_FOUND === $result->status ) {
			return $this->turn(
				__( 'No matching order was found.', 'woassistcart-ai' ),
				array(),
				array(),
				'order_status'
			);
		}

		if ( Tool_Result::STATUS_INVALID_ARGUMENTS === $result->status ) {
			$state->set_pending_order_number( $number );

			return $this->turn(
				__( 'Enter the billing email used at checkout.', 'woassistcart-ai' ),
				array(),
				array(),
				'order_status'
			);
		}

		return $this->turn(
			__( 'I could not look up that order right now.', 'woassistcart-ai' ),
			array(),
			array(),
			'order_status'
		);
	}

	/**
	 * Guest proof prompt. Does not reveal whether the order exists.
	 *
	 * @since 0.10.0
	 *
	 * @param string $number Order number.
	 * @return string
	 */
	private function guest_email_prompt( string $number ): string {
		return sprintf(
			/* translators: %s order number */
			__( 'I can look up order #%s. Reply with the billing email used at checkout.', 'woassistcart-ai' ),
			$number
		);
	}

	/**
	 * Shopper-facing order facts from a live WooCommerce payload.
	 *
	 * @since 0.10.0
	 *
	 * @param array<string,mixed> $order Order array.
	 * @return string
	 */
	private function order_summary_text( array $order ): string {
		$number = isset( $order['number'] ) ? (string) $order['number'] : (string) ( $order['id'] ?? '' );
		$status = isset( $order['status_label'] ) ? (string) $order['status_label'] : (string) ( $order['status'] ?? '' );

		return sprintf(
			/* translators: 1: order number, 2: status label */
			__( 'Order #%1$s is %2$s.', 'woassistcart-ai' ),
			$number,
			$status
		);
	}

	/**
	 * Re-shows the last grounded product instead of searching buy/order phrases.
	 *
	 * @since 0.10.0
	 *
	 * @param Agent_Context $context Context.
	 * @return Agent_Turn
	 */
	private function buy_followup( Agent_Context $context ): Agent_Turn {
		$ids      = $context->get_sales_state()->get_last_shown_ids();
		$products = $this->hydrate_cards( $ids );

		if ( array() === $products ) {
			return $this->turn(
				__( 'Tell me which product you want to order.', 'woassistcart-ai' ),
				array(),
				array(),
				'buy'
			);
		}

		$first = $products[0]['dto'] ?? null;

		if ( $first instanceof Product_DTO && 1 === count( $products ) ) {
			$staged = $this->maybe_stage_add_to_cart( $context, $first );

			if ( $staged ) {
				return $staged;
			}
		}

		$cards = array();
		$refs  = array();

		foreach ( $products as $row ) {
			$cards[] = $row['card'];
			$refs[]  = $row['ref'];
		}

		return $this->turn( $this->buy_prompt( $products ), $refs, $cards, 'buy' );
	}

	/**
	 * Stages add-to-cart confirmation for one simple purchasable product.
	 *
	 * @since 0.10.0
	 *
	 * @param Agent_Context $context Context.
	 * @param Product_DTO   $product Product.
	 * @return Agent_Turn|null
	 */
	private function maybe_stage_add_to_cart( Agent_Context $context, Product_DTO $product ): ?Agent_Turn {
		if ( ! $this->executor || $context->is_read_only() ) {
			return null;
		}

		if ( 'simple' !== $product->type || ! $product->purchasable ) {
			return null;
		}

		$result = $this->executor->execute(
			new Tool_Call( 'native-buy-' . $product->id, 'add_to_cart', array( 'product_id' => $product->id ) ),
			$context
		);

		if ( Tool_Result::STATUS_CONFIRMATION_REQUIRED !== $result->status ) {
			return null;
		}

		$context->add_evidence( $result );

		$card = $product->to_card();

		if ( isset( $result->data['card'] ) && is_array( $result->data['card'] ) ) {
			$card = $result->data['card'];
		} elseif ( isset( $result->data['cards'][0] ) && is_array( $result->data['cards'][0] ) ) {
			$card = $result->data['cards'][0];
		}

		$text = (string) ( $result->message ?? __( 'Please confirm this cart change.', 'woassistcart-ai' ) );

		return new Agent_Turn(
			Agent_Turn::STATUS_AWAITING_CONFIRMATION,
			$text,
			$result->refs ?: array( $product->ref ),
			array( $card ),
			array(
				'intent_uuid'  => isset( $result->data['intent_uuid'] ) ? (string) $result->data['intent_uuid'] : '',
				'confirmation' => $result->data,
				'search'       => array(
					'mode'     => 'native',
					'ai'       => false,
					'followup' => 'buy',
				),
			)
		);
	}

	/**
	 * Shopper-facing prompt when confirmation is not staged.
	 *
	 * @since 0.10.0
	 *
	 * @param array<int,array{dto:Product_DTO,card:array<string,mixed>,ref:string}> $products Hydrated rows.
	 * @return string
	 */
	private function buy_prompt( array $products ): string {
		if ( 1 < count( $products ) ) {
			return __( 'Which of these would you like to order? Use Add to cart on a card.', 'woassistcart-ai' );
		}

		$product = $products[0]['dto'];

		if ( 'variable' === $product->type ) {
			return sprintf(
				/* translators: %s product name */
				__( 'Choose options on %s, then add it to the cart.', 'woassistcart-ai' ),
				$product->name
			);
		}

		if ( ! $product->purchasable || 'instock' !== $product->stock_status ) {
			return sprintf(
				/* translators: %s product name */
				__( '%s cannot be added to the cart right now.', 'woassistcart-ai' ),
				$product->name
			);
		}

		return sprintf(
			/* translators: %s product name */
			__( 'Use Add to cart on %s to place your order.', 'woassistcart-ai' ),
			$product->name
		);
	}

	/**
	 * Upsell or accessory follow-up using the existing recommendation layer.
	 *
	 * @since 0.14.0
	 *
	 * @param Agent_Context $context Context.
	 * @param string        $message Shopper message.
	 * @return Agent_Turn|null
	 */
	private function recommendation_followup( Agent_Context $context, string $message ): ?Agent_Turn {
		if ( ! $this->recommendations || ! $this->rec_builder ) {
			return null;
		}

		$kind = Recommendation_Intent::from_message( $message );

		if ( '' === $kind ) {
			return null;
		}

		$shown = $context->get_sales_state()->get_last_shown_ids();
		$seed  = isset( $shown[0] ) ? (int) $shown[0] : 0;
		$result = $this->recommendations->recommend(
			$this->rec_builder->for_chat( $seed, $kind, $message )
		);
		$products = isset( $result['products'] ) && is_array( $result['products'] ) ? $result['products'] : array();
		$refs     = array();

		foreach ( $products as $product ) {
			if ( isset( $product['ref'] ) && is_string( $product['ref'] ) ) {
				$refs[] = $product['ref'];
			}
		}

		if ( array() === $products ) {
			return $this->turn(
				__( 'No matching products were found.', 'woassistcart-ai' ),
				array(),
				array(),
				'search'
			);
		}

		$headline = isset( $result['blocks'][0]['headline'] ) ? (string) $result['blocks'][0]['headline'] : '';

		if ( '' === $headline ) {
			$headline = __( 'Recommended for you', 'woassistcart-ai' );
		}

		$context->get_sales_state()->record_result(
			'recommend_products',
			Tool_Result::ok( array( 'products' => $products ), $refs )
		);

		return $this->turn(
			$headline,
			$refs,
			$products,
			'search',
			array(
				'recommend' => array(
					'intent'   => $kind,
					'fallback' => ! empty( $result['fallback'] ),
				),
			)
		);
	}

	/**
	 * Live product cards for grounded IDs.
	 *
	 * @since 0.10.0
	 *
	 * @param int[] $ids Product IDs.
	 * @return array<int,array{dto:Product_DTO,card:array<string,mixed>,ref:string}>
	 */
	private function hydrate_cards( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}

		$found = $this->products->get_products( $ids );
		$out   = array();

		foreach ( $ids as $id ) {
			if ( ! isset( $found[ $id ] ) ) {
				continue;
			}

			$dto   = $found[ $id ];
			$out[] = array(
				'dto'  => $dto,
				'card' => $dto->to_card(),
				'ref'  => $dto->ref,
			);
		}

		return $out;
	}

	/**
	 * Product rows from a tool result.
	 *
	 * @since 0.10.0
	 *
	 * @param Tool_Result $result Tool result.
	 * @return array<int,array<string,mixed>>
	 */
	private function products_from_result( Tool_Result $result ): array {
		$products = $result->data['products'] ?? array();

		if ( ! is_array( $products ) ) {
			return array();
		}

		$out = array();

		foreach ( $products as $product ) {
			if ( is_array( $product ) ) {
				$out[] = $product;
			}
		}

		return $out;
	}

	/**
	 * Final native turn envelope.
	 *
	 * @since 0.10.0
	 *
	 * @param string                         $text     Assistant text.
	 * @param string[]                       $refs     Refs.
	 * @param array<int,array<string,mixed>> $products Product rows.
	 * @param string                         $followup Follow-up kind.
	 * @param array<string,mixed>            $extra    Extra turn meta.
	 * @return Agent_Turn
	 */
	private function turn( string $text, array $refs, array $products, string $followup, array $extra = array() ): Agent_Turn {
		return new Agent_Turn(
			Agent_Turn::STATUS_FINAL,
			$text,
			$refs,
			$products,
			array_merge(
				array(
					'search' => array(
						'mode'     => 'native',
						'ai'       => false,
						'followup' => $followup,
					),
				),
				$extra
			)
		);
	}
}
