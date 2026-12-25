<?php
/**
 * Widget bootstrap endpoint.
 *
 * @package WoassistcartAi
 */

namespace WoassistcartAi\REST;

use WoassistcartAi\Coupon\Coupon_Catalog;
use WoassistcartAi\Frontend\Quick_Actions;
use WoassistcartAi\Language\Fallback_Messages;
use WoassistcartAi\Language\Language_Catalog;
use WoassistcartAi\Language\Language_Decision;
use WoassistcartAi\Language\Language_Resolver;
use WoassistcartAi\Language\Shopper_Copy;
use WoassistcartAi\Search\Search_Example_Generator;
use WoassistcartAi\Security\Nonce_Manager;
use WoassistcartAi\Settings;
use WoassistcartAi\Privacy\Chat_Consent;
use WoassistcartAi\Store\Store_Hours;
use WoassistcartAi\WooCommerce\Cart_Session_Proof;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /woassistcart-ai/v1/config` — everything the widget needs to start.
 *
 * This is the endpoint that solves the page-cache nonce problem: the widget
 * shell ships with no nonce and asks here for a fresh one, so a cached HTML
 * response can never hand a visitor a stale nonce. The response is explicitly
 * uncacheable for the same reason. Cookie authentication is preserved for
 * logged-in shoppers via {@see Cookie_Auth_Bootstrap} so the nonce is minted
 * for the real user, not a demoted guest.
 *
 * It returns feature flags and limits only. No site secret, no key, no provider
 * name, and nothing derived from another visitor's state. `cartProof` is a
 * per-session cart CSRF secret for the shopper whose cookies loaded this
 * request; it is useless without that same session.
 *
 * @since 0.2.0
 */
final class Config_Controller extends Abstract_Controller {

	/**
	 * Settings.
	 *
	 * @since 0.2.0
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Nonce manager.
	 *
	 * @since 0.2.0
	 * @var Nonce_Manager
	 */
	private Nonce_Manager $nonces;

	/**
	 * Permission callbacks.
	 *
	 * @since 0.2.0
	 * @var Permissions
	 */
	private Permissions $permissions;

	/**
	 * Quick actions.
	 *
	 * @since 0.11.0
	 * @var Quick_Actions
	 */
	private Quick_Actions $quick_actions;

	/**
	 * Store catalog phrases for the search panel.
	 *
	 * @since 1.0.6
	 * @var Search_Example_Generator|null
	 */
	private ?Search_Example_Generator $examples;

	/**
	 * Live coupon offers for the browse chip.
	 *
	 * @since 1.0.9
	 * @var Coupon_Catalog|null
	 */
	private ?Coupon_Catalog $coupons;

	/**
	 * First-chat privacy consent.
	 *
	 * @since 1.0.41
	 * @var Chat_Consent|null
	 */
	private ?Chat_Consent $consent;

	/**
	 * Constructor.
	 *
	 * @since 0.2.0
	 *
	 * @param Error_Mapper                  $errors        Error mapper.
	 * @param Settings                      $settings      Settings.
	 * @param Nonce_Manager                 $nonces        Nonce manager.
	 * @param Permissions                   $permissions   Permission callbacks.
	 * @param Quick_Actions                 $quick_actions Quick actions.
	 * @param Search_Example_Generator|null $examples      Catalog example phrases.
	 * @param Coupon_Catalog|null           $coupons       Live coupon offers.
	 * @param Chat_Consent|null             $consent       First-chat privacy consent.
	 */
	public function __construct(
		Error_Mapper $errors,
		Settings $settings,
		Nonce_Manager $nonces,
		Permissions $permissions,
		Quick_Actions $quick_actions,
		?Search_Example_Generator $examples = null,
		?Coupon_Catalog $coupons = null,
		?Chat_Consent $consent = null
	) {
		parent::__construct( $errors );

		$this->settings      = $settings;
		$this->nonces        = $nonces;
		$this->permissions   = $permissions;
		$this->quick_actions = $quick_actions;
		$this->examples      = $examples;
		$this->coupons       = $coupons;
		$this->consent       = $consent;
		$this->rest_base     = 'config';
	}

	/**
	 * Registers the route.
	 *
	 * @since 0.2.0
	 *
	 * @return void
	 */
	protected function register_plugin_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this->permissions, 'check_config' ),
					'args'                => array(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Returns the widget bootstrap payload.
	 *
	 * @since 0.2.0
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( $request ) {
		return $this->handle(
			function () use ( $request ) {
				$cart_proof = $this->permissions->cart_proof()->issue();
				$actor      = $this->permissions->actors()->from_request( $request );
				$fallbacks  = new Fallback_Messages( $this->settings );
				$decision   = $this->bootstrap_language();

				$config = array(
					'version'   => defined( 'WOASSISTCART_AI_VERSION' ) ? WOASSISTCART_AI_VERSION : '',
					'enabled'   => $this->settings->is_enabled( 'widget' ),
					'nonce'     => $this->nonces->create(),
					'cartProof' => $cart_proof,
					'rest_root' => esc_url_raw( rest_url( $this->namespace ) ),
					'transport' => $this->transport(),
					'locale'    => determine_locale(),
					'actor'     => $this->actor_payload( $actor ),
					'limits'    => array(
						'max_message_length' => $this->settings->get_int( 'max_message_length', 1000 ),
						'window_seconds'     => $this->settings->get_int( 'rate_limit_window', 300 ),
						'messages_per_window' => $this->settings->get_int( 'rate_limit_message', 20 ),
					),
					'features'  => array(
						'search'    => $this->settings->is_tool_enabled( 'search_products' ),
						'qa'        => $this->settings->is_tool_enabled( 'answer_from_product_content' ),
						'recommend' => $this->settings->is_tool_enabled( 'recommend_products' ),
						'recommendProductPage' => $this->settings->get_bool( 'rec_product_page', true )
							&& $this->settings->get_bool( 'rec_enabled', true )
							&& $this->settings->is_tool_enabled( 'recommend_products' ),
						'recommendCart' => $this->settings->get_bool( 'rec_cart', true )
							&& $this->settings->get_bool( 'rec_enabled', true )
							&& $this->settings->is_tool_enabled( 'recommend_products' ),
						'recommendChat' => $this->settings->get_bool( 'rec_chat', true )
							&& $this->settings->get_bool( 'rec_enabled', true )
							&& $this->settings->is_tool_enabled( 'recommend_products' ),
						'compare'   => $this->settings->is_tool_enabled( 'compare_products' ),
						'cart'      => $this->settings->is_tool_enabled( 'add_to_cart' ),
						'cartUpdate' => $this->settings->is_tool_enabled( 'update_quantity' ),
						'cartRemove' => $this->settings->is_tool_enabled( 'remove_from_cart' ),
						'cartCoupon' => $this->settings->is_tool_enabled( 'apply_coupon' )
							&& ( ! function_exists( 'wc_coupons_enabled' ) || wc_coupons_enabled() ),
						'orders'      => $this->settings->is_tool_enabled( 'get_order' )
							|| $this->settings->is_tool_enabled( 'list_my_orders' )
							|| $this->settings->is_tool_enabled( 'verify_guest_order' ),
						'stockAlerts' => $this->settings->get_bool( 'stock_alerts_enabled', false ),
						'voice'     => $this->settings->get_bool( 'voice_enabled', true ),
						'imageSearch' => $this->settings->get_bool( 'image_search_enabled', true ),
						'handoff'   => $this->settings->get_bool( 'handoff_enabled', true ),
						'orderRequests' => $this->settings->get_bool( 'order_requests_enabled', true ),
						'liveChat'  => $this->settings->get_bool( 'live_chat_enabled', true ),
						'feedback'  => $this->settings->get_bool( 'feedback_enabled', true ),
						'leads'     => $this->settings->get_bool( 'lead_capture_enabled', false ),
						'askProduct' => $this->settings->get_bool( 'ask_product_enabled', true ),
						'disclosure' => $this->settings->get_bool( 'ai_disclosure_enabled', false ),
						'sales'     => $this->settings->get_bool( 'guided_selling_enabled', false ),
						'ai'        => (bool) apply_filters( 'woassistcart_ai_ai_configured', false ),
						'nlSearch'  => $this->settings->get_bool( 'nl_search_enabled', true )
							&& $this->settings->get_bool( 'nl_search_icon', true )
							&& $this->settings->is_tool_enabled( 'search_products' ),
						'inChatCheckout' => $this->settings->get_bool( 'in_chat_checkout_enabled', false )
							&& $this->settings->is_tool_enabled( 'get_cart' ),
						'wishlist' => $this->settings->get_bool( 'wishlist_enabled', false ),
						'freeShipping' => $this->settings->get_bool( 'free_shipping_meter_enabled', false ),
						'budgetMeter' => $this->settings->get_bool( 'budget_meter_enabled', false ),
						'buyAgain' => $this->settings->get_bool( 'buy_again_enabled', false ),
						'recentlyViewed' => $this->settings->get_bool( 'recently_viewed_enabled', false ),
						'lowStockBadge' => $this->settings->get_bool( 'low_stock_badge_enabled', false ),
						'cardRatings' => $this->settings->get_bool( 'card_ratings_enabled', false ),
						'giftFinder' => $this->settings->get_bool( 'gift_finder_enabled', false ),
						'backorderMessage' => $this->settings->get_bool( 'backorder_message_enabled', false ),
					),
					'lowStockThreshold' => $this->low_stock_threshold(),
					'nlSearch'     => $this->nl_search_payload(),
					'appearance'   => $this->settings->widget_appearance(),
					'invite'       => $this->invite_payload(),
					'channels'     => $this->channel_payload(),
					'leads'        => $this->lead_payload(),
					'consent'      => $this->consent_payload( $decision->code ),
					'quickActions' => $this->quick_actions->public_buttons(),
					'browse'       => $this->browse_payload( $decision->code ),
					'offline'      => ( new Store_Hours( $this->settings ) )->widget_payload( $decision->code ),
					'language'     => $this->language_config( $decision ),
					'fallbackMessages' => $fallbacks->public_map(),
					'strings'      => $this->strings( $fallbacks, $decision->code ),
				);

				/**
				 * Filters the widget bootstrap payload.
				 *
				 * Never add a site-wide secret here. `cartProof` is the current
				 * shopper's cart CSRF secret and is only meaningful with that
				 * shopper's own session cookie.
				 *
				 * @since 0.2.0
				 *
				 * @param array<string,mixed> $config Bootstrap payload.
				 */
				$config = apply_filters( 'woassistcart_ai_widget_config', $config );

				$response = $this->no_cache( $this->respond( $config ) );
				$response->header( Nonce_Manager::HEADER, $config['nonce'] );

				if ( is_string( $config['cartProof'] ?? null ) && '' !== $config['cartProof'] ) {
					$response->header( Cart_Session_Proof::HEADER, $config['cartProof'] );
				}

				return $this->with_rate_limit_headers( $response, $actor, $this->permissions->limiter(), 'config' );
			}
		);
	}

	/**
	 * Returns the response schema.
	 *
	 * @since 0.2.0
	 *
	 * @return array<string,mixed>
	 */
	public function get_item_schema(): array {
		if ( isset( $this->schema ) && is_array( $this->schema ) ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'woassistcart-ai-config',
			'type'       => 'object',
			'properties' => array(
				'version'   => array(
					'description' => __( 'Plugin version.', 'woassistcart-ai' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'enabled'   => array(
					'description' => __( 'Whether the assistant is available.', 'woassistcart-ai' ),
					'type'        => 'boolean',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'nonce'     => array(
					'description' => __( 'Fresh REST nonce for subsequent calls.', 'woassistcart-ai' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'cartProof' => array(
					'description' => __( 'Per-session secret required to update or remove the current cart.', 'woassistcart-ai' ),
					'type'        => 'string',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'transport' => array(
					'description' => __( 'Preferred transport for assistant turns.', 'woassistcart-ai' ),
					'type'        => 'string',
					'enum'        => array( 'post', 'sse' ),
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
				'limits'    => array(
					'description' => __( 'Client-side limits mirroring the server.', 'woassistcart-ai' ),
					'type'        => 'object',
					'context'     => array( 'view' ),
					'readonly'    => true,
				),
			),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * Returns the transport the widget should use.
	 *
	 * @since 0.2.0
	 *
	 * @return string
	 */
	private function transport(): string {
		$transport = $this->settings->get_string( 'transport', 'post' );
		$transport = in_array( $transport, array( 'post', 'sse' ), true ) ? $transport : 'post';

		/**
		 * Filters the transport offered to the widget.
		 *
		 * @since 0.2.0
		 *
		 * @param string $transport Either `post` or `sse`.
		 */
		$filtered = apply_filters( 'woassistcart_ai_transport', $transport );

		return in_array( $filtered, array( 'post', 'sse' ), true ) ? $filtered : $transport;
	}

	/**
	 * Widget copy. Fetched live so a cached shell never freezes translations.
	 *
	 * @since 0.9.0
	 *
	 * @param Fallback_Messages $fallbacks Fallback resolver.
	 * @param string            $code      Resolved bootstrap language.
	 * @return array<string,string>
	 */
	private function strings( Fallback_Messages $fallbacks, string $code ): array {
		$appearance = $this->settings->widget_appearance();
		$custom     = $this->settings->get_string( 'widget_greeting', '' );
		$greeting   = '' !== $custom
			? $appearance['greeting']
			: $fallbacks->get( $code, Fallback_Messages::KEY_WELCOME );

		$strings = array(
			'title'            => $appearance['title'],
			'greeting'         => $greeting,
			'placeholder'      => $this->search_placeholder(),
			'askProduct'       => __( 'Ask about this product', 'woassistcart-ai' ),
			'askProductPlaceholder' => __( 'Ask about this product…', 'woassistcart-ai' ),
			'aiUnderstands'    => $this->ai_understands_copy(),
			'send'             => __( 'Send', 'woassistcart-ai' ),
			'open'             => __( 'Open shopping assistant', 'woassistcart-ai' ),
			'close'            => __( 'Close shopping assistant', 'woassistcart-ai' ),
			'invite'           => __( 'Need help finding a product? Ask the shopping assistant.', 'woassistcart-ai' ),
			'inviteProduct'    => __( 'Questions about this product? Ask the shopping assistant.', 'woassistcart-ai' ),
			'inviteDismiss'    => __( 'Dismiss invitation', 'woassistcart-ai' ),
			'typing'           => __( 'Assistant is typing', 'woassistcart-ai' ),
			'loading'          => __( 'Loading…', 'woassistcart-ai' ),
			'error'            => $fallbacks->get( $code, Fallback_Messages::KEY_ERROR ),
			'unavailable'      => $fallbacks->get( $code, Fallback_Messages::KEY_AI_UNAVAILABLE ),
			'empty'            => __( 'Please type a message.', 'woassistcart-ai' ),
			'addToCart'        => __( 'Add to cart', 'woassistcart-ai' ),
			'chooseOptions'    => __( 'Choose options', 'woassistcart-ai' ),
			'quantity'         => __( 'Quantity', 'woassistcart-ai' ),
			'decreaseQty'      => __( 'Decrease quantity', 'woassistcart-ai' ),
			'increaseQty'      => __( 'Increase quantity', 'woassistcart-ai' ),
			'viewProduct'      => __( 'View product', 'woassistcart-ai' ),
			'inStock'          => __( 'In stock', 'woassistcart-ai' ),
			'outOfStock'       => __( 'Out of stock', 'woassistcart-ai' ),
			/* translators: %d: remaining stock quantity. */
			'onlyLeft'         => __( 'Only %d left', 'woassistcart-ai' ),
			/* translators: 1: average rating, 2: review count. */
			'cardRating'       => __( '%1$s · %2$d reviews', 'woassistcart-ai' ),
			/* translators: %s: average rating. */
			'cardRatingOne'    => __( '%s · 1 review', 'woassistcart-ai' ),
			'notifyMe'         => __( 'Notify me', 'woassistcart-ai' ),
			'notifyTitle'      => __( 'Notify when available', 'woassistcart-ai' ),
			'notifyEmail'      => __( 'Your email', 'woassistcart-ai' ),
			'notifySubmit'     => __( 'Notify me', 'woassistcart-ai' ),
			'notifySuccess'    => __( 'We’ll email you when this product is back in stock.', 'woassistcart-ai' ),
			'notifyInvalidEmail' => __( 'Enter a valid email address.', 'woassistcart-ai' ),
			'notifyError'      => __( 'Could not save that alert. Please try again.', 'woassistcart-ai' ),
			'onSale'           => __( 'Sale', 'woassistcart-ai' ),
			'browseSale'       => __( 'On sale', 'woassistcart-ai' ),
			'browseFeatured'   => __( 'Featured', 'woassistcart-ai' ),
			/* translators: %d: number of products. */
			'nProducts'        => __( '%d products', 'woassistcart-ai' ),
			'youMayAlsoNeed'   => __( 'You may also need', 'woassistcart-ai' ),
			'youMayAlsoLike'   => __( 'You may also like', 'woassistcart-ai' ),
			'lookingForUpgrade'=> __( 'Looking for an upgrade?', 'woassistcart-ai' ),
			'recommendedForYou'=> __( 'Recommended for you', 'woassistcart-ai' ),
			'completeYourSetup'=> __( 'Complete your setup', 'woassistcart-ai' ),
			/* translators: %d: number of orders. */
			'nOrders'          => __( '%d orders', 'woassistcart-ai' ),
			'order'            => __( 'Order', 'woassistcart-ai' ),
			'orderDate'        => __( 'Date', 'woassistcart-ai' ),
			'orderTotal'       => __( 'Total', 'woassistcart-ai' ),
			'orderPayment'     => __( 'Payment', 'woassistcart-ai' ),
			'orderItems'       => __( 'Items', 'woassistcart-ai' ),
			'orderShipping'    => __( 'Shipping', 'woassistcart-ai' ),
			'orderTracking'    => __( 'Tracking', 'woassistcart-ai' ),
			'compare'          => __( 'Compare', 'woassistcart-ai' ),
			'compareSelected'  => __( 'Compare selected', 'woassistcart-ai' ),
			'selectToCompare'  => __( 'Select for comparison', 'woassistcart-ai' ),
			'closeCompare'     => __( 'Close comparison', 'woassistcart-ai' ),
			'confirm'          => __( 'Confirm', 'woassistcart-ai' ),
			'cancel'           => __( 'Cancel', 'woassistcart-ai' ),
			'cart'             => __( 'Cart', 'woassistcart-ai' ),
			'checkout'         => __( 'Checkout', 'woassistcart-ai' ),
			'proceedToCheckout' => __( 'Proceed to Checkout', 'woassistcart-ai' ),
			'viewCart'         => __( 'View cart', 'woassistcart-ai' ),
			'yourCart'         => __( 'Your Cart', 'woassistcart-ai' ),
			'continueShopping' => __( 'Continue Shopping', 'woassistcart-ai' ),
			'backToChat'       => __( 'Back to chat', 'woassistcart-ai' ),
			'subtotal'         => __( 'Subtotal', 'woassistcart-ai' ),
			'cartDiscount'     => __( 'Discount', 'woassistcart-ai' ),
			'cartTotal'        => __( 'Total', 'woassistcart-ai' ),
			'couponCode'       => __( 'Coupon code', 'woassistcart-ai' ),
			'couponPlaceholder' => __( 'Enter coupon code', 'woassistcart-ai' ),
			'removeCoupon'     => __( 'Remove coupon', 'woassistcart-ai' ),
			'couponRemoved'    => __( 'Coupon removed from your cart.', 'woassistcart-ai' ),
			'couponApplyError' => __( 'That coupon could not be applied.', 'woassistcart-ai' ),
			'applyCoupon'      => __( 'Apply', 'woassistcart-ai' ),
			'couponApplied'    => __( 'Coupon applied to your cart.', 'woassistcart-ai' ),
			/* translators: %s: formatted amount still needed for free shipping. */
			'freeShippingLeft' => __( 'Add %s more for free shipping.', 'woassistcart-ai' ),
			'freeShippingReached' => __( 'Your cart qualifies for free shipping.', 'woassistcart-ai' ),
			/* translators: 1: formatted amount left in the budget, 2: formatted shopper budget. */
			'budgetLeft' => __( '%1$s left of your %2$s budget.', 'woassistcart-ai' ),
			'recentlyViewed'  => __( 'Recently viewed', 'woassistcart-ai' ),
			'removeItem'       => __( 'Remove', 'woassistcart-ai' ),
			/* translators: %s: product name. */
			'removeNamedItem'  => __( 'Remove %s from cart', 'woassistcart-ai' ),
			'retry'            => __( 'Retry', 'woassistcart-ai' ),
			'cartUpdateError'  => __( 'Sorry, we couldn\'t update your cart. Please try again.', 'woassistcart-ai' ),
			'cartLoadError'    => __( 'Sorry, we couldn\'t load your cart. Please try again.', 'woassistcart-ai' ),
			'cartUpdating'     => __( 'Updating cart…', 'woassistcart-ai' ),
			'cartLoading'      => __( 'Loading cart…', 'woassistcart-ai' ),
			'completeYourPurchase' => __( 'Complete your purchase', 'woassistcart-ai' ),
			'placeOrder'       => __( 'Place order', 'woassistcart-ai' ),
			'checkoutLoading'  => __( 'Loading checkout…', 'woassistcart-ai' ),
			'checkoutError'    => __( 'Sorry, we couldn\'t load checkout. Please try again.', 'woassistcart-ai' ),
			'checkoutEmpty'    => __( 'Your cart is empty.', 'woassistcart-ai' ),
			'checkoutLogin'    => __( 'Please sign in to check out.', 'woassistcart-ai' ),
			'checkoutNoPay'    => __( 'No payment method is available in chat. Continue on the checkout page.', 'woassistcart-ai' ),
			'checkoutSuccess'  => __( 'Order placed.', 'woassistcart-ai' ),
			'checkoutPay'      => __( 'Continue to payment', 'woassistcart-ai' ),
			'checkoutThanks'   => __( 'View order', 'woassistcart-ai' ),
			'billingFirstName' => __( 'First name', 'woassistcart-ai' ),
			'billingLastName'  => __( 'Last name', 'woassistcart-ai' ),
			'billingEmail'     => __( 'Email', 'woassistcart-ai' ),
			'billingPhone'     => __( 'Phone', 'woassistcart-ai' ),
			'billingCountry'   => __( 'Country', 'woassistcart-ai' ),
			'billingAddress'   => __( 'Address', 'woassistcart-ai' ),
			'billingCity'      => __( 'City', 'woassistcart-ai' ),
			'billingState'     => __( 'State', 'woassistcart-ai' ),
			'billingPostcode'  => __( 'Postcode', 'woassistcart-ai' ),
			'paymentMethod'    => __( 'Payment method', 'woassistcart-ai' ),
			'shippingMethod'   => __( 'Shipping', 'woassistcart-ai' ),
			'acceptTerms'      => __( 'I agree to the terms and conditions', 'woassistcart-ai' ),
			'openCheckoutPage' => __( 'Open checkout page', 'woassistcart-ai' ),
			'wishlist'         => __( 'Wishlist', 'woassistcart-ai' ),
			'viewWishlist'     => __( 'View wishlist', 'woassistcart-ai' ),
			'saveToWishlist'   => __( 'Save', 'woassistcart-ai' ),
			'savedToWishlist'  => __( 'Saved', 'woassistcart-ai' ),
			'wishlistEmpty'    => __( 'Your wishlist is empty.', 'woassistcart-ai' ),
			'wishlistLoading'  => __( 'Loading wishlist…', 'woassistcart-ai' ),
			'wishlistError'    => __( 'Sorry, we couldn\'t load your wishlist. Please try again.', 'woassistcart-ai' ),
			'wishlistRemove'   => __( 'Remove', 'woassistcart-ai' ),
			'watchPriceDrop'   => __( 'Watch price drop', 'woassistcart-ai' ),
			'watchingPrice'    => __( 'Watching for a price drop', 'woassistcart-ai' ),
			'wishlistEmail'    => __( 'Your email', 'woassistcart-ai' ),
			'priceDropped'     => __( 'Price dropped', 'woassistcart-ai' ),
			/* translators: %d: number of items in the cart. */
			'cartItems'        => __( '%d in cart', 'woassistcart-ai' ),
			'cartEmpty'        => __( 'Your cart is empty.', 'woassistcart-ai' ),
			'disclosure'       => $this->disclosure_copy(),
			'privacy'          => '',
			'orderProgress'    => __( 'Order progress', 'woassistcart-ai' ),
			'sessionExpired'   => __( 'Your session expired. Please reload the page.', 'woassistcart-ai' ),
			'you'              => __( 'You', 'woassistcart-ai' ),
			'assistant'        => __( 'Assistant', 'woassistcart-ai' ),
			'variationNeeded'  => __( 'Select options before adding this product.', 'woassistcart-ai' ),
			'compareNeedTwo'   => __( 'Select two products to compare.', 'woassistcart-ai' ),
			'copyCompareLink'  => __( 'Copy comparison link', 'woassistcart-ai' ),
			'compareLinkCopied' => __( 'Comparison link copied.', 'woassistcart-ai' ),
			'compareLinkFailed' => __( 'Could not copy the comparison link.', 'woassistcart-ai' ),
			'added'            => __( 'Added to your cart.', 'woassistcart-ai' ),
			'cartReceipt'      => __( 'Here is your cart from WooCommerce.', 'woassistcart-ai' ),
			'cartReceiptTitle' => __( 'Cart receipt', 'woassistcart-ai' ),
			'cartReceiptNote'  => __( 'These amounts come from your live WooCommerce cart.', 'woassistcart-ai' ),
			'cartUpdated'      => __( 'Your cart was updated.', 'woassistcart-ai' ),
			'cancelled'        => __( 'Cancelled.', 'woassistcart-ai' ),
			'aiUnavailable'    => $fallbacks->get( $code, Fallback_Messages::KEY_AI_UNAVAILABLE ),
			'searchExamples'   => __( 'Suggested searches', 'woassistcart-ai' ),
			'chatMenu'         => __( 'Chat options', 'woassistcart-ai' ),
			'clearChat'        => __( 'Clear chat', 'woassistcart-ai' ),
			'clearChatHelp'    => __( 'Resets your chat and improves responses.', 'woassistcart-ai' ),
			'talkToPerson'     => __( 'Talk to a person', 'woassistcart-ai' ),
			'talkToPersonHelp' => __( 'Send your question to the store team by email.', 'woassistcart-ai' ),
			'liveChat'         => __( 'Chat with a person', 'woassistcart-ai' ),
			'liveChatHelp'     => __( 'Wait in this chat for a reply from the store team.', 'woassistcart-ai' ),
			'storeTeam'        => __( 'Store team', 'woassistcart-ai' ),
			'liveChatError'    => __( 'Could not start live chat. Please try again.', 'woassistcart-ai' ),
			'whatsapp'         => __( 'Continue on WhatsApp', 'woassistcart-ai' ),
			'whatsappHelp'     => __( 'Open WhatsApp with a message to this store.', 'woassistcart-ai' ),
			'telegram'         => __( 'Continue on Telegram', 'woassistcart-ai' ),
			'telegramHelp'     => __( 'Open Telegram with a message to this store.', 'woassistcart-ai' ),
			'handoffTitle'     => __( 'Talk to a person', 'woassistcart-ai' ),
			'handoffName'      => __( 'Your name', 'woassistcart-ai' ),
			'handoffEmail'     => __( 'Your email', 'woassistcart-ai' ),
			'handoffQuestion'  => __( 'How can we help?', 'woassistcart-ai' ),
			'handoffSubmit'    => __( 'Send to the store', 'woassistcart-ai' ),
			'handoffCancel'    => __( 'Cancel', 'woassistcart-ai' ),
			'handoffSuccess'   => __( 'Thanks. The store team has your message and will reply by email.', 'woassistcart-ai' ),
			'handoffError'     => __( 'Could not send that message. Please try again.', 'woassistcart-ai' ),
			'handoffInvalid'   => __( 'Enter your name, a valid email, and a short question.', 'woassistcart-ai' ),
			'orderRequestTitle' => __( 'Ask the store to review this order', 'woassistcart-ai' ),
			'orderRequestHelp' => __( 'A person will review this. The assistant will not cancel or refund the order.', 'woassistcart-ai' ),
			'orderRequestType' => __( 'Request', 'woassistcart-ai' ),
			'orderRequestCancel' => __( 'Cancel order', 'woassistcart-ai' ),
			'orderRequestRefund' => __( 'Refund order', 'woassistcart-ai' ),
			'orderRequestNumber' => __( 'Order number', 'woassistcart-ai' ),
			'orderRequestName' => __( 'Your name', 'woassistcart-ai' ),
			'orderRequestEmail' => __( 'Billing email', 'woassistcart-ai' ),
			'orderRequestReason' => __( 'Why do you want this?', 'woassistcart-ai' ),
			'orderRequestSubmit' => __( 'Send to the store', 'woassistcart-ai' ),
			'orderRequestDismiss' => __( 'Cancel', 'woassistcart-ai' ),
			'orderRequestSuccess' => __( 'Thanks. The store team has your request and will review it. This order was not cancelled or refunded.', 'woassistcart-ai' ),
			'orderRequestError' => __( 'Could not send that request. Please try again.', 'woassistcart-ai' ),
			'orderRequestInvalid' => __( 'Enter the order number, your name, billing email, and a short reason.', 'woassistcart-ai' ),
			'leadTitle'        => __( 'Stay in touch', 'woassistcart-ai' ),
			'leadHelp'         => __( 'Leave your name and email so the store can follow up.', 'woassistcart-ai' ),
			'leadName'         => __( 'Your name', 'woassistcart-ai' ),
			'leadEmail'        => __( 'Your email', 'woassistcart-ai' ),
			'leadConsent'      => __( 'Email me about products and offers', 'woassistcart-ai' ),
			'leadSubmit'       => __( 'Save', 'woassistcart-ai' ),
			'leadSkip'         => __( 'Skip', 'woassistcart-ai' ),
			'leadSuccess'      => __( 'Thanks. The store has your details.', 'woassistcart-ai' ),
			'leadInvalid'      => __( 'Enter your name and a valid email.', 'woassistcart-ai' ),
			'leadError'        => __( 'Could not save those details. Please try again.', 'woassistcart-ai' ),
			'chatConsent'      => __( 'This chat stores your messages so the store can answer and review them. Accept to start chatting.', 'woassistcart-ai' ),
			'chatConsentAccept' => __( 'Accept and continue', 'woassistcart-ai' ),
			'chatConsentPolicy' => __( 'Privacy policy', 'woassistcart-ai' ),
			'chatConsentNeeded' => __( 'Please accept the privacy notice before chatting.', 'woassistcart-ai' ),
			'browsePrev'       => __( 'Previous', 'woassistcart-ai' ),
			'browseNext'       => __( 'Next', 'woassistcart-ai' ),
			'feedbackUp'       => __( 'Helpful', 'woassistcart-ai' ),
			'feedbackDown'     => __( 'Not helpful', 'woassistcart-ai' ),
			'feedbackThanks'   => __( 'Thanks for the feedback.', 'woassistcart-ai' ),
			'feedbackHandoff'  => __( 'Sorry that answer missed. You can send this to the store team.', 'woassistcart-ai' ),
			'feedbackReview'   => __( 'Thanks. The store will review this answer.', 'woassistcart-ai' ),
			'feedbackError'    => __( 'Could not save that rating. Please try again.', 'woassistcart-ai' ),
			'searchOpen'       => __( 'Search products', 'woassistcart-ai' ),
			'searchClose'      => __( 'Close search', 'woassistcart-ai' ),
			'searchPlaceholder'=> __( 'Search for products…', 'woassistcart-ai' ),
			'searchSubmit'     => __( 'Search', 'woassistcart-ai' ),
			'searchTry'        => __( 'Try one of these', 'woassistcart-ai' ),
			'searchLoading'    => __( 'Searching the catalog…', 'woassistcart-ai' ),
			'searchNoResults'  => __( 'No products found.', 'woassistcart-ai' ),
			'searchNoHint'     => __( 'Try a broader search or remove a price or color restriction.', 'woassistcart-ai' ),
			'searchSimilar'    => __( 'No exact matches. Here are some similar products.', 'woassistcart-ai' ),
			'searchError'      => __( 'Search could not be completed. Please try again.', 'woassistcart-ai' ),
			'voiceStart'       => __( 'Speak a shopping request', 'woassistcart-ai' ),
			'voiceStop'        => __( 'Stop listening', 'woassistcart-ai' ),
			'voiceUnsupported' => __( 'Voice input is not available in this browser. Type your request instead.', 'woassistcart-ai' ),
			'voiceError'       => __( 'Could not hear that. Please try again or type your request.', 'woassistcart-ai' ),
			'imageSearch'      => __( 'Search with a photo', 'woassistcart-ai' ),
			'imageSearchUser'  => __( 'Photo search', 'woassistcart-ai' ),
			'imageSearchInvalid' => __( 'Use a JPG, PNG or WebP photo smaller than 1.5 MB.', 'woassistcart-ai' ),
			'imageSearchError' => __( 'That photo could not be searched. Please try again or type a product name.', 'woassistcart-ai' ),
			/* translators: %s: shopper search phrase. */
			'searchResultsFor' => __( 'Search results for “%s”', 'woassistcart-ai' ),
			'searchAlt'        => __( 'Try these alternatives', 'woassistcart-ai' ),
			'searchFilters'    => __( 'Active filters', 'woassistcart-ai' ),
			/* translators: %s: active search filter label. */
			'filterRemove'     => __( 'Remove %s', 'woassistcart-ai' ),
		);

		foreach ( Shopper_Copy::widget( $code ) as $key => $value ) {
			if ( 'placeholder' === $key && $this->search_ai_active() ) {
				continue;
			}

			if ( is_string( $value ) && '' !== $value ) {
				$strings[ $key ] = $value;
			}
		}

		return $strings;
	}

	/**
	 * Sale, featured and category browse chips for the widget.
	 *
	 * @since 1.0.8
	 *
	 * @param string $code Resolved language.
	 * @return array<string,mixed>
	 */
	private function browse_payload( string $code ): array {
		$sale_ids     = function_exists( 'wc_get_product_ids_on_sale' ) ? wc_get_product_ids_on_sale() : array();
		$featured_ids = function_exists( 'wc_get_featured_product_ids' ) ? wc_get_featured_product_ids() : array();
		$has_products = false;

		if ( function_exists( 'wc_get_products' ) ) {
			$has_products = array() !== wc_get_products(
				array(
					'status' => 'publish',
					'limit'  => 1,
					'return' => 'ids',
				)
			);
		}

		$categories   = array();

		if ( function_exists( 'get_terms' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'hide_empty' => true,
					'number'     => 8,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);

			if ( ! is_wp_error( $terms ) && is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					if ( ! $term instanceof \WP_Term || 'uncategorized' === $term->slug ) {
						continue;
					}

					$categories[] = array(
						'label'   => $term->name,
						'message' => $term->name,
					);

					if ( 4 <= count( $categories ) ) {
						break;
					}
				}
			}
		}

		return array(
			'sale'       => array() !== array_filter( array_map( 'absint', (array) $sale_ids ) )
				? array(
					'label'   => Shopper_Copy::get( $code, 'browse_sale_label' ),
					'message' => 'on sale',
				)
				: null,
			'featured'   => array() !== array_filter( array_map( 'absint', (array) $featured_ids ) )
				? array(
					'label'   => Shopper_Copy::get( $code, 'browse_featured_label' ),
					'message' => 'featured products',
				)
				: null,
			'popular'    => $has_products
				? array(
					'label'   => Shopper_Copy::get( $code, 'browse_popular_label' ),
					'message' => 'best sellers',
				)
				: null,
			'newest'     => $has_products
				? array(
					'label'   => Shopper_Copy::get( $code, 'browse_new_label' ),
					'message' => 'new products',
				)
				: null,
			'gift'       => $this->settings->get_bool( 'gift_finder_enabled', false )
				? array(
					'label'   => Shopper_Copy::get( $code, 'browse_gift_label' ),
					'message' => 'gift finder',
				)
				: null,
			'coupons'    => $this->coupons && $this->coupons->has_offerable()
				? array(
					'label'   => Shopper_Copy::get( $code, 'browse_coupons_label' ),
					'message' => 'available coupons',
				)
				: null,
			'categories' => $categories,
		);
	}

	/**
	 * Lead capture flags for the widget.
	 *
	 * @since 1.0.10
	 *
	 * @return array{enabled:bool,required:bool,consent:bool}
	 */
	private function lead_payload(): array {
		return array(
			'enabled'  => $this->settings->get_bool( 'lead_capture_enabled', false ),
			'required' => $this->settings->get_bool( 'lead_capture_required', false ),
			'consent'  => $this->settings->get_bool( 'lead_capture_consent', true ),
		);
	}

	/**
	 * First-chat privacy consent for the widget.
	 *
	 * @since 1.0.41
	 *
	 * @param string $code Language code.
	 * @return array{enabled:bool,text:string,policyUrl:string,policyLabel:string}
	 */
	private function consent_payload( string $code ): array {
		if ( $this->consent instanceof Chat_Consent ) {
			return $this->consent->widget_payload( $code );
		}

		return array(
			'enabled'     => false,
			'text'        => '',
			'policyUrl'   => '',
			'policyLabel' => '',
		);
	}

	/**
	 * Current shopper identity for form prefill. Guests get no name or email.
	 *
	 * @since 1.0.10
	 *
	 * @param \WoassistcartAi\Session\Actor $actor Actor.
	 * @return array{is_logged_in:bool,name:string,email:string}
	 */
	private function actor_payload( \WoassistcartAi\Session\Actor $actor ): array {
		$payload = array(
			'is_logged_in' => $actor->is_logged_in(),
			'name'         => '',
			'email'        => '',
		);

		if ( ! $actor->is_logged_in() ) {
			return $payload;
		}

		$user = get_userdata( $actor->user_id );

		if ( ! $user instanceof \WP_User ) {
			return $payload;
		}

		$payload['name']  = sanitize_text_field( (string) $user->display_name );
		$payload['email'] = sanitize_email( (string) $user->user_email );

		return $payload;
	}

	/**
	 * Proactive invite settings for the floating launcher.
	 *
	 * @since 1.0.19
	 *
	 * @return array{enabled:bool,delay:int,scroll:int,product:bool,message:string}
	 */
	private function invite_payload(): array {
		return array(
			'enabled' => $this->settings->get_bool( 'invite_enabled', false )
				&& $this->settings->get_bool( 'widget_floating', true ),
			'delay'   => $this->settings->get_int( 'invite_delay', 8 ),
			'scroll'  => $this->settings->get_int( 'invite_scroll', 40 ),
			'product' => $this->settings->get_bool( 'invite_product', true ),
			'message' => $this->settings->get_string( 'invite_message', '' ),
		);
	}

	/**
	 * Public WhatsApp and Telegram click-to-chat links.
	 *
	 * @since 1.0.20
	 *
	 * @return array{whatsapp:string,telegram:string}
	 */
	private function channel_payload(): array {
		$whatsapp = '';
		$telegram = '';

		if ( $this->settings->get_bool( 'whatsapp_enabled', false ) ) {
			$number = preg_replace( '/\D+/', '', $this->settings->get_string( 'whatsapp_number', '' ) );
			if ( is_string( $number ) && strlen( $number ) >= 8 ) {
				$text     = $this->settings->get_string( 'whatsapp_prefill', '' );
				$text     = '' !== $text ? $text : 'Hi, I need help with a product.';
				$whatsapp = 'https://wa.me/' . $number . '?text=' . rawurlencode( $text );
			}
		}

		if ( $this->settings->get_bool( 'telegram_enabled', false ) ) {
			$username = ltrim( $this->settings->get_string( 'telegram_username', '' ), '@' );
			if ( 1 === preg_match( '/^[A-Za-z0-9_]{5,32}$/', $username ) ) {
				$text     = $this->settings->get_string( 'telegram_prefill', '' );
				$text     = '' !== $text ? $text : 'Hi, I need help with a product.';
				$telegram = 'https://t.me/' . $username . '?text=' . rawurlencode( $text );
			}
		}

		return array(
			'whatsapp' => $whatsapp,
			'telegram' => $telegram,
		);
	}

	/**
	 * Copy for the search panel. Empty merchant fields use translated defaults.
	 *
	 * @since 1.0.6
	 *
	 * @return array<string,mixed>
	 */
	private function nl_search_payload(): array {
		$heading = $this->settings->get_string( 'nl_search_heading', '' );
		$copy    = $this->settings->get_string( 'nl_search_description', '' );
		$stored  = $this->settings->get( 'nl_search_examples', array() );
		$examples = array();

		if ( is_array( $stored ) ) {
			foreach ( $stored as $line ) {
				if ( is_string( $line ) && '' !== $line ) {
					$examples[] = $line;
				}
			}
		}

		if ( array() === $examples && $this->examples ) {
			$examples = $this->examples->panel_examples();
		}

		return array(
			'heading'     => '' !== $heading ? $heading : __( 'Search the way you shop', 'woassistcart-ai' ),
			'description' => '' !== $copy ? $copy : __( 'Tell us what you\'re looking for in plain words. Add a price, color, size, occasion, or anything else.', 'woassistcart-ai' ),
			'examples'    => $examples,
			'explain'     => $this->settings->get_bool( 'nl_search_explain', true ),
		);
	}

	/**
	 * Bootstrap language from the existing Multilingual AI resolver. No extra detection.
	 *
	 * @since 0.16.1
	 *
	 * @return Language_Decision
	 */
	private function bootstrap_language(): Language_Decision {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : '';

		return ( new Language_Resolver( $this->settings ) )->resolve( '', '', false, is_string( $locale ) ? $locale : '' );
	}

	/**
	 * Public language payload. `code` remains the merchant setting.
	 *
	 * @since 0.16.1
	 *
	 * @param Language_Decision $decision Resolved bootstrap language.
	 * @return array<string,mixed>
	 */
	private function language_config( Language_Decision $decision ): array {
		return array(
			'code'     => $this->settings->ai_language(),
			'remember' => $this->settings->remembers_ai_language(),
			'rtl'      => Language_Catalog::is_rtl( $decision->code ),
			'resolved' => $decision->code,
		);
	}

	/**
	 * Shopper-facing disclosure. Empty when the store turns it off.
	 *
	 * @since 1.0.9
	 *
	 * @return string
	 */
	private function disclosure_copy(): string {
		if ( ! $this->settings->get_bool( 'ai_disclosure_enabled', false ) ) {
			return '';
		}

		$custom = trim( $this->settings->get_string( 'ai_disclosure_text', '' ) );

		if ( '' !== $custom ) {
			return $custom;
		}

		if ( (bool) apply_filters( 'woassistcart_ai_ai_configured', false ) ) {
			return __( 'You are chatting with an AI shopping assistant, not a person. Messages may be sent to the store’s AI provider.', 'woassistcart-ai' );
		}

		return __( 'You are chatting with a store assistant, not a person. Answers come from this store’s WooCommerce catalog. No AI API is configured.', 'woassistcart-ai' );
	}

	/**
	 * Widget input placeholder. Mentions AI only when a provider is actually configured.
	 *
	 * @since 0.13.0
	 *
	 * @return string
	 */
	private function search_placeholder(): string {
		if ( $this->search_ai_active() ) {
			return __( 'Try: comfortable black running shoes under $100', 'woassistcart-ai' );
		}

		return __( 'Ask about products…', 'woassistcart-ai' );
	}

	/**
	 * Optional caption. Empty when AI search is not actually on.
	 *
	 * @since 0.13.0
	 *
	 * @return string
	 */
	private function ai_understands_copy(): string {
		if ( ! $this->search_ai_active() ) {
			return '';
		}

		return __( 'AI understands natural-language product searches. Results always come from this store’s catalog.', 'woassistcart-ai' );
	}

	/**
	 * Whether shoppers should be told that AI interprets catalog searches.
	 *
	 * @since 0.13.0
	 *
	 * @return bool
	 */
	private function search_ai_active(): bool {
		return false;
	}

	/**
	 * WooCommerce low-stock amount used for the card badge.
	 *
	 * @since 1.0.29
	 *
	 * @return int
	 */
	private function low_stock_threshold(): int {
		$amount = get_option( 'woocommerce_notify_low_stock_amount', 2 );

		return max( 0, (int) $amount );
	}
}
