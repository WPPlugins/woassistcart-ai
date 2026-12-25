<?php
/**
 * Catalog search turn when no AI provider is configured.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\Search;

use WoassistcartAi\Agent\Agent_Context;
use WoassistcartAi\Agent\Agent_Turn;
use WoassistcartAi\Catalog\Recently_Viewed_Store;
use WoassistcartAi\Cart\Budget_Meter;
use WoassistcartAi\Search\Gift_Finder;
use WoassistcartAi\Contracts\Cart_Service_Interface;
use WoassistcartAi\Contracts\Order_Service_Interface;
use WoassistcartAi\Contracts\Product_Service_Interface;
use WoassistcartAi\Contracts\Tool_Orchestrator_Interface;
use WoassistcartAi\DTO\Order_DTO;
use WoassistcartAi\Exceptions\Order_Exception;
use WoassistcartAi\Settings;
use WoassistcartAi\Coupon\Coupon_Catalog;
use WoassistcartAi\DTO\Product_DTO;
use WoassistcartAi\Knowledge\Knowledge_Base;
use WoassistcartAi\Knowledge\Store_Knowledge;
use WoassistcartAi\Language\Fallback_Messages;
use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Provider\Tool_Call;
use WoassistcartAi\Recommendation\Recommendation_Context_Builder;
use WoassistcartAi\Recommendation\Recommendation_Intent;
use WoassistcartAi\Recommendation\Recommendation_Service;
use WoassistcartAi\Sales\Guided_Selling;
use WoassistcartAi\Sales\Sales_State;
use WoassistcartAi\Tools\Catalog\Search_Products_Tool;
use WoassistcartAi\Tools\Tool_Result;
use WoassistcartAi\Stock\Stock_Alternatives;
use WoassistcartAi\Store\Store_Hours;
use WoassistcartAi\Wishlist\Wishlist_Service;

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
	 * Approved store pages.
	 *
	 * @since 1.0.8
	 * @var Store_Knowledge|null
	 */
	private ?Store_Knowledge $knowledge;

	/**
	 * Merchant knowledge base.
	 *
	 * @since 1.0.10
	 * @var Knowledge_Base|null
	 */
	private ?Knowledge_Base $knowledge_base;

	/**
	 * Guided selling.
	 *
	 * @since 1.0.14
	 * @var Guided_Selling|null
	 */
	private ?Guided_Selling $guided;

	/**
	 * Live coupon offers.
	 *
	 * @since 1.0.9
	 * @var Coupon_Catalog|null
	 */
	private ?Coupon_Catalog $coupons;

	/**
	 * Session cart.
	 *
	 * @since 1.0.22
	 * @var Cart_Service_Interface|null
	 */
	private ?Cart_Service_Interface $cart;

	/**
	 * Settings.
	 *
	 * @since 1.0.22
	 * @var Settings|null
	 */
	private ?Settings $settings;

	/**
	 * Wishlist.
	 *
	 * @since 1.0.23
	 * @var Wishlist_Service|null
	 */
	private ?Wishlist_Service $wishlist;

	/**
	 * Orders.
	 *
	 * @since 1.0.27
	 * @var Order_Service_Interface|null
	 */
	private ?Order_Service_Interface $orders;

	/**
	 * Recently viewed products.
	 *
	 * @since 1.0.28
	 * @var Recently_Viewed_Store|null
	 */
	private ?Recently_Viewed_Store $recently_viewed;

	/**
	 * Gift finder.
	 *
	 * @since 1.0.32
	 * @var Gift_Finder|null
	 */
	private ?Gift_Finder $gift_finder;

	/**
	 * Size guide.
	 *
	 * @since 1.0.33
	 * @var Size_Guide|null
	 */
	private ?Size_Guide $size_guide;

	/**
	 * Remaining-budget meter.
	 *
	 * @since 1.0.44
	 * @var Budget_Meter|null
	 */
	private ?Budget_Meter $budget;

	/**
	 * Resolved shopper language for the current turn.
	 *
	 * @since 1.0.16
	 * @var string
	 */
	private string $lang = Language_Catalog::DEFAULT_CODE;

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
	 * @param Store_Knowledge|null                $knowledge        Approved store pages.
	 * @param Knowledge_Base|null                 $knowledge_base   Merchant knowledge base.
	 * @param Guided_Selling|null                 $guided           Guided selling.
	 * @param Coupon_Catalog|null                 $coupons          Live coupon offers.
	 * @param Cart_Service_Interface|null         $cart             Session cart.
	 * @param Settings|null                       $settings         Settings.
	 */
	public function __construct(
		Search_Products_Tool $tool,
		Intent_Extractor $extractor,
		Product_Service_Interface $products,
		?Tool_Orchestrator_Interface $executor = null,
		?Recommendation_Service $recommendations = null,
		?Recommendation_Context_Builder $rec_builder = null,
		?Fallback_Messages $fallbacks = null,
		?Store_Knowledge $knowledge = null,
		?Knowledge_Base $knowledge_base = null,
		?Guided_Selling $guided = null,
		?Coupon_Catalog $coupons = null,
		?Cart_Service_Interface $cart = null,
		?Settings $settings = null,
		?Wishlist_Service $wishlist = null,
		?Order_Service_Interface $orders = null,
		?Recently_Viewed_Store $recently_viewed = null,
		?Gift_Finder $gift_finder = null,
		?Size_Guide $size_guide = null,
		?Budget_Meter $budget = null
	) {
		$this->tool             = $tool;
		$this->extractor        = $extractor;
		$this->products         = $products;
		$this->executor         = $executor;
		$this->recommendations  = $recommendations;
		$this->rec_builder      = $rec_builder;
		$this->fallbacks        = $fallbacks ?? new Fallback_Messages();
		$this->knowledge        = $knowledge;
		$this->knowledge_base   = $knowledge_base;
		$this->guided           = $guided;
		$this->coupons          = $coupons;
		$this->cart             = $cart;
		$this->settings         = $settings;
		$this->wishlist         = $wishlist;
		$this->orders           = $orders;
		$this->recently_viewed  = $recently_viewed;
		$this->gift_finder      = $gift_finder;
		$this->size_guide       = $size_guide;
		$this->budget           = $budget;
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
		$this->lang = Language_Catalog::sanitize_code( $context->get_response_language() );
		$this->lang = '' !== $this->lang ? $this->lang : Language_Catalog::DEFAULT_CODE;

		$intent = Followup_Intent::from_message( $message );
		$state  = $context->get_sales_state();

		if ( $this->budget instanceof Budget_Meter ) {
			$this->budget->remember_from_message( $message );
		}

		if ( $intent->is_order_request() ) {
			return $this->order_request_followup( $intent );
		}

		if ( $intent->is_buy_again() ) {
			return $this->buy_again_followup( $context );
		}

		if ( $intent->is_order_status() || ( '' !== $intent->email && '' !== $state->get_pending_order_number() ) ) {
			return $this->order_followup( $context, $intent );
		}

		if ( $intent->is_policy() ) {
			return $this->policy_followup( $context, $message );
		}

		if ( $intent->is_store_hours() ) {
			return $this->store_hours_followup();
		}

		if ( $intent->is_size_guide() ) {
			$size = $this->size_guide_followup( $context, $message );

			if ( $size instanceof Agent_Turn ) {
				return $size;
			}
		}

		if ( $intent->is_knowledge() ) {
			return $this->knowledge_followup( $context, $message );
		}

		if ( $intent->is_coupon() ) {
			return $this->coupon_followup( $context, $intent );
		}

		if ( $intent->is_checkout() ) {
			return $this->checkout_followup( $context );
		}

		if ( $intent->is_free_shipping() ) {
			return $this->free_shipping_followup();
		}

		if ( $intent->is_budget() ) {
			return $this->budget_followup( $context );
		}

		if ( $intent->is_wishlist() ) {
			return $this->wishlist_followup( $context, $intent, $message );
		}

		if ( $intent->is_recently_viewed() ) {
			return $this->recently_viewed_followup();
		}

		$product = $this->viewing_product_followup( $context, $message );

		if ( $product instanceof Agent_Turn ) {
			return $product;
		}

		if ( $intent->is_buy() ) {
			return $this->buy_followup( $context );
		}

		$rec = $this->recommendation_followup( $context, $message );

		if ( $rec instanceof Agent_Turn ) {
			return $rec;
		}

		$search_text = $intent->search_text( $message );
		$max_price   = null;
		$gift_copy   = '';

		if ( $this->gift_finder instanceof Gift_Finder ) {
			$gift = $this->gift_finder->next( $context->get_conversation_uuid(), $message, $this->lang );

			if ( is_array( $gift ) && 'ask' === ( $gift['action'] ?? '' ) ) {
				return $this->turn(
					(string) ( $gift['text'] ?? '' ),
					array(),
					array(),
					'gift_finder',
					array(
						'search' => array(
							'mode'     => 'native',
							'ai'       => false,
							'followup' => 'gift_finder',
						),
					)
				);
			}

			if ( is_array( $gift ) && 'search' === ( $gift['action'] ?? '' ) ) {
				$search_text = (string) ( $gift['query'] ?? '' );
				$max_price   = isset( $gift['max_price'] ) && is_numeric( $gift['max_price'] ) ? (float) $gift['max_price'] : null;
				$gift_copy   = (string) ( $gift['text'] ?? '' );
			}
		}

		if ( $this->guided instanceof Guided_Selling ) {
			$guided = $this->guided->next( $state, $message );

			if ( is_array( $guided ) && 'ask' === ( $guided['action'] ?? '' ) ) {
				return $this->turn(
					(string) ( $guided['text'] ?? '' ),
					array(),
					array(),
					'guided',
					array(
						'search' => array(
							'mode'     => 'native',
							'ai'       => false,
							'followup' => 'guided',
						),
					)
				);
			}

			if ( is_array( $guided ) && 'search' === ( $guided['action'] ?? '' ) ) {
				$search_text = (string) ( $guided['query'] ?? $search_text );
				$max_price   = isset( $guided['max_price'] ) && is_numeric( $guided['max_price'] ) ? (float) $guided['max_price'] : null;
			}
		}

		$criteria = $this->extractor->extract( $search_text );
		$args     = $criteria->to_array();

		if ( null !== $max_price && ( ! isset( $args['max_price'] ) || null === $args['max_price'] ) ) {
			$args['max_price'] = $max_price;
		}

		if ( '' !== $gift_copy && '' === $search_text ) {
			$args['orderby'] = 'popularity';
			$args['query']   = '';
		}

		$browse = ! empty( $args['on_sale'] ) || ! empty( $args['featured'] ) || ( isset( $args['orderby'] ) && in_array( (string) $args['orderby'], array( 'popularity', 'date' ), true ) );

		if ( ! $browse && '' !== $search_text && ( ! isset( $args['query'] ) || '' === (string) $args['query'] ) ) {
			$args['query'] = $search_text;
		}

		$result   = $this->tool->execute( $args, $context );
		$state->record_result( 'search_products', $result );
		$products = $this->products_from_result( $result );
		$refs     = $result->refs;
		$similar  = ! empty( $result->meta['similar'] );
		$used     = isset( $result->data['criteria'] ) && is_array( $result->data['criteria'] ) ? $result->data['criteria'] : $args;

		if ( array() === $products ) {
			$text = $this->fallbacks->get( $context->get_response_language(), Fallback_Messages::KEY_NO_PRODUCTS );
		} elseif ( '' !== $gift_copy ) {
			$text = $gift_copy;
		} elseif ( $similar ) {
			$text = $this->copy( 'similar' );
		} else {
			$text = $this->browse_copy( $used );
		}

		$offer = ( new Stock_Alternatives( $this->products ) )->from_search( $message, $used, $products, $this->lang );

		if ( is_array( $offer ) ) {
			$text     = (string) $offer['text'];
			$products = $offer['products'];
			$refs     = $offer['refs'];
			$similar  = false;
		}

		return $this->turn(
			$text,
			$refs,
			$products,
			'search',
			array(
				'search'         => array(
					'mode'     => 'native',
					'ai'       => false,
					'similar'  => $similar,
					'followup' => 'search',
				),
				'search_filters' => ( new Search_Filter_Chips() )->chips( $message, $used, $this->lang ),
			)
		);
	}

	/**
	 * Answers how much more the cart needs for free shipping.
	 *
	 * @since 1.0.26
	 *
	 * @return Agent_Turn
	 */
	private function free_shipping_followup(): Agent_Turn {
		$meter = \WoassistcartAi\Plugin::instance()->container()->get( 'shipping.free_meter' );
		$cart  = array();

		if ( $this->cart instanceof Cart_Service_Interface ) {
			try {
				$cart = $this->cart->get_cart()->to_array();
			} catch ( \Throwable $exception ) {
				unset( $exception );
				$cart = array();
			}
		}

		if ( ! $meter instanceof \WoassistcartAi\Shipping\Free_Shipping_Meter ) {
			return $this->turn(
				$this->copy( 'free_shipping_none' ),
				array(),
				array(),
				'free_shipping',
				array( 'cart' => $cart )
			);
		}

		$snapshot = isset( $cart['free_shipping'] ) && is_array( $cart['free_shipping'] )
			? $cart['free_shipping']
			: $meter->snapshot();

		return $this->turn(
			$meter->message( is_array( $snapshot ) ? $snapshot : null, $this->lang ),
			array(),
			array(),
			'free_shipping',
			array( 'cart' => $cart )
		);
	}

	/**
	 * Answers how much of the shopper budget is left.
	 *
	 * @since 1.0.44
	 *
	 * @param Agent_Context $context Context.
	 * @return Agent_Turn
	 */
	private function budget_followup( Agent_Context $context ): Agent_Turn {
		$cart = array();

		if ( $this->cart instanceof Cart_Service_Interface ) {
			try {
				$cart = $this->cart->get_cart()->to_array();
			} catch ( \Throwable $exception ) {
				unset( $exception );
				$cart = array();
			}
		}

		if ( ! $this->budget instanceof Budget_Meter ) {
			return $this->turn(
				$this->copy( 'budget_off' ),
				array(),
				array(),
				'budget',
				array( 'cart' => $cart )
			);
		}

		$snapshot = isset( $cart['budget'] ) && is_array( $cart['budget'] )
			? $cart['budget']
			: $this->budget->snapshot();
		$text     = $this->budget->message( is_array( $snapshot ) ? $snapshot : null, $this->lang );
		$products = array();
		$refs     = array();

		if ( is_array( $snapshot ) && empty( $snapshot['over'] ) && empty( $snapshot['reached'] ) ) {
			$remaining = isset( $snapshot['remaining_amount'] ) ? (float) $snapshot['remaining_amount'] : 0.0;

			if ( $remaining > 0 ) {
				$result   = $this->tool->execute(
					array(
						'query'        => '',
						'max_price'    => $remaining,
						'stock_status' => 'instock',
						'orderby'      => 'popularity',
						'limit'        => 4,
					),
					$context
				);
				$products = $this->products_from_result( $result );
				$refs     = $result->refs;

				if ( array() !== $products ) {
					$text .= ' ' . $this->copy( 'budget_suggest' );
				}
			}
		}

		return $this->turn(
			$text,
			$refs,
			$products,
			'budget',
			array( 'cart' => $cart )
		);
	}

	/**
	 * Opens in-chat checkout when the cart has items.
	 *
	 * @since 1.0.22
	 *
	 * @param Agent_Context $context Context.
	 * @return Agent_Turn
	 */
	private function checkout_followup( Agent_Context $context ): Agent_Turn {
		$enabled = $this->settings instanceof Settings
			&& $this->settings->get_bool( 'in_chat_checkout_enabled', false )
			&& $this->settings->is_tool_enabled( 'get_cart' );

		if ( ! $enabled ) {
			return $this->buy_followup( $context );
		}

		$cart = array();

		if ( $this->cart instanceof Cart_Service_Interface ) {
			try {
				$cart = $this->cart->get_cart()->to_array();
			} catch ( \Throwable $exception ) {
				unset( $exception );
				$cart = array();
			}
		}

		$count = isset( $cart['item_count'] ) ? (int) $cart['item_count'] : 0;

		if ( $count < 1 ) {
			return $this->turn(
				$this->copy( 'checkout_empty' ),
				array(),
				array(),
				'checkout'
			);
		}

		return $this->turn(
			$this->copy( 'checkout_open' ),
			isset( $cart['refs'] ) && is_array( $cart['refs'] ) ? $cart['refs'] : array(),
			array(),
			'checkout',
			array(
				'cart'          => $cart,
				'open_checkout' => true,
			)
		);
	}

	/**
	 * Opens the wishlist or saves a named/last-shown product.
	 *
	 * @since 1.0.23
	 *
	 * @param Agent_Context   $context Context.
	 * @param Followup_Intent $intent  Intent.
	 * @return Agent_Turn
	 */
	private function wishlist_followup( Agent_Context $context, Followup_Intent $intent, string $message ): Agent_Turn {
		if ( ! $this->wishlist instanceof Wishlist_Service || ! $this->wishlist->is_enabled() ) {
			return $this->turn(
				$this->copy( 'wishlist_off' ),
				array(),
				array(),
				'wishlist'
			);
		}

		$query = trim( $intent->catalog_query );
		$save  = (bool) preg_match( '/\b(?:save|add to)\b/i', $message ) || (bool) preg_match( '/সেভ/u', $message );

		if ( ! $save ) {
			$snap = $this->wishlist->snapshot();

			if ( empty( $snap['count'] ) ) {
				return $this->turn(
					$this->copy( 'wishlist_empty' ),
					array(),
					array(),
					'wishlist',
					array(
						'wishlist'      => $snap,
						'open_wishlist' => true,
					)
				);
			}

			return $this->turn(
				$this->copy( 'wishlist_open' ),
				array(),
				array(),
				'wishlist',
				array(
					'wishlist'      => $snap,
					'open_wishlist' => true,
				)
			);
		}

		$product_id = 0;
		$name       = '';
		$products   = array();

		if ( '' !== $query ) {
			$result   = $this->tool->execute( array( 'query' => $query ), $context );
			$products = $this->products_from_result( $result );

			if ( 1 === count( $products ) ) {
				$product_id = (int) ( $products[0]['id'] ?? 0 );
				$name       = (string) ( $products[0]['name'] ?? '' );
			} elseif ( count( $products ) > 1 ) {
				return $this->turn(
					$this->copy( 'wishlist_choose' ),
					$result->refs,
					$products,
					'wishlist'
				);
			}
		} else {
			$ids = $context->get_sales_state()->get_last_shown_ids();

			if ( 1 === count( $ids ) ) {
				$product_id = (int) $ids[0];
			} elseif ( count( $ids ) > 1 ) {
				return $this->turn(
					$this->copy( 'wishlist_choose' ),
					array(),
					array(),
					'wishlist'
				);
			}
		}

		if ( $product_id < 1 ) {
			return $this->turn(
				$this->copy( 'wishlist_need_item' ),
				array(),
				array(),
				'wishlist'
			);
		}

		try {
			$saved = $this->wishlist->add( $product_id );
		} catch ( \Throwable $exception ) {
			unset( $exception );

			return $this->turn(
				$this->copy( 'wishlist_off' ),
				array(),
				array(),
				'wishlist'
			);
		}

		$label = '' !== $name ? $name : (string) ( $saved['item']['name'] ?? '' );
		$text  = ! empty( $saved['already'] )
			? $this->copy( 'wishlist_already', $label )
			: $this->copy( 'wishlist_saved', $label );

		return $this->turn(
			$text,
			array( 'P:' . $product_id ),
			$products,
			'wishlist',
			array(
				'wishlist'      => $saved['wishlist'] ?? $this->wishlist->snapshot(),
				'open_wishlist' => true,
			)
		);
	}

	/**
	 * Lists valid coupons or stages applying one existing code.
	 *
	 * @since 1.0.9
	 *
	 * @param Agent_Context  $context Context.
	 * @param Followup_Intent $intent Intent.
	 * @return Agent_Turn
	 */
	private function coupon_followup( Agent_Context $context, Followup_Intent $intent ): Agent_Turn {
		$code = trim( $intent->catalog_query );

		if ( '' !== $code ) {
			$staged = $this->maybe_stage_apply_coupon( $context, $code );

			if ( $staged instanceof Agent_Turn ) {
				return $staged;
			}

			return $this->turn(
				$this->copy( 'coupon_invalid' ),
				array(),
				array(),
				'coupon'
			);
		}

		$coupons = $this->coupons ? $this->coupons->offerable() : array();

		if ( array() === $coupons ) {
			return $this->turn(
				$this->copy( 'coupon_none' ),
				array(),
				array(),
				'coupon'
			);
		}

		return $this->turn(
			$this->copy( 'coupon_list' ),
			array(),
			array(),
			'coupon',
			array( 'coupons' => $coupons )
		);
	}

	/**
	 * Stages coupon confirmation. Never creates a coupon.
	 *
	 * @since 1.0.9
	 *
	 * @param Agent_Context $context Context.
	 * @param string        $code    Coupon code.
	 * @return Agent_Turn|null
	 */
	private function maybe_stage_apply_coupon( Agent_Context $context, string $code ): ?Agent_Turn {
		if ( ! $this->executor || $context->is_read_only() ) {
			return null;
		}

		$result = $this->executor->execute(
			new Tool_Call( 'native-coupon-' . sanitize_key( $code ), 'apply_coupon', array( 'code' => $code ) ),
			$context
		);

		if ( Tool_Result::STATUS_CONFIRMATION_REQUIRED !== $result->status ) {
			$text = $result->message ? (string) $result->message : $this->copy( 'coupon_invalid' );

			return $this->turn( $text, array(), array(), 'coupon' );
		}

		$context->add_evidence( $result );

		return new Agent_Turn(
			Agent_Turn::STATUS_AWAITING_CONFIRMATION,
			(string) ( $result->message ?? $this->copy( 'coupon_confirm' ) ),
			$result->refs,
			array(),
			array(
				'intent_uuid'  => isset( $result->data['intent_uuid'] ) ? (string) $result->data['intent_uuid'] : '',
				'confirmation' => $result->data,
				'search'       => array(
					'mode'     => 'native',
					'ai'       => false,
					'followup' => 'coupon',
				),
			)
		);
	}

	/**
	 * Answers from the product the shopper is viewing. Never invents a spec.
	 *
	 * @since 1.0.8
	 *
	 * @param Agent_Context $context Context.
	 * @param string        $message Shopper message.
	 * @return Agent_Turn|null
	 */
	private function viewing_product_followup( Agent_Context $context, string $message ): ?Agent_Turn {
		$product_id = $context->get_viewing_product_id();

		if ( $product_id < 1 ) {
			return null;
		}

		$product = $this->products->get_product( $product_id );

		if ( ! $product instanceof Product_DTO || ! $this->asks_about_viewing_product( $message, $product ) ) {
			return null;
		}

		$context->get_sales_state()->remember_shown_product( $product->id );

		if ( $this->size_guide instanceof Size_Guide && $this->size_guide->is_enabled() && $this->mentions( mb_strtolower( $message ), array( 'size', 'fit', 'সাইজ' ) ) ) {
			$size = $this->size_guide->answer( $context, $message, $this->lang );

			if ( ! empty( $size['found'] ) ) {
				return $this->turn(
					(string) $size['text'],
					array( $product->ref ),
					array( $product->to_card() ),
					'size_guide'
				);
			}
		}

		$content = $this->products->get_content( $product_id );
		$live    = $this->products->get_live_availability( $product_id );
		$text    = $this->viewing_product_text( $message, $product, $content, $live );
		$cards   = array( $product->to_card() );
		$refs    = array( $product->ref );

		if ( $this->mentions( mb_strtolower( $message ), array( 'stock', 'available', 'স্টক', 'size', 'color', 'colour', 'সাইজ', 'রং' ) ) ) {
			$offer = ( new Stock_Alternatives( $this->products ) )->for_product( $product, $message, array(), $this->lang );

			if ( is_array( $offer ) ) {
				$text  = (string) $offer['text'];
				$cards = $offer['products'];
				$refs  = $offer['refs'];
			}
		}

		return $this->turn(
			$text,
			$refs,
			$cards,
			'product'
		);
	}

	/**
	 * Whether the message is about the product currently being viewed.
	 *
	 * @since 1.0.8
	 *
	 * @param string      $message Shopper message.
	 * @param Product_DTO $product Viewing product.
	 * @return bool
	 */
	private function asks_about_viewing_product( string $message, Product_DTO $product ): bool {
		$normalized = mb_strtolower( trim( $message ) );
		$name       = mb_strtolower( $product->name );

		if ( '' !== $name && ( str_contains( $normalized, $name ) || $normalized === $name ) ) {
			return true;
		}

		$needles = array(
			'this',
			' it ',
			'its ',
			'stock',
			'available',
			'price',
			'cost',
			'how much',
			'size',
			'color',
			'colour',
			'material',
			'weight',
			'sku',
			'about',
			'tell me',
			'এই',
			'এটা',
			'এর',
			'দাম',
			'স্টক',
			'সাইজ',
			'রং',
		);

		$padded = ' ' . $normalized . ' ';

		foreach ( $needles as $needle ) {
			if ( str_contains( $padded, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Grounded reply about the viewing product.
	 *
	 * @since 1.0.8
	 *
	 * @param string                         $message Shopper message.
	 * @param Product_DTO                    $product Product.
	 * @param \WoassistcartAi\DTO\Product_Content_DTO|null $content Content.
	 * @param \WoassistcartAi\DTO\Availability_DTO|null    $live    Live availability.
	 * @return string
	 */
	private function viewing_product_text( string $message, Product_DTO $product, $content, $live ): string {
		$normalized = mb_strtolower( $message );
		$stock      = $live && isset( $live->stock_status ) ? (string) $live->stock_status : $product->stock_status;
		$in_stock   = 'instock' === $stock;

		if ( $this->mentions( $normalized, array( 'stock', 'available', 'স্টক' ) ) ) {
			if ( $in_stock ) {
				return $this->copy( 'in_stock', $product->name );
			}

			$backorder = 'onbackorder' === $stock || ( $live && ! empty( $live->backorder ) );

			if ( $backorder && $this->settings instanceof Settings && $this->settings->get_bool( 'backorder_message_enabled', false ) ) {
				return $this->copy( 'backorder', $product->name );
			}

			return $this->copy( 'out_of_stock', $product->name );
		}

		if ( $this->mentions( $normalized, array( 'price', 'cost', 'how much', 'দাম' ) ) ) {
			$price = $live && isset( $live->price ) && $live->price ? $live->price->formatted : ( $product->price ? $product->price->formatted : '' );
			$price = html_entity_decode( wp_strip_all_tags( (string) $price ), ENT_QUOTES, 'UTF-8' );

			if ( '' !== $price ) {
				return $this->copy( 'price_is', $product->name, $price );
			}

			return $this->copy( 'price_unavailable' );
		}

		$excerpt = '';

		if ( $content && '' !== $content->short ) {
			$excerpt = $content->short;
		} elseif ( '' !== $product->short_description ) {
			$excerpt = $product->short_description;
		} elseif ( $content && '' !== $content->description ) {
			$excerpt = $content->description;
		}

		$excerpt = trim( wp_strip_all_tags( $excerpt ) );

		if ( '' !== $excerpt ) {
			if ( mb_strlen( $excerpt ) > 280 ) {
				$excerpt = rtrim( mb_substr( $excerpt, 0, 279 ) ) . '…';
			}

			return $this->copy( 'listing', $product->name, $excerpt );
		}

		return $this->copy( 'catalog_product', $product->name );
	}

	/**
	 * Whether a normalized message contains any needle.
	 *
	 * @since 1.0.8
	 *
	 * @param string   $normalized Normalized message.
	 * @param string[] $needles    Needles.
	 * @return bool
	 */
	private function mentions( string $normalized, array $needles ): bool {
		foreach ( $needles as $needle ) {
			if ( str_contains( $normalized, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Answers a policy question from approved store pages. Never invents a policy.
	 *
	 * @since 1.0.8
	 *
	 * @param Agent_Context $context Context.
	 * @param string        $message Shopper message.
	 * @return Agent_Turn
	 */
	private function policy_followup( Agent_Context $context, string $message ): Agent_Turn {
		unset( $context );

		if ( ! $this->knowledge || ! $this->knowledge->is_enabled() ) {
			return $this->turn(
				$this->copy( 'policy_unavailable' ),
				array(),
				array(),
				'policy'
			);
		}

		if ( array() === $this->knowledge->page_ids() ) {
			return $this->turn(
				$this->copy( 'policy_missing' ),
				array(),
				array(),
				'policy'
			);
		}

		$pages = $this->knowledge->search( $message, 1 );

		if ( array() === $pages ) {
			return $this->turn(
				$this->copy( 'policy_not_found' ),
				array(),
				array(),
				'policy'
			);
		}

		$page = $pages[0];
		$text = $this->copy( 'policy_from', $page['title'], $page['excerpt'], $page['url'] );

		return $this->turn(
			$text,
			array( 'S:' . $page['id'] ),
			array(),
			'policy',
			array(
				'policy' => array(
					'title' => $page['title'],
					'url'   => $page['url'],
				),
			)
		);
	}

	/**
	 * Answers a size or fit question from product attributes.
	 *
	 * @since 1.0.33
	 *
	 * @param Agent_Context $context Context.
	 * @param string        $message Shopper message.
	 * @return Agent_Turn|null
	 */
	private function size_guide_followup( Agent_Context $context, string $message ): ?Agent_Turn {
		$knowledge_phrase = (bool) preg_match(
			'/\b(?:size chart|size guide|sizing chart|care instructions?)\b/i',
			$message
		) || (bool) preg_match( '/(?:সাইজ চার্ট)/u', $message );

		if ( ! $this->size_guide instanceof Size_Guide || ! $this->size_guide->is_enabled() ) {
			return $knowledge_phrase ? $this->knowledge_followup( $context, $message ) : null;
		}

		$answer = $this->size_guide->answer( $context, $message, $this->lang );

		if ( ! empty( $answer['found'] ) && $answer['product'] instanceof Product_DTO ) {
			$product = $answer['product'];
			$context->get_sales_state()->remember_shown_product( $product->id );

			return $this->turn(
				(string) $answer['text'],
				array( $product->ref ),
				array( $product->to_card() ),
				'size_guide'
			);
		}

		if ( $knowledge_phrase ) {
			return $this->knowledge_followup( $context, $message );
		}

		$product = $answer['product'] instanceof Product_DTO ? $answer['product'] : null;

		return $this->turn(
			(string) $answer['text'],
			$product ? array( $product->ref ) : array(),
			$product ? array( $product->to_card() ) : array(),
			'size_guide'
		);
	}

	/**
	 * Answers a knowledge-base question from approved store sources.
	 *
	 * @since 1.0.10
	 *
	 * @param Agent_Context $context Context.
	 * @param string        $message Shopper message.
	 * @return Agent_Turn
	 */
	private function knowledge_followup( Agent_Context $context, string $message ): Agent_Turn {
		unset( $context );

		if ( ! $this->knowledge_base || ! $this->knowledge_base->is_enabled() ) {
			return $this->turn(
				$this->copy( 'knowledge_unavailable' ),
				array(),
				array(),
				'knowledge'
			);
		}

		if ( ! $this->knowledge_base->has_sources() ) {
			return $this->turn(
				$this->copy( 'knowledge_missing' ),
				array(),
				array(),
				'knowledge'
			);
		}

		$passages = $this->knowledge_base->search( $message, 1 );

		if ( array() === $passages ) {
			return $this->turn(
				$this->copy( 'knowledge_not_found' ),
				array(),
				array(),
				'knowledge'
			);
		}

		$passage = $passages[0];
		$text    = $this->copy( 'knowledge_from', $passage['title'], $passage['excerpt'] );

		if ( '' !== $passage['url'] ) {
			$text .= ' ' . $passage['url'];
		}

		return $this->turn(
			$text,
			array( 'K:' . $passage['id'] ),
			array(),
			'knowledge',
			array(
				'knowledge' => array(
					'title' => $passage['title'],
					'url'   => $passage['url'],
				),
			)
		);
	}

	/**
	 * Opens a human cancel or refund request. Never changes the order.
	 *
	 * @since 1.0.25
	 *
	 * @param Followup_Intent $intent Intent.
	 * @return Agent_Turn
	 */
	private function order_request_followup( Followup_Intent $intent ): Agent_Turn {
		$enabled = ! $this->settings || $this->settings->get_bool( 'order_requests_enabled', true );

		if ( ! $enabled ) {
			return $this->turn( $this->copy( 'order_request_off' ), array(), array(), 'order_request' );
		}

		$number = $intent->order_number;
		$text   = '' !== $number
			? $this->copy( 'order_request_form_for', $number )
			: $this->copy( 'order_request_form' );

		return $this->turn(
			$text,
			array(),
			array(),
			'order_request',
			array(
				'open_order_request' => true,
				'order_request_type' => $intent->order_request_kind(),
				'order_number'       => $number,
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
			if ( $context->is_logged_in() && $this->executor ) {
				$result = $this->executor->execute(
					new Tool_Call(
						'native-latest-order',
						'get_order',
						array()
					),
					$context
				);

				return $this->order_tool_turn( $state, '', $result );
			}

			return $this->turn(
				$this->copy( 'order_need_number' ),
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
				$this->copy( 'order_not_found' ),
				array(),
				array(),
				'order_status'
			);
		}

		if ( Tool_Result::STATUS_INVALID_ARGUMENTS === $result->status ) {
			$state->set_pending_order_number( $number );

			return $this->turn(
				$this->copy( 'order_need_email' ),
				array(),
				array(),
				'order_status'
			);
		}

		return $this->turn(
			$this->copy( 'order_failed' ),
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
		return $this->copy( 'order_email_for', $number );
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

		$current = '';

		if ( isset( $order['progress']['steps'] ) && is_array( $order['progress']['steps'] ) ) {
			foreach ( $order['progress']['steps'] as $step ) {
				if ( is_array( $step ) && isset( $step['state'], $step['label'] ) && 'current' === $step['state'] ) {
					$current = (string) $step['label'];
					break;
				}
			}
		}

		if ( '' !== $current ) {
			return $this->copy( 'order_status_step', $number, $status, $current );
		}

		return $this->copy( 'order_status', $number, $status );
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
				$this->copy( 'buy_which' ),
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

			$offer = ( new Stock_Alternatives( $this->products ) )->for_product( $first, $first->name, array(), $this->lang );

			if ( is_array( $offer ) ) {
				return $this->turn( (string) $offer['text'], $offer['refs'], $offer['products'], 'buy' );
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
	private function maybe_stage_add_to_cart( Agent_Context $context, Product_DTO $product, int $quantity = 1, int $variation_id = 0 ): ?Agent_Turn {
		if ( ! $this->executor || $context->is_read_only() ) {
			return null;
		}

		if ( ! $product->purchasable ) {
			return null;
		}

		if ( 'simple' !== $product->type && $variation_id < 1 ) {
			return null;
		}

		$args = array(
			'product_id' => $product->id,
			'quantity'   => max( 1, min( 99, $quantity ) ),
		);

		if ( $variation_id > 0 ) {
			$args['variation_id'] = $variation_id;
		}

		$result = $this->executor->execute(
			new Tool_Call( 'native-buy-' . $product->id, 'add_to_cart', $args ),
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

		$text = (string) ( $result->message ?? $this->copy( 'buy_confirm' ) );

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
	 * Shows published store hours.
	 *
	 * @since 1.0.39
	 *
	 * @return Agent_Turn
	 */
	private function store_hours_followup(): Agent_Turn {
		if ( ! $this->settings instanceof Settings ) {
			return $this->turn( $this->copy( 'store_hours_off' ), array(), array(), 'store_hours' );
		}

		$hours = new Store_Hours( $this->settings );

		return $this->turn( $hours->answer( $this->lang ), array(), array(), 'store_hours' );
	}

	/**
	 * Shows products viewed in this session.
	 *
	 * @since 1.0.28
	 *
	 * @return Agent_Turn
	 */
	private function recently_viewed_followup(): Agent_Turn {
		if ( ! $this->recently_viewed instanceof Recently_Viewed_Store || ! $this->recently_viewed->is_enabled() ) {
			return $this->turn( $this->copy( 'recently_viewed_off' ), array(), array(), 'recently_viewed' );
		}

		$cards = $this->recently_viewed->cards();

		if ( array() === $cards ) {
			return $this->turn( $this->copy( 'recently_viewed_empty' ), array(), array(), 'recently_viewed' );
		}

		$refs = array();

		foreach ( $cards as $card ) {
			if ( isset( $card['ref'] ) && is_string( $card['ref'] ) ) {
				$refs[] = $card['ref'];
			}
		}

		return $this->turn( $this->copy( 'recently_viewed' ), $refs, $cards, 'recently_viewed' );
	}

	/**
	 * Shows the last owned order and stages a reorder when one item can be added.
	 *
	 * @since 1.0.27
	 *
	 * @param Agent_Context $context Context.
	 * @return Agent_Turn
	 */
	private function buy_again_followup( Agent_Context $context ): Agent_Turn {
		$enabled = $this->settings instanceof Settings && $this->settings->get_bool( 'buy_again_enabled', false );

		if ( ! $enabled ) {
			return $this->turn( $this->copy( 'buy_again_off' ), array(), array(), 'buy_again' );
		}

		if ( ! $context->is_logged_in() ) {
			return $this->turn( $this->copy( 'buy_again_login' ), array(), array(), 'buy_again' );
		}

		if ( ! $this->orders instanceof Order_Service_Interface ) {
			return $this->turn( $this->copy( 'buy_again_none' ), array(), array(), 'buy_again' );
		}

		$order = $this->last_reorderable_order( $context );

		if ( ! $order instanceof Order_DTO ) {
			return $this->turn( $this->copy( 'buy_again_none' ), array(), array(), 'buy_again' );
		}

		$lines = $this->reorder_lines( $order, $context );

		if ( array() === $lines ) {
			return $this->turn( $this->copy( 'buy_again_unavailable' ), array(), array(), 'buy_again' );
		}

		if ( 1 === count( $lines ) ) {
			$line    = $lines[0];
			$product = $line['dto'];

			if ( $product instanceof Product_DTO ) {
				$staged = $this->maybe_stage_add_to_cart( $context, $product, (int) $line['quantity'], (int) $line['variation_id'] );

				if ( $staged instanceof Agent_Turn ) {
					return $staged;
				}
			}
		}

		$cards = array();
		$refs  = array();

		foreach ( $lines as $line ) {
			$cards[] = $line['card'];
			$refs[]  = $line['ref'];
		}

		return $this->turn(
			$this->copy( 'buy_again_choose', $order->number ),
			$refs,
			$cards,
			'buy_again'
		);
	}

	/**
	 * Latest owned order that can be bought again.
	 *
	 * @since 1.0.27
	 *
	 * @param Agent_Context $context Context.
	 * @return Order_DTO|null
	 */
	private function last_reorderable_order( Agent_Context $context ): ?Order_DTO {
		try {
			$orders = $this->orders->list_for_actor( $context, 5 );
		} catch ( Order_Exception $exception ) {
			unset( $exception );
			return null;
		}

		$skip = array( 'cancelled', 'failed', 'refunded', 'checkout-draft', 'trash' );

		foreach ( $orders as $order ) {
			if ( $order instanceof Order_DTO && ! in_array( $order->status, $skip, true ) ) {
				return $order;
			}
		}

		return null;
	}

	/**
	 * Live catalog lines from an owned order.
	 *
	 * @since 1.0.27
	 *
	 * @param Order_DTO     $order   Owned order.
	 * @param Agent_Context $context Context.
	 * @return array<int,array{dto:?Product_DTO,card:array<string,mixed>,ref:string,quantity:int,variation_id:int}>
	 */
	private function reorder_lines( Order_DTO $order, Agent_Context $context ): array {
		unset( $context );

		$wc_order = function_exists( 'wc_get_order' ) ? wc_get_order( $order->id ) : null;
		$lines    = array();

		if ( ! $wc_order instanceof \WC_Order ) {
			return $lines;
		}

		foreach ( $wc_order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}

			$product_id   = absint( $item->get_product_id() );
			$variation_id = absint( $item->get_variation_id() );
			$quantity     = max( 1, (int) $item->get_quantity() );
			$dto          = $product_id > 0 ? $this->products->get_product( $product_id ) : null;

			if ( ! $dto instanceof Product_DTO ) {
				continue;
			}

			$lines[] = array(
				'dto'          => $dto,
				'card'         => $dto->to_card(),
				'ref'          => $dto->ref,
				'quantity'     => $quantity,
				'variation_id' => $variation_id,
			);
		}

		return $lines;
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
			return $this->copy( 'buy_which' );
		}

		$product = $products[0]['dto'];

		if ( 'variable' === $product->type ) {
			return $this->copy( 'buy_options', $product->name );
		}

		$backorder_ok = 'onbackorder' === $product->stock_status
			&& $this->settings instanceof Settings
			&& $this->settings->get_bool( 'backorder_message_enabled', false );

		if ( ! $product->purchasable || ( 'instock' !== $product->stock_status && ! $backorder_ok ) ) {
			return $this->copy( 'buy_unavailable', $product->name );
		}

		return $this->copy( 'buy_use_card', $product->name );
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

		$shown    = $context->get_sales_state()->get_last_shown_ids();
		$seed     = isset( $shown[0] ) ? (int) $shown[0] : 0;
		$leftover = Recommendation_Intent::leftover_query( $message );

		if ( 1 > $seed ) {
			$seed = $context->get_viewing_product_id();
		}

		if ( 1 > $seed && '' === $leftover ) {
			return $this->turn(
				$this->copy( 'rec_need_seed' ),
				array(),
				array(),
				'search'
			);
		}

		$result   = $this->recommendations->recommend(
			$this->rec_builder->for_chat( $seed, $kind, $leftover )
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
				$this->copy( 'rec_none' ),
				array(),
				array(),
				'search'
			);
		}

		$kind_for_headline = isset( $result['blocks'][0]['kind'] ) ? (string) $result['blocks'][0]['kind'] : $kind;
		$headline          = Shopper_Copy::headline( $this->lang, $kind_for_headline, 'chat' );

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
	 * Reply text for a catalog browse or keyword search.
	 *
	 * @since 1.0.8
	 *
	 * @param array<string,mixed> $criteria Criteria used for the search.
	 * @return string
	 */
	private function browse_copy( array $criteria ): string {
		if ( ! empty( $criteria['on_sale'] ) ) {
			return $this->copy( 'browse_sale' );
		}

		if ( ! empty( $criteria['featured'] ) ) {
			return $this->copy( 'browse_featured' );
		}

		$category = isset( $criteria['category'] ) ? trim( (string) $criteria['category'] ) : '';

		if ( '' !== $category && '' === trim( (string) ( $criteria['query'] ?? '' ) ) ) {
			return $this->copy( 'browse_category', $category );
		}

		$orderby = isset( $criteria['orderby'] ) ? (string) $criteria['orderby'] : '';

		if ( 'popularity' === $orderby && '' === trim( (string) ( $criteria['query'] ?? '' ) ) ) {
			return $this->copy( 'browse_popular' );
		}

		if ( 'date' === $orderby && '' === trim( (string) ( $criteria['query'] ?? '' ) ) ) {
			return $this->copy( 'browse_new' );
		}

		return $this->copy( 'closest' );
	}

	/**
	 * Shopper copy in the current response language.
	 *
	 * @since 1.0.16
	 *
	 * @param string $key  Copy key.
	 * @param string ...$args Replacements.
	 * @return string
	 */
	private function copy( string $key, string ...$args ): string {
		return Shopper_Copy::get( $this->lang, $key, ...$args );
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
